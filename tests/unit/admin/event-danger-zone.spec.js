import { describe, it, expect, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import EventDangerZone from '@/modules/events/parts/EventDangerZone.vue';

const zone = title => mount(EventDangerZone, {
    props: { event: { id: 9, title } },
    global: { mocks: { $confirm: vi.fn(() => new Promise(() => {})) } },
});


describe('EventDangerZone', () => {
    it('sets the title in bold inside the confirm sentence, with no markup from the translation', () => {
        const wrapper = zone('New <b>Member</b> Onboarding');
        const label = wrapper.find('.fe-danger-zone__label');

        expect(label.text()).toBe('Type "New <b>Member</b> Onboarding" to confirm (without quotes).');
        expect(label.find('.fe-danger-zone__subject').text()).toBe('New <b>Member</b> Onboarding');
        expect(label.find('b').exists()).toBe(false);
    });

    it('keeps Delete off until the title is typed exactly', async () => {
        const wrapper = zone('Onboarding');

        expect(wrapper.vm.canDelete).toBe(false);
        await wrapper.setData({ typedTitle: ' Onboarding ' });
        expect(wrapper.vm.canDelete).toBe(true);
    });

    it('asks to delete the event by its name, what goes with it in the message, on a red Delete', async () => {
        const wrapper = zone('New Member Onboarding');

        await wrapper.setData({ typedTitle: 'New Member Onboarding' });
        wrapper.vm.promptDelete();

        const [message, title, options] = wrapper.vm.$confirm.mock.calls[0];

        expect(title).toBe('Delete New Member Onboarding?');
        expect(message).toBe('The event and all of its data — guests and settings — are removed for good and cannot be undone.');
        expect(options).toMatchObject({ confirmButtonText: 'Delete', cancelButtonText: 'Cancel', confirmButtonClass: 'fe-confirm-delete' });
    });
});
