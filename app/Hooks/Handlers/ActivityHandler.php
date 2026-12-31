<?php

namespace FluentEvent\App\Hooks\Handlers;

use FluentEvent\App\Models\Activity;
use FluentEvent\App\Models\Event;
use FluentEvent\App\Services\ActivityService;
use FluentEvent\Framework\Support\Arr;

/**
 * Turns the guest hooks into activity rows, and deletes a guest's rows with the guest.
 * The text is plain and saved as shown: every sink must escape it.
 */
class ActivityHandler
{
    public function register()
    {
        add_action('fluent_event/guest/created', [$this, 'guestCreated']);
        add_action('fluent_event/guest/updated', [$this, 'guestUpdated'], 10, 2);
        add_action('fluent_event/guest/bulk_updated', [$this, 'guestsBulkUpdated'], 10, 3);
        add_action('fluent_event/guest/deleted', [$this, 'guestDeleted']);
        // Also fired for the guests an event or a calendar takes with it.
        add_action('fluent_event/guest/bulk_deleted', [$this, 'guestsBulkDeleted'], 10, 2);
    }

    public function guestCreated($guest)
    {
        if ($this->isGuestAnswer()) {
            $this->recordAnswer($guest, null);

            return;
        }

        ActivityService::record($guest, 'created', __('Added by an admin', 'fluent-event'), sprintf(
            /* translators: 1: admin's name, 2: guest's name, 3: event title, 4: guest status, e.g. Going */
            __('%1$s added %2$s to %3$s as %4$s', 'fluent-event'),
            $this->actorName(),
            $this->guestName($guest),
            $this->eventTitle($guest),
            $this->statusLabel($guest->status)
        ));
    }

    public function guestUpdated($guest, $previousStatus = null)
    {
        if ($this->isGuestAnswer()) {
            $this->recordAnswer($guest, $previousStatus);

            return;
        }

        $fields = array_values(array_intersect_key([
            'name'    => __('name', 'fluent-event'),
            'email'   => __('email', 'fluent-event'),
            'user_id' => __('linked account', 'fluent-event'),
        ], $guest->getChanges()));

        $statusChanged = $previousStatus && $previousStatus !== $guest->status;

        if (!$fields) {
            if ($statusChanged) {
                $this->recordStatusChange($guest, $previousStatus, 'status_changed');
            }

            return;
        }

        if ($statusChanged) {
            /* translators: 1: admin's name, 2: guest's name, 3: changed fields, e.g. "name and email", 4: old status, 5: new status */
            $text = __('%1$s changed %2$s\'s %3$s and changed the status from %4$s to %5$s', 'fluent-event');
        } else {
            /* translators: 1: admin's name, 2: guest's name, 3: changed fields, e.g. "name and email" */
            $text = __('%1$s changed %2$s\'s %3$s', 'fluent-event');
        }

        ActivityService::record($guest, 'updated', __('Details updated', 'fluent-event'), sprintf(
            $text,
            $this->actorName(),
            $this->guestName($guest),
            wp_sprintf('%l', $fields),
            $this->statusLabel($previousStatus),
            $this->statusLabel($guest->status)
        ));
    }

    public function guestsBulkUpdated($event, $guests, $previousStatuses)
    {
        foreach ($guests as $guest) {
            $this->recordStatusChange($guest, Arr::get($previousStatuses, $guest->id), 'bulk_updated');
        }
    }

    public function guestDeleted($guest)
    {
        $this->deleteRows([$guest->id]);
    }

    public function guestsBulkDeleted($event, $guests)
    {
        $this->deleteRows($guests->modelKeys());
    }

    protected function deleteRows(array $guestIds)
    {
        if ($guestIds) {
            Activity::query()->where('object_type', 'guest')->whereIn('object_id', $guestIds)->delete();
        }
    }

    // The public page and the community portal only ever carry a guest's own answer.
    protected function isGuestAnswer()
    {
        return in_array(ActivityService::channel(), ['public', 'fcom'], true);
    }

    protected function recordStatusChange($guest, $previousStatus, $verb)
    {
        $status = $this->statusLabel($guest->status);

        /* translators: %s is a guest status, e.g. Checked In */
        ActivityService::record($guest, $verb, sprintf(__('Marked as %s', 'fluent-event'), $status), sprintf(
            /* translators: 1: admin's name, 2: guest's name, 3: old status, 4: new status */
            __('%1$s changed %2$s\'s status from %3$s to %4$s', 'fluent-event'),
            $this->actorName(),
            $this->guestName($guest),
            $this->statusLabel($previousStatus),
            $status
        ));
    }

    protected function recordAnswer($guest, $previousStatus)
    {
        $userId = get_current_user_id();
        // Signed in, but the form was filled with another person's email.
        $byOther = $userId && (int) $guest->user_id !== $userId;
        $event = Event::query()->find($guest->event_id);

        if ($guest->status === 'waitlisted') {
            $verb = 'waitlisted';
            $title = __('Joined the waitlist', 'fluent-event');
            $text = $byOther
                /* translators: 1: who filled the form, 2: guest's name, 3: event title */
                ? __('%1$s added %2$s to the waitlist for %3$s', 'fluent-event')
                /* translators: 2: guest's name, 3: event title */
                : __('%2$s joined the waitlist for %3$s', 'fluent-event');
        } elseif ($guest->status === 'not_going') {
            $verb = 'left';
            $title = __('Not going', 'fluent-event');
            /* translators: 2: guest's name, 3: event title */
            $text = __('%2$s is not going to %3$s', 'fluent-event');
        } elseif ($previousStatus === 'not_going') {
            $verb = 'rejoined';
            $title = __('Going again', 'fluent-event');
            $text = $byOther
                /* translators: 1: who filled the form, 2: guest's name, 3: event title */
                ? __('%1$s registered %2$s for %3$s again', 'fluent-event')
                /* translators: 2: guest's name, 3: event title */
                : __('%2$s is going to %3$s again', 'fluent-event');
        } else {
            $isRsvp = $event && Arr::get((array) $event->meta, 'entry_type') === 'rsvp';
            $verb = $isRsvp ? 'rsvp_going' : 'registered';
            $title = $isRsvp ? __('Going', 'fluent-event') : __('Registered', 'fluent-event');

            if ($byOther) {
                /* translators: 1: who filled the form, 2: guest's name, 3: event title */
                $text = __('%1$s registered %2$s for %3$s', 'fluent-event');
            } elseif ($isRsvp) {
                /* translators: 2: guest's name, 3: event title */
                $text = __('%2$s is going to %3$s', 'fluent-event');
            } else {
                /* translators: 2: guest's name, 3: event title */
                $text = __('%2$s registered for %3$s', 'fluent-event');
            }
        }

        $name = $this->guestName($guest);

        if (!$userId) {
            /* translators: %s is the name of a guest without an account */
            $name = sprintf(__('%s (visitor)', 'fluent-event'), $name);
        }

        ActivityService::record($guest, $verb, $title, sprintf($text, $this->actorName(), $name, $event ? $event->title : ''));
    }

    // A member's name comes from their display name, stored with its "&" escaped; a visitor's is as they typed it.
    protected function guestName($guest)
    {
        return $guest->user_id ? wp_specialchars_decode($guest->name, ENT_QUOTES) : $guest->name;
    }

    protected function actorName()
    {
        $user = wp_get_current_user();

        // WordPress stores a display name with its "&" escaped.
        return $user->exists() ? wp_specialchars_decode($user->display_name, ENT_QUOTES) : __('System', 'fluent-event');
    }

    protected function eventTitle($guest)
    {
        $event = Event::query()->find($guest->event_id);

        return $event ? $event->title : '';
    }

    protected function statusLabel($status)
    {
        return Arr::get([
            'going'      => __('Going', 'fluent-event'),
            'not_going'  => __('Not Going', 'fluent-event'),
            'checked_in' => __('Checked In', 'fluent-event'),
            'cancelled'  => __('Cancelled', 'fluent-event'),
            'waitlisted' => __('Waitlisted', 'fluent-event'),
        ], (string) $status, (string) $status);
    }
}
