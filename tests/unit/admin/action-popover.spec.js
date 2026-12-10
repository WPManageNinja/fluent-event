import { describe, it, expect } from 'vitest';
import { h } from 'vue';
import { mount } from '@vue/test-utils';
import main from '@/mixins/main';
import ActionPopover from '@/components/ActionPopover.vue';

const escape = () => ({
    key: 'Escape',
    preventDefault() {},
    stopPropagation() {},
});

const popover = () => {
    const wrapper = mount(ActionPopover, {
        global: {
            mixins: [main],
            stubs: {
                ElPopover: { render() { return h('div', [this.$slots.reference?.(), this.$slots.default?.()]); } },
                ElButton: true,
                ElIcon: true,
            },
        },
    });
    wrapper.vm.visible = true;
    return wrapper;
};

// A form popover (the events filter) has no menu items, so Escape can't depend on one having focus.
describe('ActionPopover Escape', () => {
    it('closes the popover from anywhere inside it', () => {
        const wrapper = popover();

        wrapper.vm.onEscape(escape());

        expect(wrapper.vm.visible).toBe(false);
    });

    it('leaves the popover open while a dropdown inside it is open', () => {
        const wrapper = popover();
        const select = document.createElement('input');
        select.setAttribute('aria-expanded', 'true');
        wrapper.vm.$refs.menuRef.appendChild(select);

        wrapper.vm.onEscape(escape());

        expect(wrapper.vm.visible).toBe(true);
    });
});
