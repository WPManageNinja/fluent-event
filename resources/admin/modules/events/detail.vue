<template>
    <transition name="fade" mode="out-in" appear>
        <div class="fe-page fe-event-page">
            <Skeleton v-if="loading" type="event_detail" />

            <ErrorState v-else-if="error" :message="error" @retry="fetchEvent" />

            <!-- A 404 leaves the event empty while the not-found page replaces this route. -->
            <template v-else-if="event.id">
                <div class="fe-page__header">
                    <div>
                        <nav class="fe-page__breadcrumb" :aria-label="$t('Breadcrumb')">
                            <router-link
                                class="fe-page__breadcrumb-link"
                                :to="{ name: 'events' }"
                            >
                                {{ $t('Events') }}
                            </router-link>

                            <el-icon class="fe-page__breadcrumb-separator" aria-hidden="true">
                                <ArrowRight />
                            </el-icon>
                        </nav>

                        <h1 class="fe-page__title">{{ event.title }}</h1>
                    </div>

                    <div class="fe-page__actions">
                        <el-button @click="shareVisible = true">
                            <el-icon aria-hidden="true"><Share /></el-icon>
                            <span>{{ $t('Share') }}</span>
                        </el-button>

                        <el-button
                            @click="goToEdit"
                        >
                            {{ $t('Edit Event') }}
                        </el-button>

                        <el-button tag="router-link" :to="cloneRoute">
                            <el-icon aria-hidden="true"><CopyDocument /></el-icon>
                            <span>{{ $t('Clone Event') }}</span>
                        </el-button>

                        <el-button tag="router-link" :to="activityRoute">
                            <el-icon aria-hidden="true"><Clock /></el-icon>
                            <span>{{ $t('Activity') }}</span>
                        </el-button>
                    </div>
                </div>

                <Tabs v-model="tab" :tabs="tabs">
                    <template #overview>
                        <div class="fe-card fe-event-overview">
                            <img
                                v-if="coverUrl"
                                class="fe-event-overview__cover"
                                :src="coverUrl"
                                :alt="$t('Cover image of %s', event.title)"
                            />

                            <div class="fe-event-overview__info">
                                <h2 class="fe-event-overview__title">{{ $t('Overview') }}</h2>

                                <div class="fe-event-overview__badges">
                                    <div class="fe-event-overview__badge">
                                        <span class="fe-event-overview__badge-label">{{ $t('Status') }}</span>

                                        <el-tag class="capitalize" :type="$eventStatusType(event.status)" size="small">
                                            {{ $eventStatusLabel(event.status) }}
                                        </el-tag>
                                    </div>

                                    <div class="fe-event-overview__badge">
                                        <span class="fe-event-overview__badge-label">{{ $t('Guests') }}</span>

                                        <span class="fe-badge">{{ guestCountLabel }}</span>
                                    </div>
                                </div>

                                <div class="fe-event-overview__row">
                                    <div class="fe-event-overview__date">
                                        <span class="fe-event-overview__date-month">{{ month }}</span>
                                        <span class="fe-event-overview__date-day">{{ day }}</span>
                                    </div>

                                    <div>
                                        <p class="fe-event-overview__row-title">{{ fullDate }}</p>
                                        <p class="fe-event-overview__row-text">{{ $formatTimeRange(event, 'browser') }}</p>
                                        <p v-if="showEventTime" class="fe-event-overview__row-text fe-event-overview__row-text--muted"><strong>{{ $t('Event local time:') }}</strong> {{ $formatTimeRange(event) }}</p>
                                    </div>
                                </div>

                                <div class="fe-event-overview__row">
                                    <span class="fe-event-overview__icon">
                                        <el-icon aria-hidden="true">
                                            <VideoCamera v-if="isOnline" />
                                            <LocationInformation v-else />
                                        </el-icon>
                                    </span>

                                    <div>
                                        <p v-if="isOnline" class="fe-event-overview__row-title">{{ $t('Online Event') }}</p>

                                        <template v-else>
                                            <p class="fe-event-overview__row-title">
                                                {{ event.location?.venue || $t('No venue yet') }}
                                            </p>

                                            <p v-if="location" class="fe-event-overview__row-text fe-event-overview__row-text--address">
                                                {{ location }}
                                            </p>

                                            <a
                                                v-if="mapLink"
                                                class="fe-event-overview__row-link"
                                                :href="mapLink"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                            >
                                                {{ $t('Open map') }}
                                            </a>
                                        </template>

                                        <a
                                            v-if="meetingUrl"
                                            class="fe-event-overview__row-link"
                                            :href="meetingUrl"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >
                                            {{ meetingUrl }}
                                        </a>
                                    </div>
                                </div>

                                <div v-if="event.calendar" class="fe-event-overview__row">
                                    <span class="fe-event-overview__icon">
                                        <span
                                            class="fe-color-swatch fe-event-overview__swatch"
                                            :style="{ background: calendarColor }"
                                        ></span>
                                    </span>

                                    <div>
                                        <router-link
                                            class="fe-event-overview__row-link"
                                            :to="{ name: 'calendar_detail', params: { id: event.calendar.id } }"
                                            :title="$t('Open %s', event.calendar.title)"
                                        >
                                            <span class="fe-event-overview__row-title">
                                                {{ event.calendar.title }}
                                            </span>

                                            <el-icon
                                                class="fe-event-overview__row-link-icon"
                                                aria-hidden="true"
                                            >
                                                <TopRight />
                                            </el-icon>
                                        </router-link>

                                        <p
                                            v-if="calendarStatus"
                                            class="fe-event-overview__row-text"
                                        >
                                            {{ $t('Calendar status: %s', $calendarStatusLabel(calendarStatus)) }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>

                    <template #description>
                        <div v-if="event.description" class="fe-card">
                            <div class="fe-rich-text" v-html="event.description"></div> <!-- coding-rules-scan:ignore — wp_kses_post runs in Event::getDescriptionAttribute() -->
                        </div>

                        <EmptyState
                            v-else
                            :title="$t('No description yet')"
                            :message="$t('The description tells guests what this event is about.')"
                        >
                            <template #action>
                                <el-button @click="goToEdit">{{ $t('Add Description') }}</el-button>
                            </template>
                        </EmptyState>
                    </template>

                    <template #guests>
                        <div class="fe-card">
                            <EventGuests :event-id="event.id" />
                        </div>
                    </template>

                    <template #settings>
                        <EventSettings :event="event" />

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
    import { ArrowRight, Clock, CopyDocument, LocationInformation, Share, TopRight, VideoCamera } from '@element-plus/icons-vue';
    import { daySpan, lastDay } from '@/utils/date';
    import Tabs from '@/components/Tabs.vue';
    import Skeleton from '@/components/Skeleton.vue';
    import ErrorState from '@/components/ErrorState.vue';
    import EmptyState from '@/components/EmptyState.vue';
    import EventGuests from './parts/EventGuests.vue';
    import EventDangerZone from './parts/EventDangerZone.vue';
    import EventSettings from './parts/EventSettings.vue';
    import EventShareModal from './parts/EventShareModal.vue';

    export default {
        name: 'EventDetail',
        components: {
            ArrowRight,
            Clock,
            CopyDocument,
            LocationInformation,
            Share,
            TopRight,
            VideoCamera,
            Tabs,
            Skeleton,
            ErrorState,
            EmptyState,
            EventGuests,
            EventDangerZone,
            EventSettings,
            EventShareModal,
        },
        data() {
            return {
                loading: true,
                error: '',
                tab: 'overview',
                event: {},
                publicUrl: '',
                shortcode: '',
                shareVisible: false,
            };
        },
        computed: {
            location() {
                return this.event.location?.full_address || '';
            },
            mapLink() {
                return this.$httpUrl(this.event.location?.map_url);
            },
            // As on the list cards: every guest of the event, from the event's own response.
            guestCountLabel() {
                return this.$_n('%d guest', '%d guests', this.event.guests_count || 0);
            },
            tabs() {
                return [
                    { value: 'overview', label: this.$t('Overview') },
                    { value: 'description', label: this.$t('Description') },
                    { value: 'guests', label: this.$t('Guests') },
                    { value: 'settings', label: this.$t('Settings') },
                ];
            },
            isOnline() {
                return this.event.venue_type === 'online';
            },
            activityRoute() {
                return { name: 'activity', query: { object_type: 'event', object_id: String(this.event.id), include_guests: '1' } };
            },
            cloneRoute() {
                return { name: 'event_create', query: { clone: this.event.slug } };
            },
            calendarStatus() {
                return this.event.calendar?.status || '';
            },
            calendarColor() {
                return this.$calendarColor(this.event.calendar);
            },
            month() {
                return this.$formatDate(this.start, 'MMM');
            },
            day() {
                return this.$formatDate(this.start, 'D');
            },
            isMultiDay() {
                return daySpan(this.start, this.end) > 1;
            },
            fullDate() {
                if (!this.isMultiDay) {
                    return this.$formatDate(this.start);
                }

                const start = this.$formatDate(this.start, 'MMM D');
                const end = this.$formatDate(lastDay(this.start, this.end), 'MMM D, YYYY');

                return `${start} – ${end}`;
            },
            // The viewer's clock leads; the event's own follows only when it reads differently.
            start() {
                return this.$browserClock(this.event.start_at);
            },
            end() {
                return this.$browserClock(this.event.end_at);
            },
            showEventTime() {
                return this.start !== this.event.start_at_local || this.end !== this.event.end_at_local;
            },
            meetingUrl() {
                return this.$httpUrl(this.event.meta?.online_meeting_url);
            },
            coverUrl() {
                return this.$httpUrl(this.event.meta?.cover_url);
            },
        },
        methods: {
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
        mounted() {
            this.fetchEvent();
        },
    };
</script>
