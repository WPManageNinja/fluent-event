import { describe, it, expect, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import main from '@/mixins/main';
import GlobalSearch from '@/components/GlobalSearch.vue';
import SearchMark from '@/components/SearchMark.vue';

vi.mock('@/utils/http/Rest.js', () => ({
    default: { get: vi.fn(() => new Promise(() => {})), post: vi.fn(), put: vi.fn(), patch: vi.fn(), del: vi.fn() }
}));

const results = {
    events: [{ id: 120, title: 'Partner Conference', status: 'public', start_at_site: '2027-07-28 07:00:00', calendar: null }],
    guests: [{ id: 7, event_id: 138, name: 'Leila Owusu', email: 'lowusu@example.org', status: 'going', avatar: '', event_title: 'Mixer' }],
    calendars: [{ id: 27, title: 'Community', status: 'public', meta: {}, events_count: 3 }],
};

const mount = () => {
    const requests = [];
    const push = vi.fn();
    const wrapper = shallowMount(GlobalSearch, {
        global: {
            mixins: [main, { methods: { $requestServer(req) { requests.push(req); } } }],
            mocks: { $router: { push } },
        },
    });

    return { vm: wrapper.vm, requests, push };
};

describe('SearchMark', () => {
    const parts = (text, term) => shallowMount(SearchMark, { props: { text, term } }).vm.parts;

    it('marks every match, case-insensitively, keeping the original case', () => {
        expect(parts('Owusu and owusu', 'OWUSU')).toEqual([
            { text: 'Owusu', match: true },
            { text: ' and ', match: false },
            { text: 'owusu', match: true },
        ]);
    });

    it('treats the term as text, not a pattern', () => {
        expect(parts('50% off (today)', '(today)')).toEqual([
            { text: '50% off ', match: false },
            { text: '(today)', match: true },
        ]);
        expect(parts('a.b', '.')).toEqual([
            { text: 'a', match: false },
            { text: '.', match: true },
            { text: 'b', match: false },
        ]);
    });

    it('renders the text as is without a term', () => {
        expect(parts('Plain', '')).toEqual([{ text: 'Plain', match: false }]);
    });
});

describe('GlobalSearch', () => {
    it('shows an answer only for the term and kind still asked', async () => {
        const { vm, requests } = mount();
        vm.visible = true;
        vm.query = 'owu';
        vm.search();

        vm.query = 'owusu';
        requests[0].onSuccess(results);
        expect(vm.items).toHaveLength(0);
        expect(vm.stale).toBe(true);

        vm.search();
        requests[1].onSuccess(results);
        await vm.$nextTick();
        expect(vm.groups.map(group => group.key)).toEqual(['events', 'guests', 'calendars']);
        expect(vm.stale).toBe(false);
        expect(vm.activeIndex).toBe(0);
    });

    it('drops an answer that arrives after the dialog closed', () => {
        const { vm, requests } = mount();
        vm.visible = true;
        vm.query = 'owusu';
        vm.search();

        vm.visible = false;
        requests[0].onSuccess(results);
        expect(vm.items).toHaveLength(0);
    });

    it('wraps the keyboard highlight around the list', async () => {
        const { vm, requests } = mount();
        vm.visible = true;
        vm.query = 'a';
        vm.search();
        requests[0].onSuccess(results);
        await vm.$nextTick();

        vm.move(-1);
        expect(vm.activeIndex).toBe(2);
        vm.move(1);
        expect(vm.activeIndex).toBe(0);
    });

    it('picks a "/" filter with Enter', async () => {
        const { vm } = mount();
        vm.visible = true;
        vm.query = '/gu';
        vm.onInput();
        await vm.$nextTick();

        expect(vm.filteredScopes.map(scope => scope.key)).toEqual(['guests']);
        vm.onKeydown({ key: 'Enter', preventDefault() {} });

        expect(vm.scopeTag.key).toBe('guests');
        expect(vm.query).toBe('');
    });

    it('opens each kind on its own page, a guest on its event with their details', () => {
        const { vm, push } = mount();
        vm.visible = true;

        vm.open({ type: 'event', record: results.events[0] });
        vm.open({ type: 'guest', record: results.guests[0] });
        vm.open({ type: 'calendar', record: results.calendars[0] });

        expect(push.mock.calls.map(call => call[0])).toEqual([
            { name: 'event_detail', params: { id: 120 } },
            { name: 'event_detail', params: { id: 138 }, query: { tab: 'guests', guest: 7, search: 'lowusu@example.org' } },
            { name: 'calendar_detail', params: { id: 27 } },
        ]);
        expect(vm.visible).toBe(false);
    });

    it('opens on "/" outside a text field only', () => {
        const { vm } = mount();
        const press = target => vm.onShortcut({ key: '/', target, preventDefault() {} });

        press(document.createElement('input'));
        expect(vm.visible).toBe(false);

        press(document.body);
        expect(vm.visible).toBe(true);
    });
});
