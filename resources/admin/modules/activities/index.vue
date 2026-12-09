<template>
    <transition name="fade" mode="out-in" appear>
        <div class="fe-page fe-activities">
            <div class="fe-page__header">
                <div>
                    <nav class="fe-page__breadcrumb" :aria-label="$t('Breadcrumb')">
                        <router-link :to="{ name: 'dashboard' }" class="fe-page__breadcrumb-link">{{ $t('Dashboard') }}</router-link>
                        <el-icon class="fe-page__breadcrumb-separator" aria-hidden="true">
                            <ArrowRight />
                        </el-icon>
                    </nav>
                    <h1 class="fe-page__title">{{ $t('Activities') }}</h1>
                    <p class="fe-page__subtitle">{{ $t('What happened across your events, newest first.') }}</p>
                </div>
            </div>

            <div class="fe-activities__toolbar">
                <SegmentedSwitch
                    v-model="query.type"
                    class="fe-switch--compact"
                    :options="types"
                    :label="$t('Filter activities by type')"
                    :show-labels="true"
                    @change="changeType"
                />
            </div>

            <section class="fe-home__card fe-activities__card" :aria-busy="loading">
                <ErrorState v-if="error" :message="error" @retry="fetchActivities" />

                <template v-else>
                    <ActivityList
                        v-if="activities.length"
                        class="fe-loadable"
                        :class="{ 'fe-is-loading': loading }"
                        :items="activities"
                    />
                    <p v-else-if="!loading" class="fe-home__empty">{{ $t('No activity yet.') }}</p>
                    <Skeleton v-else />
                </template>
            </section>

            <Pagination
                v-if="pagination.total > 0"
                class="fe-activities__pagination"
                :pagination="pagination"
                :hide_on_single="true"
                @fetch="fetchActivities"
            />
        </div>
    </transition>
</template>

<script type="text/javascript">
    import { ArrowRight } from '@element-plus/icons-vue';
    import Skeleton from '@/components/Skeleton.vue';
    import ErrorState from '@/components/ErrorState.vue';
    import Pagination from '@/components/Pagination.vue';
    import SegmentedSwitch from '@/components/SegmentedSwitch.vue';
    import ActivityList from '@/modules/dashboard/parts/ActivityList.vue';

    export default {
        name: 'Activities',
        components: { ArrowRight, Skeleton, ErrorState, Pagination, SegmentedSwitch, ActivityList },
        data() {
            return {
                loading: false,
                error: '',
                activities: [],
                query: { type: '' },
                pagination: { current_page: 1, per_page: 20, total: 0 },
            };
        },
        computed: {
            types() {
                return [
                    { value: '', label: this.$t('All') },
                    { value: 'guest_registered', label: this.$t('Registrations') },
                    { value: 'guest_checked_in', label: this.$t('Check-ins') },
                    { value: 'guest_cancelled', label: this.$t('Cancellations') },
                    { value: 'event_created', label: this.$t('Created') },
                    { value: 'event_updated', label: this.$t('Updated') },
                    { value: 'event_completed', label: this.$t('Ended') },
                ];
            },
        },
        methods: {
            changeType() {
                this.pagination.current_page = 1;
                this.fetchActivities();
            },
            fetchActivities() {
                this.$requestServer({
                    path: 'reports/activities',
                    payload: {
                        type: this.query.type,
                        page: this.pagination.current_page,
                        per_page: this.pagination.per_page,
                    },
                    onSuccess: response => {
                        this.activities = response.activities || [];
                        this.pagination.total = response.total || 0;
                    },
                });
            },
        },
        mounted() {
            this.$changeTitle(this.$t('Activities'));
            this.fetchActivities();
        },
    };
</script>
