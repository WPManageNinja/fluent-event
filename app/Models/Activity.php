<?php

namespace FluentEvent\App\Models;

/**
 * Activity model: one append-only row per action, by an admin, a guest or the system.
 *
 * Table: `wp_fevent_activities` — database/Migrations/ActivitiesMigrator.php.
 */
class Activity extends Model
{
    protected $table = 'fevent_activities';

    // Rows are never updated, so there is no updated_at column.
    const UPDATED_AT = null;

    const OBJECT_TYPES = 'event,guest,calendar,venue,settings';

    const CHANNELS = 'admin,portal,public,fcom,system';

    // actor_name of a row the system wrote; the UI translates it.
    const SYSTEM_ACTOR = 'system';

    protected $fillable = [
        'object_type',
        'object_id',
        'action',
        'actor_id',
        'actor_name',
        'source_id',
        'channel',
        'title',
        'before_data',
        'after_data',
    ];

    protected $casts = [
        'object_id'   => 'int',
        'actor_id'    => 'int',
        'source_id'   => 'int',
        'before_data' => 'array',
        'after_data'  => 'array',
    ];
}
