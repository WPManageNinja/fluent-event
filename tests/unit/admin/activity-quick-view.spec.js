import { describe, it, expect } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import ActivityQuickView from '@/modules/activity/parts/ActivityQuickView.vue';

describe('ActivityQuickView', () => {
    // The editor keeps a description's edge space as "&#x20;", which read as junk in the drawer.
    it('shows a description edge space as a space, not its markdown escape', () => {
        const wrapper = shallowMount(ActivityQuickView, {
            props: { modelValue: false, actionLabel: s => s, actorLabel: s => s, objectTypeLabel: s => s, channels: {} },
            global: { mocks: { $t: s => s, $formatDateTime: s => s, $requestServer: () => {} } }
        });

        expect(wrapper.vm.displayValue('description_md', 'Test description&#x20;')).toBe('Test description');
        expect(wrapper.vm.displayValue('description_md', '**Bring**&#x20;a tripod')).toBe('**Bring** a tripod');
    });

    const view = () => shallowMount(ActivityQuickView, {
        props: { modelValue: false, actionLabel: s => s, actorLabel: s => s, objectTypeLabel: s => s, channels: {} },
        global: { mocks: { $t: s => s, $formatDateTime: s => `at ${s}`, $browserClock: s => `browser ${s}`, $requestServer: () => {} } }
    }).vm;

    it("shows an event's times on the viewer's clock, not the stored UTC", () => {
        expect(view().displayValue('start_at', '2026-12-14 11:00:00')).toBe('at browser 2026-12-14 11:00:00');
        expect(view().displayValue('end_at', null)).toBe('—');
    });

    it('labels stored values instead of printing their keys', () => {
        const { displayValue } = view();

        expect(displayValue('status', 'public')).toBe('Public');
        expect(displayValue('status', 'going')).toBe('Going');
        expect(displayValue('venue_type', 'offline')).toBe('In Person');
        expect(displayValue('entry_type', 'rsvp')).toBe('RSVP');
        expect(displayValue('waitlist', 'no')).toBe('No');
        expect(displayValue('capacity', 0)).toBe('Unlimited');
        expect(displayValue('capacity', 50)).toBe('50');
        expect(displayValue('title', 'open')).toBe('open');
    });

    it('names a logged calendar or venue, and keeps the id of a deleted one', async () => {
        const vm = view();
        vm.activity = { names: { calendar_id: { 5: 'Book Club' }, venue_id: [] } };

        expect(vm.displayValue('calendar_id', 5)).toBe('Book Club');
        expect(vm.displayValue('calendar_id', 1)).toBe('#1');
        expect(vm.displayValue('venue_id', 0)).toBe('—');
    });

    it('reads any value logged as true, too long to copy, as changed, not yes', () => {
        expect(view().displayValue('online_meeting_url', true)).toBe('Changed');
        expect(view().displayValue('address', true)).toBe('Changed');
        expect(view().displayValue('from_name', true)).toBe('Changed');
        expect(view().displayValue('reply_to_name', true)).toBe('Changed');
    });
});
