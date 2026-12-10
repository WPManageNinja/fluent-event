import { describe, it, expect } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import main from '@/mixins/main';
import VenueSelect from '@/components/VenueSelect.vue';

const kingsway = { id: 4, name: 'Kingsway Hall', address: '12 Kingsway', city: 'London', zip_code: 'WC2B 6XF', country: 'United Kingdom', map_url: 'https://maps.example.com/k' };

const select = (modelValue = null) => shallowMount(VenueSelect, {
    props: { modelValue, venues: [kingsway], id: 'fe-test-venue' },
    global: { mixins: [main], stubs: { 'el-form-item': { template: '<div><slot /></div>' } } }
});

describe('VenueSelect', () => {
    it('knows the picked venue, and none for an id not in the list', () => {
        expect(select(4).vm.selected).toEqual(kingsway);
        expect(select(99).vm.selected).toBeNull();
    });

    it('emits null, not an empty string, once cleared', () => {
        const wrapper = select(4);

        wrapper.vm.pick('');

        expect(wrapper.emitted('update:modelValue')).toEqual([[null]]);
    });
});
