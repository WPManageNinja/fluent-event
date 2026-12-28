import { describe, it, expect } from 'vitest';
import { activityParts, itemRoute } from '@/modules/activity/sentence';

const $t = s => s;

describe('Activity sentence links', () => {
    it('opens the settings page that holds the changed setting', () => {
        const route = action => itemRoute({ object_type: 'settings', object_exists: true, action }).name;

        expect(route('settings/general/updated')).toBe('settings_general');
        // The sender fields sit on the General page.
        expect(route('settings/email/updated')).toBe('settings_general');
        expect(route('settings/email_notifications/updated')).toBe('settings_email_notifications');
    });

    it('links the guest in their own answer to the event, but not a removed guest or an admin', () => {
        const name = row => activityParts($t, { object_type: 'guest', object_exists: true, title: 'Jane', source_id: 7, source_title: 'Meetup', ...row }, 'Actor')[0];
        const event = { name: 'event_detail', params: { id: 7 } };

        expect(name({ action: 'guest/registered', actor_id: 3 })).toMatchObject({ text: 'Jane', route: event });
        expect(name({ action: 'guest/left', actor_id: null })).toMatchObject({ text: 'Actor', route: event });
        expect(name({ action: 'guest/registered', object_exists: false }).route).toBeNull();
        expect(name({ action: 'guest/created', actor_id: 3 }).route).toBeNull();
    });
});
