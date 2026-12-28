<?php

namespace FluentEvent\App\Http\Controllers;

use FluentEvent\App\Http\Requests\BaseRequest;
use FluentEvent\App\Models\Activity;
use FluentEvent\App\Models\Calendar;
use FluentEvent\App\Models\Event;
use FluentEvent\App\Models\Guest;
use FluentEvent\App\Utils\DateTimeHelper;
use FluentEvent\Framework\Http\Request\Request;
use FluentEvent\Framework\Support\Arr;

class ActivityController extends Controller
{
    public function getActivities(Request $request)
    {
        $filters = [
            'object_type'    => $request->getSafe('object_type', 'sanitize_key', ''),
            'object_id'      => $request->getSafe('object_id', 'absint', 0),
            'source_id'      => $request->getSafe('source_id', 'absint', 0),
            'include_guests' => $request->getSafe('include_guests', 'rest_sanitize_boolean', false),
            'action'         => $request->getSafe('action', 'sanitize_text_field', ''),
            'actor'          => $request->getSafe('actor', 'absint', 0),
            'channel'        => $request->getSafe('channel', 'sanitize_key', ''),
            'from'           => $request->getSafe('from', 'sanitize_text_field', ''),
            'to'             => $request->getSafe('to', 'sanitize_text_field', ''),
            // Not sanitized: that would strip "<3>". Decoded like the stored names (ActivityService::clip()); only reaches a prepared LIKE.
            'search'         => trim(wp_specialchars_decode((string) $request->get('search', ''), ENT_QUOTES)),
            'sort'           => $request->getSafe('sort', 'sanitize_key', 'desc') ?: 'desc',
        ];

        $this->validate($filters, [
            'object_type' => 'nullable|in:' . Activity::OBJECT_TYPES,
            'channel'     => 'nullable|in:' . Activity::CHANNELS,
            'sort'        => 'in:asc,desc',
        ]);

        // As reports do: a date that isn't one is ignored. The framework's date_format rule throws on it.
        foreach (['from', 'to'] as $key) {
            if (!DateTimeHelper::isDate($filters[$key])) {
                $filters[$key] = '';
            }
        }

        $query = Activity::query();

        if ($filters['object_type'] === 'event' && $filters['object_id'] && $filters['include_guests']) {
            // The event's own rows and its guests' rows, which point at it through source_id.
            $query->where(function ($query) use ($filters) {
                $query->where(function ($query) use ($filters) {
                    $query->where('object_type', 'event')->where('object_id', $filters['object_id']);
                })->orWhere(function ($query) use ($filters) {
                    $query->where('object_type', 'guest')->where('source_id', $filters['object_id']);
                });
            });
        } else {
            if ($filters['object_type']) {
                $query->where('object_type', $filters['object_type']);
            }

            if ($filters['object_id']) {
                $query->where('object_id', $filters['object_id']);
            }
        }

        if ($filters['source_id']) {
            $query->where('source_id', $filters['source_id']);
        }

        if ($filters['action']) {
            $query->where('action', $filters['action']);
        }

        if ($filters['actor']) {
            $query->where('actor_id', $filters['actor']);
        }

        if ($filters['channel']) {
            $query->where('channel', $filters['channel']);
        }

        // Stored in the site's timezone, like every other created_at.
        if ($filters['from']) {
            $query->where('created_at', '>=', $filters['from'] . ' 00:00:00');
        }

        if ($filters['to']) {
            $query->where('created_at', '<=', $filters['to'] . ' 23:59:59');
        }

        if ($filters['search'] !== '') {
            global $wpdb;
            $like = '%' . $wpdb->esc_like($filters['search']) . '%';

            $query->where(function ($query) use ($like) {
                $query->where('title', 'LIKE', $like)->orWhere('actor_name', 'LIKE', $like);
            });
        }

        // The auto-increment id follows the insert order, and its index keeps the sort cheap.
        $activities = $query->orderBy('id', $filters['sort'] === 'asc' ? 'ASC' : 'DESC')->paginate(BaseRequest::perPage($request));

        $this->addLinks($activities->getCollection());

        return [
            'activities' => $activities,
        ];
    }

    // Whether each row's item still exists, and its parent's current title: a guest's event, an event's calendar.
    protected function addLinks($activities)
    {
        $ids = [];

        foreach ($activities as $activity) {
            $ids[$activity->object_type][] = (int) $activity->object_id;

            if ($activity->source_id) {
                $ids[$activity->object_type === 'guest' ? 'event' : 'calendar'][] = (int) $activity->source_id;
            }
        }

        $events = empty($ids['event']) ? [] : Event::query()->with('post')->whereIn('id', array_unique($ids['event']))->get()->pluck('title', 'id')->all();
        $calendars = empty($ids['calendar']) ? [] : Calendar::query()->whereIn('id', array_unique($ids['calendar']))->pluck('title', 'id')->all();
        $guests = empty($ids['guest']) ? [] : array_flip(Guest::query()->whereIn('id', array_unique($ids['guest']))->pluck('id')->all());
        $venues = empty($ids['venue']) ? [] : get_terms([
            'taxonomy'   => 'fevent_venue',
            'include'    => array_unique($ids['venue']),
            'fields'     => 'ids',
            'hide_empty' => false,
        ]);

        $exists = [
            'event'    => $events,
            'calendar' => $calendars,
            'guest'    => $guests,
            'venue'    => is_array($venues) ? array_flip($venues) : [],
        ];

        foreach ($activities as $activity) {
            $type = $activity->object_type;
            $parents = $type === 'guest' ? $events : $calendars;

            $activity->object_exists = $type === 'settings' || isset($exists[$type][$activity->object_id]);
            $activity->source_title = $activity->source_id && isset($parents[$activity->source_id]) ? $parents[$activity->source_id] : null;
        }
    }

    public function getActivity(Request $request, $id)
    {
        $activity = Activity::query()->findOrFail($id);
        $this->addLinks([$activity]);
        $activity->names = $this->loggedNames($activity);

        return [
            'activity' => $activity,
        ];
    }

    // The log holds calendars and venues by id; their current names, keyed by field, then id. A deleted one is left out.
    protected function loggedNames($activity)
    {
        $ids = [];

        foreach (['calendar_id', 'venue_id'] as $field) {
            $ids[$field] = array_filter([(int) Arr::get($activity->before_data, $field), (int) Arr::get($activity->after_data, $field)]);
        }

        // An empty `include` would return every term.
        $venues = $ids['venue_id'] ? get_terms([
            'taxonomy'   => 'fevent_venue',
            'include'    => $ids['venue_id'],
            'fields'     => 'id=>name',
            'hide_empty' => false,
        ]) : [];

        return [
            'calendar_id' => $ids['calendar_id'] ? Calendar::query()->whereIn('id', $ids['calendar_id'])->orderBy('id')->pluck('title', 'id')->all() : [],
            // Term names are stored HTML-escaped.
            'venue_id'    => is_array($venues) ? array_map(function ($name) {
                return wp_specialchars_decode($name, ENT_QUOTES);
            }, $venues) : [],
        ];
    }
}
