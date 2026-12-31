<?php

namespace FluentEvent\App\Models;

/**
 * Activity model: one row per guest action, deleted with its guest.
 *
 * Table: `wp_fevent_activities` — database/Migrations/ActivitiesMigrator.php.
 */
class Activity extends Model
{
    protected $table = 'fevent_activities';

    // Rows are never updated, so there is no updated_at column.
    const UPDATED_AT = null;

    protected $fillable = [
        'object_type',
        'object_id',
        'parent_id',
        'action',
        'actor_id',
        'channel',
        'title',
        'description',
    ];

    protected $casts = [
        'object_id' => 'int',
        'parent_id' => 'int',
        'actor_id'  => 'int',
    ];
}
