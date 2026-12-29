<?php

namespace FluentEvent\App\Services;

use FluentEvent\App\Models\Meta;
use FluentEvent\App\Models\Post;
use FluentEvent\Framework\Support\Arr;

class Settings
{
    const GENERAL = 'general';
    const EMAIL = 'email';
    const EMAIL_NOTIFICATIONS = 'email_notifications';
    const WP_OPTION_KEY = 'fevent_settings';
    const FALLBACK_EVENT_SLUG = 'fevent';

    const UNIT_MINUTES = 'minutes';
    const UNIT_HOURS = 'hours';
    const UNIT_DAYS = 'days';
    const REMINDER_UNITS = [
        self::UNIT_MINUTES => MINUTE_IN_SECONDS,
        self::UNIT_HOURS   => HOUR_IN_SECONDS,
        self::UNIT_DAYS    => DAY_IN_SECONDS,
    ];
    // Guest reminder bounds: they keep a typo from queuing a reminder a year ahead, or
    // seconds before the start, or dozens of emails for one event.
    const MAX_REMINDERS = 5;
    const MIN_REMINDER_TIME = 5 * MINUTE_IN_SECONDS;
    const MAX_REMINDER_TIME = 30 * DAY_IN_SECONDS;

    const DEFAULTS = [
        self::GENERAL => [
            'default_events_view'       => 'timeline',
            'disable_event_view_switch' => 'no',
            // The page holding [fluent_events]; 0 until the admin picks one.
            'events_page_id'            => 0,
            // An event's address, /<event_slug>/<its post slug>/; the events archive answers /<event_slug>/.
            'event_slug'                => 'event',
        ],
        self::EMAIL => [
            'from_name'      => '',
            'from_email'     => '',
            'reply_to_name'  => '',
            'reply_to_email' => '',
            'email_footer'   => '',
        ],
        self::EMAIL_NOTIFICATIONS => [
            'registration_confirmation' => [
                'enabled' => true,
            ],
            'registration_cancellation' => [
                'enabled' => true,
            ],
            'registration_waitlist'     => [
                'enabled' => true,
            ],
            'reminder_to_guest' => [
                'enabled' => true,
                'times'   => [
                    ['value' => 24, 'unit' => self::UNIT_HOURS],
                ],
            ],
        ],
    ];

    protected static $stored = [];

    protected static function getStored($key)
    {
        if ($key === self::GENERAL) {
            // only general settings are stored in wp_options
            $stored = get_option(self::WP_OPTION_KEY, []);
        } else {
            // other settings are stored in fevent_meta, read once per request per site
            $cacheKey = get_current_blog_id() . ':' . $key;

            if (!array_key_exists($cacheKey, self::$stored)) {
                $row = Meta::query()
                    ->where('object_type', Meta::OBJECT_TYPE_OPTION)
                    ->byKey($key)
                    ->first();

                self::$stored[$cacheKey] = $row ? $row->value : [];
            }

            $stored = self::$stored[$cacheKey];
        }

        return is_array($stored) ? $stored : [];
    }

    public static function reminderInSeconds($reminder)
    {
        return (int) Arr::get($reminder, 'value') * (self::REMINDER_UNITS[Arr::get($reminder, 'unit')] ?? 0);
    }

    // The one check both the settings form and the scheduler use, so the two cannot disagree.
    public static function isReminderTimeAllowed($seconds)
    {
        return $seconds >= self::MIN_REMINDER_TIME && $seconds <= self::MAX_REMINDER_TIME;
    }

    // Event rules come before page rules, so a page at /<slug>/ and its child pages would stop opening.
    public static function isSlugUsedByPage($slug)
    {
        return (bool) get_page_by_path($slug);
    }

    // Null while the default answers for it.
    public static function savedEventSlug()
    {
        return self::getStored(self::GENERAL)['event_slug'] ?? null;
    }

    // Saved once, so a page made later never moves the event URLs. A saved slug is the admin's choice.
    public static function initEventSlug()
    {
        if (self::savedEventSlug() !== null) {
            return;
        }

        $slug = self::DEFAULTS[self::GENERAL]['event_slug'];

        // Every slug the loop could try, fetched once, matching get_page_by_path(): a top-level page in any status.
        $taken = Post::withoutGlobalScope('post_type')
            ->where('post_type', 'page')
            ->where('post_parent', 0)
            ->where(function ($query) use ($slug) {
                $query->where('post_name', $slug)
                    ->orWhere('post_name', 'like', self::FALLBACK_EVENT_SLUG . '%');
            })
            ->pluck('post_name')
            ->all();

        $suffix = 1;

        // event, fevent, fevent-2, fevent-3, ...
        while (in_array($slug, $taken, true)) {
            $slug = self::FALLBACK_EVENT_SLUG . ($suffix > 1 ? '-' . $suffix : '');
            $suffix++;
        }

        self::update(self::GENERAL, ['event_slug' => $slug]);
    }

    public static function get($key = self::GENERAL)
    {
        return array_merge($defaults = self::DEFAULTS[$key] ?? [], array_intersect_key(
            self::getStored($key), $defaults
        ));
    }

    public static function update($key, array $values)
    {
        $defaults = self::DEFAULTS[$key] ?? [];

        // Defaults stay unsaved, so a check on what the admin chose (the event slug) still sees them as unset.
        $stored = array_intersect_key(array_merge(self::getStored($key), $values), $defaults);

        if ($key === self::GENERAL) {
            update_option(self::WP_OPTION_KEY, $stored, true);
        } else {
            Meta::query()->updateOrCreate([
                'object_type' => Meta::OBJECT_TYPE_OPTION,
                'meta_key'    => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- own fevent_meta table, not a post meta query
            ], [
                'value' => $stored,
            ]);

            self::$stored[get_current_blog_id() . ':' . $key] = $stored;
        }

        return array_merge($defaults, $stored);
    }

}
