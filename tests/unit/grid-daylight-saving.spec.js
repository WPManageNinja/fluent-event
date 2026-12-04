import { describe, it, expect, beforeAll, afterAll } from 'vitest';
import { mount } from '@vue/test-utils';
import main from '@/mixins/main';
import EventsGrid from '@/modules/events/parts/EventsGrid.vue';
import { t } from '../../resources/fcom-portal/utils';
import EventsCalendar from '../../resources/fcom-portal/app/EventsCalendar.vue';

// Runs in its own process (poolMatchGlobs): a worker thread can't move the clock to another zone.
// 2027-03-14 springs forward in New York, so 3:30 AM is only 150 minutes after midnight, yet sits on the 3 AM row.
const event = { id: 1, title: 'Event', start_at: '2027-03-14 07:30:00', end_at: '2027-03-14 08:30:00' };
let zone;

describe('day and week grids on a daylight-saving day', () => {
    beforeAll(() => {
        zone = process.env.TZ;
        process.env.TZ = 'America/New_York';
    });

    afterAll(() => {
        process.env.TZ = zone;
    });

    it('places an admin block by its clock time', () => {
        const wrapper = mount(EventsGrid, {
            props: { events: [event], month: '2027-03-14', viewMode: 'day' },
            global: { mixins: [main] }
        });
        const style = wrapper.find('.fe-events-grid__week-event').element.style;

        expect([style.top, style.height]).toEqual(['168px', '46px']);
    });

    it('places a portal block by its clock time', () => {
        const wrapper = mount(EventsCalendar, {
            props: { events: [event], date: '2027-03-14', mode: 'day' },
            global: { mocks: { $t: t } }
        });

        expect(wrapper.find('.fe-events-calendar__week-event').element.style.top).toBe(`${(210 / 1440) * 100}%`);
    });
});
