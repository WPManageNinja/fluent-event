<?php

namespace FluentEvent\App\Services;

use FluentEvent\App\CPT\VenueTaxonomy;
use FluentEvent\Framework\Support\Arr;
use FluentEvent\Framework\Foundation\Exceptions\HttpException;
use FluentEvent\Facade\DB;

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

    public static function delete(\WP_Term $venue)
    {
        wp_delete_term($venue->term_id, VenueTaxonomy::TAXONOMY);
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
