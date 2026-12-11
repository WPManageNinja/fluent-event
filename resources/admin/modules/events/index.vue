<template>
    <transition name="fade" mode="out-in" appear>
        <div class="fe-page fe-page--compact fe-events">
            <!-- As the Calendars page: the title, then the view switch and Add Event; below, the period on the left and
                 the search and Filter on the right. -->
            <div class="fe-page__header fe-events__header">
                <h1 class="fe-page__title">{{ $t('Events') }}</h1>

                <div class="fe-page__actions">
                    <div id="fe-events-views" class="fe-events__views"></div>

                    <el-button
                        type="primary"
                        class="fe-events__add"
                        @click="goToCreate"
                    >
                        <RiIcon name="add-line" class="fe-events__add-icon" />
                        <span class="fe-events__add-text">{{ $t('Add Event') }}</span>
                    </el-button>
                </div>
            </div>

            <EventsView :period="period" show-calendar views-target="#fe-events-views" split-toolbar>
                <template #start>
                    <SegmentedSwitch
                        v-model="period"
                        class="fe-switch--plain fe-switch--tabs"
                        :options="periods"
                        :label="$t('Filter events by period')"
                        @change="rememberPeriod"
                    />
                </template>
            </EventsView>
        </div>
    </transition>
</template>

<script type="text/javascript">
    import RiIcon from '@/components/RiIcon.vue';
    import SegmentedSwitch from '@/components/SegmentedSwitch.vue';
    import Storage from '@/utils/Storage';
    import EventsView from './parts/EventsView.vue';

    export default {
        name: 'Events',
        components: {
            RiIcon,
            SegmentedSwitch,
            EventsView,
        },
        data() {
            const savedPeriod = Storage.get('events_period');

            return {
                period: ['', 'upcoming', 'past'].includes(savedPeriod) ? savedPeriod : 'upcoming',
            };
        },
        computed: {
            periods() {
                return [
                    { value: '', label: this.$t('All') },
                    { value: 'upcoming', label: this.$t('Upcoming') },
                    { value: 'past', label: this.$t('Past') },
                ];
            },
        },
        methods: {
            rememberPeriod(period) {
                Storage.set('events_period', period);
            },
            goToCreate() {
                this.$router.push({ name: 'event_create' });
            },
        },
        mounted() {
            this.$changeTitle(this.$t('Events'));
        },
    };
</script>
