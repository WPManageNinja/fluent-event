import { describe, it, expect } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import ActivityFilters from '@/modules/activity/parts/ActivityFilters.vue';

const NONE = { object_type: '', object_id: 0, include_guests: false, action: '', actor: 0, channel: '', from: '', to: '', sort: 'desc', search: '' };

const mountFilters = (filters = {}, activities = [], stubs = {}) => shallowMount(ActivityFilters, {
    props: {
        filters: { ...NONE, ...filters },
        activities,
        actions: { event: ['event/created'], guest: ['guest/created'] },
        channels: { admin: 'Admin' },
        actionLabel: s => s,
        objectTypeLabel: s => s,
    },
    global: { stubs, mocks: { $t: s => s, $requestServer: () => {} } },
});

describe('Activity filters', () => {
    it('names a picked item from its rows, or by a marked id', () => {
        const deleted = { id: 9, object_type: 'event', object_id: 7, title: 'Gone Meetup' };

        expect(mountFilters({ object_type: 'event', object_id: 7 }, [deleted]).vm.shownObjects).toEqual([{ id: 7, label: 'Gone Meetup' }]);
        expect(mountFilters({ object_type: 'event', object_id: 7 }).vm.shownObjects).toEqual([{ id: 7, label: '#7' }]);
        expect(mountFilters({ actor: 5 }).vm.shownUsers).toEqual([{ id: 5, name: '#5' }]);
    });

    it('shows a chip and the search text for what the page passes in', async () => {
        const wrapper = mountFilters();
        expect(wrapper.vm.shownFilters).toEqual([]);

        await wrapper.setProps({ filters: { ...NONE, channel: 'admin', search: 'jane' } });

        expect(wrapper.vm.shownFilters.map(item => item.key)).toEqual(['channel']);
        expect(wrapper.vm.searchText).toBe('jane');
    });

    it('drops the item and action with the type they hang off', () => {
        const wrapper = mountFilters({ object_type: 'event', object_id: 7, action: 'event/created' });
        wrapper.vm.removeFilter('type');

        expect(wrapper.emitted('change')).toEqual([[{ object_type: '', object_id: 0, include_guests: false, action: '' }]]);
    });

    it('renames the picked event and person once their names load', async () => {
        const wrapper = mountFilters({ object_type: 'event', object_id: 7, actor: 5 }, [], {
            ElSelect: { template: '<div><slot /></div>' },
            // Like el-select, holds on to the label an option was added with.
            ElOption: { props: ['label'], data() { return { kept: this.label }; }, template: '<i>{{ kept }}</i>' },
        });
        expect(wrapper.text()).toContain('#7');
        expect(wrapper.text()).toContain('#5');

        await wrapper.setProps({ activities: [{ id: 1, object_type: 'event', object_id: 7, title: 'Meetup', actor_id: 5, actor_name: 'Jane' }] });

        expect(wrapper.text()).toContain('Meetup');
        expect(wrapper.text()).toContain('Jane');
        expect(wrapper.text()).not.toContain('#');
    });

    it('keeps the picked person when a search does not return them', async () => {
        const wrapper = mountFilters({ actor: 5 });
        await wrapper.setProps({ activities: [{ id: 1, object_type: 'event', object_id: 7, actor_id: 5, actor_name: 'Jane' }] });

        wrapper.vm.$requestServer = ({ onSuccess }) => onSuccess({ users: [{ id: 8, name: 'Adam' }] });
        wrapper.vm.searchUsers('');

        expect(wrapper.vm.shownUsers).toEqual([{ id: 5, name: 'Jane' }, { id: 8, name: 'Adam' }]);
    });

    it('leaves no empty chip when Back undoes an added filter', async () => {
        const wrapper = mountFilters({}, [], { ElSelect: { template: '<div />', methods: { focus() {} } } });
        const chips = () => wrapper.vm.shownFilters.map(item => item.key);

        wrapper.vm.addFilter('channel');
        expect(chips()).toEqual(['channel']);

        await wrapper.setProps({ filters: { ...NONE, channel: 'admin' } });
        expect(chips()).toEqual(['channel']);

        await wrapper.setProps({ filters: { ...NONE } });
        expect(chips()).toEqual([]);
    });
});
