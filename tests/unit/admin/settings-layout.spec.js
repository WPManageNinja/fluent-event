import { describe, it, expect, beforeEach } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import main from '@/mixins/main';
import SettingsLayout from '@/modules/settings/index.vue';

const mount = () => shallowMount(SettingsLayout, {
    global: {
        mixins: [main],
        stubs: { RouterLink: true, RouterView: true, Teleport: true, transition: false },
    },
}).vm;

describe('Settings sidebar', () => {
    beforeEach(() => localStorage.clear());

    it('collapses to the rail and remembers it on the next visit', () => {
        const vm = mount();
        expect(vm.collapsed).toBe(false);
        expect(vm.toggleLabel).toBe('Collapse Sidebar');

        vm.toggleCollapse();

        expect(vm.collapsed).toBe(true);
        expect(vm.toggleLabel).toBe('Expand Sidebar');
        expect(mount().collapsed).toBe(true);
    });

    it('widens over the page only while collapsed and hovered', () => {
        const vm = mount();
        vm.hovered = true;
        expect(vm.flyout).toBe(false);

        vm.toggleCollapse();
        expect(vm.flyout).toBe(false);

        vm.hovered = true;
        expect(vm.flyout).toBe(true);
    });

    it('opens and closes the small-screen drawer', () => {
        const vm = mount();

        vm.openMenu();
        expect(vm.menuOpen).toBe(true);

        vm.closeMenu();
        expect(vm.menuOpen).toBe(false);
    });
});
