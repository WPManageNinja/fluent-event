import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { shallowMount, flushPromises } from '@vue/test-utils';
import { ElNotification } from 'element-plus';
import main from '@/mixins/main';
import Rest from '@/utils/http/Rest.js';
import ResponseProxyItr from '@/utils/http/ResponseProxyItr';
import CreateOrUpdateEvent from '@/modules/events/CreateOrUpdateEvent.vue';

vi.mock('element-plus', async () => ({ ...(await vi.importActual('element-plus')), ElNotification: vi.fn() }));

vi.mock('@/utils/http/Rest.js', () => ({
    default: { get: vi.fn(() => new Promise(() => {})), post: vi.fn(), patch: vi.fn() }
}));

const form = ({ params = {}, query = {}, renderSlots = false } = {}) => {
    const requestServer = vi.fn();
    const router = { push: vi.fn(), back: vi.fn() };
    const wrapper = shallowMount(CreateOrUpdateEvent, {
        global: {
            mixins: [main, { methods: { $requestServer: requestServer, $changeTitle: vi.fn() } }],
            // Renders inside the page's <transition>, for a spec that looks at the markup.
            renderStubDefaultSlot: renderSlots,
            mocks: { $route: { params, query }, $router: router }
        }
    });

    return { wrapper, vm: wrapper.vm, requestServer, router, request: (path) => requestServer.mock.calls.find(([req]) => req.path === path)?.[0] };
};

const filled = (vm, values = {}) => Object.assign(vm.event, {
    title: 'Community meetup',
    calendar_id: 3,
    start_date: '2026-10-20',
    start_time: '18:00',
    end_date: '2026-10-20',
    end_time: '20:00',
    venue_type: 'offline',
    online_meeting_url: '',
    ...values
});

beforeEach(() => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date('2026-10-14T09:20:00Z'));
});

afterEach(() => {
    vi.useRealTimers();
});

describe('CreateOrUpdateEvent', () => {
    describe('a new event', () => {
        it('starts at the next full hour and runs for an hour', () => {
            const { vm } = form();

            expect(vm.event).toMatchObject({
                start_date: '2026-10-14',
                start_time: '10:00',
                end_date: '2026-10-14',
                end_time: '11:00'
            });
        });

        it("defaults to a public open-registration event in the browser's timezone, not the site's", () => {
            window.fluentEventAdmin.timezone = 'Mars/Olympus_Mons';
            const { vm } = form();

            expect(vm.event).toMatchObject({
                status: 'public',
                entry_type: 'open',
                show_guest_count: 'yes',
                timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
            });
        });

        it('preselects the calendar named in the URL', () => {
            const { vm, request } = form({ query: { calendar_id: '3' } });

            request('calendars/options').onSuccess({ calendars: [{ id: 2 }, { id: 3 }] });

            expect(vm.event.calendar_id).toBe(3);
        });

        it('falls back to the first calendar when the URL names none or a missing one', () => {
            const { vm, request } = form({ query: { calendar_id: '99' } });

            request('calendars/options').onSuccess({ calendars: [{ id: 2 }, { id: 3 }] });

            expect(vm.event.calendar_id).toBe(2);
        });
    });

    describe('editing', () => {
        it('loads the stored event into the form', () => {
            const { vm, request } = form({ params: { id: '12' } });

            request('events/12').onSuccess({
                event: {
                    calendar_id: 3,
                    status: 'private',
                    title: 'Book club',
                    description: '<p>Chapter 4</p>',
                    start_at_local: '2026-11-02 19:30:00',
                    end_at_local: '2026-11-02 21:00:00',
                    timezone: 'Europe/Berlin',
                    venue_type: 'online',
                    meta: { online_meeting_url: 'https://meet.example.test/x', entry_type: 'open', show_guest_count: 'no', description_md: 'Chapter **4**' }
                }
            });

            expect(vm.event).toMatchObject({
                description_md: 'Chapter **4**',
                calendar_id: 3,
                status: 'private',
                start_date: '2026-11-02',
                start_time: '19:30',
                end_time: '21:00',
                timezone: 'Europe/Berlin',
                online_meeting_url: 'https://meet.example.test/x',
                entry_type: 'open',
                show_guest_count: 'no'
            });
        });

        it('keeps the stored calendar instead of preselecting one', () => {
            const { vm, request } = form({ params: { id: '12' }, query: { calendar_id: '2' } });
            vm.event.calendar_id = 3;

            request('calendars/options').onSuccess({ calendars: [{ id: 2 }, { id: 3 }] });

            expect(vm.event.calendar_id).toBe(3);
        });
    });

    describe('cloning', () => {
        const source = {
            id: 12,
            calendar_id: 3,
            status: 'private',
            title: 'Book club',
            start_at_local: '2026-11-02 19:30:00',
            end_at_local: '2026-11-02 21:00:00',
            timezone: 'Europe/Berlin',
            venue_type: 'offline',
            meta: { venue: 'Library', entry_type: 'open', capacity: 20, show_spots_left: 'yes', description_md: 'Chapter **4**' }
        };

        it('prefills the create form from the event named in ?clone=, loaded by its slug', () => {
            const { vm, request } = form({ query: { clone: 'book-club' } });
            const load = request('events/by-slug');

            expect(load.payload).toEqual({ slug: 'book-club' });
            // A wrong slug is not the 404 page for the create form.
            expect(load.notFoundPage).toBe(false);

            load.onSuccess({ event: source });

            expect(vm.isEditing).toBe(false);
            expect(vm.event).toMatchObject({ calendar_id: 3, status: 'private', title: 'Book club', start_date: '2026-11-02', start_time: '19:30', venue: 'Library', entry_type: 'open', capacity: 20, description_md: 'Chapter **4**' });
        });

        it('falls back to open registration when the source has no entry type saved', () => {
            const { vm, request } = form({ query: { clone: 'book-club' } });
            request('events/by-slug').onSuccess({ event: { ...source, meta: { ...source.meta, entry_type: '' } } });

            expect(vm.event.entry_type).toBe('open');
        });

        it("keeps the source's calendar when the calendars load", () => {
            const { vm, request } = form({ query: { clone: 'book-club', calendar_id: '2' } });
            request('events/by-slug').onSuccess({ event: source });

            request('calendars/options').onSuccess({ calendars: [{ id: 2 }, { id: 3 }] });

            expect(vm.event.calendar_id).toBe(3);
        });

        // The create form stays usable: no blocking error panel, a toast says why, and a calendar is picked.
        it('leaves a blank create form when the source cannot be loaded', () => {
            const { vm, request } = form({ query: { clone: 'gone' } });
            const load = request('events/by-slug');
            vm.$handleError = vi.fn();

            expect(load.errorState).toBe(null);

            load.onError({ status: 404, message: 'This event is not available.' });
            request('calendars/options').onSuccess({ calendars: [{ id: 2 }, { id: 3 }] });

            expect(vm.$handleError).toHaveBeenCalledWith('The event to clone was not found.');
            expect(vm.error).toBe('');
            expect(vm.event.title).toBe('');
            expect(vm.event.calendar_id).toBe(2);
        });

        it('creates a new event instead of changing the source', () => {
            const { vm, request, requestServer } = form({ query: { clone: 'book-club' } });
            request('events/by-slug').onSuccess({ event: source });

            vm.saveEvent();
            const save = requestServer.mock.calls.at(-1)[0];

            expect(save).toMatchObject({ method: 'post', path: 'events' });
            expect(save.payload).toMatchObject({ title: 'Book club', calendar_id: 3, start_at: '2026-11-02 19:30:00' });
        });

        it("moves to the new copy's edit page after creating it, even when opened from the source", () => {
            window.history.replaceState({ back: '/events/7' }, '');
            const { vm, request, requestServer, router } = form({ query: { clone: 'book-club' } });
            request('events/by-slug').onSuccess({ event: source });

            vm.saveEvent();
            requestServer.mock.calls.at(-1)[0].onSuccess({ event: { id: 56 } });
            window.history.replaceState(null, '');

            expect(router.push).toHaveBeenCalledWith({ name: 'event_edit', params: { id: 56 } });
            expect(router.back).not.toHaveBeenCalled();
        });
    });

    describe('dates', () => {
        it('pulls the end date forward when the start moves past it', () => {
            const { vm } = form();
            filled(vm, { start_date: '2026-10-25' });

            vm.syncEndDate();

            expect(vm.event.end_date).toBe('2026-10-25');
        });
    });

    describe('description images', () => {
        afterEach(() => {
            delete window.wp;
        });

        it('upload to the media library and hand back the URL', async () => {
            window.wp = { apiFetch: vi.fn(() => Promise.resolve({ id: 9, source_url: 'https://example.test/uploads/walk.png' })) };
            const { vm } = form();
            const file = new File(['x'], 'walk.png', { type: 'image/png' });

            await expect(vm.uploadImage(file)).resolves.toBe('https://example.test/uploads/walk.png');

            const request = window.wp.apiFetch.mock.calls[0][0];
            expect(request).toMatchObject({ path: '/wp/v2/media', method: 'POST' });
            expect(request.body.get('file')).toBe(file);
        });

        it("show WordPress's reason when an upload is refused", async () => {
            window.wp = { apiFetch: vi.fn(() => Promise.reject({ code: 'rest_upload_sideload_error', message: 'Sorry, you are not allowed to upload this file type.' })) };
            const { vm } = form();

            await expect(vm.uploadImage(new File(['x'], 'a.exe'))).rejects.toMatchObject({ code: 'rest_upload_sideload_error' });
            expect(ElNotification).toHaveBeenCalledWith(expect.objectContaining({ type: 'error', message: 'Sorry, you are not allowed to upload this file type.' }));
        });
    });

    describe('saving', () => {
        it('posts a new event with full timestamps, then moves to its edit page', () => {
            const { vm, router, request } = form();
            filled(vm);

            vm.saveEvent();
            const save = request('events');

            expect(save.method).toBe('post');
            expect(save.payload).toMatchObject({ start_at: '2026-10-20 18:00:00', end_at: '2026-10-20 20:00:00', calendar_id: 3 });
            // The markdown only; the server renders the HTML from it.
            expect(save.payload).not.toHaveProperty('description');
            expect(save.payload).toHaveProperty('description_md', '');

            save.onSuccess({ event: { id: 55 } });
            expect(router.push).toHaveBeenCalledWith({ name: 'event_edit', params: { id: 55 } });
        });

        it('patches an existing event in place', () => {
            const { vm, router, requestServer } = form({ params: { id: '12' } });
            filled(vm);

            vm.saveEvent();
            const save = requestServer.mock.calls.at(-1)[0];

            expect(save).toMatchObject({ method: 'patch', path: 'events/12' });

            save.onSuccess({ message: 'Event has been successfully updated', event: { id: 12 } });
            expect(router.push).not.toHaveBeenCalled();
            // FluentCart's toast: a success at the top right, gone after 2s.
            expect(ElNotification).toHaveBeenLastCalledWith(expect.objectContaining({
                type: 'success', message: 'Event has been successfully updated', position: 'top-right', duration: 2000,
            }));
        });

        it('saves from the bar\'s button as from the shortcut: the click is not taken for a destination', async () => {
            const { vm, wrapper, requestServer, router } = form({ params: { id: '12' }, renderSlots: true });
            filled(vm);

            await wrapper.find('.fe-save-bar__save').trigger('click');
            requestServer.mock.calls.filter(([req]) => req.method === 'patch').at(-1)[0].onSuccess({ event: { id: 12 } });

            expect(router.push).not.toHaveBeenCalled();
            expect(vm.savedPayload).toBe(JSON.stringify(vm.payload));
            wrapper.unmount();
        });

        it('stays on the edit page after an update, what it shows now the saved values', () => {
            const { vm, router, requestServer } = form({ params: { id: '12' } });
            filled(vm);

            vm.saveEvent();
            requestServer.mock.calls.at(-1)[0].onSuccess({ event: { id: 12 } });

            expect(router.push).not.toHaveBeenCalled();
            expect(router.back).not.toHaveBeenCalled();
            expect(vm.savedPayload).toBe(JSON.stringify(vm.payload));
            expect(vm.savedEvent).toEqual(vm.event);
        });

        it('leaves every check to the server', () => {
            const { vm, request } = form();
            filled(vm, { title: '', calendar_id: null, end_time: '17:00', venue_type: 'online' });

            vm.saveEvent();

            expect(request('events').payload).toMatchObject({ title: '', calendar_id: null, end_at: '2026-10-20 17:00:00' });
        });

        it('sends an emptied capacity as 0, the unlimited value', () => {
            const { vm, request } = form();
            filled(vm, { capacity: null });

            vm.saveEvent();

            expect(request('events').payload.capacity).toBe(0);
        });

        it('sends a one-off venue with its city, ZIP code, country and map link', () => {
            const { vm, request } = form();
            filled(vm, { venue: 'Corner Café', address: '1 High Street', city: 'Leeds', zip_code: 'LS1', country: 'United Kingdom', map_url: 'https://maps.example.com/c' });

            vm.saveEvent();

            expect(request('events').payload).toMatchObject({
                venue_id: null,
                venue: 'Corner Café',
                address: '1 High Street',
                city: 'Leeds',
                zip_code: 'LS1',
                country: 'United Kingdom',
                map_url: 'https://maps.example.com/c'
            });
        });

        it('opens on the saved-venue picker, and sends typed fields only from New Venue', () => {
            const { vm, request, requestServer } = form();
            vm.venues = [{ id: 4, name: 'Kingsway Hall', address: '12 Kingsway' }];
            expect(vm.venueSource).toBe('saved');

            filled(vm, { venue_source: 'new', venue_id: 4, venue: 'Mill Hall', address: '7 Mill Lane' });
            vm.saveEvent();
            expect(request('events').payload).toMatchObject({ venue_source: 'new', venue_id: null, venue: 'Mill Hall' });

            vm.event.venue_source = 'saved';
            vm.saveEvent();
            expect(requestServer.mock.calls.at(-1)[0].payload).toMatchObject({ venue_source: 'saved', venue_id: 4 });
        });

        it('falls back to New Venue once the list loads empty', () => {
            const { vm } = form();
            expect(vm.venueSource).toBe('saved');

            vm.venuesLoaded = true;
            expect(vm.venueSource).toBe('new');
        });

        it('falls back to New Venue when the venue list fails to load, but keeps a linked one', () => {
            const { vm, request } = form();
            request('venues/options').onError?.({ message: 'Server error' });
            expect(vm.venueSource).toBe('new');

            filled(vm, { venue_source: 'saved', venue_id: 4 });
            expect(vm.venueSource).toBe('saved');
        });

        it('keeps a linked venue when the venue list did not load', () => {
            const { vm, request } = form();
            filled(vm, { venue_source: 'saved', venue_id: 4 });

            vm.saveEvent();

            expect(request('events').payload).toMatchObject({ venue_source: 'saved', venue_id: 4 });
        });

        it('opens an old event on New Venue with its details', () => {
            const { vm, requestServer } = form({ params: { id: 7 } });
            vm.event = vm.initForm({ venue_type: 'offline', meta: { venue: 'Old Hall', address: '1 Road', city: 'Leeds' } });
            filled(vm, {});
            vm.venuesLoaded = true;
            vm.venues = [{ id: 4, name: 'Kingsway Hall', address: '12 Kingsway' }];

            expect(vm.venueSource).toBe('new');
            expect(vm.event).toMatchObject({ venue: 'Old Hall', address: '1 Road', city: 'Leeds' });

            // The server decides whether untouched details stay on the event.
            vm.saveEvent();
            expect(requestServer.mock.calls.at(-1)[0].payload).toMatchObject({ venue_source: 'new', venue_id: null, venue: 'Old Hall', address: '1 Road' });
        });

        it('loads the saved venues for the picker', () => {
            expect(form().request('venues/options')).toMatchObject({ loadingState: null, errorState: null });
        });

        it('sends the picked saved venue, and none once it is cleared or gone from the list', () => {
            const { vm, request, requestServer } = form();
            vm.venues = [{ id: 4, name: 'Kingsway Hall', address: '12 Kingsway' }];
            filled(vm, { venue_id: 4 });

            vm.saveEvent();
            expect(request('events').payload).toMatchObject({ venue_id: 4 });

            vm.event.venue_id = null;
            vm.saveEvent();
            expect(requestServer.mock.calls.at(-1)[0].payload).toMatchObject({ venue_id: null });

            vm.venues = [];
            vm.venuesLoaded = true;
            vm.event.venue_id = 4;
            vm.saveEvent();
            expect(requestServer.mock.calls.at(-1)[0].payload).toMatchObject({ venue_id: null });
        });

        describe('when the server rejects it', () => {
            // The real $requestServer and form items, so the toast comes from the path the page takes.
            const rejected = async (status, responseJSON) => {
                ElNotification.mockClear();
                Rest.post.mockRejectedValueOnce(new ResponseProxyItr({ status, responseJSON }));
                const wrapper = shallowMount(CreateOrUpdateEvent, {
                    global: {
                        stubs: {
                            transition: false, ElForm: false, ElFormItem: false,
                            // The real calendar load renders the form, and create mode focuses the title.
                            ElInput: { template: '<input />', methods: { focus: vi.fn() } }
                        },
                        mixins: [main, { methods: { $changeTitle: vi.fn() } }],
                        mocks: { $route: { params: {}, query: {} }, $router: { push: vi.fn() } }
                    }
                });
                filled(wrapper.vm);

                wrapper.vm.saveEvent();
                await flushPromises();

                return { calls: ElNotification.mock.calls, wrapper };
            };

            it('toasts every validation message instead of marking fields', async () => {
                const { calls, wrapper } = await rejected(422, {
                    title: { required: 'Event title is required.' },
                    end_at: { after: 'End must be after the start.' }
                });

                expect(calls).toHaveLength(1);
                expect(calls[0][0]).toMatchObject({ type: 'error', message: 'Event title is required. End must be after the start.' });
                expect(wrapper.find('[data-field="title"]').exists()).toBe(true);
                expect(wrapper.findAll('.is-error')).toHaveLength(0);
            });

            it.each([
                [404, { message: 'No query results for model [Event] 12' }],
                [403, { code: 'rest_forbidden', message: 'Sorry, you are not allowed to do that.', data: { status: 403 } }],
                [422, { code: 'event_post_update_failed', message: 'The event could not be saved. Please try again.', data: [] }]
            ])('toasts the server message for a %i that is not a validation error', async (status, responseJSON) => {
                const { calls } = await rejected(status, responseJSON);

                expect(calls.at(-1)[0].message).toBe(responseJSON.message);
            });
        });
    });

    // FluentCart's save bar: it shows once the form differs from how it loaded, and Ctrl/Cmd+S saves.
    describe('save bar', () => {
        const stored = {
            calendar_id: 3, status: 'public', title: 'Book club', start_at_local: '2026-11-02 19:30:00',
            end_at_local: '2026-11-02 21:00:00', timezone: 'Europe/Berlin', venue_type: 'online', meta: { entry_type: 'open' },
        };
        // The calendars and the event both in, and the baseline taken on the tick after.
        const loaded = async (options, event) => {
            const page = form(options);

            page.request('calendars/options').onSuccess({ calendars: [{ id: 3, title: 'Main' }] });
            if (event) {
                page.request(options.params?.id ? `events/${options.params.id}` : 'events/by-slug').onSuccess({ event });
            }
            await page.vm.$nextTick();
            await page.vm.$nextTick();

            return page;
        };
        const pressSave = () => {
            const press = new KeyboardEvent('keydown', { key: 's', metaKey: true, cancelable: true });
            document.dispatchEvent(press);

            return press;
        };

        it('stays hidden on a loaded event, shows once it changes, and hides again when the change is undone', async () => {
            const { vm, wrapper } = await loaded({ params: { id: '12' }, renderSlots: true }, stored);

            expect(vm.showSaveBar).toBe(false);
            expect(wrapper.find('.fe-save-bar').attributes('inert')).toBe('');

            vm.event.title = 'Book club, part 2';
            await vm.$nextTick();
            expect(vm.showSaveBar).toBe(true);
            expect(wrapper.find('.fe-save-bar').classes()).toContain('fe-save-bar--active');
            expect(wrapper.find('.fe-save-bar').attributes('inert')).toBeUndefined();

            vm.event.title = 'Book club';
            expect(vm.showSaveBar).toBe(false);
            wrapper.unmount();
        });

        it('shows on a new event once something is entered, and from the start on a clone', async () => {
            const blank = await loaded({});
            expect(blank.vm.showSaveBar).toBe(false);
            blank.vm.event.title = 'Meetup';
            expect(blank.vm.showSaveBar).toBe(true);
            blank.wrapper.unmount();

            const clone = await loaded({ query: { clone: 'book-club' } }, { ...stored, id: 12 });
            expect(clone.vm.showSaveBar).toBe(true);
            clone.wrapper.unmount();
        });

        it('saves on Ctrl/Cmd+S when there are changes, and never opens the browser save', async () => {
            const { vm, wrapper, requestServer } = await loaded({ params: { id: '12' } }, stored);
            const saves = () => requestServer.mock.calls.filter(([req]) => req.method === 'patch').length;

            expect(pressSave().defaultPrevented).toBe(true);
            expect(saves()).toBe(0);

            vm.event.title = 'Renamed';
            pressSave();
            expect(saves()).toBe(1);

            wrapper.unmount();
            pressSave();
            expect(saves()).toBe(1);
        });

        it('puts the form back as it loaded on Discard, sending nothing, and the bar goes', async () => {
            const { vm, wrapper, requestServer } = await loaded({ params: { id: '12' }, renderSlots: true }, stored);
            const calls = requestServer.mock.calls.length;
            const editor = vm.editorKey;

            vm.event.title = 'Renamed';
            vm.event.capacity = 99;
            expect(vm.showSaveBar).toBe(true);

            vm.discardChanges();

            expect(vm.event.title).toBe('Book club');
            expect(vm.event.capacity).not.toBe(99);
            expect(vm.showSaveBar).toBe(false);
            expect(vm.editorKey).toBe(editor + 1);
            expect(requestServer.mock.calls.length).toBe(calls);
            wrapper.unmount();
        });

        it('takes a clone back to the copy it began as, and then counts it unchanged', async () => {
            const { vm, wrapper } = await loaded({ query: { clone: 'book-club' } }, { ...stored, id: 12 });

            vm.event.title = 'Book club, again';
            vm.discardChanges();

            expect(vm.event.title).toBe('Book club');
            expect(vm.showSaveBar).toBe(false);
            wrapper.unmount();
        });

        it('leaves a save on its way alone', async () => {
            const { vm, wrapper } = await loaded({ params: { id: '12' } }, stored);

            vm.event.title = 'Renamed';
            vm.saving = true;
            vm.discardChanges();

            expect(vm.event.title).toBe('Renamed');
            wrapper.unmount();
        });

        it('reloads the stored event after an update, as FluentCart does, unless something was typed since', async () => {
            const { vm, wrapper, requestServer } = await loaded({ params: { id: '12' } }, stored);
            const reloads = () => requestServer.mock.calls.filter(([req]) => req.path === 'events/12' && !req.method);
            const before = reloads().length;

            vm.event.title = '  Book club, renamed  ';
            vm.saveEvent();
            requestServer.mock.calls.filter(([req]) => req.method === 'patch').at(-1)[0].onSuccess({ event: { id: 12 } });

            expect(reloads()).toHaveLength(before + 1);
            reloads().at(-1)[0].onSuccess({ event: { ...stored, title: 'Book club, renamed' } });

            expect(vm.event.title).toBe('Book club, renamed');
            expect(vm.showSaveBar).toBe(false);

            // Typed again before the reload answered: the new edit stays.
            vm.event.title = 'Edited meanwhile';
            vm.saveEvent();
            requestServer.mock.calls.filter(([req]) => req.method === 'patch').at(-1)[0].onSuccess({ event: { id: 12 } });
            vm.event.title = 'Typed after the save';
            reloads().at(-1)[0].onSuccess({ event: { ...stored, title: 'Edited meanwhile' } });

            expect(vm.event.title).toBe('Typed after the save');
            wrapper.unmount();
        });

        it('sends one save at a time', async () => {
            const { vm, wrapper, requestServer } = await loaded({ params: { id: '12' } }, stored);

            vm.saving = true;
            vm.saveEvent();

            expect(requestServer.mock.calls.filter(([req]) => req.method === 'patch')).toHaveLength(0);
            wrapper.unmount();
        });
    });

    // Leaving with unsaved changes asks first: save and go, discard and go, or stay.
    describe('leaving with unsaved changes', () => {
        const stored = {
            calendar_id: 3, status: 'public', title: 'Book club', start_at_local: '2026-11-02 19:30:00',
            end_at_local: '2026-11-02 21:00:00', timezone: 'Europe/Berlin', venue_type: 'online', meta: { entry_type: 'open' },
        };
        const editing = async () => {
            const page = form({ params: { id: '12' } });

            page.request('calendars/options').onSuccess({ calendars: [{ id: 3, title: 'Main' }] });
            page.request('events/12').onSuccess({ event: stored });
            await page.vm.$nextTick();
            await page.vm.$nextTick();
            page.router.push.mockReturnValue(Promise.resolve());

            return page;
        };
        const to = { fullPath: '/events', name: 'events' };
        const saveCall = requestServer => requestServer.mock.calls.find(([req]) => req.method === 'patch')?.[0];

        it('lets the admin go when nothing has changed', async () => {
            const { vm, wrapper } = await editing();

            expect(CreateOrUpdateEvent.beforeRouteLeave.call(vm, to)).toBe(true);
            expect(vm.leaveDialog).toBe(false);
            wrapper.unmount();
        });

        it('holds the way out and asks, with the destination kept, when the form has changes', async () => {
            const { vm, wrapper } = await editing();

            vm.event.title = 'Renamed';

            expect(CreateOrUpdateEvent.beforeRouteLeave.call(vm, to)).toBe(false);
            expect(CreateOrUpdateEvent.beforeRouteUpdate.call(vm, to)).toBe(false);
            expect(vm.leaveDialog).toBe(true);
            expect(vm.pendingRoute).toEqual(to);
            wrapper.unmount();
        });

        it('saves, then goes where the admin was headed; a failed save stays, edits intact', async () => {
            const { vm, wrapper, requestServer, router } = await editing();

            vm.event.title = 'Renamed';
            CreateOrUpdateEvent.beforeRouteLeave.call(vm, to);
            vm.saveAndLeave();
            saveCall(requestServer).onError(new Error('nope'));

            expect(router.push).not.toHaveBeenCalled();
            expect(vm.leaveDialog).toBe(false);
            expect(vm.event.title).toBe('Renamed');

            CreateOrUpdateEvent.beforeRouteLeave.call(vm, to);
            vm.saveAndLeave();
            requestServer.mock.calls.filter(([req]) => req.method === 'patch').at(-1)[0].onSuccess({ event: { id: 12 } });

            expect(router.push).toHaveBeenCalledWith('/events');
            expect(vm.leaveApproved).toBe(true);
            wrapper.unmount();
        });

        it('discards, then goes, sending nothing', async () => {
            const { vm, wrapper, requestServer, router } = await editing();

            vm.event.title = 'Renamed';
            CreateOrUpdateEvent.beforeRouteLeave.call(vm, to);
            vm.discardAndLeave();

            expect(vm.event.title).toBe('Book club');
            expect(saveCall(requestServer)).toBeUndefined();
            expect(router.push).toHaveBeenCalledWith('/events');
            wrapper.unmount();
        });

        it('has the browser warn on a reload or a closed tab only while there are changes', async () => {
            const { vm, wrapper } = await editing();
            const remove = vi.spyOn(window, 'removeEventListener');
            // This form's own handler, as other forms in this file are still mounted on the same window.
            const unload = () => {
                const event = new Event('beforeunload', { cancelable: true });
                vm.onBeforeUnload(event);

                return event.defaultPrevented;
            };

            expect(unload()).toBe(false);
            vm.event.title = 'Renamed';
            expect(unload()).toBe(true);

            wrapper.unmount();
            expect(remove).toHaveBeenCalledWith('beforeunload', vm.onBeforeUnload);
            remove.mockRestore();
        });
    });
});
