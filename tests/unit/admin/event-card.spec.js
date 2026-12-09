import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import main from '@/mixins/main';
import EventCard from '@/modules/events/parts/EventCard.vue';

const card = (overrides = {}, meta = {}) => mount(EventCard, {
    props: {
        event: {
            id: 1,
            title: 'Meetup',
            status: 'public',
            venue_type: 'online',
            start_at_site: '2026-11-20 18:00:00',
            end_at_site: '2026-11-20 20:00:00',
            meta: { entry_type: 'rsvp', ...meta },
            ...overrides
        }
    },
    global: {
        mixins: [main],
        stubs: { RouterLink: { template: '<a><slot /></a>' } }
    }
});

// The guests line: every guest of the event, at a glance, without opening it.
const guests = wrapper => wrapper.findAll('.fe-event-card__fact-text')[1].text();

describe('EventCard', () => {
    // A view-only event still shows its count: guests from an earlier entry type, or added by an admin, stay its guests.
    it.each(['rsvp', 'open', 'none'])('shows how many guests an %s event has', (entryType) => {
        const wrapper = card({ guests_count: 12 }, { entry_type: entryType });

        expect(guests(wrapper)).toBe('12 guests');
    });

    it('uses the singular for one guest', () => {
        expect(guests(card({ guests_count: 1 }))).toBe('1 guest');
    });

    it('says No guests while an event has none yet', () => {
        expect(guests(card({ guests_count: 0 }))).toBe('No guests');
    });

    it('names the venue of an in-person event', () => {
        expect(card({ venue_type: 'offline' }, { venue: 'AuthLab' }).findAll('.fe-event-card__fact-text')[0].text()).toBe('AuthLab');
    });
});
