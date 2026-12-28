import { describe, it, expect, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import Activity from '@/modules/activity/index.vue';

const mountPage = (query = {}, list = {}) => {
    const $router = { push: vi.fn(), replace: vi.fn() };
    const wrapper = shallowMount(Activity, {
        global: {
            mocks: {
                $t: (s, ...args) => args.reduce((text, arg) => text.replace('%s', arg), s),
                $formatDateTime: s => s,
                $changeTitle: () => {},
                $route: { name: 'activity', query },
                $router,
                $requestServer: ({ path, onSuccess }) => path === 'activities' && onSuccess({ activities: { data: [], total: 0, last_page: 1, ...list } }),
            },
        },
    });

    return { vm: wrapper.vm, $router };
};

describe('Activity page', () => {
    it('goes to the last page when the URL asks for one past it', () => {
        const { $router } = mountPage({ page: '999', channel: 'admin' }, { total: 45, last_page: 3 });

        expect($router.replace).toHaveBeenCalledWith({ name: 'activity', query: { channel: 'admin', page: '3' } });
    });

    it('stays put on an empty first page', () => {
        expect(mountPage({ search: 'zzz' }).$router.replace).not.toHaveBeenCalled();
    });

    it('drops a date that is not on the calendar', () => {
        expect(mountPage({ from: '2026-99-99', to: '2026-12-31' }).vm.dateRange).toBeNull();
        expect(mountPage({ from: '2026-02-30', to: '2026-12-31' }).vm.dateRange).toBeNull();
        expect(mountPage({ from: '2026-12-01', to: '2026-12-31' }).vm.dateRange).toEqual(['2026-12-01', '2026-12-31']);
    });

    it('names a picked item from its rows, or by a marked id', () => {
        const deleted = { id: 9, object_type: 'event', object_id: 7, title: 'Gone Meetup', channel: 'admin' };

        expect(mountPage({ object_type: 'event', object_id: '7' }, { data: [deleted], total: 1 }).vm.shownObjects).toEqual([{ id: 7, label: 'Gone Meetup' }]);
        expect(mountPage({ object_type: 'event', object_id: '7' }).vm.shownObjects).toEqual([{ id: 7, label: '#7' }]);
        expect(mountPage({ actor: '5' }).vm.shownUsers).toEqual([{ id: 5, name: '#5' }]);
    });

    it('calls only a guest without an account a visitor', () => {
        const { vm } = mountPage();

        expect(vm.actorLabel({ object_type: 'event', actor_id: null, actor_name: 'system', channel: 'admin' })).toBe('System');
        expect(vm.actorLabel({ object_type: 'guest', actor_id: null, actor_name: 'Jane', channel: 'public' })).toBe('Jane (visitor)');
        expect(vm.actorLabel({ object_type: 'guest', actor_id: 3, actor_name: 'Arif', channel: 'admin' })).toBe('Arif');
    });
});
