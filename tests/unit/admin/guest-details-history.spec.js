import { describe, it, expect } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import GuestDetailsModal from '@/modules/events/parts/GuestDetailsModal.vue';

const mountModal = () => {
    const requests = [];
    const wrapper = shallowMount(GuestDetailsModal, {
        props: { modelValue: true, guest: { id: 7, event_id: 3, name: 'Lucas', email: 'l@example.com', status: 'going' } },
        global: { mocks: { $t: s => s, $formatDateTime: s => s, $requestServer: req => requests.push(req) } }
    });
    return { wrapper, requests };
};

const reopen = async wrapper => {
    await wrapper.setProps({ modelValue: false });
    await wrapper.setProps({ modelValue: true });
};

describe('GuestDetailsModal History', () => {
    // A reply from before a close and reopen of the same guest would show old rows and block the fresh read.
    it('ignores a History reply that lands after the same guest is opened again', async () => {
        const { wrapper, requests } = mountModal();
        wrapper.vm.loadHistory(['history']);
        expect(requests[0].path).toBe('events/3/guests/7/activities');
        await reopen(wrapper);

        requests[0].onSuccess({ activities: [{ id: 1 }] });
        expect(wrapper.vm.history).toBe(null);

        wrapper.vm.loadHistory(['history']);
        expect(requests).toHaveLength(2);
        requests[1].onSuccess({ activities: [{ id: 2 }] });
        expect(wrapper.vm.history).toEqual([{ id: 2 }]);
    });

    it('names where a row came from, and shows an unknown channel as it is', () => {
        const { wrapper } = mountModal();
        expect(['public', 'fcom', 'portal'].map(wrapper.vm.channelLabel)).toEqual(['Public Page', 'FluentCommunity', 'portal']);
    });

    it('drops the error once a retry brings the rows', () => {
        const { wrapper, requests } = mountModal();
        wrapper.vm.loadHistory(['history']);
        requests[0].onError({ message: 'Server broke' });
        expect(wrapper.vm.historyError).toBe('Server broke');

        wrapper.vm.fetchHistory();
        requests[1].onSuccess({ activities: [{ id: 1 }] });

        expect(wrapper.vm.historyError).toBe('');
        expect(wrapper.vm.history).toEqual([{ id: 1 }]);
    });
});
