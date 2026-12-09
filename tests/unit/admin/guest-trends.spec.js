import { describe, it, expect, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import dayjs from 'dayjs';
import main from '@/mixins/main';
import GuestTrends from '@/modules/dashboard/parts/GuestTrends.vue';

vi.mock('@/utils/http/Rest.js', () => ({
    default: { get: vi.fn(() => new Promise(() => {})), post: vi.fn(), put: vi.fn(), patch: vi.fn(), del: vi.fn() }
}));

const mount = () => shallowMount(GuestTrends, {
    global: { mixins: [main, { methods: { $requestServer: vi.fn() } }] }
}).vm;

describe('GuestTrends range', () => {
    it('offers only the last five years, up to today', () => {
        const vm = mount();
        const day = (offset, unit) => dayjs().add(offset, unit).toDate();

        expect(vm.outsideReportWindow(day(0, 'day'))).toBe(false);
        expect(vm.outsideReportWindow(day(-5, 'year'))).toBe(false);
        expect(vm.outsideReportWindow(day(1, 'day'))).toBe(true);
        expect(vm.outsideReportWindow(dayjs().subtract(5, 'year').subtract(1, 'day').toDate())).toBe(true);
    });

    it('opens on the last 30 days, counted on the site clock', () => {
        const original = window.fluentEventAdmin.timezone;
        vi.useFakeTimers({ now: new Date('2026-11-27T12:00:00Z'), toFake: ['Date'] });
        window.fluentEventAdmin.timezone = 'Pacific/Kiritimati';

        try {
            const vm = mount();

            // A site ahead of the browser is already on the 28th.
            expect(vm.range).toEqual(['2026-10-30', '2026-11-28']);
            expect(vm.outsideReportWindow(new Date(2026, 10, 28))).toBe(false);
            expect(vm.outsideReportWindow(new Date(2026, 10, 29))).toBe(true);
        } finally {
            vi.useRealTimers();
            window.fluentEventAdmin.timezone = original;
        }
    });
});

describe('GuestTrends axis', () => {
    it('rounds the top of the y axis to a step split in four', () => {
        const vm = mount();
        vm.series = [[0, 37, 146], [0, 4, 3], [0, 1, 0]];

        expect(vm.maxY).toBe(200);
        expect(vm.yTicks).toEqual([200, 150, 100, 50, 0]);
    });

    it('keeps an empty range on a small axis instead of dividing by zero', () => {
        const vm = mount();
        vm.series = [[0, 0], [0, 0], [0, 0]];

        expect(vm.maxY).toBe(4);
        expect(vm.hasData).toBe(false);
    });
});
