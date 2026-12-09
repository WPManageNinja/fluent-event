<?php

namespace FluentEvent\App\Http\Controllers;

use FluentEvent\App\Models\Event;
use FluentEvent\App\Models\Guest;
use FluentEvent\App\Models\Calendar;
use FluentEvent\Framework\Http\Request\Request;

// The top bar's global search: events by title, guests by name or email, calendars by title or slug.
class SearchController extends Controller
{
    const SCOPES = ['events', 'guests', 'calendars'];

    public function search(Request $request)
    {
        // A longer query matches nothing a shorter one wouldn't, and LIKE over it is wasted work.
        $search = mb_substr(trim((string) $request->getSafe('search', 'sanitize_text_field', '')), 0, 100);
        $scope = (string) $request->getSafe('scope', 'sanitize_key', '');
        $scopes = in_array($scope, self::SCOPES, true) ? [$scope] : self::SCOPES;

        $results = array_fill_keys(self::SCOPES, []);

        if ($search === '') {
            return $results;
        }

        // A few of each kind when searching everything, more when one kind is picked.
        $limit = count($scopes) === 1 ? 20 : 5;

        /**
         * How many results of each kind the global search returns.
         *
         * @param int    $limit The cap per kind.
         * @param string $scope The kind searched, or '' for all of them.
         */
        $limit = max(1, min(100, (int) apply_filters('fluent_event/global_search_limit', $limit, $scope)));

        if (in_array('events', $scopes, true)) {
            $results['events'] = $this->searchEvents($search, $limit);
        }

        if (in_array('guests', $scopes, true)) {
            $results['guests'] = $this->searchGuests($search, $limit);
        }

        if (in_array('calendars', $scopes, true)) {
            $results['calendars'] = $this->searchCalendars($search, $limit);
        }

        /**
         * The global search's results, for add-ons to append to or filter.
         *
         * @param array  $results ['events' => array, 'guests' => array, 'calendars' => array]
         * @param string $search  The search term.
         * @param array  $scopes  The kinds searched.
         */
        return apply_filters('fluent_event/global_search_results', $results, $search, $scopes);
    }

    protected function searchEvents($search, $limit)
    {
        return Event::query()
            ->with([
                'post'     => function ($query) {
                    $query->select(['ID', 'post_title']);
                },
                'calendar' => function ($query) {
                    $query->select(['id', 'title', 'meta']);
                },
            ])
            ->searchBy($search)
            ->orderBy('start_at', 'DESC')
            ->limit($limit)
            ->get()
            ->map(function ($event) {
                return [
                    'id'            => $event->id,
                    'title'         => $event->title,
                    'status'        => $event->status,
                    'start_at_site' => $event->start_at_site,
                    'calendar'      => $event->calendar ? [
                        'id'    => $event->calendar->id,
                        'title' => $event->calendar->title,
                        'meta'  => $event->calendar->meta,
                    ] : null,
                ];
            })
            ->values()
            ->all();
    }

    protected function searchGuests($search, $limit)
    {
        return Guest::query()
            ->with(['event' => function ($query) {
                $query->select(['id', 'post_id'])->with(['post' => function ($query) {
                    $query->select(['ID', 'post_title']);
                }]);
            }])
            ->whereHas('event')
            ->searchBy($search)
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->get()
            ->map(function ($guest) {
                return [
                    'id'          => $guest->id,
                    'event_id'    => $guest->event_id,
                    'name'        => $guest->name,
                    'email'       => $guest->email,
                    'status'      => $guest->status,
                    'avatar'      => $guest->avatar,
                    'event_title' => $guest->event ? $guest->event->title : '',
                ];
            })
            ->values()
            ->all();
    }

    protected function searchCalendars($search, $limit)
    {
        return Calendar::query()
            ->select(['id', 'title', 'status', 'meta'])
            ->withCount('events')
            ->searchBy($search)
            ->orderBy('title', 'ASC')
            ->limit($limit)
            ->get()
            ->map(function ($calendar) {
                return [
                    'id'           => $calendar->id,
                    'title'        => $calendar->title,
                    'status'       => $calendar->status,
                    'meta'         => $calendar->meta,
                    'events_count' => (int) $calendar->events_count,
                ];
            })
            ->values()
            ->all();
    }
}
