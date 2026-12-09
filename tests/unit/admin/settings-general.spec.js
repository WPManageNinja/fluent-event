import { describe, it, expect, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import main from '@/mixins/main';
import SettingsGeneral from '@/modules/settings/general.vue';

vi.mock('@/utils/http/Rest.js', () => ({
    default: { get: vi.fn(() => new Promise(() => {})), post: vi.fn(), put: vi.fn(), patch: vi.fn(), del: vi.fn() }
}));

const saved = { id: 10, title: 'Saved page', link: 'https://example.test/saved/', has_shortcode: false };
const listed = { id: 20, title: 'Listed page', link: 'https://example.test/listed/', has_shortcode: true };
const plain = { id: 30, title: 'Plain page', link: 'https://example.test/plain/', has_shortcode: false };

const page = () => {
    const requestServer = vi.fn();
    const wrapper = mount(SettingsGeneral, {
        global: {
            mixins: [main, { methods: { $requestServer: requestServer, $changeTitle: vi.fn() } }],
            stubs: {
                ElForm: { template: '<form><slot /></form>' },
                ElFormItem: { template: '<div><slot /></div>' },
                ElSelect: { name: 'ElSelect', emits: ['update:modelValue', 'visible-change'], template: '<div />' }
            }
        }
    });
    const respond = (path, response) => requestServer.mock.calls.filter(([options]) => options.path === path).pop()[0].onSuccess(response);

    respond('settings/general', {
        settings: { default_events_view: 'timeline', disable_event_view_switch: 'no', events_page_id: 10, event_slug: 'event' },
        pages: { events_page_id: saved }
    });
    // The mocked request leaves the loading flag to its caller.
    wrapper.vm.generalLoading = false;

    return { wrapper, respond, requestServer };
};

// Picking a page doesn't save it, so the hints under the select must follow the pick, not the saved page.
describe('SettingsGeneral page picker', () => {
    it('points Preview and the missing-block warning at the picked page', async () => {
        const { wrapper, respond } = page();
        await wrapper.vm.$nextTick();
        const select = wrapper.findComponent({ name: 'ElSelect' });
        const preview = () => wrapper.find('.fe-page-picker__help a');
        const warning = () => wrapper.find('.fe-page-picker__warning');

        expect(preview().attributes('href')).toBe(saved.link);
        expect(warning().exists()).toBe(true);

        select.vm.$emit('visible-change', true);
        respond('settings/pages', { pages: [saved, listed, plain] });
        select.vm.$emit('update:modelValue', listed.id);
        await wrapper.vm.$nextTick();

        expect(preview().attributes('href')).toBe(listed.link);
        expect(warning().exists()).toBe(false);

        select.vm.$emit('update:modelValue', plain.id);
        await wrapper.vm.$nextTick();

        expect(preview().attributes('href')).toBe(plain.link);
        expect(warning().exists()).toBe(true);

        select.vm.$emit('update:modelValue', undefined);
        await wrapper.vm.$nextTick();

        expect(preview().exists()).toBe(false);
        expect(warning().exists()).toBe(false);
    });
});

// One Save in the header: it sends only the parts edited since they loaded, so an untouched,
// incomplete email setup never blocks saving the general fields.
describe('SettingsGeneral header Save', () => {
    const email = { from_name: '', from_email: '', reply_to_name: '', reply_to_email: '', email_footer: '' };
    const posts = ({ requestServer }) => requestServer.mock.calls
        .map(([options]) => options)
        .filter(options => options.method === 'post');
    const loaded = () => {
        const loadedPage = page();
        loadedPage.respond('settings/email', { settings: { ...email } });

        return loadedPage;
    };

    it('saves the general fields when nothing changed, with a notice', () => {
        const view = loaded();
        const { wrapper } = view;

        wrapper.vm.saveSettings();

        expect(posts(view).map(options => [options.path, options.successNotify])).toEqual([['settings/general', true]]);
    });

    it('leaves the email settings out until they are edited', () => {
        const view = loaded();
        const { wrapper } = view;
        wrapper.vm.general.event_slug = 'events';

        wrapper.vm.saveSettings();

        expect(posts(view).map(options => options.path)).toEqual(['settings/general']);
    });

    it('saves only the email settings when only they changed', () => {
        const view = loaded();
        const { wrapper } = view;
        wrapper.vm.email.from_name = 'My Site';

        wrapper.vm.saveSettings();

        expect(posts(view).map(options => options.path)).toEqual(['settings/email']);
    });

    it('saves both in turn, with one notice at the end', () => {
        const view = loaded();
        const { wrapper } = view;
        wrapper.vm.general.event_slug = 'events';
        wrapper.vm.email.from_name = 'My Site';

        wrapper.vm.saveSettings();
        const [general] = posts(view);
        expect(general.successNotify).toBe(false);
        expect(posts(view)).toHaveLength(1);

        general.onSuccess({ settings: { ...wrapper.vm.general }, pages: { events_page_id: saved } });

        expect(posts(view).map(options => [options.path, options.successNotify])).toEqual([
            ['settings/general', false],
            ['settings/email', true],
        ]);
    });

    it('never sends a part that failed to load', () => {
        const view = page();
        const { wrapper } = view;
        wrapper.vm.emailError = 'Could not load.';
        wrapper.vm.general.event_slug = 'events';

        wrapper.vm.saveSettings();

        expect(posts(view).map(options => options.path)).toEqual(['settings/general']);
    });
});
