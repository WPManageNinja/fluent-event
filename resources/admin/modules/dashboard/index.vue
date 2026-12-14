<template>
    <transition name="fade" mode="out-in" appear>
        <div class="fe-page fe-dashboard">
            <Skeleton v-if="loading" type="dashboard" />

            <ErrorState v-else-if="error" :message="error" @retry="fetchStats" />

            <el-row v-else :gutter="20">
                <!-- Left side stats and charts. -->
                <el-col :md="16" :sm="24">
                    <header class="fe-dashboard__greeting">
                        <img
                            v-if="config.me.avatar"
                            class="fe-dashboard__greeting-avatar"
                            :src="config.me.avatar"
                            :alt="config.me.full_name"
                        />

                        <div class="fe-dashboard__greeting-text">
                            <h1 class="fe-dashboard__greeting-name">{{ config.me.full_name }}</h1>
                            <p class="fe-dashboard__greeting-note">
                                {{ $t('Welcome to FluentEvent') }}
                            </p>
                        </div>
                    </header>

                    <StatGroups :stats="stats" />

                    <GuestGrowth
                        :section-title="$t('Guest Trends')"
                        end-point="reports/guest-trends"
                    />
                </el-col>

                <el-col :md="8" :sm="24">
                    <section class="fe-dashboard__card">
                        <h2 class="fe-dashboard__card-title">{{ $t('Recent Activity') }}</h2>

                        <ErrorState v-if="activityError" :message="activityError" @retry="fetchActivity" />

                        <template v-else-if="recentActivity.length">
                            <router-link
                                v-for="row in recentActivity"
                                :key="`activity-${row.id}`"
                                :to="{ name: 'activity', query: { view: String(row.id) } }"
                                class="fe-dashboard__event"
                            >
                                <span class="fe-dashboard__event-info">
                                    <span class="fe-dashboard__event-title">{{ activityLine(row) }}</span>
                                    <span class="fe-dashboard__event-meta">{{ actorLabel(row) }} · {{ $formatDateTime(row.created_at) }}</span>
                                </span>
                            </router-link>
                        </template>
                        <p v-else class="fe-dashboard__empty">
                            {{ $t('Changes to events, calendars, venues, settings and guests show up here.') }}
                        </p>
                    </section>

                    <section class="fe-dashboard__card">
                        <h2 class="fe-dashboard__card-title">{{ $t('Ongoing Events') }}</h2>

                        <template v-if="ongoingEvents.length">
                            <EventListItem
                                v-for="event in ongoingEvents"
                                :key="`ongoing-${event.id}`"
                                :event="event"
                                :meta="$t('Ends %s', $formatDateTime($browserClock(event.end_at)))"
                            />
                        </template>
                        <p v-else class="fe-dashboard__empty">
                            {{ $t('No events are running right now.') }}
                        </p>
                    </section>

                    <section class="fe-dashboard__card">
                        <h2 class="fe-dashboard__card-title">{{ $t('Upcoming Events') }}</h2>

                        <template v-if="upcomingEvents.length">
                            <EventListItem
                                v-for="event in upcomingEvents"
                                :key="`upcoming-${event.id}`"
                                :event="event"
                                :meta="$t('Starts %s', $formatDateTime($browserClock(event.start_at)))"
                            />
                        </template>
                        <p v-else class="fe-dashboard__empty">
                            {{ $t('Upcoming events will be shown here.') }}
                        </p>
                    </section>

                    <section class="fe-dashboard__card">
                        <h2 class="fe-dashboard__card-title">{{ $t('Top Events') }}</h2>

                        <template v-if="topEvents.length">
                            <EventListItem
                                v-for="event in topEvents"
                                :key="`top-${event.id}`"
                                :event="event"
                                :meta="eventCalendarMeta(event)"
                                :count="$_n('%d guest', '%d guests', event.guests_count)"
                            />
                        </template>
                        <p v-else class="fe-dashboard__empty">
                            {{ $t('No guests joined yet.') }}
                        </p>
                    </section>
                </el-col>
            </el-row>
        </div>
    </transition>
</template>

<script type="text/javascript">
    import { Refresh } from '@element-plus/icons-vue';
    import Skeleton from '@/components/Skeleton.vue';
    import ErrorState from '@/components/ErrorState.vue';
    import GuestGrowth from './parts/GuestGrowth.vue';
    import StatGroups from './parts/StatGroups.vue';
    import EventListItem from './parts/EventListItem.vue';
    import { actionLabel, actorLabel } from '@/modules/activity/labels';

    export default {
        name: 'Dashboard',
        components: {
            Refresh,
            Skeleton,
            ErrorState,
            GuestGrowth,
            StatGroups,
            EventListItem,
        },
        data() {
            return {
                loading: false,
                error: '',
                stats: {},
                ongoingEvents: [],
                upcomingEvents: [],
                topEvents: [],
                recentActivity: [],
                loadingActivity: false,
                activityError: '',
            };
        },
        methods: {
            fetchStats() {
                this.$requestServer({
                    path: 'reports',
                    onSuccess: response => {
                        this.error = '';
                        this.stats = response.stats;
                        this.ongoingEvents = response.ongoing_events;
                        this.upcomingEvents = response.upcoming_events;
                        this.topEvents = response.top_events;
                    },
                });
            },
            // Its own request: a slow or failed activity read never holds up the stats.
            fetchActivity() {
                this.$requestServer({
                    path: 'activities',
                    payload: { per_page: 6 },
                    loadingState: 'loadingActivity',
                    errorState: 'activityError',
                    onSuccess: response => {
                        this.recentActivity = response.activities.data;
                    },
                });
            },
            activityLine(row) {
                const label = actionLabel(this.$t, row.action);

                return row.title ? this.$t('%s: %s', label, row.title) : label;
            },
            actorLabel(row) {
                return actorLabel(this.$t, row);
            },
            formatEventDate(date) {
                return this.$formatDate(date, 'MMM D, hh:mm A');
            },
            eventCalendarMeta(event) {
                return event.calendar?.title
                    ? this.$t('Calendar: %s', event.calendar.title)
                    : this.$formatDateTime(this.$browserClock(event.start_at));
            },
        },
        mounted() {
            this.$changeTitle(this.$t('Dashboard'));
            this.fetchStats();
            this.fetchActivity();
        },
    };
</script>
