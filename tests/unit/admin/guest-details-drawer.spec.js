import { describe, it, expect } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import GuestDetailsDrawer from '@/modules/events/parts/GuestDetailsDrawer.vue';
import EventGuests from '@/modules/events/parts/EventGuests.vue';

const lucas = { id: 7, event_id: 3, name: 'Lucas', status: 'going', updated_at: 'a' };
const mountDrawer = () => {
    const requests = [];
    const wrapper = shallowMount(GuestDetailsDrawer, {
        props: { modelValue: true, guest: lucas },
        global: { stubs: { Drawer: { template: '<div><slot /></div>' } }, mocks: { $t: s => s, $formatDateTime: s => s, $guestSourceLabel: s => s, $requestServer: req => requests.push(req) } }
    });
    return { wrapper, requests };
};

describe('GuestDetailsDrawer timeline', () => {
    it('ignores a reply for the guest left behind', async () => {
        const { wrapper, requests } = mountDrawer();
        expect(requests[0].path).toBe('events/3/guests/7/activities');

        await wrapper.setProps({ guest: { ...lucas, id: 8 } });
        requests[1].onSuccess({ activities: [{ id: 2 }] });
        requests[0].onSuccess({ activities: [{ id: 1 }] });

        expect(wrapper.vm.history).toEqual([{ id: 2 }]);
    });

    it('reads again after a status change, keeping the rows on screen meanwhile', async () => {
        const { wrapper, requests } = mountDrawer();
        requests[0].onSuccess({ activities: [{ id: 1 }] });

        await wrapper.setProps({ guest: { ...lucas, status: 'cancelled' } });

        expect(requests).toHaveLength(2);
        expect(wrapper.vm.history).toEqual([{ id: 1 }]);
    });

    it('reads fresh when the same guest is opened again', async () => {
        const { wrapper, requests } = mountDrawer();
        requests[0].onSuccess({ activities: [{ id: 1 }] });

        await wrapper.setProps({ modelValue: false });
        expect(requests).toHaveLength(1);
        await wrapper.setProps({ modelValue: true });

        expect(requests).toHaveLength(2);
        expect(wrapper.vm.history).toBe(null);
    });

    it('drops the error once a retry brings the rows', () => {
        const { wrapper, requests } = mountDrawer();
        requests[0].onError({ message: 'Server broke' });
        expect(wrapper.vm.historyError).toBe('Server broke');

        wrapper.vm.fetchHistory();
        requests[1].onSuccess({ activities: [{ id: 1 }] });

        expect(wrapper.vm.historyError).toBe('');
        expect(wrapper.vm.history).toEqual([{ id: 1 }]);
    });
});

describe('GuestDetailsDrawer profile link', () => {
    it('links a guest with a WordPress account only', async () => {
        const { wrapper } = mountDrawer();
        const link = () => wrapper.find('.fe-guest-details__profile');
        expect(link().exists()).toBe(false);

        await wrapper.setProps({ guest: { ...lucas, user_id: 12 } });
        expect(link().attributes('href')).toBe('user-edit.php?user_id=12');
    });
});

describe('EventGuests row click', () => {
    const click = (inside, selection = '') => {
        let opened = false;
        window.getSelection = () => ({ toString: () => selection });
        EventGuests.methods.onRowClick.call(
            { openDetails: () => { opened = true; } },
            { target: { closest: selector => (selector === inside ? {} : null) } },
            lucas
        );
        return opened;
    };

    it('opens the drawer, but not from a control or while selecting text', () => {
        expect(click(null)).toBe(true);
        expect(click('[data-row-control]')).toBe(false);
        expect(click(null, 'lucas@example.com')).toBe(false);
    });

    it('opens from the name even while other text on the page is selected', () => {
        expect(click('button', 'lucas@example.com')).toBe(true);
    });
});
