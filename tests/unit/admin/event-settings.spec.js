import { describe, it, expect, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import main from '@/mixins/main';
import EventSettings from '@/modules/events/parts/EventSettings.vue';

const settings = meta => shallowMount(EventSettings, {
    props: { event: { id: 7, meta } },
    global: {
        mixins: [main],
        renderStubDefaultSlot: true,
        mocks: { $router: { push: vi.fn() } },
    },
});

const rows = wrapper => wrapper.findAll('.fe-event-settings__row')
    .map(row => [row.find('.fe-event-settings__label').text(), row.find('.fe-event-settings__value').text()]);

// Each column's title with its rows' names, in order.
const columns = wrapper => wrapper.findAll('.fe-event-settings__section').map(section => [
    section.find('.fe-event-settings__section-title').text(),
    section.findAll('.fe-event-settings__label').map(label => label.text()),
]);

describe('EventSettings', () => {
    it('lists each setting by its name with what it is set to, Registration first, then Event Page', () => {
        const wrapper = settings({ entry_type: 'rsvp', capacity: 0, start_display: 'countdown', show_guest_count: 'no' });

        expect(rows(wrapper)).toEqual([
            ['Entry Type', 'RSVP'],
            ['Capacity', 'Unlimited'],
            ['Start Time Display', 'Countdown'],
            ['Guest count', 'Hidden'],
        ]);
    });

    // Only the number the host set; the guests are on the Guests tab.
    it('shows the capacity alone, with the spots left and waitlist switches beside it', () => {
        const wrapper = settings({ entry_type: 'open', capacity: 10, show_spots_left: 'yes', waitlist: 'yes' });

        expect(columns(wrapper)).toEqual([
            ['Registration', ['Entry Type', 'Capacity', 'Waitlist']],
            ['Event Page', ['Start Time Display', 'Guest count', 'Spots left']],
        ]);
        expect(rows(wrapper)).toEqual([
            ['Entry Type', 'Open'],
            ['Capacity', '10'],
            ['Waitlist', 'On'],
            ['Start Time Display', 'Time Left'],
            ['Guest count', 'Shown'],
            ['Spots left', 'Shown'],
        ]);
    });

    it('marks an on/off value with a dot in its tone, and a plain value with none', () => {
        const wrapper = settings({ entry_type: 'rsvp', capacity: 40, waitlist: 'no', show_spots_left: 'yes' });
        const badge = text => wrapper.findAll('.fe-event-settings__badge').find(item => item.text() === text);

        expect(badge('Off').classes()).toContain('fe-event-settings__badge--off');
        expect(badge('Off').find('.fe-event-settings__dot').exists()).toBe(true);
        expect(wrapper.findAll('.fe-event-settings__badge--on').map(item => item.text())).toEqual(['Shown', 'Shown']);
        expect(badge('40').classes()).toContain('fe-event-settings__badge--plain');
        expect(badge('40').find('.fe-event-settings__dot').exists()).toBe(false);
    });

    it('leaves out capacity and guest count for an event nobody registers for', () => {
        const wrapper = settings({ entry_type: 'none', capacity: 10 });

        expect(rows(wrapper)).toEqual([['Entry Type', 'None'], ['Start Time Display', 'Time Left']]);
    });

    it('opens the edit form', async () => {
        const wrapper = settings({ entry_type: 'rsvp' });

        await wrapper.find('.fe-event-settings__header el-button-stub').trigger('click');

        expect(wrapper.vm.$router.push).toHaveBeenCalledWith({ name: 'event_edit', params: { id: 7 } });
    });
});
