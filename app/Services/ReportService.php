<?php

namespace FluentEvent\App\Services;

use FluentEvent\App\Models\Calendar;
use FluentEvent\App\Models\Event;
use FluentEvent\App\Models\Guest;
use FluentEvent\Framework\Support\Arr;
use FluentEvent\App\Utils\DateTimeHelper;

class ReportService
{
    const DAILY_SPAN_LIMIT = 92;

    public static function getStats()
    {
        $now = gmdate(DateTimeHelper::FORMAT);

        $events = Event::query()
            ->whereIn('status', Event::LIVE_STATUSES)
            ->toBase()
            ->selectRaw(
                'COUNT(*) AS total,'
                . ' SUM(start_at > ?) AS upcoming,'
                . ' SUM(start_at <= ? AND end_at >= ?) AS ongoing,'
                . ' SUM(end_at < ?) AS completed',
                [$now, $now, $now, $now]
            )
            ->first();

        $guests = self::guestQuery()
            ->toBase()
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $stats = [
            'total_events' => self::tile(
                __('Total Events', 'fluent-event'),
                'Event',
                (int) $events->total
            ),
            'upcoming_events' => self::tile(
                __('Upcoming Events', 'fluent-event'),
                'Upcoming',
                (int) $events->upcoming
            ),
            'ongoing_events' => self::tile(
                __('Ongoing Events', 'fluent-event'),
                'Ongoing',
                (int) $events->ongoing
            ),
            'completed_events' => self::tile(
                __('Completed Events', 'fluent-event'),
                'Completed',
                (int) $events->completed
            ),
            'total_guests' => self::tile(
                __('Total Guests', 'fluent-event'),
                'Guest',
                (int) $guests->sum()
            ),
            'going_guests' => self::tile(
                __('Going Guests', 'fluent-event'),
                'Going',
                (int) $guests->get('going', 0)
            ),
            'checked_in_guests' => self::tile(
                __('Checked In Guests', 'fluent-event'),
                'CheckedIn',
                (int) $guests->get('checked_in', 0)
            ),
            'cancelled_guests' => self::tile(
                __('Cancelled Guests', 'fluent-event'),
                'Cancelled',
                (int) $guests->get('cancelled', 0)
            ),
        ];

        return ['stats' => $stats];
    }

    // Admin tiles: every event and guest in the calendar, drafts included, so they match its Events tab.
    public static function getCalendarStats($calendarId)
    {
        $now = gmdate(DateTimeHelper::FORMAT);

        $events = function () use ($calendarId) {
            return Event::query()->where('calendar_id', $calendarId);
        };

        $guests = function () use ($calendarId) {
            return Guest::query()->where('calendar_id', $calendarId);
        };

        $totalEvents = $events()->count();
        // The tab's Upcoming rule (Event::scopeByPeriod): not ended yet, so an event in progress counts.
        $upcomingEvents = $events()->where('end_at', '>=', $now)->count();
        $totalGuests = $guests()->count();
        $checkedInGuests = $guests()->where('status', 'checked_in')->count();

        return [
            'total_events' => self::tile(
                __('Total Events', 'fluent-event'),
                'Event',
                $totalEvents
            ),
            'upcoming_events' => self::tile(
                __('Upcoming Events', 'fluent-event'),
                'Upcoming',
                $upcomingEvents
            ),
            'total_guests' => self::tile(
                __('Total Guests', 'fluent-event'),
                'Guest',
                $totalGuests
            ),
            'checked_in_guests' => self::tile(
                __('Checked In Guests', 'fluent-event'),
                'CheckedIn',
                $checkedInGuests
            ),
        ];
    }

    public static function getGuestTrends($start, $end)
    {
        $granularity = self::spanDays($start, $end) > self::DAILY_SPAN_LIMIT ? 'month' : 'day';

        $expression = $granularity === 'month'
            ? "DATE_FORMAT(created_at, '%Y-%m')"
            : 'DATE(created_at)';

        $rows = self::guestQuery()
            ->selectRaw($expression . ' AS bucket, status, COUNT(*) AS total')
            ->whereBetween('created_at', [$start . ' 00:00:00', $end . ' 23:59:59'])
            ->groupBy('bucket', 'status')
            ->get();

        $buckets   = self::buckets($start, $end, $granularity);
        $guests    = array_fill_keys($buckets, 0);
        $checkedIn = array_fill_keys($buckets, 0);
        $cancelled = array_fill_keys($buckets, 0);

        foreach ($rows as $row) {
            if (!isset($guests[$row->bucket])) continue;

            $count = (int) $row->total;
            $guests[$row->bucket] += $count;

            if ($row->status === 'checked_in') {
                $checkedIn[$row->bucket] = $count;
            } elseif ($row->status === 'cancelled') {
                $cancelled[$row->bucket] = $count;
            }
        }

        return [
            'range'       => ['start' => $start, 'end' => $end],
            'granularity' => $granularity,
            'xAxisData'   => $buckets,
            'series'      => [
                [
                    'name' => __('Total Guests', 'fluent-event'),
                    'data' => array_values($guests),
                ],
                [
                    'name' => __('Checked In', 'fluent-event'),
                    'data' => array_values($checkedIn),
                ],
                [
                    'name' => __('Cancelled', 'fluent-event'),
                    'data' => array_values($cancelled),
                ],
            ],
        ];
    }

    // Running events, soonest to end first.
    public static function getOngoingEvents($limit = 3)
    {
        $now = gmdate(DateTimeHelper::FORMAT);

        return self::eventQuery()
            ->where('start_at', '<=', $now)
            ->where('end_at', '>=', $now)
            ->orderBy('end_at', 'ASC')
            ->limit($limit)
            ->get();
    }

    // Future events, soonest to start first.
    public static function getUpcomingEvents($limit = 3, $calendarId = 0)
    {
        $now = gmdate(DateTimeHelper::FORMAT);

        return self::eventQuery($calendarId)
            ->where('start_at', '>', $now)
            ->orderBy('start_at', 'ASC')
            ->limit($limit)
            ->get();
    }

    // Events ranked by guest count — only guests holding a seat count toward the rank.
    public static function getTopEvents($limit = 5)
    {
        $rows = self::guestQuery()
            ->selectRaw('event_id, COUNT(*) AS guests_count')
            ->whereIn('status', Event::SEAT_STATUSES)
            ->groupBy('event_id')
            ->orderByDesc('guests_count')
            ->limit($limit)
            ->with([
                'event.post' => function ($query) {
                    $query->select(['ID', 'post_title']);
                },
                'event.calendar' => function ($query) {
                    $query->select(['id', 'title', 'meta']);
                },
            ])
            ->get();

        $topEvents = [];
        foreach ($rows as $row) {
            $event = $row->event;
            $event->guests_count = (int) $row->guests_count;
            $topEvents[] = $event;
        }

        return $topEvents;
    }

    // Each event's seats (going and checked in), as `going_count`, for the dashboard's event rows.
    public static function withSeatCounts($events)
    {
        $ids = [];
        foreach ($events as $event) {
            $ids[] = (int) $event->id;
        }

        $seats = EventService::seatCounts($ids);
        foreach ($events as $event) {
            $event->going_count = $seats[(int) $event->id] ?? 0;
        }

        return $events;
    }

    // The running event that ends first, with how many of its seats have checked in.
    public static function getHappeningNow()
    {
        $event = self::getOngoingEvents(1)->first();
        if (!$event) {
            return null;
        }

        self::withSeatCounts([$event]);
        $event->checked_in_count = Guest::query()
            ->where('event_id', $event->id)
            ->where('status', 'checked_in')
            ->count();

        return $event;
    }

    // The newest sign-ups, newest first.
    public static function getLatestGuests($limit = 5)
    {
        $guests = self::guestQuery()
            ->with([
                'event.post' => function ($query) {
                    $query->select(['ID', 'post_title']);
                },
            ])
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->get(['id', 'event_id', 'name', 'email', 'status', 'created_at']);

        $latest = [];
        foreach ($guests as $guest) {
            // created_at is on the site's clock.
            $createdTs = strtotime(get_gmt_from_date($guest->created_at) . ' UTC');

            $latest[] = [
                'id'          => (int) $guest->id,
                'event_id'    => (int) $guest->event_id,
                'name'        => $guest->name ?: $guest->email,
                'status'      => $guest->status,
                'event_title' => $guest->event ? $guest->event->title : '',
                /* translators: %s: a span of time, e.g. "12 mins" */
                'created_ago' => sprintf(__('%s ago', 'fluent-event'), human_time_diff($createdTs, time())),
            ];
        }

        return $latest;
    }

    // What happened across events, newest first. Read from the records themselves — there is no activity log —
    // so a status change, which keeps no history, has no entry.
    const ACTIVITY_TYPES = [
        'event_created',
        'event_updated',
        'event_completed',
        'guest_registered',
        'guest_cancelled',
        'guest_checked_in',
    ];

    /**
     * One page of activities, newest first.
     *
     * @param string[] $types   From ACTIVITY_TYPES.
     * @param int      $page
     * @param int      $perPage
     * @return array{items: array, total: int}
     */
    public static function getActivities(array $types, $page = 1, $perPage = 20)
    {
        $sources = self::activitySources(array_values(array_intersect(self::ACTIVITY_TYPES, $types)));
        if (!$sources) {
            return ['items' => [], 'total' => 0];
        }

        $total = 0;
        foreach ($sources as $source) {
            $total += (clone $source)->count();
        }

        $union = array_shift($sources);
        foreach ($sources as $source) {
            $union->unionAll($source);
        }

        $rows = $union->newQuery()
            ->fromSub($union, 'activities')
            ->orderBy('happened_at', 'DESC')
            ->orderBy('type', 'ASC')
            ->orderBy('row_id', 'DESC')
            ->offset((max(1, (int) $page) - 1) * $perPage)
            ->limit($perPage)
            ->get();

        return ['items' => self::describeActivities($rows), 'total' => $total];
    }

    /**
     * One query per activity type, each as (type, happened_at on the site clock, event_id, guest_id, row_id).
     */
    private static function activitySources(array $types)
    {
        // Event ends are stored in UTC; the rest are stamped on the site clock.
        $offset = (int) wp_timezone()->getOffset(new \DateTime('now', new \DateTimeZone('UTC')));
        $now = gmdate(DateTimeHelper::FORMAT);
        $sources = [];

        foreach ($types as $type) {
            switch ($type) {
                case 'event_created':
                    $sources[] = Event::query()->toBase()
                        ->selectRaw("'event_created' AS type, created_at AS happened_at, id AS event_id, NULL AS guest_id, id AS row_id");
                    break;
                case 'event_updated':
                    // The details row is saved on create too; an edit is a save at least a minute later.
                    $sources[] = Event::query()->toBase()
                        ->whereRaw('updated_at > DATE_ADD(created_at, INTERVAL 60 SECOND)')
                        ->selectRaw("'event_updated' AS type, updated_at AS happened_at, id AS event_id, NULL AS guest_id, id AS row_id");
                    break;
                case 'event_completed':
                    $sources[] = Event::query()->toBase()
                        ->where('end_at', '<', $now)
                        ->selectRaw("'event_completed' AS type, DATE_ADD(end_at, INTERVAL ? SECOND) AS happened_at, id AS event_id, NULL AS guest_id, id AS row_id", [$offset]);
                    break;
                case 'guest_registered':
                    $sources[] = Guest::query()->toBase()
                        ->selectRaw("'guest_registered' AS type, created_at AS happened_at, event_id, id AS guest_id, id AS row_id");
                    break;
                case 'guest_cancelled':
                    $sources[] = Guest::query()->toBase()
                        ->where('status', 'cancelled')
                        ->selectRaw("'guest_cancelled' AS type, updated_at AS happened_at, event_id, id AS guest_id, id AS row_id");
                    break;
                case 'guest_checked_in':
                    $sources[] = Guest::query()->toBase()
                        ->whereNotNull('checked_in_at')
                        ->selectRaw("'guest_checked_in' AS type, checked_in_at AS happened_at, event_id, id AS guest_id, id AS row_id");
                    break;
            }
        }

        return $sources;
    }

    private static function describeActivities($rows)
    {
        $eventIds = [];
        $guestIds = [];
        foreach ($rows as $row) {
            $eventIds[] = (int) $row->event_id;
            if ($row->guest_id) {
                $guestIds[] = (int) $row->guest_id;
            }
        }

        $events = $eventIds ? Event::query()
            ->with(['post' => function ($query) {
                $query->select(['ID', 'post_title']);
            }])
            ->whereIn('id', array_unique($eventIds))
            ->get()
            ->keyBy('id') : [];

        $guests = $guestIds ? Guest::query()
            ->whereIn('id', array_unique($guestIds))
            ->get(['id', 'name', 'email'])
            ->keyBy('id') : [];

        $items = [];
        foreach ($rows as $row) {
            $event = $events[(int) $row->event_id] ?? null;
            $guest = $row->guest_id ? ($guests[(int) $row->guest_id] ?? null) : null;
            // On the site clock, as every source is.
            $happenedTs = strtotime(get_gmt_from_date($row->happened_at) . ' UTC');

            $items[] = [
                'key'         => $row->type . '-' . (int) $row->row_id,
                'type'        => $row->type,
                'event_id'    => (int) $row->event_id,
                'event_title' => $event ? $event->title : '',
                'guest_name'  => $guest ? ($guest->name ?: $guest->email) : '',
                'happened_at' => $row->happened_at,
                /* translators: %s: a span of time, e.g. "12 mins" */
                'ago'         => sprintf(__('%s ago', 'fluent-event'), human_time_diff($happenedTs, time())),
            ];
        }

        return $items;
    }

    // The dashboard's first-run steps.
    public static function getGettingStarted()
    {
        $pageId = (int) Arr::get(Settings::get(), 'events_page_id');

        return [
            'calendar'    => Calendar::query()->exists(),
            'event'       => Event::query()->exists(),
            // FluentCommunity fires this only once its Events feature is switched on.
            'community'   => (bool) did_action('fluent_community/fluent_event/init'),
            'events_page' => $pageId > 0 && get_post_status($pageId) === 'publish',
        ];
    }

    private static function guestQuery($calendarId = 0)
    {
        $query = Guest::query()->whereHas('event', function ($query) {
            $query->whereIn('status', Event::LIVE_STATUSES);
        });

        if ($calendarId) {
            $query->where('calendar_id', $calendarId);
        }

        return $query;
    }

    private static function eventQuery($calendarId = 0)
    {
        $query = Event::query()
            ->whereIn('status', Event::LIVE_STATUSES)
            ->with([
                'post' => function ($query) {
                    $query->select(['ID', 'post_title']);
                },
                'calendar' => function ($query) {
                    $query->select(['id', 'title', 'meta']);
                },
            ]);

        if ($calendarId) {
            $query->where('calendar_id', $calendarId);
        }

        return $query;
    }

    private static function tile($title, $icon, $amount)
    {
        return [
            'title'     => $title,
            'icon'      => $icon,
            'amount'    => $amount,
            'is_number' => true,
        ];
    }

    private static function spanDays($start, $end)
    {
        return (int) ((strtotime($end) - strtotime($start)) / DAY_IN_SECONDS) + 1;
    }

    private static function buckets($start, $end, $granularity)
    {
        $buckets = [];
        $cursor  = strtotime($start);
        $endTs   = strtotime($end);

        if ($granularity === 'month') {
            $cursor = strtotime(gmdate('Y-m-01', $cursor));

            while ($cursor <= $endTs) {
                $buckets[] = gmdate('Y-m', $cursor);
                $cursor = strtotime('+1 month', $cursor);
            }

            return $buckets;
        }

        while ($cursor <= $endTs) {
            $buckets[] = gmdate('Y-m-d', $cursor);
            $cursor = strtotime('+1 day', $cursor);
        }

        return $buckets;
    }
}
