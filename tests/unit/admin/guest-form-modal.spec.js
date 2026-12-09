import { describe, it, expect } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import main from '@/mixins/main';
import GuestFormModal from '@/modules/events/parts/GuestFormModal.vue';

describe('GuestFormModal', () => {
    // A "*" typed into the label is a second string for translators and looks unlike every other form.
    it("marks its required fields with the form's own asterisk, on the right as in FluentCommunity", async () => {
        const wrapper = shallowMount(GuestFormModal, {
            props: { modelValue: true, eventId: 1, statuses: [] },
            global: { mixins: [main], renderStubDefaultSlot: true }
        });
        wrapper.vm.mode = 'wp_user';
        await wrapper.vm.$nextTick();

        const fields = wrapper.findAll('el-form-item-stub')
            .filter(item => item.attributes('label'))
            .map(item => [item.attributes('label'), item.attributes('required') === 'true']);

        expect(wrapper.find('el-form-stub').attributes('requireasteriskposition')).toBe('right');
        expect(fields).toEqual([
            ['WordPress User', true],
            ['Name', true],
            ['Email', true],
            ['Status', false]
        ]);
    });

    const modal = () => shallowMount(GuestFormModal, {
        props: { modelValue: true, eventId: 1, statuses: [] },
        global: { mixins: [main], renderStubDefaultSlot: true, mocks: { $requestServer: () => {} } },
        attachTo: document.body,
    });

    it('shows the two ways to add a guest as line tabs, the picked one selected and labelling the form', async () => {
        const wrapper = modal();
        const tabs = () => wrapper.findAll('[role="tab"]');

        expect(tabs().map(tab => [tab.text(), tab.attributes('aria-selected')])).toEqual([
            ['Enter Manually', 'true'],
            ['WordPress User', 'false'],
        ]);

        await tabs()[1].trigger('click');

        expect(wrapper.vm.mode).toBe('wp_user');
        expect(tabs()[1].attributes('aria-selected')).toBe('true');
        expect(tabs()[1].attributes('tabindex')).toBe('0');
        expect(wrapper.find('[role="tabpanel"]').attributes('aria-labelledby')).toBe('fe-guest-mode-wp_user');
        wrapper.unmount();
    });

    it('moves between the tabs with the arrow keys, wrapping at the ends', async () => {
        const wrapper = modal();
        const tabs = () => wrapper.findAll('[role="tab"]');

        await tabs()[0].trigger('keydown', { key: 'ArrowLeft' });
        expect(wrapper.vm.mode).toBe('wp_user');

        await tabs()[1].trigger('keydown', { key: 'ArrowRight' });
        expect(wrapper.vm.mode).toBe('manual');

        await tabs()[0].trigger('keydown', { key: 'End' });
        expect(wrapper.vm.mode).toBe('wp_user');
        wrapper.unmount();
    });
});
