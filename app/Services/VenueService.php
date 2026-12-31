<?php

namespace FluentEvent\App\Services;

use FluentEvent\App\CPT\EventPost;
use FluentEvent\App\CPT\VenueTaxonomy;
use FluentEvent\App\Http\Requests\EventRequest;
use FluentEvent\App\Models\Event;
use FluentEvent\App\Utils\DB;
use FluentEvent\Framework\Support\Arr;
use FluentEvent\Framework\Foundation\Exceptions\HttpException;

/**
 * Venues are `fevent_venue` terms: the name is the term name, the rest is term meta.
 * Reads and writes go through WordPress' term API, so the WP_Error-to-422 translation happens here once.
 */
class VenueService
{
    const FIELDS = ['address', 'city', 'zip_code', 'country', 'map_url'];

    /** @return \WP_Term|null */
    public static function find($id)
    {
        $term = get_term((int) $id, VenueTaxonomy::TAXONOMY);

        return $term instanceof \WP_Term ? $term : null;
    }

    public static function paginate($search, $page, $perPage)
    {
        $args = [
            'taxonomy'   => VenueTaxonomy::TAXONOMY,
            'hide_empty' => false,
            'search'     => $search,
        ];

        $terms = get_terms($args + [
            'orderby' => 'term_id',
            'order'   => 'DESC',
            'number'  => $perPage,
            'offset'  => ($page - 1) * $perPage,
        ]);

        return [
            'data'         => array_map([static::class, 'format'], is_wp_error($terms) ? [] : $terms),
            'total'        => (int) wp_count_terms($args),
            'per_page'     => $perPage,
            'current_page' => $page,
        ];
    }

    // Every venue, A to Z, for the event form's picker.
    public static function options()
    {
        $terms = get_terms([
            'taxonomy'   => VenueTaxonomy::TAXONOMY,
            'hide_empty' => false,
            'orderby'    => 'name',
            'order'      => 'ASC',
        ]);

        return array_map([static::class, 'format'], is_wp_error($terms) ? [] : $terms);
    }

    public static function format(\WP_Term $term)
    {
        $venue = [
            'id'   => (int) $term->term_id,
            // WordPress stores term names HTML-escaped; every sink escapes it again.
            'name' => wp_specialchars_decode($term->name, ENT_QUOTES),
        ];

        foreach (self::FIELDS as $field) {
            $venue[$field] = (string) get_term_meta($term->term_id, $field, true);
        }

        $venue['full_address'] = self::fullAddress($venue);

        return $venue;
    }

    // "12 Kingsway, London WC2B 6XF, United Kingdom": street, then "city ZIP", then country; empty parts skipped.
    public static function fullAddress($place)
    {
        return implode(', ', array_filter([
            trim(Arr::get($place, 'address', '')),
            trim(Arr::get($place, 'city', '') . ' ' . Arr::get($place, 'zip_code', '')),
            trim(Arr::get($place, 'country', '')),
        ]));
    }

    /** @return \WP_Term */
    public static function create($data)
    {
        // A failed field write rolls the term back too, so a retry doesn't hit "already exists".
        return DB::transaction(function () use ($data) {
            $result = wp_insert_term(wp_slash(Arr::get($data, 'name')), VenueTaxonomy::TAXONOMY);

            if (is_wp_error($result)) {
                throw new HttpException(422, esc_html__('The venue could not be saved. Please try again.', 'fluent-event'), 'venue_insert_failed');
            }

            self::saveFields($result['term_id'], $data);

            return self::find($result['term_id']);
        });
    }

    /** @return \WP_Term */
    public static function update(\WP_Term $venue, $data)
    {
        return DB::transaction(function () use ($venue, $data) {
            $result = wp_update_term($venue->term_id, VenueTaxonomy::TAXONOMY, [
                'name' => wp_slash(Arr::get($data, 'name')),
            ]);

            if (is_wp_error($result)) {
                throw new HttpException(422, esc_html__('The venue could not be saved. Please try again.', 'fluent-event'), 'venue_update_failed');
            }

            self::saveFields($venue->term_id, $data);

            return self::find($venue->term_id);
        });
    }

    // A deleted venue's events keep its details as their own, so they don't go blank.
    public static function delete(\WP_Term $venue)
    {
        $fields = self::eventFields($venue);

        DB::transaction(function () use ($venue, $fields) {
            // linkEvent() takes this lock shared, so no event can be linked until the term is gone.
            DB::table('term_taxonomy')->where('term_taxonomy_id', $venue->term_taxonomy_id)->lockForUpdate()->first();

            // Locking reads see the latest commit and hold the links and events until the term is gone, so a
            // concurrent event edit is neither undone nor overwritten after it moved the event elsewhere.
            $postIds = DB::table('term_relationships')
                ->where('term_taxonomy_id', $venue->term_taxonomy_id)
                ->lockForUpdate()
                ->pluck('object_id')
                ->all();

            if ($postIds) {
                foreach (Event::query()->whereIn('post_id', $postIds)->lockForUpdate()->get() as $event) {
                    $event->meta = array_merge((array) $event->meta, $fields);
                    $event->save();
                }
            }

            wp_delete_term($venue->term_id, VenueTaxonomy::TAXONOMY);
        });
    }

    // The venue as an event's place: the same keys a venue-less event keeps in its meta.
    public static function eventFields(\WP_Term $venue)
    {
        $venue = self::format($venue);

        return ['venue' => $venue['name']] + Arr::only($venue, self::FIELDS);
    }

    // "New Venue" creates a saved venue and links the event to it. Returns the venue, or null.
    public static function createFromEvent(array &$data)
    {
        if (!EventRequest::wantsNewVenue($data)) {
            return null;
        }

        $venue = self::create(['name' => Arr::get($data, 'venue')] + Arr::only($data, self::FIELDS));
        $data['venue_id'] = $venue->term_id;

        return $venue;
    }

    // Undoes a New Venue whose event failed to save, so a retry isn't refused as a duplicate name.
    public static function discard($venue)
    {
        if ($venue) {
            wp_delete_term($venue->term_id, VenueTaxonomy::TAXONOMY);
        }
    }

    // Throws inside the caller's transaction, so the event's own details aren't cleared without a link.
    public static function linkEvent($postId, $venueId)
    {
        // Shared lock on the venue: delete() holds it exclusively, so a link waits for it and then finds the venue gone.
        $venueGone = $venueId && !DB::table('term_taxonomy')
            ->where('term_id', (int) $venueId)
            ->where('taxonomy', VenueTaxonomy::TAXONOMY)
            ->sharedLock()
            ->first();

        $result = $venueGone ? [] : wp_set_object_terms($postId, $venueId ? [(int) $venueId] : [], VenueTaxonomy::TAXONOMY);

        // A venue deleted since validation is skipped by WordPress, which then returns no term rather than an error.
        if (is_wp_error($result) || ($venueId && !$result)) {
            throw new HttpException(422, esc_html__('This venue no longer exists. Please choose another one.', 'fluent-event'), 'venue_link_failed');
        }
    }

    // Reads the term cache, which primeEvents() fills for a list. Not get_the_terms(): it loads each post first.
    public static function eventVenueId($postId)
    {
        $terms = get_object_term_cache($postId, VenueTaxonomy::TAXONOMY);

        if ($terms === false) {
            update_object_term_cache([$postId], EventPost::POST_TYPE);
            $terms = get_object_term_cache($postId, VenueTaxonomy::TAXONOMY);
        }

        return is_array($terms) && $terms ? (int) $terms[0]->term_id : null;
    }

    // One query for the links and one for the venues' meta, instead of two per event.
    public static function primeEvents($events)
    {
        $postIds = array_filter(array_map(function ($event) {
            return (int) $event->post_id;
        }, (array) $events));

        if (!$postIds) {
            return;
        }

        update_object_term_cache($postIds, EventPost::POST_TYPE);

        $termIds = [];

        foreach ($postIds as $postId) {
            $venueId = self::eventVenueId($postId);

            if ($venueId) {
                $termIds[] = $venueId;
            }
        }

        if ($termIds) {
            update_termmeta_cache(array_unique($termIds));
        }
    }

    /**
     * Where an event happens, whatever stores it: a linked venue is read live; an event without one
     * (from before venues, or whose venue was deleted) uses the details in its own meta.
     *
     * @param Event $event
     * @return array{type: string, online_url: string, venue_id: int|null, venue: string, address: string,
     *               city: string, zip_code: string, country: string, map_url: string, full_address: string}
     */
    public static function eventLocation($event)
    {
        $meta = array_merge(Event::defaultMeta(), (array) $event->meta);
        $type = $event->venue_type;
        $place = ['venue' => ''] + array_fill_keys(self::FIELDS, '');
        $venueId = null;

        if (in_array($type, Event::OFFLINE_VENUE_TYPES, true)) {
            $venueId = empty($event->post_id) ? null : self::eventVenueId($event->post_id);
            $venue = $venueId ? self::find($venueId) : null;

            if ($venue) {
                $place = self::eventFields($venue);
            } else {
                $venueId = null;
                $place = Arr::only($meta, array_keys($place));
            }
        }

        return [
            'type'         => $type,
            'online_url'   => in_array($type, Event::ONLINE_VENUE_TYPES, true) ? (string) $meta['online_meeting_url'] : '',
            'venue_id'     => $venueId,
        ] + $place + ['full_address' => self::fullAddress($place)];
    }

    protected static function saveFields($termId, $data)
    {
        foreach (self::FIELDS as $field) {
            $value = (string) Arr::get($data, $field, '');

            // false also means "unchanged", so only a stored value that differs is a failed write.
            if (update_term_meta($termId, $field, wp_slash($value)) === false && (string) get_term_meta($termId, $field, true) !== $value) {
                throw new HttpException(422, esc_html__('The venue could not be saved. Please try again.', 'fluent-event'), 'venue_meta_failed');
            }
        }
    }
}
