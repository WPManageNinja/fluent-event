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

const form = ({ params = {}, query = {} } = {}) => {
    const requestServer = vi.fn();
    const router = { push: vi.fn(), back: vi.fn() };
    const wrapper = shallowMount(CreateOrUpdateEvent, {
        global: {
            mixins: [main, { methods: { $requestServer: requestServer, $changeTitle: vi.fn() } }],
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

        it('defaults to a public open-registration event in the site timezone', () => {
            window.fluentEventAdmin.timezone = 'Asia/Dhaka';
            const { vm } = form();

            expect(vm.event).toMatchObject({ status: 'public', entry_type: 'open', show_guest_count: 'yes', timezone: 'Asia/Dhaka' });
        });

        it("uses the browser's timezone when the site's is not a real zone", () => {
            window.fluentEventAdmin.timezone = 'Mars/Olympus_Mons';

            expect(form().vm.event.timezone).toBe(Intl.DateTimeFormat().resolvedOptions().timeZone);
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

        it('opens the new copy after saving, even when opened from the source', () => {
            window.history.replaceState({ back: '/events/7' }, '');
            const { vm, request, requestServer, router } = form({ query: { clone: 'book-club' } });
            request('events/by-slug').onSuccess({ event: source });

            vm.saveEvent();
            requestServer.mock.calls.at(-1)[0].onSuccess({ event: { id: 56 } });
            window.history.replaceState(null, '');

            expect(router.push).toHaveBeenCalledWith({ name: 'event_detail', params: { id: 56 } });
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
        it('posts a new event with full timestamps and opens it', () => {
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
            expect(router.push).toHaveBeenCalledWith({ name: 'event_detail', params: { id: 55 } });
        });

        it('patches an existing event in place', () => {
            const { vm, router, requestServer } = form({ params: { id: '12' } });
            filled(vm);

            vm.saveEvent();
            const save = requestServer.mock.calls.at(-1)[0];

            expect(save).toMatchObject({ method: 'patch', path: 'events/12' });

            save.onSuccess({ event: { id: 12 } });
            expect(router.push).toHaveBeenCalledWith({ name: 'event_detail', params: { id: '12' } });
        });

        it("opens the event's page after editing, even when opened from the events list", () => {
            window.history.replaceState({ back: '/events' }, '');
            const { vm, router, requestServer } = form({ params: { id: '12' } });
            filled(vm);

            vm.saveEvent();
            requestServer.mock.calls.at(-1)[0].onSuccess({ event: { id: 12 } });
            window.history.replaceState(null, '');

            expect(router.push).toHaveBeenCalledWith({ name: 'event_detail', params: { id: '12' } });
            expect(router.back).not.toHaveBeenCalled();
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

        it('opens an old event on New Venue with its details, and keeps them when untouched', () => {
            const { vm, requestServer } = form({ params: { id: 7 } });
            vm.event = vm.initForm({ venue_type: 'offline', meta: { venue: 'Old Hall', address: '1 Road', city: 'Leeds' } });
            filled(vm, {});
            vm.venuesLoaded = true;
            vm.venues = [{ id: 4, name: 'Kingsway Hall', address: '12 Kingsway' }];

            expect(vm.venueSource).toBe('new');
            expect(vm.event).toMatchObject({ venue: 'Old Hall', address: '1 Road', city: 'Leeds' });

            vm.saveEvent();
            expect(requestServer.mock.calls.at(-1)[0].payload).toMatchObject({ venue_source: null, venue: 'Old Hall', address: '1 Road' });

            vm.event.address = '2 New Road';
            vm.saveEvent();
            expect(requestServer.mock.calls.at(-1)[0].payload).toMatchObject({ venue_source: 'new', venue_id: null, address: '2 New Road' });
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
});
