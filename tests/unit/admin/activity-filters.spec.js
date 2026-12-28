import { describe, it, expect } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import ActivityFilters from '@/modules/activity/parts/ActivityFilters.vue';

const NONE = { object_type: '', object_id: 0, include_guests: false, action: '', actor: 0, channel: '', from: '', to: '', sort: 'desc', search: '' };

const mountFilters = (filters = {}, activities = []) => shallowMount(ActivityFilters, {
    props: {
        filters: { ...NONE, ...filters },
        activities,
        actions: { event: ['event/created'], guest: ['guest/created'] },
        channels: { admin: 'Admin' },
        actionLabel: s => s,
        objectTypeLabel: s => s,
    },
    global: { mocks: { $t: s => s, $requestServer: () => {} } },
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
});
