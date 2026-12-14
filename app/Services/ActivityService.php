<?php

namespace FluentEvent\App\Services;

use FluentEvent\App\Models\Activity;
use FluentEvent\App\Models\Calendar;
use FluentEvent\App\Models\Event;
use FluentEvent\App\Models\Guest;
use FluentEvent\Framework\Support\Arr;
use FluentEvent\Framework\Support\DateTime;

/**
 * Builds activity rows and writes them after the response.
 *
 * Rows are buffered during the request and inserted in one query on `shutdown`, after the
 * response has gone out, so logging never slows a save. A failed or rolled-back save fires
 * no hook, so it logs nothing.
 */
class ActivityService
{
    // A longer value is logged as `true` ("changed"), not copied: descriptions, email footers.
    const MAX_VALUE_LENGTH = 191;

    const EVENT_META_FIELDS = [
        'entry_type',
        'capacity',
        'waitlist',
        'show_guest_count',
        'show_spots_left',
        'online_meeting_url',
        'cover_url',
        'start_display',
        'description_md',
    ];

    protected static $buffer = [];

    protected static $channel = null;

    protected static $flushQueued = false;

    // For a request whose hooks don't come from the admin: the fcom bridge, the public registration form.
    public static function setChannel($channel)
    {
        self::$channel = $channel;
    }

    public static function channel()
    {
        if (self::$channel) {
            return self::$channel;
        }

        if (wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) {
            return 'system';
        }

        return 'admin';
    }

    /**
     * @param string     $objectType One of Activity::OBJECT_TYPES.
     * @param int|null   $objectId
     * @param string     $verb       The action's second part: `event` + `updated` = `event/updated`.
     * @param array      $data       source_id, title, before, after, actor_name (a visitor's name).
     */
    public static function record($objectType, $objectId, $verb, array $data = [])
    {
        $user = wp_get_current_user();

        $actorName = $user->ID ? $user->display_name : Arr::get($data, 'actor_name');

        self::$buffer[] = [
            'object_type' => $objectType,
            'object_id'   => $objectId ? (int) $objectId : null,
            'action'      => $objectType . '/' . $verb,
            'actor_id'    => $user->ID ? (int) $user->ID : null,
            'actor_name'  => self::clip($actorName ?: Activity::SYSTEM_ACTOR),
            'source_id'   => Arr::get($data, 'source_id') ? (int) $data['source_id'] : null,
            'channel'     => self::channel(),
            'title'       => self::clip(Arr::get($data, 'title')),
            'before_data' => Arr::get($data, 'before') ? wp_json_encode($data['before']) : null,
            'after_data'  => Arr::get($data, 'after') ? wp_json_encode($data['after']) : null,
            'created_at'  => DateTime::now()->format('Y-m-d H:i:s'),
        ];

        if (!self::$flushQueued) {
            add_action('shutdown', [self::class, 'flush'], 1);
            self::$flushQueued = true;
        }
    }

    public static function flush()
    {
        if (!self::$buffer) {
            return;
        }

        $rows = self::$buffer;
        self::$buffer = [];

        // Hand the response to the browser first; nobody waits for the insert. Only on REST requests,
        // so a regular page's own shutdown output is never cut off.
        if (defined('REST_REQUEST') && REST_REQUEST) {
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            }
        }

        try {
            Activity::query()->insert($rows);
        } catch (\Throwable $e) {
            // The save this row describes already succeeded; a lost log row must not turn into an error.
            error_log('FluentEvent activity log: ' . $e->getMessage()); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }

    /**
     * Only the fields that differ, the same keys on both sides. Long text is logged as `true`.
     *
     * @return array [before, after], both empty when nothing changed.
     */
    public static function diff(array $before, array $after)
    {
        $old = [];
        $new = [];

        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $key) {
            $from = Arr::get($before, $key);
            $to = Arr::get($after, $key);

            if (wp_json_encode($from) === wp_json_encode($to)) {
                continue;
            }

            $old[$key] = self::loggable($from);
            $new[$key] = self::loggable($to);
        }

        return [$old, $new];
    }

    public static function eventSnapshot(Event $event)
    {
        // The post's title changes outside the model; a relation loaded earlier would still hold the old one.
        $event->unsetRelation('post');

        $meta = array_merge(Event::defaultMeta(), (array) $event->meta);

        return array_merge([
            'title'       => $event->title,
            'status'      => $event->status,
            'calendar_id' => (int) $event->calendar_id,
            'start_at'    => $event->start_at,
            'end_at'      => $event->end_at,
            'timezone'    => $event->timezone,
            'venue_type'  => $event->venue_type,
            'venue_id'    => (int) VenueService::eventVenueId($event->post_id),
        ], Arr::only($meta, self::EVENT_META_FIELDS));
    }

    public static function calendarSnapshot(Calendar $calendar)
    {
        return array_merge(
            Arr::only($calendar->getAttributes(), ['title', 'slug', 'status']),
            array_filter((array) $calendar->meta, 'is_scalar')
        );
    }

    public static function guestSnapshot(Guest $guest)
    {
        return [
            'name'    => $guest->name,
            'email'   => $guest->email,
            'user_id' => $guest->user_id ? (int) $guest->user_id : null,
            'status'  => $guest->status,
        ];
    }

    public static function venueSnapshot(\WP_Term $venue)
    {
        return Arr::except(VenueService::format($venue), ['id', 'full_address']);
    }

    protected static function loggable($value)
    {
        if (is_string($value) && mb_strlen($value) > self::MAX_VALUE_LENGTH) {
            return true;
        }

        return $value;
    }

    protected static function clip($value)
    {
        if ($value === null || $value === '') {
            return null;
        }

        return mb_substr((string) $value, 0, 191);
    }
}
