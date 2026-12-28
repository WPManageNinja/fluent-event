// Who did what on what, split into parts: names come back on their own so they render bold or linked, never as HTML.
// %1$s is the person, %2$s the item, %3$s a guest's event, %4$s a guest's new status. $t is the caller's; called bare, it returns the template.

function templates($t) {
    return {
        'event/created': $t('%1$s created the event %2$s'),
        'event/updated': $t('%1$s updated the event %2$s'),
        'event/calendar_changed': $t('%1$s moved the event %2$s to another calendar'),
        'event/deleted': $t('%1$s deleted the event %2$s'),
        'guest/rsvp_going': $t('%1$s is going to %3$s'),
        'guest/registered': $t('%1$s is registered for %3$s'),
        'guest/waitlisted': $t('%1$s is on the waitlist for %3$s'),
        'guest/left': $t('%1$s is not going to %3$s'),
        'guest/rejoined': $t('%1$s is going to %3$s'),
        'guest/created': $t('%1$s added guest %2$s to %3$s'),
        'guest/updated': $t('%1$s updated guest %2$s in %3$s'),
        'guest/status_changed': $t('%1$s marked guest %2$s as %4$s in %3$s'),
        'guest/deleted': $t('%1$s removed guest %2$s from %3$s'),
        'guest/bulk_updated': $t('%1$s marked guest %2$s as %4$s in %3$s'),
        'guest/bulk_deleted': $t('%1$s removed guest %2$s from %3$s'),
        'calendar/created': $t('%1$s created the calendar %2$s'),
        'calendar/updated': $t('%1$s updated the calendar %2$s'),
        'calendar/deleted': $t('%1$s deleted the calendar %2$s'),
        'venue/created': $t('%1$s created the venue %2$s'),
        'venue/updated': $t('%1$s updated the venue %2$s'),
        'venue/deleted': $t('%1$s deleted the venue %2$s'),
        'settings/general/updated': $t('%1$s updated %2$s'),
        'settings/email/updated': $t('%1$s updated %2$s'),
        'settings/email_notifications/updated': $t('%1$s updated %2$s'),
    };
}

function itemTitle($t, row) {
    return {
        'settings/general/updated': $t('the general settings'),
        'settings/email/updated': $t('the email settings'),
        'settings/email_notifications/updated': $t('the email notification settings'),
    }[row.action] || row.title || '';
}

export function statusLabel($t, status) {
    return {
        going: $t('Going'),
        not_going: $t('Not Going'),
        checked_in: $t('Checked In'),
        waitlisted: $t('Waitlisted'),
        cancelled: $t('Cancelled'),
        public: $t('Public'),
        unlisted: $t('Unlisted'),
        private: $t('Private'),
        draft: $t('Draft'),
    }[status] || status || '';
}

// A gone item has nowhere to go; a guest opens its event.
export function itemRoute(row) {
    if (!row.object_exists) {
        return null;
    }

    switch (row.object_type) {
        case 'event':
            return { name: 'event_detail', params: { id: row.object_id } };
        case 'calendar':
            return { name: 'calendar_detail', params: { id: row.object_id } };
        case 'guest':
            return row.source_title ? { name: 'event_detail', params: { id: row.source_id } } : null;
        case 'venue':
            return { name: 'venues' };
        case 'settings':
            return { name: row.action === 'settings/email_notifications/updated' ? 'settings_email_notifications' : 'settings_general' };
        default:
            return null;
    }
}

// A guest's own answer. A signed-in person can register someone else, so these name the guest, not who sent it.
const OWN_ANSWERS = ['guest/rsvp_going', 'guest/registered', 'guest/waitlisted', 'guest/left', 'guest/rejoined'];

export function activityParts($t, row, actor) {
    const ownAnswer = OWN_ANSWERS.includes(row.action);
    const values = {
        1: { text: row.actor_id && ownAnswer ? row.title || actor : actor, strong: true, route: ownAnswer ? itemRoute(row) : null },
        2: { text: itemTitle($t, row), strong: true, route: itemRoute(row) },
        3: row.source_title
            ? { text: row.source_title, strong: true, route: { name: 'event_detail', params: { id: row.source_id } } }
            : { text: $t('a deleted event') },
        4: { text: statusLabel($t, row.after_data?.status), strong: true },
    };

    return (templates($t)[row.action] || '%1$s: %2$s')
        .split(/(%\d\$s)/)
        .filter(Boolean)
        .map(piece => {
            const match = piece.match(/^%(\d)\$s$/);

            return match ? values[match[1]] : { text: piece };
        });
}
