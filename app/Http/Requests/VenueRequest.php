<?php

namespace FluentEvent\App\Http\Requests;

use FluentEvent\App\CPT\VenueTaxonomy;
use FluentEvent\App\Models\Event;
use FluentEvent\Framework\Validator\ValidationException;

class VenueRequest extends BaseRequest
{
    const SANITIZERS = [
        'name'     => 'sanitize_text_field',
        'address'  => 'sanitize_textarea_field',
        'city'     => 'sanitize_text_field',
        'zip_code' => 'sanitize_text_field',
        'country'  => 'sanitize_text_field',
        'map_url'  => 'sanitize_url',
    ];
    const RULES = [
        'name'     => 'required|string',
        'address'  => 'required|string|max:500',
        'city'     => 'nullable|string|max:100',
        'zip_code' => 'nullable|string|max:20',
        'country'  => 'nullable|string|max:100',
        'map_url'  => 'nullable|url',
    ];

    // A venue's name becomes its events' venue name, so it shares their length limit.
    public static function rules()
    {
        return ['name' => 'required|string|max:' . Event::venueMaxLength()] + self::RULES;
    }

    public static function messages()
    {
        return [
            'name.required'    => __('Venue name is required.', 'fluent-event'),
            'name.string'      => __('Venue name must be text.', 'fluent-event'),
            /* translators: %d: the longest venue name allowed, in characters */
            'name.max'         => sprintf(__('Venue name cannot exceed %d characters.', 'fluent-event'), Event::venueMaxLength()),
            'address.required' => __('Address is required.', 'fluent-event'),
            'address.string'   => __('Address must be text.', 'fluent-event'),
            'address.max'      => __('Address cannot exceed 500 characters.', 'fluent-event'),
            'city.string'      => __('City must be text.', 'fluent-event'),
            'city.max'         => __('City cannot exceed 100 characters.', 'fluent-event'),
            'zip_code.string'  => __('ZIP code must be text.', 'fluent-event'),
            'zip_code.max'     => __('ZIP code cannot exceed 20 characters.', 'fluent-event'),
            'country.string'   => __('Country must be text.', 'fluent-event'),
            'country.max'      => __('Country cannot exceed 100 characters.', 'fluent-event'),
            'map_url.url'      => __('Please provide a valid URL.', 'fluent-event'),
        ];
    }

    // `url` lets a dotless host like http://testinglink through, and the validator has no message hook for `regex`.
    // The top-level domain may be letters in any script or punycode (xn--p1ai). A label can't start or end
    // with a hyphen, and a port is 1-65535.
    // Checked before sanitize_url, which would turn a javascript: link into '' and let it through.
    public static function validateMapUrl($url)
    {
        if ($url && (!is_string($url) || !preg_match('/^https?:\/\/([\p{L}\p{N}]([\p{L}\p{N}-]*[\p{L}\p{N}])?\.)+(\p{L}{2,}|xn--[a-z0-9-]*[a-z0-9])(:([1-9]\d{0,3}|[1-5]\d{4}|6[0-4]\d{3}|65[0-4]\d{2}|655[0-2]\d|6553[0-5]))?([\/?#]\S*)?$/iu', $url))) {
            throw new ValidationException('Unprocessable Entity!', 422, null, [
                'map_url' => [
                    'url' => esc_html__('Please provide a valid URL.', 'fluent-event')
                ]
            ]);
        }
    }

    // A term name must be unique in its taxonomy, and wp_update_term doesn't check it.
    public static function validateUniqueName($name, $venueId = 0)
    {
        $existing = get_term_by('name', $name, VenueTaxonomy::TAXONOMY);

        if ($existing && (int) $existing->term_id !== (int) $venueId) {
            throw new ValidationException('Unprocessable Entity!', 422, null, [
                'name' => [
                    'unique' => esc_html__('A venue with this name already exists.', 'fluent-event')
                ]
            ]);
        }
    }
}
