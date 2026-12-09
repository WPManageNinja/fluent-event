import { describe, it, expect } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import main from '@/mixins/main';
import HappeningNow from '@/modules/dashboard/parts/HappeningNow.vue';

const label = (event, timeFormat = 'h:mm a') => shallowMount(HappeningNow, {
    props: { event: { venue_type: 'offline', meta: {}, ...event } },
    global: { mixins: [main], mocks: { appVars: { time_format: timeFormat } } },
}).vm.timeLabel;

describe('HappeningNow time', () => {
    it('writes AM/PM once when both ends share it', () => {
        expect(label({ start_at_site: '2026-12-01 14:00:00', end_at_site: '2026-12-01 15:30:00', venue_type: 'online' }))
            .toBe('2:00 – 3:30 PM · Online');
    });

    it('writes both when the event crosses noon', () => {
        expect(label({ start_at_site: '2026-12-01 11:30:00', end_at_site: '2026-12-01 13:00:00', meta: { venue: 'Hall A' } }))
            .toBe('11:30 AM – 1:00 PM · Hall A');
    });

    it('keeps to the hours when the event runs over days', () => {
        expect(label({ start_at_site: '2026-11-29 15:00:00', end_at_site: '2026-12-01 15:00:00' }))
            .toBe('3:00 – 3:00 PM');
    });

    it('follows a 24-hour site clock', () => {
        expect(label({ start_at_site: '2026-12-01 14:00:00', end_at_site: '2026-12-01 15:30:00' }, 'HH:mm'))
            .toBe('14:00 – 15:30');
    });
});
