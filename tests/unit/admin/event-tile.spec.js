import { describe, it, expect, vi, afterEach } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import main from '@/mixins/main';
import EventTile from '@/modules/events/parts/EventTile.vue';

const tile = (event, timeFormat = 'h:mm a') => shallowMount(EventTile, {
    props: { event: { id: 1, title: 'Meetup', status: 'public', venue_type: 'offline', meta: {}, ...event } },
    global: { mixins: [main], mocks: { appVars: { time_format: timeFormat } }, stubs: { RouterLink: true, ElTooltip: true } },
}).vm;

describe('EventTile date line', () => {
    // Lists show the viewer's own time; the suite runs in UTC, so a UTC start reads as written.
    afterEach(() => vi.useRealTimers());

    it('shows day and month, with the year only outside this one', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-12-02T10:00:00'));

        expect(tile({ start_at: '2026-12-03 15:00:00', end_at: '2026-12-03 17:00:00' }).dateLabel).toBe('3 December');
        expect(tile({ start_at: '2027-01-08 15:00:00', end_at: '2027-01-08 17:00:00' }).dateLabel).toBe('8 January 2027');
    });

    it('writes AM/PM once when both ends share it', () => {
        expect(tile({ start_at: '2026-12-03 15:00:00', end_at: '2026-12-03 17:00:00' }).timeLabel).toBe('3:00 - 5:00 PM');
        expect(tile({ start_at: '2026-12-03 11:30:00', end_at: '2026-12-03 13:00:00' }).timeLabel).toBe('11:30 AM - 1:00 PM');
    });

    it('shows one time when the event has no other end, and follows a 24-hour site clock', () => {
        expect(tile({ start_at: '2026-12-03 10:00:00', end_at: null }).timeLabel).toBe('10:00 AM');
        expect(tile({ start_at: '2026-12-03 14:00:00', end_at: '2026-12-03 15:30:00' }, 'HH:mm').timeLabel).toBe('14:00 - 15:30');
    });

    it('counts the days of a multi-day event', () => {
        expect(tile({ start_at: '2026-11-21 10:00:00', end_at: '2026-12-12 10:00:00' }).dayCount).toBe(22);
        expect(tile({ start_at: '2026-12-03 15:00:00', end_at: '2026-12-03 17:00:00' }).dayCount).toBe(0);
    });
});

describe('EventTile facts and badges', () => {
    afterEach(() => vi.useRealTimers());

    it('is Live only between its UTC start and end', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-12-03T10:00:00Z'));
        const at = (start_at, end_at) => tile({ start_at, end_at, start_at_site: start_at, end_at_site: end_at }).isLive;

        expect(at('2026-12-03 09:00:00', '2026-12-03 11:00:00')).toBe(true);
        expect(at('2026-12-03 10:30:00', '2026-12-03 11:00:00')).toBe(false);
        expect(at('2026-12-03 08:00:00', '2026-12-03 10:00:00')).toBe(false);
        expect(at('2026-12-03 09:00:00', null)).toBe(false);
    });

    it('names the venue, or says In Person / Online', () => {
        expect(tile({ meta: { venue: 'AuthLab' } }).venueLabel).toBe('AuthLab');
        expect(tile({}).venueLabel).toBe('In Person');
        expect(tile({ venue_type: 'online', meta: { venue: 'AuthLab' } }).venueLabel).toBe('Online');
        expect(tile({ location: { venue: 'Kingsway Hall' }, meta: { venue: 'Old Hall' } }).venueLabel).toBe('Kingsway Hall');
        expect(tile({ venue_type: 'hybrid' }).venueLabel).toBe('Hybrid');
    });

    it('counts guests, with No guests for none', () => {
        expect(tile({ guests_count: '0' }).guestsLabel).toBe('No guests');
        expect(tile({ guests_count: '1' }).guestsLabel).toBe('1 guest');
        expect(tile({ guests_count: '27' }).guestsLabel).toBe('27 guests');
    });
});
