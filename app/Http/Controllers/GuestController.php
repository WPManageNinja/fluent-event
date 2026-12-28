<?php

namespace FluentEvent\App\Http\Controllers;

use FluentEvent\App\Models\Activity;
use FluentEvent\App\Models\Event;
use FluentEvent\App\Models\Guest;
use FluentEvent\App\Services\EventReminderService;
use FluentEvent\App\Http\Requests\GuestRequest;
use FluentEvent\Facade\DB;
use FluentEvent\Framework\Support\Arr;
use FluentEvent\Framework\Http\Request\Request;

class GuestController extends Controller
{
    public function getGuests(Request $request, $eventId)
    {
        $event = Event::query()->findOrFail($eventId);

        [$orderBy, $orderType] = GuestRequest::sorting($request);

        $search = $request->getSafe('search', 'sanitize_text_field');

        $guests = Guest::query()
            ->where('event_id', $event->id)
            ->searchBy($search)
            ->byStatus($request->getSafe('status', 'sanitize_text_field'))
            ->orderBy($orderBy, $orderType)
            ->paginate(GuestRequest::perPage($request), GuestRequest::COLUMNS);

        // One query for every member's user + meta, else each guest's `avatar` loads its own.
        cache_users(array_filter($guests->getCollection()->pluck('user_id')->all()));

        return [
            'guests' => $guests,
            'counts' => $this->guestCounts($event->id, $search)
        ];
    }

    // One guest's history, newest first.
    public function getActivities(Request $request, $eventId, $guestId)
    {
        $guest = $this->findGuest($eventId, $guestId);

        return [
            'activities' => Activity::query()
                ->select(['id', 'action', 'title', 'description', 'channel', 'created_at'])
                ->where('object_type', 'guest')
                ->where('object_id', $guest->id)
                ->orderBy('id', 'DESC')
                ->limit(100)
                ->get()
        ];
    }

    public function createGuest(Request $request, $eventId)
    {
        $event = Event::query()->findOrFail($eventId);

        $data = GuestRequest::sanitize($request->all());
        $this->validate($data, GuestRequest::createRules($event->id), GuestRequest::messages());

        $status = Arr::get($data, 'status') ?: Guest::DEFAULT_STATUS;

        $guest = Guest::create([
            'event_id'      => $event->id,
            'calendar_id'   => $event->calendar_id,
            'name'          => Arr::get($data, 'name'),
            'email'         => Arr::get($data, 'email'),
            'user_id'       => Arr::get($data, 'user_id') ?: null,
            'status'        => $status,
            'checked_in_at' => $status === 'checked_in' ? current_time('mysql') : null,
            'group_id'      => wp_generate_password(32, false, false),
            'is_buyer'      => 1,
            'source'        => 'manual',
        ]);

        do_action('fluent_event/guest/created', $guest);

        if (in_array($status, ['going', 'waitlisted'], true) && $request->getSafe('send_email', 'rest_sanitize_boolean')) {
            $this->queueStatusEmail($guest);
        }

        return [
            'message' => __('Guest has been successfully saved', 'fluent-event'),
            'guest'   => $guest
        ];
    }

    public function updateGuest(Request $request, $eventId, $guestId)
    {
        $guest = $this->findGuest($eventId, $guestId);

        $data = GuestRequest::sanitize($request->all());
        $this->validate(
            $data,
            GuestRequest::updateRules($guest->event_id, $guest->id),
            GuestRequest::messages()
        );

        // Partial: a field left out of the request keeps its value; an explicit null still clears user_id.
        $fields = Arr::only($data, ['name', 'email', 'user_id', 'status']);

        if (array_key_exists('user_id', $fields)) {
            $fields['user_id'] = $fields['user_id'] ?: null;
        }

        // Read again under a row lock, so the previous status is the one this save replaces.
        [$guest, $previousStatus] = DB::transaction(function () use ($guest, $fields) {
            $guest = Guest::query()->lockForUpdate()->findOrFail($guest->id);
            $previousStatus = $guest->status;

            if (array_key_exists('status', $fields)) {
                $fields['status'] = $fields['status'] ?: Guest::DEFAULT_STATUS;
                $fields['checked_in_at'] = $fields['status'] === 'checked_in'
                    ? ($guest->checked_in_at ?: current_time('mysql'))
                    : null;
            }

            $guest->fill($fields)->save();

            return [$guest, $previousStatus];
        });

        $status = $guest->status;

        do_action('fluent_event/guest/updated', $guest, $previousStatus);

        if ($status !== $previousStatus && $request->getSafe('send_email', 'rest_sanitize_boolean')) {
            $this->queueStatusEmail($guest);
        }

        return [
            'message' => __('Guest has been successfully updated', 'fluent-event'),
            'guest'   => $guest
        ];
    }

    public function deleteGuest(Request $request, $eventId, $guestId)
    {
        $guest = $this->findGuest($eventId, $guestId);

        do_action('fluent_event/guest/before_deleted', $guest);

        $guest->delete();

        do_action('fluent_event/guest/deleted', $guest);

        // Sent now, not queued: the row is gone, so a background job couldn't load it.
        if (
            $request->getSafe('send_email', 'rest_sanitize_boolean')
            && in_array($guest->status, Event::SEAT_STATUSES, true)
        ) {
            EventReminderService::sendCancellation($guest);
        }

        return [
            'message' => __('Guest has been successfully deleted', 'fluent-event')
        ];
    }

    // One page of selected guests at a time: change their status, or delete them.
    // The writes are single queries, so model events don't fire; the bulk hooks are the contract.
    public function handleBulkActions(Request $request, $eventId)
    {
        $event = Event::query()->findOrFail($eventId);

        $data = GuestRequest::sanitize($request->all());
        $this->validate($data, GuestRequest::bulkRules($data), GuestRequest::messages());

        $selected = Guest::query()
            ->where('event_id', $event->id)
            ->whereIn('id', $data['guest_ids']);

        // No email on delete: a queued job can't load a deleted row, and sending inline would loop wp_mail on the request.
        if ($data['action'] === 'delete') {
            $guests = $selected->get();

            if ($guests->isNotEmpty()) {
                do_action('fluent_event/guest/before_bulk_deleted', $event, $guests);

                Guest::query()->whereIn('id', $guests->modelKeys())->delete();

                do_action('fluent_event/guest/bulk_deleted', $event, $guests);
            }

            return [
                /* translators: %d is the number of guests deleted */
                'message' => sprintf(_n('%d guest has been deleted.', '%d guests have been deleted.', count($guests), 'fluent-event'), count($guests)),
            ];
        }

        // Row locks: another admin's change waits, so the statuses read here are the ones this update replaces.
        [$changed, $previousStatuses] = DB::transaction(function () use ($selected, $data) {
            $changed = $selected->lockForUpdate()->get()->filter(function ($guest) use ($data) {
                return $guest->status !== $data['status'];
            })->values();

            $previousStatuses = $changed->pluck('status', 'id')->all();

            if ($changed->isNotEmpty()) {
                // Guests already checked in were filtered out above, so every one here gets a fresh time.
                $values = [
                    'status'        => $data['status'],
                    'checked_in_at' => $data['status'] === 'checked_in' ? current_time('mysql') : null,
                ];

                Guest::query()->whereIn('id', $changed->modelKeys())->update($values);

                foreach ($changed as $guest) {
                    $guest->fill($values);
                }
            }

            return [$changed, $previousStatuses];
        });

        if ($changed->isNotEmpty()) {
            do_action('fluent_event/guest/bulk_updated', $event, $changed, $previousStatuses);

            if ($request->getSafe('send_email', 'rest_sanitize_boolean')) {
                foreach ($changed as $guest) {
                    $this->queueStatusEmail($guest);
                }
            }
        }

        cache_users(array_filter($changed->pluck('user_id')->all()));

        return [
            /* translators: %d is the number of guests whose status changed */
            'message' => sprintf(_n('%d guest has been updated.', '%d guests have been updated.', count($changed), 'fluent-event'), count($changed)),
            'guests'  => $changed,
        ];
    }

    // Each email is its own background job, so a bulk change never sends in a loop on the request.
    protected function queueStatusEmail($guest)
    {
        if ($guest->status === 'going') {
            as_enqueue_async_action('fluent_event/send_registration_confirmation', [(int) $guest->id], 'fluent-event');
        } elseif (in_array($guest->status, ['not_going', 'cancelled'], true)) {
            as_enqueue_async_action('fluent_event/send_registration_cancellation', [(int) $guest->id], 'fluent-event');
        } elseif ($guest->status === 'waitlisted') {
            as_enqueue_async_action('fluent_event/send_registration_waitlist', [(int) $guest->id], 'fluent-event');
        }
    }

    protected function guestCounts($eventId, $search = '')
    {
        $rows = Guest::query()
            ->where('event_id', $eventId)
            ->searchBy($search)
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->get();

        // A status with no rows is absent from the GROUP BY, but its tab still
        // has to read zero, so seed every known status first.
        $counts = array_fill_keys(explode(',', Guest::STATUSES), 0);
        $all = 0;

        foreach ($rows as $row) {
            $total = (int) $row->total;
            $all += $total;

            if (isset($counts[$row->status])) {
                $counts[$row->status] = $total;
            }
        }

        return ['all' => $all] + $counts;
    }

    protected function findGuest($eventId, $guestId)
    {
        $event = Event::query()->findOrFail($eventId);

        return Guest::query()
            ->where('event_id', $event->id)
            ->findOrFail($guestId);
    }
}
