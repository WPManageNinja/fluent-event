// Shared by the Activity page and a guest's History; $t is the caller's.

export function actionLabel($t, action) {
    return {
        'event/created': $t('Event created'),
        'event/updated': $t('Event updated'),
        'event/calendar_changed': $t('Event moved to another calendar'),
        'event/deleted': $t('Event deleted'),
        'guest/rsvp_going': $t('Said going'),
        'guest/registered': $t('Registered'),
        'guest/waitlisted': $t('Joined the waitlist'),
        'guest/left': $t('Said not going'),
        'guest/rejoined': $t('Came back'),
        'guest/created': $t('Guest added'),
        'guest/updated': $t('Guest details updated'),
        'guest/status_changed': $t('Guest status changed'),
        'guest/deleted': $t('Guest removed'),
        'guest/bulk_updated': $t('Guest status changed in bulk'),
        'guest/bulk_deleted': $t('Guest removed in bulk'),
        'calendar/created': $t('Calendar created'),
        'calendar/updated': $t('Calendar updated'),
        'calendar/deleted': $t('Calendar deleted'),
        'venue/created': $t('Venue created'),
        'venue/updated': $t('Venue updated'),
        'venue/deleted': $t('Venue deleted'),
        'settings/general/updated': $t('General settings updated'),
        'settings/email/updated': $t('Email settings updated'),
        'settings/email_notifications/updated': $t('Email notification settings updated'),
    }[action] || action;
}

export function objectTypeLabel($t, type) {
    return {
        event: $t('Event'),
        guest: $t('Guest'),
        calendar: $t('Calendar'),
        venue: $t('Venue'),
        settings: $t('Settings'),
    }[type] || type;
}

export function actorLabel($t, row) {
    // Only a guest row names a visitor.
    if (!row.actor_id && (row.channel === 'system' || row.object_type !== 'guest')) {
        return $t('System');
    }

    return row.actor_id ? row.actor_name : $t('%s (visitor)', row.actor_name || '');
}
