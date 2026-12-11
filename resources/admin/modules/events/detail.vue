<template>
    <transition name="fade" mode="out-in" appear>
        <div class="fe-page fe-page--compact fe-event-page">
            <Skeleton v-if="loading" type="event_detail" />

            <ErrorState v-else-if="error" :message="error" @retry="fetchEvent" />

            <!-- A 404 leaves the event empty while the not-found page replaces this route. -->
            <template v-else-if="event.id">
                <header class="fe-event-page__header">
                    <div class="fe-event-page__heading">
                        <button
                            type="button"
                            class="fe-page__back"
                            :aria-label="$t('Go Back')"
                            :title="$t('Go Back')"
                            @click="$goBack({ name: 'events' })"
                        >
                            <RiIcon name="arrow-left-line" />
                        </button>

                        <h1 class="fe-event-page__title">{{ event.title }}</h1>
                    </div>

                    <div class="fe-event-page__actions">
                        <el-button
                            class="fe-event-page__action fe-event-page__action--icon"
                            :aria-label="$t('Clone Event')"
                            :title="$t('Clone Event')"
                            @click="$router.push(cloneRoute)"
                        >
                            <RiIcon name="file-copy-line" class="fe-event-page__action-icon" />
                        </el-button>

                        <el-button
                            class="fe-event-page__action fe-event-page__action--icon"
                            :aria-label="$t('Share')"
                            :title="$t('Share')"
                            @click="shareVisible = true"
                        >
                            <RiIcon name="share-line" class="fe-event-page__action-icon" />
                        </el-button>

                        <el-button class="fe-event-page__action" @click="goToEdit">
                            <RiIcon name="edit-line" class="fe-event-page__action-icon" />
                            <span>{{ $t('Edit Event') }}</span>
                        </el-button>
                    </div>
                </header>

                <Tabs v-model="tab" class="fe-event-page__tabs" :tabs="tabs">
                    <template #overview>
                        <div class="fe-event-overview">
                            <section class="fe-event-summary">
                                <div class="fe-event-summary__media">
                                    <img
                                        v-if="coverUrl"
                                        class="fe-event-summary__cover"
                                        :src="coverUrl"
                                        :alt="$t('Cover image of %s', event.title)"
                                    />

                                    <div v-else class="fe-event-summary__cover fe-event-summary__cover--empty" aria-hidden="true">
                                        <RiIcon name="calendar-line" />
                                    </div>
                                </div>

                                <div class="fe-event-summary__info">
                                    <div class="fe-event-summary__intro">
                                        <div class="fe-event-summary__tags">
                                            <span
                                                class="fe-event-summary__tag"
                                                :class="`fe-event-summary__tag--${timing}`"
                                                :title="timingText"
                                            >
                                                <span class="fe-event-summary__tag-dot" aria-hidden="true"></span>
                                                {{ timingLabel }}
                                            </span>

                                            <span class="fe-event-summary__tag" :title="entryHint">
                                                <span class="fe-event-summary__tag-dot" aria-hidden="true"></span>
                                                {{ $entryTypeLabel(entryType) }}
                                            </span>
                                        </div>

                                        <div class="fe-event-summary__about">
                                            <h2 class="fe-event-summary__heading">{{ $t('Overview') }}</h2>
                                        </div>
                                    </div>

                                    <ul class="fe-event-summary__facts">
                                        <li class="fe-event-summary__fact">
                                            <span class="fe-event-summary__fact-icon" aria-hidden="true">
                                                <RiIcon name="calendar-line" />
                                            </span>

                                            <span class="fe-event-summary__fact-text">
                                                <span class="fe-event-summary__fact-title">{{ localDate }}</span>
                                                <span class="fe-event-summary__fact-sub">{{ localTime }}<template v-if="zoneAbbr"> · {{ zoneAbbr }}</template></span>
                                                <span v-if="siteTimeText" class="fe-event-summary__fact-sub">{{ siteTimeText }}</span>
                                            </span>
                                        </li>

                                        <li class="fe-event-summary__fact">
                                            <span class="fe-event-summary__fact-icon" aria-hidden="true">
                                                <RiIcon :name="isOnline ? 'video-on-line' : 'map-pin-line'" />
                                            </span>

                                            <span v-if="isOnline" class="fe-event-summary__fact-text">
                                                <span class="fe-event-summary__fact-title">{{ $t('Online') }}</span>
                                                <a
                                                    v-if="meetingUrl"
                                                    class="fe-event-summary__fact-sub fe-event-summary__link"
                                                    :href="meetingUrl"
                                                    :title="meetingHint"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                >
                                                    {{ meetingLabel }}
                                                </a>
                                                <span v-else class="fe-event-summary__fact-sub">{{ $t('No link yet') }}</span>
                                            </span>

                                            <span v-else class="fe-event-summary__fact-text">
                                                <span class="fe-event-summary__fact-title">{{ event.location?.venue || $t('No venue yet') }}</span>
                                                <span class="fe-event-summary__fact-sub">{{ location || (event.venue_type === 'hybrid' ? $t('Hybrid') : $t('In Person')) }}</span>
                                                <a
                                                    v-if="mapLink"
                                                    class="fe-event-summary__fact-sub fe-event-summary__link"
                                                    :href="mapLink"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                >
                                                    {{ $t('Open map') }}
                                                </a>
                                                <a
                                                    v-if="event.venue_type === 'hybrid' && meetingUrl"
                                                    class="fe-event-summary__fact-sub fe-event-summary__link"
                                                    :href="meetingUrl"
                                                    :title="meetingHint"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                >
                                                    {{ meetingLabel }}
                                                </a>
                                            </span>
                                        </li>

                                        <li v-if="event.calendar" class="fe-event-summary__fact">
                                            <span
                                                class="fe-event-summary__fact-icon fe-event-summary__fact-icon--calendar"
                                                :style="{ '--fe-calendar-hue': calendarColor }"
                                                aria-hidden="true"
                                            ></span>

                                            <span class="fe-event-summary__fact-text">
                                                <router-link
                                                    class="fe-event-summary__fact-title fe-event-summary__link"
                                                    :to="{ name: 'calendar_detail', params: { id: event.calendar.id } }"
                                                    :title="$t('Open %s', event.calendar.title)"
                                                >
                                                    {{ event.calendar.title }}
                                                </router-link>
                                                <span v-if="calendarStatus" class="fe-event-summary__fact-sub">
                                                    {{ $t('Calendar status: %s', $calendarStatusLabel(calendarStatus)) }}
                                                </span>
                                            </span>
                                        </li>

                                        <li class="fe-event-summary__fact">
                                            <span class="fe-event-summary__fact-icon" aria-hidden="true">
                                                <RiIcon name="group-line" />
                                            </span>

                                            <span class="fe-event-summary__fact-text">
                                                <span class="fe-event-summary__fact-title">{{ guestsLabel }}</span>
                                                <span class="fe-event-summary__fact-sub">
                                                    {{ takesRegistrations ? $t('Registered so far') : $t('Added by admins') }}
                                                </span>
                                            </span>
                                        </li>
                                    </ul>
                                </div>
                            </section>

                            <section class="fe-event-section">
                                <h2 class="fe-event-section__title">{{ $t('Visibility') }}</h2>

                                <div class="fe-event-section__card fe-event-visibility">
                                    <div class="fe-event-visibility__text">
                                        <div class="fe-event-visibility__head">
                                            <h3 class="fe-event-visibility__title">{{ $t('Event Visibility') }}</h3>

                                            <span class="fe-event-visibility__badge" :class="`fe-event-visibility__badge--${$eventStatusType(event.status)}`">
                                                <RiIcon :name="statusIcon" class="fe-event-visibility__badge-icon" />
                                                {{ $eventStatusLabel(event.status) }}
                                            </span>
                                        </div>

                                        <p class="fe-event-visibility__hint">{{ statusHint }}</p>
                                    </div>
                                </div>
                            </section>

                            <section class="fe-event-section">
                                <h2 class="fe-event-section__title">{{ $t('Public page') }}</h2>

                                <div class="fe-event-section__card fe-public-page">
                                    <p class="fe-public-page__text" :class="{ 'fe-public-page__text--note': !(hasPublicPage && publicUrl) }">{{ publicPageText }}</p>

                                    <div v-if="hasPublicPage && publicUrl" class="fe-public-page__link">
                                        <!-- Text, not a readonly input: other plugins force their own readonly-input background with !important. -->
                                        <span class="fe-public-page__url">
                                            <RiIcon name="link" class="fe-public-page__url-icon" />
                                            <span class="fe-public-page__url-text">{{ publicUrl }}</span>
                                        </span>

                                        <el-button class="fe-event-page__action" @click="copyPublicUrl">
                                            <RiIcon name="file-copy-line" class="fe-event-page__action-icon" />
                                            <span>{{ $t('Copy link') }}</span>
                                        </el-button>

                                        <el-button
                                            class="fe-event-page__action fe-event-page__action--icon"
                                            tag="a"
                                            :href="publicUrl"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            :aria-label="$t('Open the event page in a new tab')"
                                            :title="$t('Open the event page in a new tab')"
                                        >
                                            <RiIcon name="external-link-line" class="fe-event-page__action-icon" />
                                        </el-button>
                                    </div>
                                </div>
                            </section>

                            <!-- Registration and the event page at a glance, the Settings tab's columns under the Overview's own title. -->
                            <section class="fe-event-section" aria-labelledby="fe-event-overview-settings">
                                <h2 id="fe-event-overview-settings" class="fe-event-section__title">{{ $t('Registration & Event Page') }}</h2>

                                <EventSettings :event="event" />
                            </section>
                        </div>
                    </template>

                    <!-- The full description, as written, on a reading-width card. -->
                    <template #description>
                        <section class="fe-event-description" :aria-label="$t('Description')">
                            <div v-if="event.description" class="fe-rich-text fe-event-description__body" v-html="event.description"></div> <!-- coding-rules-scan:ignore — wp_kses_post runs in Event::getDescriptionAttribute() -->

                            <div v-else class="fe-event-description__empty">
                                <p class="fe-event-description__empty-text">{{ $t('No description yet') }}</p>

                                <el-button class="fe-event-description__add" @click="goToEdit">
                                    <RiIcon name="edit-line" class="fe-event-description__add-icon" />
                                    <span>{{ $t('Add Description') }}</span>
                                </el-button>
                            </div>
                        </section>
                    </template>

                    <template #guests>
                        <div class="fe-card fe-card--flush">
                            <EventGuests
                                ref="guests"
                                :event-id="event.id"
                                :focus="guestFocus"
                            />
                        </div>
                    </template>

                    <template #settings>
                        <EventDangerZone :event="event" @deleted="goToList" />
                    </template>
                </Tabs>

                <EventShareModal
                    v-model="shareVisible"
                    :event="event"
                    :public-url="publicUrl"
                    :shortcode="shortcode"
                />
            </template>
        </div>
    </transition>
</template>

<script type="text/javascript">
    import { daySpan, lastDay } from '@/utils/date';
    import eventFacts from '@/mixins/eventFacts';
    import RiIcon from '@/components/RiIcon.vue';
    import Tabs from '@/components/Tabs.vue';
    import Skeleton from '@/components/Skeleton.vue';
    import ErrorState from '@/components/ErrorState.vue';
    import EventGuests from './parts/EventGuests.vue';
    import EventDangerZone from './parts/EventDangerZone.vue';
    import EventSettings from './parts/EventSettings.vue';
    import EventShareModal from './parts/EventShareModal.vue';

    const TABS = ['overview', 'description', 'guests', 'settings'];

    // A UTC "Y-m-d H:i:s" from the API as a timestamp.
    const utcTime = value => Date.parse(`${String(value).replace(' ', 'T')}Z`);

    export default {
        name: 'EventDetail',
        components: {
            RiIcon,
            Tabs,
            Skeleton,
            ErrorState,
            EventGuests,
            EventDangerZone,
            EventSettings,
            EventShareModal,
        },
        mixins: [eventFacts],
        data() {
            return {
                loading: true,
                error: '',
                // ?tab=guests (or description, settings) opens straight on that tab.
                tab: TABS.includes(this.$route.query.tab) ? this.$route.query.tab : 'overview',
                event: {},
                publicUrl: '',
                shortcode: '',
                shareVisible: false,
                // The stage the Guests tab shows; "Check in guests" asks for the guests going.
            };
        },
        computed: {
            tabs() {
                return [
                    { value: 'overview', label: this.$t('Overview') },
                    { value: 'description', label: this.$t('Description') },
                    { value: 'guests', label: this.$t('Guests') },
                    { value: 'settings', label: this.$t('Settings') },
                ];
            },
            entryType() {
                return this.event.meta?.entry_type || 'none';
            },
            entryHint() {
                return this.$entryTypes().find(item => item.value === this.entryType)?.hint || '';
            },
            statusHint() {
                return this.$eventStatuses().find(item => item.value === this.event.status)?.hint || '';
            },
            statusIcon() {
                return { public: 'global-line', unlisted: 'eye-off-line', private: 'lock-line' }[this.event.status] || 'draft-line';
            },
            takesRegistrations() {
                return ['rsvp', 'open'].includes(this.entryType);
            },
            cloneRoute() {
                return { name: 'event_create', query: { clone: this.event.slug } };
            },
            calendarStatus() {
                return this.event.calendar?.status || '';
            },
            // happening (under way), upcoming, or ended.
            timing() {
                if (this.isLive) {
                    return 'happening';
                }

                return this.event.start_at && utcTime(this.event.start_at) > Date.now() ? 'upcoming' : 'ended';
            },
            timingLabel() {
                return {
                    happening: this.$t('Live'),
                    upcoming: this.$t('Upcoming'),
                    ended: this.$t('Ended'),
                }[this.timing];
            },
            timingText() {
                const zone = this.zoneAbbr ? ` ${this.zoneAbbr}` : '';

                if (this.timing === 'happening') {
                    return this.$t('Ends at %s.', this.clockRange(this.event.end_at_local) + zone);
                }

                if (this.timing === 'upcoming') {
                    return this.$t('Starts %s.', `${this.localDate} · ${this.clockRange(this.event.start_at_local)}${zone}`);
                }

                return this.$t('Ended %s.', `${this.formatDay(lastDay(this.event.start_at_local, this.event.end_at_local), true)}`);
            },
            isMultiDay() {
                return daySpan(this.event.start_at_local, this.event.end_at_local) > 1;
            },
            // "Tue, Nov 24, 2026", or "Tue, Nov 24 – Thu, Nov 26, 2026" across days, on the event's own clock.
            localDate() {
                if (!this.isMultiDay) {
                    return this.formatDay(this.event.start_at_local, true);
                }

                return `${this.formatDay(this.event.start_at_local)} – ${this.formatDay(lastDay(this.event.start_at_local, this.event.end_at_local), true)}`;
            },
            localTime() {
                return this.clockRange(this.event.start_at_local, this.event.end_at_local);
            },
            // The event's zone as people write it ("EST", "GMT+6"), at the event's own date.
            zoneAbbr() {
                const zone = this.event.timezone || this.appVars?.timezone;

                if (!zone || !this.event.start_at) {
                    return '';
                }

                try {
                    return new Intl.DateTimeFormat('en-US', { timeZone: zone, timeZoneName: 'short' })
                        .formatToParts(new Date(utcTime(this.event.start_at)))
                        .find(part => part.type === 'timeZoneName')?.value || '';
                } catch (e) {
                    return '';
                }
            },
            // The same start on the site's clock, when the event keeps another zone's.
            siteTimeText() {
                const differs = this.event.start_at_site !== this.event.start_at_local || this.event.end_at_site !== this.event.end_at_local;

                if (!differs) {
                    return '';
                }

                const when = `${this.formatDay(this.event.start_at_site)} · ${this.clockRange(this.event.start_at_site, this.event.end_at_site)}`;

                return this.$t('%1$s in your site timezone (%2$s)', when, this.appVars?.timezone || '');
            },
            // The guests tab's "?guest=<id>&search=<email>" from the global search.
            guestFocus() {
                const id = Number(this.$route.query.guest) || 0;

                return id ? { id, search: String(this.$route.query.search || '') } : null;
            },
            meetingUrl() {
                return this.$httpUrl(this.event.meta?.online_meeting_url);
            },
            location() {
                return this.event.location?.full_address || '';
            },
            mapLink() {
                return this.$httpUrl(this.event.location?.map_url);
            },
            // The link as people read it, without its scheme.
            meetingLabel() {
                return this.meetingUrl.replace(/^https?:\/\//i, '').replace(/\/$/, '');
            },
            meetingHint() {
                return this.entryType === 'none'
                    ? this.$t('Everyone who can see the event can see it.')
                    : this.$t('Only guests who are going can see it.');
            },
            // What the event's address opens: a public or unlisted event in a public calendar.
            hasPublicPage() {
                return ['public', 'unlisted'].includes(this.event.status) && this.calendarStatus === 'public';
            },
            publicPageText() {
                if (this.hasPublicPage) {
                    return this.event.status === 'unlisted'
                        ? this.$t('Unlisted: it opens by its link and stays off the events list.')
                        : this.$t('Public event in a public calendar, so it has its own page.');
                }

                if (this.event.status === 'draft') {
                    return this.$t('A draft has no public page until it is published.');
                }

                if (this.event.status === 'private') {
                    return this.$t('A private event has no public page.');
                }

                return this.$t('Its calendar isn’t public, so the event has no page of its own.');
            },
        },
        methods: {
            // "Tue, Nov 24", with the year when asked.
            formatDay(value, withYear = false) {
                return this.$formatDate(value, withYear ? 'ddd, MMM D, YYYY' : 'ddd, MMM D');
            },
            fetchEvent() {
                this.$requestServer({
                    path: `events/${this.$route.params.id}`,
                    notFoundPage: true,
                    onSuccess: response => {
                        this.event = response.event;
                        this.publicUrl = response.public_url;
                        this.shortcode = response.shortcode;
                        this.$changeTitle(this.event.title);
                    },
                    onError: () => {
                        this.event = {};
                    },
                });
            },
            copyPublicUrl() {
                navigator.clipboard.writeText(this.publicUrl)
                    .then(() => this.$notifySuccess(this.$t('Link copied.')))
                    .catch(() => this.$notifyError(this.$t('The link could not be copied.')));
            },
            goToEdit() {
                this.$router.push({
                    name: 'event_edit',
                    params: { id: this.$route.params.id },
                });
            },
            goToList() {
                this.$router.push({ name: 'events' });
            },
        },
        watch: {
            // A search result on the event already open changes only the query: the page stays, the tab follows.
            '$route.query.tab'(tab) {
                if (TABS.includes(tab)) {
                    this.tab = tab;
                }
            },
        },
        mounted() {
            this.fetchEvent();
        },
    };
</script>
