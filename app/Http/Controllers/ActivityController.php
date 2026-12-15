<?php

namespace FluentEvent\App\Http\Controllers;

use FluentEvent\App\Http\Requests\BaseRequest;
use FluentEvent\App\Models\Activity;
use FluentEvent\App\Utils\DateTimeHelper;
use FluentEvent\Framework\Http\Request\Request;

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
            // As typed: sanitizing would turn "<" into "&lt;" or strip "<3>". The value only reaches a prepared LIKE.
            'search'         => trim((string) $request->get('search', '')),
            'sort'           => $request->getSafe('sort', 'sanitize_key', 'desc') ?: 'desc',
            'cursor'         => $request->getSafe('cursor', 'absint', 0),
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
            // Event and venue titles keep a literal "<"; calendar and guest names are stored sanitized ("&lt;").
            $likes = array_map(function ($term) use ($wpdb) {
                return '%' . $wpdb->esc_like($term) . '%';
            }, array_unique(array_filter([$filters['search'], sanitize_text_field($filters['search'])], 'strlen')));

            $query->where(function ($query) use ($likes) {
                foreach ($likes as $like) {
                    $query->orWhere('title', 'LIKE', $like)->orWhere('actor_name', 'LIKE', $like);
                }
            });
        }

        // Keyset on the auto-increment id: a page never shifts when new rows land on top.
        $desc = $filters['sort'] === 'desc';

        if ($filters['cursor']) {
            $query->where('id', $desc ? '<' : '>', $filters['cursor']);
        }

        $perPage = BaseRequest::perPage($request);

        $activities = $query->orderBy('id', $desc ? 'DESC' : 'ASC')->limit($perPage + 1)->get();
        $hasMore = $activities->count() > $perPage;

        if ($hasMore) {
            $activities->pop();
        }

        return [
            'activities'  => $activities,
            'next_cursor' => $hasMore ? (int) $activities->last()->id : null,
        ];
    }

    public function getActivity(Request $request, $id)
    {
        return [
            'activity' => Activity::query()->findOrFail($id),
        ];
    }
}
