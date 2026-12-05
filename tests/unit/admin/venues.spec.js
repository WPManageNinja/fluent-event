import { describe, it, expect, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import main from '@/mixins/main';
import Venues from '@/modules/venues/index.vue';
import VenueFormModal from '@/modules/venues/parts/VenueFormModal.vue';

vi.mock('@/utils/http/Rest.js', () => ({ default: { get: vi.fn() } }));

const kingsway = {
    id: 4,
    name: 'Kingsway Hall',
    address: '12 Kingsway',
    city: 'London',
    zip_code: 'WC2B 6XF',
    country: 'United Kingdom',
    map_url: 'https://maps.example.com/kingsway',
    full_address: '12 Kingsway, London WC2B 6XF, United Kingdom'
};

const page = (venues = [kingsway]) => {
    const requestServer = vi.fn(options => options.onSuccess?.({ venues: { data: venues, total: venues.length } }));
    const wrapper = shallowMount(Venues, {
        global: {
            mixins: [main, { methods: { $requestServer: requestServer, $changeTitle: vi.fn() } }],
            stubs: { transition: false }
        }
    });

    return { wrapper, vm: wrapper.vm, requestServer };
};

const modal = (venue = null) => {
    const requestServer = vi.fn();
    const wrapper = shallowMount(VenueFormModal, {
        props: { modelValue: true, venue },
        global: { mixins: [main, { methods: { $requestServer: requestServer } }] }
    });

    wrapper.vm.resetForm();

    return { wrapper, vm: wrapper.vm, requestServer };
};

describe('Venues page', () => {
    it('loads the first page and shows the full address from the server', () => {
        const { vm, requestServer } = page();

        expect(requestServer.mock.calls[0][0]).toMatchObject({ path: 'venues', payload: { search: '', page: 1, per_page: 20 } });
        expect(vm.rows[0].location).toBe('12 Kingsway, London WC2B 6XF, United Kingdom');
        expect(vm.rows[0].mapUrl).toBe('https://maps.example.com/kingsway');
    });

    it('drops a map link that is not http', () => {
        const { vm } = page([{ ...kingsway, map_url: 'javascript:alert(1)' }]);

        expect(vm.rows[0].mapUrl).toBe('');
    });

    it('shows a new venue by going back to the first unfiltered page', () => {
        const { vm, requestServer } = page();
        vm.pagination.current_page = 3;
        vm.query.search = 'hall';

        vm.onSaved({ ...kingsway, id: 99, name: 'Corner Barn' });

        expect(requestServer.mock.calls.at(-1)[0].payload).toMatchObject({ search: '', page: 1 });
    });

    it('reloads the current search after an edit, so a renamed venue can drop out of it', () => {
        const { vm, requestServer } = page();
        vm.pagination.current_page = 2;
        vm.query.search = 'kings';
        const calls = requestServer.mock.calls.length;

        vm.onSaved({ ...kingsway, name: 'Corner Barn' });

        expect(requestServer.mock.calls.length).toBe(calls + 1);
        expect(requestServer.mock.calls.at(-1)[0].payload).toMatchObject({ search: 'kings', page: 2 });
    });

    it('starts a search from the first page', () => {
        const { vm, requestServer } = page();
        vm.pagination.current_page = 3;
        vm.query.search = 'hall';

        vm.search();

        expect(requestServer.mock.calls.at(-1)[0].payload).toMatchObject({ search: 'hall', page: 1 });
    });

    it('offers add, edit and delete on every row', async () => {
        const { wrapper, vm } = page();
        await vm.$nextTick();

        expect(wrapper.find('.fe-page__actions').exists()).toBe(true);
        expect(wrapper.findAll('.fe-venues__row:not(.fe-venues__row--head) .fe-venues__actions')).toHaveLength(1);
    });
});

describe('VenueFormModal', () => {
    it('posts a new venue with every field', () => {
        const { vm, requestServer } = modal();
        Object.assign(vm.form, { name: 'Corner Café', address: '1 High Street', city: 'Leeds' });

        vm.save();

        expect(requestServer.mock.calls[0][0]).toMatchObject({
            method: 'post',
            path: 'venues',
            payload: { name: 'Corner Café', address: '1 High Street', city: 'Leeds', zip_code: '', country: '', map_url: '' }
        });
    });

    it('patches the venue being edited, starting from its saved fields', () => {
        const { vm, requestServer } = modal(kingsway);

        expect(vm.form).toEqual({
            name: 'Kingsway Hall',
            address: '12 Kingsway',
            city: 'London',
            zip_code: 'WC2B 6XF',
            country: 'United Kingdom',
            map_url: 'https://maps.example.com/kingsway'
        });

        vm.save();

        expect(requestServer.mock.calls[0][0]).toMatchObject({ method: 'patch', path: 'venues/4' });
    });
});
