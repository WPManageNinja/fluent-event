<template>
    <transition name="fade" mode="out-in" appear>
        <div class="fe-home">
            <Skeleton v-if="loading" type="dashboard" />

            <ErrorState v-else-if="error" :message="error" @retry="fetchStats" />

            <template v-else>
                <header class="fe-home__greeting">
                    <img v-if="config.me?.avatar" class="fe-home__greeting-avatar" :src="config.me.avatar" alt="" />

                    <div class="fe-home__greeting-text">
                        <h1 class="fe-home__greeting-title">{{ greeting }}</h1>
                        <p class="fe-home__greeting-note">{{ $t('Welcome back to FluentEvent') }}</p>
                    </div>
                </header>

                <div class="fe-home__columns">
                    <div class="fe-home__main">
                        <div class="fe-home__stats">
                            <router-link
                                v-for="tile in tiles"
                                :key="tile.key"
                                :to="{ name: 'events' }"
                                class="fe-home__card fe-home__stat"
                            >
                                <span class="fe-home__stat-icon" :class="`fe-home__stat-icon--${tile.tint}`" aria-hidden="true">
                                    <RiIcon :name="tile.icon" />
                                </span>
                                <span class="fe-home__stat-text">
                                    <span class="fe-home__stat-label">{{ tile.label }}</span>
                                    <span class="fe-home__stat-value">{{ $formatNumber(tile.value) }}</span>
                                </span>
                            </router-link>
                        </div>

                        <GuestTrends />

                        <UpcomingEvents :events="upcomingEvents" />
                    </div>

                    <aside class="fe-home__aside">
                        <HappeningNow v-if="happeningNow" :event="happeningNow" />
                        <GettingStarted :steps="gettingStarted" />
                        <RecentActivities :items="recentActivities" />
                    </aside>
                </div>
            </template>
        </div>
    </transition>
</template>

<script type="text/javascript">
    import Skeleton from '@/components/Skeleton.vue';
    import ErrorState from '@/components/ErrorState.vue';
    import RiIcon from '@/components/RiIcon.vue';
    import GuestTrends from './parts/GuestTrends.vue';
    import UpcomingEvents from './parts/UpcomingEvents.vue';
    import HappeningNow from './parts/HappeningNow.vue';
    import GettingStarted from './parts/GettingStarted.vue';
    import RecentActivities from './parts/RecentActivities.vue';

    export default {
        name: 'Dashboard',
        components: {
            Skeleton,
            ErrorState,
            RiIcon,
            GuestTrends,
            UpcomingEvents,
            HappeningNow,
            GettingStarted,
            RecentActivities,
        },
        data() {
            return {
                loading: false,
                error: '',
                stats: {},
                upcomingEvents: [],
                happeningNow: null,
                gettingStarted: {},
                recentActivities: [],
            };
        },
        computed: {
            tiles() {
                const value = key => this.stats[key]?.amount || 0;

                return [
                    { key: 'total', label: this.$t('Total Events'), value: value('total_events'), icon: 'calendar-event-line', tint: 'blue' },
                    { key: 'upcoming', label: this.$t('Upcoming Events'), value: value('upcoming_events'), icon: 'calendar-schedule-line', tint: 'purple' },
                    { key: 'ongoing', label: this.$t('Ongoing Events'), value: value('ongoing_events'), icon: 'live-line', tint: 'red' },
                    { key: 'completed', label: this.$t('Completed Events'), value: value('completed_events'), icon: 'calendar-check-line', tint: 'green' },
                ];
            },
            firstName() {
                return (this.config.me?.full_name || '').trim().split(/\s+/)[0] || '';
            },
            greeting() {
                const hour = new Date().getHours();

                if (hour < 12) {
                    return this.$t('Good morning, %s', this.firstName);
                }

                return hour < 17
                    ? this.$t('Good afternoon, %s', this.firstName)
                    : this.$t('Good evening, %s', this.firstName);
            },
        },
        methods: {
            fetchStats() {
                this.$requestServer({
                    path: 'reports',
                    onSuccess: response => {
                        this.stats = response.stats || {};
                        this.upcomingEvents = response.upcoming_events || [];
                        this.happeningNow = response.happening_now || null;
                        this.gettingStarted = response.getting_started || {};
                        this.recentActivities = response.recent_activities || [];
                    },
                });
            },
        },
        mounted() {
            this.$changeTitle(this.$t('Dashboard'));
            this.fetchStats();
        },
    };
</script>
