<?php

namespace FluentEvent\Database\Migrations;

class ActivitiesMigrator
{
    static $tableName = 'fevent_activities';

    public static function migrate()
    {
        global $wpdb;

        $charsetCollate = $wpdb->get_charset_collate();

        $table = $wpdb->prefix . static::$tableName;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
            return;
        }

        $sql = "CREATE TABLE $table (
        `id` BIGINT(20) UNSIGNED NOT NULL PRIMARY KEY AUTO_INCREMENT,
        `object_type` VARCHAR(50) NOT NULL COMMENT 'event | guest | calendar | venue | settings',
        `object_id` BIGINT(20) UNSIGNED NULL COMMENT 'the record acted on, NULL for settings',
        `action` VARCHAR(100) NOT NULL COMMENT '<object>/<verb>, e.g. guest/registered',
        `actor_id` BIGINT(20) UNSIGNED NULL COMMENT 'wp_users.ID, NULL for visitors and system',
        `actor_name` VARCHAR(191) NULL COMMENT 'display name, visitor name, or system',
        `source_id` BIGINT(20) UNSIGNED NULL COMMENT 'direct parent: guest -> event, event -> calendar',
        `channel` VARCHAR(20) NULL COMMENT 'admin | portal | public | fcom | system',
        `title` VARCHAR(191) NULL COMMENT 'name of the object at the time of the action',
        `before_data` LONGTEXT NULL COMMENT 'JSON of the changed fields before',
        `after_data` LONGTEXT NULL COMMENT 'JSON of the changed fields after',
        `created_at` TIMESTAMP NULL,
         INDEX `idx_act_object` (`object_type`, `object_id`, `id`),
         INDEX `idx_act_source` (`object_type`, `source_id`, `id`),
         INDEX `idx_act_actor` (`actor_id`, `id`),
         INDEX `idx_act_action` (`action`, `id`),
         INDEX `idx_act_created` (`created_at`)
    ) $charsetCollate;";

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        dbDelta($sql);
    }
}
