<?php

namespace FluentEvent\App\Http\Controllers;

use FluentEvent\App\Models\Event;
use FluentEvent\App\Models\Guest;
use FluentEvent\App\Services\EventPageService;
use FluentEvent\App\Services\EventService;
use FluentEvent\App\Services\PostService;
use FluentEvent\App\Services\VenueService;
use FluentEvent\App\Utils\DateTimeHelper;
use FluentEvent\App\Http\Requests\EventRequest;
use FluentEvent\Facade\DB;
use FluentEvent\Framework\Support\Arr;
use FluentEvent\Framework\Http\Request\Request;

class EventController extends Controller
{
    public function getAllEvents(Request $request)
    {
        $from = $request->getSafe('start_date', 'sanitize_text_field');
        $to = $request->getSafe('end_date', 'sanitize_text_field');

        $events = Event::query()
            ->with([
                'post'        => function ($query) {
                    $query->select(['ID', 'post_title']);
                },
                'calendar'    => function ($query) {
                    $query->select(['id', 'title', 'meta']);
                },
            ])
            // The cards' "N guests": every guest row, as on the calendars list.
            ->withCount('guests')
            ->searchBy($request->getSafe('search', 'sanitize_text_field'))
            ->byCalendar($request->getSafe('calendar_id', 'intval'))
            ->byStatus($request->getSafe('status', 'sanitize_text_field'))
            ->inDateRange($from, $to, $request->getSafe('timezone', 'sanitize_text_field'))
            ->byPeriod($request->getSafe('period', 'sanitize_text_field'));

        // As in the community calendar: only a real window of at most two months skips paging.
        $fromTime = DateTimeHelper::isDate($from) ? strtotime($from) : false;
        $toTime = DateTimeHelper::isDate($to) ? strtotime($to) : false;
        $isWindow = $fromTime && $toTime && $toTime >= $fromTime && $toTime - $fromTime <= 62 * DAY_IN_SECONDS;

        $paginate = !$isWindow || $request->getSafe('paginate', 'rest_sanitize_boolean', true);

        $data = [
            'events' => $paginate
                ? $events->paginate(EventRequest::perPage($request))
                : $events->get()
        ];

        $list = $paginate ? $data['events']->items() : $data['events']->all();
        VenueService::primeEvents($list);

        foreach ($list as $event) {
            $event->location = VenueService::eventLocation($event);
            // Left out like post_content: up to 64 KB per event, read only by the single-event endpoints (edit, clone).
            $event->meta = Arr::except((array) $event->meta, ['description_md']);
        }

        /**
         * The admin events list, for add-ons to append fields to each event.
         *
         * @param array $data    ['events' => paginator or collection of Event]
         * @param array $request The request parameters.
         */
        return apply_filters('fluent_event/events_api_response', $data, $request->all());
    }

    public function getEvent(Request $request, $id)
    {
        $event = Event::query()
            ->with([
                'post'        => function ($query) {
                    $query->select(['ID', 'post_title', 'post_content', 'post_name']);
                },
                'calendar'    => function ($query) {
                    $query->select(['id', 'title', 'status', 'meta']);
                },
            ])
            // The Overview's "N guests", counted as on the list cards.
            ->withCount('guests')
            ->findOrFail($id);

        // `post` is hidden from JSON, so "Clone Event" reads the slug from here.
        $event->slug = $event->post->post_name;
        // Where it happens, read live from its venue when linked (the admin overview, drawer and edit form).
        $event->location = VenueService::eventLocation($event);
        $event->venue_id = $event->location['venue_id'];

        $data = [
            'event'      => $event->append('description'),
            'public_url' => EventPageService::url($event),
            'shortcode'  => '[fluent_event event="' . $event->post->post_name . '"]',
        ];

        /**
         * One event, as the admin form and the portal edit page load it, for add-ons to append fields.
         *
         * @param array $data  ['event' => Event, 'public_url' => string, 'shortcode' => string]
         * @param Event $event
         */
        return apply_filters('fluent_event/event_api_response', $data, $event);
    }

    // The portal edit page is addressed by the event's slug, as its view page is.
    public function getEventBySlug(Request $request)
    {
        $slug = $request->getSafe('slug', 'sanitize_title');

        $eventId = $slug ? Event::query()->whereHas('post', function ($query) use ($slug) {
            $query->where('post_name', $slug);
        })->value('id') : null;

        if (!$eventId) {
            return $this->sendError(['message' => __('This event is not available.', 'fluent-event')], 404);
        }

        return $this->getEvent($request, (int) $eventId);
    }

    public function createEvent(Request $request)
    {
        $data = EventRequest::sanitize($request->all());
        $this->validate($data, EventRequest::rules($data), EventRequest::messages());
        EventRequest::validateDateWindow($data);
        EventRequest::validateVenue($data, $request->get('map_url', ''));
        $venue = $this->saveNewVenue($data);

        try {
            $event = EventService::createEvent(EventRequest::format($data));
        } catch (\Throwable $e) {
            VenueService::discard($venue);
            throw $e;
        }

        if ($venue) {
            do_action('fluent_event/venue/created', $venue);
        }

        do_action('fluent_event/event/created', $event);

        return [
            'message' => __('Event has been successfully created', 'fluent-event'),
            'event'   => $event
        ];
    }

    public function updateEvent(Request $request, $id)
    {
        $event = Event::query()->findOrFail($id);

        $data = EventRequest::sanitize($request->all());

        // An event from before saved venues, sent back with its own details untouched, keeps them: no venue is
        // made. Checked before the rules, since New Venue requires an address an old event may not have.
        if (Arr::get($data, 'venue_source') === 'new' && !VenueService::eventVenueId($event->post_id)) {
            $meta = (array) $event->meta;
            $untouched = true;

            foreach (['venue', 'address', 'city', 'zip_code', 'country', 'map_url'] as $key) {
                $untouched = $untouched && trim((string) Arr::get($data, $key, '')) === trim((string) Arr::get($meta, $key, ''));
            }

            if ($untouched) {
                $data['venue_source'] = null;
            }
        }

        $this->validate($data, EventRequest::rules($data), EventRequest::messages());
        EventRequest::validateDateWindow($data);
        EventRequest::validateVenue($data, $request->get('map_url', ''));
        $venue = $this->saveNewVenue($data);

        $data     = EventRequest::format($data, $event->meta);
        $timezone = DateTimeHelper::getValidatedTimeZone(Arr::get($data, 'timezone'));

        $previousCalendarId = (int) $event->calendar_id;
        $calendarId         = (int) Arr::get($data, 'calendar_id');

        try {
            DB::transaction(function () use ($event, $data, $timezone, $calendarId, $previousCalendarId) {
                PostService::updateEventPost($event->post_id, $data);

                $event->fill([
                    'calendar_id' => $calendarId,
                    'status'      => Arr::get($data, 'status'),
                    'start_at'    => DateTimeHelper::convertToUtc(Arr::get($data, 'start_at'), $timezone),
                    'end_at'      => DateTimeHelper::convertToUtc(Arr::get($data, 'end_at'), $timezone),
                    'timezone'    => $timezone,
                    'venue_type'  => Arr::get($data, 'venue_type'),
                    'meta'        => Arr::get($data, 'meta', []),
                ]);

                $event->save();

                VenueService::linkEvent($event->post_id, Arr::get($data, 'venue_id'));

                if ($calendarId !== $previousCalendarId) {
                    Guest::query()
                        ->where('event_id', $event->id)
                        ->update(['calendar_id' => $calendarId]);
                }
            });
        } catch (\Throwable $e) {
            VenueService::discard($venue);
            throw $e;
        }

        if ($venue) {
            do_action('fluent_event/venue/created', $venue);
        }

        do_action('fluent_event/event/updated', $event);

        if ($calendarId !== $previousCalendarId) {
            do_action('fluent_event/event/calendar_changed', $event, $previousCalendarId);
        }

        return [
            'message' => __('Event has been successfully updated', 'fluent-event'),
            'event'   => $event
        ];
    }

    public function deleteEvent(Request $request, $id)
    {
        $event = Event::query()->findOrFail($id);

        DB::transaction(function () use ($event) {
            do_action('fluent_event/event/before_deleted', $event);

            $event->delete();
        });

        do_action('fluent_event/event/deleted', $event);

        return [
            'message' => __('Event has been successfully deleted', 'fluent-event')
        ];
    }

    // "New Venue" creates a saved venue and links the event to it. Returns the venue, or null.
    protected function saveNewVenue(&$data)
    {
        if (!EventRequest::wantsNewVenue($data)) {
            return null;
        }

        $venue = VenueService::createFromEvent($data);
        $data['venue_id'] = $venue->term_id;

        return $venue;
    }
}
