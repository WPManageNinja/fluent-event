import { describe, it, expect, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import Activity from '@/modules/activity/index.vue';

const mountPage = (query = {}, list = {}) => {
    const $router = { push: vi.fn(), replace: vi.fn() };
    const wrapper = shallowMount(Activity, {
        global: {
            stubs: { transition: false },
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

    return { wrapper, vm: wrapper.vm, $router };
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
        expect(mountPage({ from: '2026-99-99', to: '2026-12-31' }).vm.filters).toMatchObject({ from: '', to: '' });
        expect(mountPage({ from: '2026-02-30', to: '2026-12-31' }).vm.filters).toMatchObject({ from: '', to: '' });
        expect(mountPage({ from: '2026-12-01', to: '2026-12-31' }).vm.filters).toMatchObject({ from: '2026-12-01', to: '2026-12-31' });
    });

    it('calls only a guest without an account a visitor', () => {
        const { vm } = mountPage();

        expect(vm.actorLabel({ object_type: 'event', actor_id: null, actor_name: 'system', channel: 'admin' })).toBe('System');
        expect(vm.actorLabel({ object_type: 'guest', actor_id: null, actor_name: 'Jane', channel: 'public' })).toBe('Jane (visitor)');
        expect(vm.actorLabel({ object_type: 'guest', actor_id: 3, actor_name: 'Arif', channel: 'admin' })).toBe('Arif');
    });

    it('names the guest when a signed-in person registers someone else', () => {
        const { vm } = mountPage();
        const read = row => vm.sentenceParts({ object_type: 'guest', source_title: 'Meetup', channel: 'public', ...row }).map(part => part.text).join('');

        expect(read({ action: 'guest/registered', actor_id: 3, actor_name: 'Arif', title: 'Jane' })).toBe('Jane is registered for Meetup');
        expect(read({ action: 'guest/registered', actor_id: null, actor_name: 'Jane', title: 'Jane' })).toBe('Jane (visitor) is registered for Meetup');
        expect(read({ action: 'guest/created', actor_id: 3, actor_name: 'Arif', title: 'Jane' })).toBe('Arif added guest Jane to Meetup');
    });

    it('drops a type or channel named like an object built-in', () => {
        expect(mountPage({ object_type: 'constructor' }).vm.filters.object_type).toBe('');
        expect(mountPage({ channel: 'constructor' }).vm.filters.channel).toBe('');
    });

    it('opens the quick view from a named button in the row', async () => {
        const row = { id: 9, object_type: 'event', object_id: 7, object_exists: true, action: 'event/created', actor_id: 3, actor_name: 'Arif', title: 'Meetup', channel: 'admin', created_at: '2026-12-01 10:00:00' };
        const { wrapper, $router } = mountPage({}, { data: [row], total: 1 });
        await wrapper.vm.$nextTick();

        const button = wrapper.find('.fe-activity__row--link button');
        expect(button.attributes('aria-label')).toBe('View activity from 2026-12-01 10:00:00');

        await button.trigger('click');
        expect($router.replace).toHaveBeenCalledTimes(1);
        expect($router.replace).toHaveBeenCalledWith({ name: 'activity', query: { view: '9' } });
    });
});
