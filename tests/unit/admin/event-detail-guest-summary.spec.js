import { describe, it, expect, vi } from 'vitest';
import EventDetail from '@/modules/events/detail.vue';

const { computed, methods } = EventDetail;

// The overview's guests fact: every guest of the event, from the event's own response.
const guestsFact = (event) => EventDetail.mixins[0].computed.guestsLabel.call({
    event,
    $t: text => text,
    $_n: (one, many, count) => (count === 1 ? one : many).replace('%d', count),
});

describe('Event page guest count', () => {
    it('counts every guest of the event on the overview', () => {
        expect(guestsFact({ guests_count: '12' })).toBe('12 guests');
        expect(guestsFact({ guests_count: 1 })).toBe('1 guest');
        expect(guestsFact({})).toBe('No guests');
    });

    it('loads the event and its count with a single request', () => {
        const ctx = { $route: { params: { id: 7 } }, $requestServer: vi.fn(), $changeTitle: vi.fn() };

        methods.fetchEvent.call(ctx);
        ctx.$requestServer.mock.calls[0][0].onSuccess({ event: { title: 'Meetup', guests_count: 4 }, public_url: '' });

        expect(ctx.$requestServer).toHaveBeenCalledTimes(1);
        expect(ctx.$requestServer.mock.calls[0][0].path).toBe('events/7');
        expect(ctx.event.guests_count).toBe(4);
    });
});

// Where the event stands, and whether its address opens a page.
describe('Event page tabs', () => {
    const tabs = () => computed.tabs.call({ $t: text => text });

    it('lists Overview, Description, Guests, Settings and Insights, in that order', () => {
        expect(tabs().map(tab => tab.value)).toEqual(['overview', 'description', 'guests', 'settings', 'insights']);
    });

    it('names the open tab in the breadcrumb', () => {
        expect(computed.tabLabel.call({ tabs: tabs(), tab: 'insights' })).toBe('Insights');
    });

    it('opens ?tab=description on the Description tab, and ignores a tab it does not have', () => {
        const ctx = { tab: 'guests' };

        EventDetail.watch['$route.query.tab'].call(ctx, 'description');
        expect(ctx.tab).toBe('description');

        EventDetail.watch['$route.query.tab'].call(ctx, 'nope');
        expect(ctx.tab).toBe('description');
    });

    it('refreshes the attendance counts back on Insights after the guest list', () => {
        const fetchCounts = vi.fn();

        EventDetail.watch.tab.call({ $refs: { attendance: { fetchCounts } } }, 'insights', 'guests');
        EventDetail.watch.tab.call({ $refs: { attendance: { fetchCounts } } }, 'overview', 'guests');
        expect(fetchCounts).toHaveBeenCalledTimes(1);
    });
});

describe('Event page status', () => {
    const iso = ms => new Date(ms).toISOString().slice(0, 19).replace('T', ' ');
    const timing = (start, end, isLive = false) => computed.timing.call({ isLive, event: { start_at: iso(start), end_at: iso(end) } });

    it('is happening while live, upcoming before its start, ended after', () => {
        const now = Date.now();

        expect(timing(now - 3600e3, now + 3600e3, true)).toBe('happening');
        expect(timing(now + 3600e3, now + 7200e3)).toBe('upcoming');
        expect(timing(now - 7200e3, now - 3600e3)).toBe('ended');
    });

    it('has a public page only as a public or unlisted event in a public calendar', () => {
        const page = (status, calendarStatus) => computed.hasPublicPage.call({ event: { status }, calendarStatus });

        expect(page('public', 'public')).toBe(true);
        expect(page('unlisted', 'public')).toBe(true);
        expect(page('public', 'private')).toBe(false);
        expect(page('private', 'public')).toBe(false);
        expect(page('draft', 'public')).toBe(false);
    });

    it('names the event zone as people write it', () => {
        const zone = (timezone) => computed.zoneAbbr.call({ appVars: {}, event: { timezone, start_at: '2026-01-15 12:00:00' } });

        expect(zone('America/New_York')).toBe('EST');
        expect(zone('Not/AZone')).toBe('');
    });

    it('opens the guests going for check-in', () => {
        const ctx = { tab: 'overview', guestStatus: '', $refs: {} };

        methods.checkIn.call(ctx);
        expect([ctx.tab, ctx.guestStatus]).toEqual(['guests', 'going']);

        // Already open, and left on another stage: told again.
        const showStage = vi.fn();
        methods.checkIn.call({ ...ctx, $refs: { guests: { showStage } } });
        expect(showStage).toHaveBeenCalledWith('going');
    });
});
