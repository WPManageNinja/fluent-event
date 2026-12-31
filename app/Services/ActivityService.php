<?php

namespace FluentEvent\App\Services;

use FluentEvent\App\Models\Activity;
use FluentEvent\App\Models\Guest;

/**
 * Writes a guest's activity rows and knows where the current request came from.
 */
class ActivityService
{
    protected static $channel = null;

    // For a request that doesn't come from the admin: the community portal, the public event page.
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
     * @param string $verb The action's second part: `registered` = `guest/registered`.
     */
    public static function record(Guest $guest, $verb, $title, $description)
    {
        try {
            Activity::create([
                'object_type' => 'guest',
                'object_id'   => $guest->id,
                'parent_id'   => $guest->event_id,
                'action'      => 'guest/' . $verb,
                'actor_id'    => get_current_user_id() ?: null,
                'channel'     => self::channel(),
                'title'       => $title,
                'description' => $description,
            ]);
        } catch (\Throwable $e) {
            // The save this row describes already succeeded; a lost log row must not turn into an error.
            error_log('FluentEvent activity log: ' . $e->getMessage()); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }
}
