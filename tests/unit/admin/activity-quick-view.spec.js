import { describe, it, expect } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import ActivityQuickView from '@/modules/activity/parts/ActivityQuickView.vue';

describe('ActivityQuickView', () => {
    // The editor keeps a description's edge space as "&#x20;", which read as junk in the drawer.
    it('shows a description edge space as a space, not its markdown escape', () => {
        const wrapper = shallowMount(ActivityQuickView, {
            props: { modelValue: false, actionLabel: s => s, actorLabel: s => s, objectTypeLabel: s => s, channels: {} },
            global: { mocks: { $t: s => s, $formatDateTime: s => s, $requestServer: () => {} } }
        });

        expect(wrapper.vm.displayValue('description_md', 'Test description&#x20;')).toBe('Test description');
        expect(wrapper.vm.displayValue('description_md', '**Bring**&#x20;a tripod')).toBe('**Bring** a tripod');
    });
});
