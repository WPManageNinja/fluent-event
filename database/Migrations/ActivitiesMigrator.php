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
        `object_type` VARCHAR(50) NOT NULL COMMENT 'guest',
        `object_id` BIGINT(20) UNSIGNED NULL COMMENT 'the record acted on',
        `parent_id` BIGINT(20) UNSIGNED NULL COMMENT 'direct parent: guest -> event',
        `action` VARCHAR(100) NOT NULL COMMENT '<object>/<verb>, e.g. guest/registered',
        `actor_id` BIGINT(20) UNSIGNED NULL COMMENT 'wp_users.ID, NULL for visitors and system',
        `channel` VARCHAR(20) NULL COMMENT 'admin | portal | public | fcom | system',
        `title` VARCHAR(255) NULL COMMENT 'what happened, e.g. Registered',
        `description` LONGTEXT NULL COMMENT 'the sentence shown, names included',
        `created_at` TIMESTAMP NULL,
         INDEX `idx_act_object` (`object_type`, `object_id`, `id`),
         INDEX `idx_act_parent` (`object_type`, `parent_id`, `id`),
         INDEX `idx_act_actor` (`actor_id`, `id`),
         INDEX `idx_act_action` (`action`, `id`),
         INDEX `idx_act_created` (`created_at`)
    ) $charsetCollate;";

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        dbDelta($sql);
    }
}
