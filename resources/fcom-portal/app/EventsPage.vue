<template>
    <div class="fe-events-page" :class="{ 'fcom_feeds fcom_single_layout fcom_max_layout': !spaceSlug }">
        <div :class="{ fhr_content_layout: !spaceSlug }">
            <!-- All Events wears fcom's page header bar, like Spaces and Courses. -->
            <div v-if="!spaceSlug" class="fhr_content_layout_header">
                <h1 class="fhr_page_title">{{ $t('Events') }}</h1>
                <div class="fhr_page_actions">
                    <div class="object_menu">
                        <ul class="fcom_space_menu_ul">
                            <li v-for="item in tabs" :key="item.name">
                                <a
                                    href="#"
                                    :class="{ 'router-link-exact-active': tab === item.name }"
                                    :aria-current="tab === item.name ? 'page' : null"
                                    @click.prevent="selectTab(item.name)"
                                >{{ item.label }}</a>
                            </li>
                            <li v-if="canCreate">
                                <el-button class="fcom_primary_button" @click="createEvent">{{ $t('Create Event') }}</el-button>
                            </li>
                        </ul>
                        <el-popover v-if="adminLinks.length" trigger="click" placement="bottom-end" :width="200" popper-class="fcom_menu_below_nav">
                            <template #reference>
                                <el-button class="fcom_dot_menu fcom_header_dot_menu" :aria-label="$t('More actions')" aria-haspopup="menu">
                                    <el-icon><MoreFilled/></el-icon>
                                </el-button>
                            </template>
                            <ul class="actions_items" role="menu">
                                <li v-for="item in adminLinks" :key="item.href" role="none">
                                    <a role="menuitem" :href="item.href" target="_blank" rel="noopener">{{ item.label }}</a>
                                </li>
                            </ul>
                        </el-popover>
                    </div>
                </div>
            </div>

            <div :class="{ 'fhr_content_layout_body no_bg_layout': !spaceSlug }">
                <template v-if="spaceSlug">
                    <div class="fe-events-page__header">
                        <h1 class="fe-events-page__title">{{ $t('Events') }}</h1>
                        <el-button
                            v-if="canCreate"
                            class="fcom_primary_button"
                            @click="createEvent"
                        >
                            {{ $t('Create Event') }}
                        </el-button>
                    </div>

                    <el-tabs v-model="tab" class="fe-events-page__tabs" @tab-change="changeTab">
                        <el-tab-pane v-for="item in tabs" :key="item.name" :label="item.label" :name="item.name"/>
                    </el-tabs>
                </template>

                <div class="fe-events-page__toolbar">
                    <el-input
                        v-model="search"
                        class="fe-events-page__search"
                        clearable
                        :placeholder="$t('Search events')"
                        :aria-label="$t('Search events')"
                        @keydown.enter="reload"
                        @clear="reload"
                    >
                        <template #prefix>
                            <el-icon><Search/></el-icon>
                        </template>
                    </el-input>

                    <segmented-switch
                        v-if="!viewLocked"
                        v-model="view"
                        :options="views"
                        :label="$t('Switch between card, timeline and calendar view')"
                    />
                </div>

                <p v-if="error" class="fe-events-page__error" role="alert">{{ error }}</p>

                <events-calendar
                    v-if="view === 'calendar'"
                    v-model:mode="calendarMode"
                    v-loading="loading"
                    :events="events"
                    :date="calendarDate"
                    @change-date="calendarDate = $event"
                    @open="openEvent"
                />

                <div
                    v-else
                    v-loading="loading"
                    class="fe-events-page__list"
                    :class="{ 'fe-events-page__list--cards': view === 'cards', 'fe-events-page__list--timeline': view === 'timeline' }"
                >
                    <div v-if="!loading && !events.length" class="fe-events-page__empty">
                        <span class="fe-events-page__empty-icon" aria-hidden="true">
                            <svg width="26" height="26" viewBox="0 0 20 20" fill="none">
                                <path d="M6.66667 1.66699V4.16699M13.3333 1.66699V4.16699M2.5 7.50033H17.5M4.16667 3.33366H15.8333C16.7538 3.33366 17.5 4.07985 17.5 5.00033V16.667C17.5 17.5875 16.7538 18.3337 15.8333 18.3337H4.16667C3.24619 18.3337 2.5 17.5875 2.5 16.667V5.00033C2.5 4.07985 3.24619 3.33366 4.16667 3.33366Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>

                        <h2 class="fe-events-page__empty-title">{{ emptyState.title }}</h2>
                        <p class="fe-events-page__empty-text">{{ emptyState.text }}</p>
                    </div>

                    <div
                        v-for="event in events"
                        :key="event.id"
                        class="fe-events-page__row"
                        :class="{ 'fe-events-page__row--timeline': view === 'timeline' }"
                    >
                        <template v-if="view === 'timeline'">
                            <div class="fe-events-page__gutter">
                                <span class="fe-events-page__date">{{ timelineDate(event) }}</span>
                                <span class="fe-events-page__weekday">{{ weekday(event) }}</span>
                            </div>
                            <span class="fe-events-page__dot" aria-hidden="true"></span>
                        </template>

                        <div
                            class="fe-event-item"
                            :class="{ 'fe-event-item--card': view === 'cards' }"
                        >
                            <!-- A mouse shortcut to the title link, which stays the keyboard and screen-reader route. -->
                            <img v-if="event.cover_url" class="fe-event-item__cover" :src="event.cover_url" alt="" @click="openEvent(event)"/>
                            <span v-else class="fe-event-item__cover fe-event-item__cover--empty" aria-hidden="true" @click="openEvent(event)">
                                <el-icon><Calendar/></el-icon>
                            </span>

                            <span v-if="view === 'cards' && isLive(event)" class="fe-event-item__live fe-live-badge">{{ $t('Happening now') }}</span>

                            <span v-if="view === 'cards'" class="fe-event-item__date fe-date-chip" aria-hidden="true">
                                <span class="fe-date-chip__month">{{ month(event) }}</span>
                                <span class="fe-date-chip__day">{{ day(event) }}</span>
                            </span>

                            <div class="fe-event-item__info">
                                <!-- All Events only: inside a space every event is that space's. -->
                                <span v-if="!spaceSlug" class="fe-event-item__space">
                                    <span class="fe-event-item__space-icon" aria-hidden="true">
                                        <template v-if="event.space">
                                            <img v-if="event.space.logo" class="fe-event-item__space-logo" :src="event.space.logo" alt=""/>
                                            <template v-else-if="event.space.emoji">{{ event.space.emoji }}</template>
                                            <span v-else-if="event.space.shape_svg" class="fe-event-item__space-shape" v-html="event.space.shape_svg"></span><!-- coding-rules-scan:ignore — fcom's space icon, run through fcom's CustomSanitizer::sanitizeSvg server-side, as fcom's sidebar renders it -->
                                            <el-icon v-else><UserFilled/></el-icon>
                                        </template>
                                        <svg v-else width="14" height="14" viewBox="0 0 24 24" fill="none">
                                            <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.8"/>
                                            <path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z" stroke="currentColor" stroke-width="1.8"/>
                                        </svg>
                                    </span>
                                    <span class="fe-event-item__space-name">{{ event.space ? event.space.title : $t('Community-wide') }}</span>
                                </span>
                                <div class="fe-event-item__head">
                                    <a href="#" class="fe-event-item__title" :title="event.title" @click.prevent="openEvent(event)">
                                        <span class="fe-event-item__title-text">{{ event.title }}</span>
                                    </a>
                                    <event-menu class="fe-event-item__menu" :event="event" :router="router"></event-menu>
                                </div>
                                <span class="fe-event-item__meta fe-event-item__meta--date">{{ startDate(event) }}</span>
                                <span class="fe-event-item__meta fe-event-item__meta--venue">
                                    <el-icon aria-hidden="true">
                                        <VideoCamera v-if="event.venue_type === 'online'"/>
                                        <MapLocation v-else/>
                                    </el-icon>
                                    {{ event.venue_type === 'online' ? $t('Online') : (event.venue_type === 'hybrid' ? $t('Hybrid') : $t('In Person')) }}
                                </span>
                                <p v-if="errors[event.id]" class="fe-event-item__error" role="alert">{{ errors[event.id] }}</p>
                            </div>

                            <div v-if="hasActions(event)" class="fe-event-item__actions">
                                <span v-if="countLabel(event)" class="fe-event-item__count">{{ countLabel(event) }}</span>
                                <event-actions
                                    :event="event"
                                    @done="applyResponse(event, $event)"
                                    @error="errors[event.id] = $event"
                                ></event-actions>
                            </div>
                        </div>
                    </div>

                    <div v-if="currentPage < lastPage" class="fe-events-page__more">
                        <el-button class="fcom_secondary_button" :loading="loading" @click="fetchEvents(currentPage + 1)">{{ $t('Load more') }}</el-button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import { Calendar, Grid, MapLocation, MoreFilled, Search, Tickets, UserFilled, VideoCamera } from '../element';
import SegmentedSwitch from '@/components/SegmentedSwitch.vue';
import Storage from '@/utils/Storage';
import { browserClock, browserZone } from '@/utils/date';
import { eventsApi, errorMessage, eventMonth, eventDay, eventPhase, guestCountLabel, portalVars, hasEventActions, eventStart, setPageTitle } from '../utils';
import EventActions from '../EventActions';
import EventMenu from '../EventMenu';
import EventsCalendar from './EventsCalendar.vue';

const dayjs = (value) => window.dayjs(value);

export default {
    name: 'EventsPage',
    components: { Calendar, MapLocation, MoreFilled, Search, UserFilled, VideoCamera, EventActions, EventMenu, EventsCalendar, SegmentedSwitch },
    props: {
        spaceSlug: { type: String, default: '' },
        router: { type: Object, required: true },
    },
    data() {
        // The admin's view setting applies here as in the admin list; locked, it overrides the member's choice.
        const viewLocked = !!portalVars().disable_view_switch;
        const savedTab = Storage.get('portal_events_tab');
        const savedView = viewLocked ? null : Storage.get('portal_events_view');
        const savedMode = Storage.get('portal_events_calendar_mode');

        return {
            viewLocked,
            tab: ['all', 'upcoming', 'past'].includes(savedTab) ? savedTab : 'upcoming',
            view: ['cards', 'timeline', 'calendar'].includes(savedView) ? savedView : (portalVars().default_view || 'timeline'),
            search: '',
            calendarDate: dayjs().format('YYYY-MM-DD'),
            calendarMode: ['month', 'week', 'day'].includes(savedMode) ? savedMode : 'month',
            events: [],
            errors: {},
            currentPage: 1,
            lastPage: 1,
            loading: false,
            error: '',
            requestId: 0,
        };
    },
    computed: {
        canCreate() {
            return !!portalVars().can_create_events;
        },
        // The FluentEvent admin; admin_url is empty for anyone but a site admin, so the menu hides.
        adminLinks() {
            const base = portalVars().admin_url;

            return base ? [
                { label: this.$t('Dashboard'), href: base + '#/' },
                { label: this.$t('Calendars'), href: base + '#/calendars' },
                { label: this.$t('Settings'), href: base + '#/settings' },
            ] : [];
        },
        tabs() {
            return [
                { name: 'all', label: this.$t('All') },
                { name: 'upcoming', label: this.$t('Upcoming') },
                { name: 'past', label: this.$t('Past') },
            ];
        },
        views() {
            return [
                { value: 'cards', label: this.$t('Cards'), icon: Grid },
                { value: 'timeline', label: this.$t('Timeline'), icon: Tickets },
                { value: 'calendar', label: this.$t('Calendar'), icon: Calendar },
            ];
        },
        emptyState() {
            if (this.search) {
                return { title: this.$t('No events found'), text: this.$t('Try a different search term.') };
            }

            const comingText = this.spaceSlug
                ? this.$t('Events posted in this space will show up here.')
                : this.$t('Events from across the community will show up here.');

            return {
                all: { title: this.$t('No events yet'), text: comingText },
                upcoming: { title: this.$t('No upcoming events'), text: comingText },
                past: { title: this.$t('No past events'), text: this.$t('Events that have ended will show up here.') },
            }[this.tab];
        },
    },
    watch: {
        // Cards and timeline share one paged list; the calendar loads its own month.
        view(view, previous) {
            Storage.set('portal_events_view', view);

            if (view === 'calendar' || previous === 'calendar') {
                this.reload();
            }
        },
        // The calendar always loads its whole month grid, so only a new month refetches.
        calendarDate(date, previous) {
            if (date.slice(0, 7) !== previous.slice(0, 7)) {
                this.reload();
            }
        },
        calendarMode(mode) {
            Storage.set('portal_events_calendar_mode', mode);
        },
    },
    mounted() {
        // A space's tab keeps the space's name, as fcom's other space tabs do.
        if (!this.spaceSlug) {
            setPageTitle(this.$t('All Events'));
        }

        this.reload();
    },
    methods: {
        month: eventMonth,
        day: eventDay,
        isLive(event) {
            return eventPhase(event) === 'live';
        },
        countLabel: guestCountLabel,
        startDate: eventStart,
        timelineDate(event) {
            return dayjs(browserClock(event.start_at)).format('MMM D, YYYY');
        },
        weekday(event) {
            return dayjs(browserClock(event.start_at)).format('dddd');
        },
        hasActions: hasEventActions,
        reload() {
            this.fetchEvents(1);
        },
        changeTab() {
            Storage.set('portal_events_tab', this.tab);
            this.reload();
        },
        selectTab(tab) {
            if (tab !== this.tab) {
                this.tab = tab;
                this.changeTab();
            }
        },
        async fetchEvents(page) {
            const requestId = ++this.requestId;
            const params = {
                scope: this.tab,
                space: this.spaceSlug,
                search: this.search,
                page,
                per_page: 20,
            };

            // The whole visible grid, in the viewer's days, the clock the grid places by.
            if (this.view === 'calendar') {
                const month = dayjs(this.calendarDate);

                params.timezone = browserZone();
                params.from = month.startOf('month').startOf('week').format('YYYY-MM-DD');
                params.to = month.endOf('month').endOf('week').format('YYYY-MM-DD');
                params.paginate = false;
            }

            this.loading = true;
            this.error = '';

            try {
                const response = await eventsApi.get('community/events', params);

                // A newer request (tab, view or month change) owns the list now.
                if (requestId !== this.requestId) {
                    return;
                }

                this.events = page === 1 ? response.events : this.events.concat(response.events);
                if (page === 1) {
                    this.errors = {};
                }
                this.currentPage = response.current_page;
                this.lastPage = response.last_page;
            } catch (error) {
                if (requestId === this.requestId) {
                    this.error = errorMessage(error);
                }
            } finally {
                if (requestId === this.requestId) {
                    this.loading = false;
                }
            }
        },
        createEvent() {
            this.router.push({ name: 'fe_create_event', query: this.spaceSlug ? { space: this.spaceSlug } : {} });
        },
        // The register response carries the event payload only; keep the space the list already has.
        applyResponse(event, response) {
            const index = this.events.indexOf(event);

            if (index !== -1) {
                this.events.splice(index, 1, { ...event, ...response.event });
            }
        },
        openEvent(event) {
            const route = event.space_slug
                ? { name: 'fe_event_view', params: { space: event.space_slug, event_slug: event.slug } }
                : { name: 'fe_global_event_view', params: { event_slug: event.slug } };

            this.router.push(route);
        },
    },
};
</script>
