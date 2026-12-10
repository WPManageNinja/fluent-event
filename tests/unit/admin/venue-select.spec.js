import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import main from '@/mixins/main';
import VenueSelect from '@/components/VenueSelect.vue';

const kingsway = { id: 4, name: 'Kingsway Hall', address: '12 Kingsway', city: 'London', zip_code: 'WC2B 6XF', country: 'United Kingdom', map_url: 'https://maps.example.com/k' };

const select = (modelValue = null, venues = [kingsway]) => mount(VenueSelect, {
    props: { modelValue, venues, id: 'fe-test-venue' },
    global: { mixins: [main], stubs: { ElFormItem: { template: '<div><slot /></div>' }, ElSelect: true, ElOption: true } }
});

describe('VenueSelect', () => {
    it('knows the picked venue, and none for an id not in the list', () => {
        expect(select(4).vm.selected).toEqual(kingsway);
        expect(select(99).vm.selected).toBeNull();
    });

    it('previews the picked venue with a map link only for http(s) links', () => {
        expect(select().find('.fe-venue-preview').exists()).toBe(false);

        const preview = select(4).find('.fe-venue-preview');
        expect(preview.text()).toContain('Kingsway Hall');
        expect(preview.find('.fe-venue-preview__map').attributes('href')).toBe('https://maps.example.com/k');

        const unsafe = select(4, [{ ...kingsway, map_url: 'javascript:alert(1)' }]);
        expect(unsafe.find('.fe-venue-preview__map').exists()).toBe(false);
    });

    it('emits null, not an empty string, once cleared', () => {
        const wrapper = select(4);

        wrapper.vm.pick('');

        expect(wrapper.emitted('update:modelValue')).toEqual([[null]]);
    });
});
