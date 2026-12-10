<template>
    <div class="fe-event-view">
        <el-skeleton v-if="loading" :rows="6" animated/>

        <el-empty v-else-if="!event" :description="$t('This event is not available.')"/>

        <template v-else>
            <div class="fe-event-view__head">
                <button type="button" class="fe-event-view__back" @click="goBack">
                    <el-icon aria-hidden="true"><ArrowLeft/></el-icon>
                    <span>{{ $t('Back') }}</span>
                </button>

                <event-menu :event="event" :router="router"></event-menu>
            </div>

            <img v-if="event.cover_url" class="fe-event-view__cover" :src="event.cover_url" alt=""/>

            <div class="fe-event-view__grid">
                <div class="fe-event-view__main">
                    <div class="fe-event-view__intro">
                        <h1 class="fe-event-view__title">{{ event.title }}</h1>

                        <ul class="fe-event-view__meta">
                            <li class="fe-event-view__meta-item">
                                <el-icon aria-hidden="true"><Calendar/></el-icon>
                                <span>{{ dateLabel }}</span>
                            </li>
                            <li class="fe-event-view__meta-item">
                                <el-icon aria-hidden="true"><Clock/></el-icon>
                                <span>{{ timeLabel }}</span>
                            </li>
                            <li class="fe-event-view__meta-item">
                                <el-icon aria-hidden="true">
                                    <VideoCamera v-if="isOnline"/>
                                    <MapLocation v-else/>
                                </el-icon>
                                <span>{{ locationLabel }}</span>
                            </li>
                            <li v-if="event.venue_type === 'hybrid'" class="fe-event-view__meta-item">
                                <el-icon aria-hidden="true"><VideoCamera/></el-icon>
                                <span>{{ $t('Online') }}</span>
                            </li>
                        </ul>

                        <p class="fe-event-view__origin">
                            <img v-if="feed.xprofile && feed.xprofile.avatar" class="fe-event-view__origin-avatar" :src="feed.xprofile.avatar" alt=""/>
                            <span v-if="feed.space">{{ postedIn[0] }}<strong class="fe-event-view__origin-space">{{ feed.space.title }}</strong>{{ postedIn[1] }}</span>
                            <span v-else>{{ $t('Posted by %s on their profile', author) }}</span>
                            <span class="fe-event-view__origin-post">
                                <span class="fe-event-view__origin-dot" aria-hidden="true">·</span>
                                <a class="fe-event-view__origin-link" :href="router.resolve(postRoute).href" @click.prevent="router.push(postRoute)">{{ $t('View post') }}</a>
                            </span>
                        </p>
                    </div>

                    <div class="fe-event-view__body">
                        <section v-if="event.description" class="fe-event-view__card">
                            <h2 class="fe-event-view__section-title">{{ $t('About This Event') }}</h2>
                            <div class="fe-event-view__description" v-html="event.description"></div> <!-- coding-rules-scan:ignore — wp_kses_post runs in Event::getDescriptionAttribute() -->
                        </section>

                        <!-- fcom's own comment box for the post, teleported in by the route shell. -->
                        <section v-if="commentsOpen" class="fe-event-view__card">
                            <h2 class="fe-event-view__section-title">{{ $t('Comments') }}</h2>
                            <div id="fe-event-view-comments" class="fe-event-view__comments"></div>
                        </section>
                    </div>
                </div>

                <aside class="fe-event-view__card fe-event-view__side" :aria-label="$t('Registration')">
                    <div class="fe-event-view__when">
                        <span class="fe-date-chip" aria-hidden="true">
                            <span class="fe-date-chip__month">{{ month }}</span>
                            <span class="fe-date-chip__day">{{ day }}</span>
                        </span>

                        <div class="fe-event-view__when-text">
                            <span class="fe-event-view__when-date">{{ dateLabel }}</span>
                            <span>{{ timeLabel }}</span>
                        </div>
                    </div>

                    <p v-if="eventTimeLabel" class="fe-event-view__when-local"><strong>{{ $t('Event local time:') }}</strong> {{ eventTimeLabel }}</p>

                    <span v-if="phase === 'live'" class="fe-live-badge">{{ $t('Happening now') }}</span>
                    <div v-else-if="countdown && !countdown.done" class="fe-countdown" role="timer" :aria-label="$t('Time until the event starts')">
                        <span v-for="unit in countdownUnits" :key="unit.key" class="fe-countdown__unit">
                            <span class="fe-countdown__value">{{ unit.value }}</span>
                            <span class="fe-countdown__label">{{ unit.label }}</span>
                        </span>
                    </div>
                    <span v-else class="fe-event-view__status" :class="`fe-event-view__status--${phase}`">{{ statusLabel }}</span>

                    <div v-if="showMeter" class="fe-capacity">
                        <div class="fe-capacity__head">
                            <span>{{ countLabel }}</span>
                            <span v-if="!isFullForMe && phase !== 'ended'" class="fe-capacity__status">{{ capacityStatus }}</span>
                        </div>
                        <div
                            class="fe-capacity__track"
                            role="progressbar"
                            aria-valuemin="0"
                            :aria-valuemax="event.capacity"
                            :aria-valuenow="event.guest_count"
                            :aria-valuetext="countLabel"
                            :aria-label="$t('Capacity')"
                        >
                            <span class="fe-capacity__fill" :style="{ width: `${capacityPercent}%` }"></span>
                        </div>
                    </div>

                    <div v-if="isFullForMe" class="fe-event-view__notice">
                        <span class="fe-event-view__notice-icon" aria-hidden="true">
                            <el-icon><Ticket/></el-icon>
                        </span>
                        <div class="fe-event-view__notice-text">
                            <span class="fe-event-view__notice-title">{{ $t('Event full') }}</span>
                            <span class="fe-event-view__notice-desc">{{ event.waitlist ? $t('Join the waitlist and the host will let you know if a spot opens up.') : $t('This event is full and no longer taking registrations.') }}</span>
                        </div>
                    </div>

                    <div v-else-if="event.my_status === 'waitlisted' && phase !== 'ended'" class="fe-event-view__notice">
                        <span class="fe-event-view__notice-icon" aria-hidden="true">
                            <el-icon><Clock/></el-icon>
                        </span>
                        <div class="fe-event-view__notice-text">
                            <span class="fe-event-view__notice-title">{{ $t("You're on the waitlist") }}</span>
                            <span class="fe-event-view__notice-desc">{{ $t('The host will let you know if a spot opens up.') }}</span>
                        </div>
                    </div>

                    <div v-if="hasActions || (countLabel && !showMeter)" class="fe-event-view__rsvp">
                        <event-actions v-if="hasActions" :event="event" @done="applyResponse" @error="error = $event"></event-actions>
                        <span v-if="countLabel && !showMeter" class="fe-event-view__count">{{ countLabel }}</span>
                    </div>

                    <p v-if="error" class="fe-event-view__error" role="alert">{{ error }}</p>

                    <div v-if="event.venue || location" class="fe-event-view__place">
                        <el-icon class="fe-event-view__place-icon" aria-hidden="true"><MapLocation/></el-icon>
                        <div class="fe-event-view__place-text">
                            <span v-if="event.venue" class="fe-event-view__venue">{{ event.venue }}</span>
                            <span v-if="location" class="fe-event-view__address">{{ location }}</span>
                            <a v-if="mapLink" class="fe-event-view__map" :href="mapLink" target="_blank" rel="noopener noreferrer">{{ $t('Open map') }}</a>
                        </div>
                    </div>

                    <template v-if="event.has_meeting_url && phase !== 'ended'">
                        <a v-if="meetingLink" class="el-button fcom_primary_button fe-event-view__join" :href="meetingLink" target="_blank" rel="noopener noreferrer">
                            <el-icon aria-hidden="true"><VideoCamera/></el-icon>
                            <span>{{ $t('Join online') }}</span>
                        </a>
                        <p v-else-if="event.has_meeting_url && canRegister" class="fe-event-view__note">{{ event.entry_type === 'rsvp' ? $t('Please RSVP Going to see the online URL.') : $t('Please register for the event to see the online URL.') }}</p>
                    </template>

                    <div v-if="canAddToCalendar" class="fe-event-view__calendar">
                        <span class="fe-event-view__calendar-label">{{ $t('Add to calendar') }}</span>
                        <div class="fe-event-view__calendar-links">
                            <a class="fe-event-view__calendar-link" :href="googleCalendarLink(event, summary, place)" target="_blank" rel="noopener noreferrer">
                                <span class="fe-event-view__calendar-icon" aria-hidden="true" v-html="icons.GOOGLE"></span> <!-- coding-rules-scan:ignore — static SVG constant from icons.js -->
                                {{ $t('Google Calendar') }}
                            </a>
                            <button type="button" class="fe-event-view__calendar-link" @click="saveIcs(event, summary, place)">
                                <span class="fe-event-view__calendar-icon" aria-hidden="true" v-html="icons.APPLE"></span> <!-- coding-rules-scan:ignore — static SVG constant from icons.js -->
                                {{ $t('Apple / Outlook') }}
                            </button>
                        </div>
                    </div>
                </aside>
            </div>
        </template>
    </div>
</template>

<script>
import { ArrowLeft, Calendar, Clock, MapLocation, Ticket, VideoCamera } from '../element';
import { communityApi, dayjs, eventsApi, dateFormat, hasPortalHistory, eventPhase, googleCalendarLink, guestCountLabel, hasEventActions, hasSpotsLeft, isSeated, saveIcs, setPageTitle, spotsLeftLabel, timeFormat } from '../utils';
import { browserClock, browserZone, lastDay } from '@/utils/date';
import { padPart, startCountdown } from '@/utils/countdown';
import { APPLE, GOOGLE } from '../icons';
import EventActions from '../EventActions';
import EventMenu from '../EventMenu';

const utc = (value) => window.dayjs.utc(value);

// The event on its own page, inside its space or at the portal's top level when community-wide,
// read through fcom's post endpoint so it is visible exactly when its post is.
export default {
    name: 'EventViewPage',
    components: { ArrowLeft, Calendar, Clock, MapLocation, Ticket, VideoCamera, EventActions, EventMenu },
    props: {
        // Empty for a community-wide event.
        spaceSlug: { type: String, default: '' },
        eventSlug: { type: String, required: true },
        router: { type: Object, required: true },
        // Hands the post to the shell, which renders fcom's comment box for it.
        onFeed: { type: Function, required: true },
    },
    data() {
        return {
            loading: true,
            event: null,
            feed: null,
            error: '',
            icons: { APPLE, GOOGLE },
            requestId: 0,
            countdown: null,
            stopCountdown: null,
        };
    },
    computed: {
        isOnline() {
            return this.event.venue_type === 'online';
        },
        locationLabel() {
            if (this.isOnline) {
                return this.$t('Online');
            }

            return this.event.venue || this.$t('In Person');
        },
        author() {
            return (this.feed.xprofile || {}).display_name || '';
        },
        // One string, so a language can put the space anywhere; split around it to keep the name bold without v-html.
        postedIn() {
            const [before, after = ''] = this.$t('Posted by %1$s in %2$s', this.author, '\u0000').split('\u0000');

            return [before, after];
        },
        commentsOpen() {
            return (this.feed.meta || {}).comments_disabled !== 'yes';
        },
        postRoute() {
            return { name: 'single_feed', params: { feed_slug: this.feed.slug } };
        },
        browserStart() {
            return browserClock(this.event.start_at);
        },
        browserEnd() {
            return browserClock(this.event.end_at);
        },
        // The viewer's clock leads, as in every list; the event's own follows only when it reads differently.
        month() {
            return dayjs(this.browserStart).format('MMM');
        },
        day() {
            return dayjs(this.browserStart).format('D');
        },
        dateLabel() {
            return this.dateRange(this.browserStart, this.browserEnd);
        },
        timeLabel() {
            return this.timeRange(this.browserStart, this.browserEnd, browserZone());
        },
        eventTimeLabel() {
            const { start_at_local: start, end_at_local: end, timezone } = this.event;

            if (start === this.browserStart && end === this.browserEnd) {
                return '';
            }

            const endFormat = dayjs(end).isSame(start, 'day') ? timeFormat() : `MMM D, ${timeFormat()}`;

            return `${dayjs(start).format(`MMM D, ${timeFormat()}`)} – ${dayjs(end).format(endFormat)}${timezone ? ` (${timezone})` : ''}`;
        },
        // The countdown reaching 0 is the start, so the page turns live without a reload; a tab that slept
        // through the whole event lands on Ended instead.
        phase() {
            const phase = eventPhase(this.event);

            return this.countdown && this.countdown.done && phase !== 'ended' ? 'live' : phase;
        },
        countdownUnits() {
            const labels = { days: this.$t('Days'), hours: this.$t('Hours'), minutes: this.$t('Minutes'), seconds: this.$t('Seconds') };

            return Object.keys(labels).map((key) => ({ key, label: labels[key], value: padPart(this.countdown[key]) }));
        },
        statusLabel() {
            if (this.phase === 'ended') {
                return this.$t('Ended');
            }

            /* translators: %s: relative time, e.g. "in 3 days" */
            return this.$t('Starts %s', utc(this.event.start_at).fromNow());
        },
        meetingLink() {
            return /^https?:\/\//i.test(this.event.online_meeting_url) ? this.event.online_meeting_url : '';
        },
        countLabel() {
            return guestCountLabel(this.event);
        },
        // A full event, a waitlist place or a host-cancelled registration never shows the link, so "register to see it" would mislead.
        canRegister() {
            return !['waitlisted', 'cancelled'].includes(this.event.my_status) && !(this.event.is_full && !isSeated(this.event));
        },
        // A guest already going keeps their RSVP on a full event, to give up the seat; a waitlisted one keeps their place.
        isFullForMe() {
            return !!this.event.is_full && !isSeated(this.event) && this.event.my_status !== 'waitlisted';
        },
        // With both the count and the spots left shown; an ended one keeps it as a record of how full it got.
        showMeter() {
            return hasSpotsLeft(this.event) && this.event.guest_count !== null && this.event.guest_count !== undefined;
        },
        capacityPercent() {
            return Math.min(100, Math.round((this.event.guest_count / this.event.capacity) * 100));
        },
        capacityStatus() {
            return this.event.is_full ? this.$t('Event full') : spotsLeftLabel(this.event);
        },
        // The status above already says Ended, so an ended event gets no RSVP slot; a full one shows its notice instead,
        // with Join waitlist under it when the event takes one.
        hasActions() {
            return this.phase !== 'ended' && hasEventActions(this.event) && (!this.isFullForMe || !!this.event.waitlist);
        },
        // Once someone is going, or for a no-entry event anyone can attend.
        canAddToCalendar() {
            return this.phase !== 'ended' && (this.event.entry_type === 'none' || isSeated(this.event));
        },
        location() {
            return this.event.full_address || '';
        },
        mapLink() {
            return /^https?:\/\//i.test(this.event.map_url || '') ? this.event.map_url : '';
        },
        place() {
            if (this.isOnline) {
                return this.meetingLink || window.location.href;
            }

            return [this.event.venue, this.location, this.meetingLink].filter(Boolean).join(', ');
        },
        // Plain text for calendar apps; block tags become line breaks so words don't run together.
        summary() {
            const html = (this.event.description || '')
                .replace(/<li[^>]*>/gi, '• ')
                .replace(/<\/(p|h[1-6]|li|div)>|<br\s*\/?>/gi, '\n');
            const text = new DOMParser().parseFromString(html, 'text/html').body.textContent
                .replace(/\n{3,}/g, '\n\n')
                .trim();

            return `${text.slice(0, 600)}\n\n${window.location.href}`;
        },
    },
    mounted() {
        this.fetchEvent();
    },
    // A read still on its way must not title the next page's tab.
    beforeUnmount() {
        this.requestId++;
        this.stopCountdown && this.stopCountdown();
    },
    methods: {
        googleCalendarLink,
        saveIcs,
        applyResponse(response) {
            this.event = { ...this.event, ...response.event };
        },
        dateRange(start, end) {
            const from = dayjs(start);
            const last = lastDay(start, end);

            if (start.slice(0, 10) === last) {
                return from.format(dateFormat());
            }

            return `${from.format('MMM D')} – ${dayjs(last).format('MMM D, YYYY')}`;
        },
        timeRange(start, end, zone) {
            const format = start.slice(0, 10) === lastDay(start, end) ? timeFormat() : `MMM D, ${timeFormat()}`;
            const range = `${dayjs(start).format(format)} – ${dayjs(end).format(format)}`;

            return zone ? `${range} (${zone})` : range;
        },
        async fetchEvent() {
            const requestId = ++this.requestId;
            let feed = null;

            try {
                // The URL carries the event's own slug; its post's slug is what fcom reads it by.
                const { feed_slug: feedSlug } = await eventsApi.get('community/events/by-slug', { space: this.spaceSlug, slug: this.eventSlug });
                const response = await communityApi.get(`feeds/${feedSlug}/by-slug`);

                // The member left before both answers came back: the tab belongs to the page open now.
                if (requestId !== this.requestId) {
                    return;
                }

                feed = response.feed;
                this.feed = feed;
                this.event = feed.fluent_event || null;

                if (this.event) {
                    setPageTitle(this.event.title);
                }

                if (this.event && this.event.start_display === 'countdown' && this.phase === 'upcoming') {
                    this.stopCountdown = startCountdown(utc(this.event.start_at).valueOf(), (parts) => {
                        this.countdown = parts;
                    });
                }
            } catch (error) {
                this.event = null;
            } finally {
                this.loading = false;
            }

            // Once the Comments card is on the page to take it. The raw post: fcom tracks it with its own Vue.
            if (this.event && this.commentsOpen) {
                await this.$nextTick();
                this.onFeed(feed);
            }
        },
        goBack() {
            if (hasPortalHistory()) {
                this.router.back();
                return;
            }

            this.router.push(this.spaceSlug ? { name: 'fe_space_events', params: { space: this.spaceSlug } } : { name: 'fe_events' });
        },
    },
};
</script>
