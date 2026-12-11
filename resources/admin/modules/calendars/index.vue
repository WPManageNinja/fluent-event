<template>
    <transition name="fade" mode="out-in" appear>
        <div class="fe-page fe-calendars">
            <!-- As the design (Figma 1384:19295): the title, then the grid / list switch and the primary button. -->
            <div class="fe-page__header">
                <h1 class="fe-page__title">{{ $t('Calendars') }}</h1>

                <div class="fe-page__actions">
                    <SegmentedSwitch
                        v-if="!isOnboarding && !isNarrow"
                        v-model="view"
                        class="fe-switch--plain fe-calendars__view-switch"
                        :options="views"
                        :label="$t('Switch between list and card view')"
                        @change="rememberView"
                    />

                    <el-button type="primary" @click="goToCreate">
                        <el-icon><Plus /></el-icon>
                        <span>{{ $t('Create Calendar') }}</span>
                    </el-button>
                </div>
            </div>

            <template v-if="!isOnboarding">
                <!-- The status tabs on the left, the search on the right. -->
                <div class="fe-calendars__filter-bar">
                    <div class="fe-calendars__tabs" role="group" :aria-label="$t('Filter calendars by status')">
                        <button
                            v-for="status in statuses"
                            :key="status.value"
                            type="button"
                            class="fe-calendars__tab"
                            :class="{ 'fe-calendars__tab--active': status.value === query.status }"
                            :aria-pressed="String(status.value === query.status)"
                            @click="filterBy(status.value)"
                        >
                            {{ status.count ? $t('%s (%d)', status.label, status.count) : status.label }}
                        </button>
                    </div>

                    <SearchInput
                        v-model="query.search"
                        class="fe-calendars__search"
                        :placeholder="$t('Search Calendar')"
                        type="search_on_enter"
                        @search="fetchCalendars"
                    >
                        <template #prefix>
                            <RiIcon name="search-line" class="fe-calendars__search-icon" />
                        </template>
                    </SearchInput>
                </div>

                <div v-if="loading && !fetched" class="fe-calendars__card">
                    <Skeleton type="calendar-list" />
                </div>

                <div v-else-if="error" class="fe-calendars__card">
                    <ErrorState :message="error" @retry="fetchCalendars" />
                </div>

                <div
                    v-else-if="calendars.length"
                    class="fe-loadable fe-calendars__groups"
                    :class="{ 'fe-is-loading': loading }"
                    :aria-busy="loading"
                >
                    <section
                        v-for="group in groups"
                        :key="group.key"
                        class="fe-calendars__group"
                        :aria-labelledby="`fe-calendars-group-${group.key}`"
                    >
                        <div class="fe-calendars__group-head">
                            <div class="fe-calendars__group-name">
                                <img
                                    v-if="group.key === 'community'"
                                    class="fe-calendars__group-logo"
                                    :src="appVars.fcom_logo"
                                    width="24"
                                    height="24"
                                    alt=""
                                />
                                <h2 :id="`fe-calendars-group-${group.key}`" class="fe-calendars__group-title">{{ group.title }}</h2>
                                <span class="fe-calendars__group-count">{{ group.calendars.length }}</span>
                            </div>
                            <p class="fe-calendars__group-description">{{ group.description }}</p>
                        </div>

                        <CalendarsTable v-if="shownView === 'list'" :calendars="group.calendars" @updated="fetchCalendars" />

                        <ul v-else class="fe-calendars__list fe-calendars__list--cards">
                            <CalendarRow
                                v-for="calendar in group.calendars"
                                :key="calendar.id"
                                :calendar="calendar"
                                @updated="fetchCalendars"
                            />
                        </ul>
                    </section>
                </div>

                <EmptyState
                    v-else-if="isFiltered"
                    :title="$t('No calendars found')"
                    :message="$t('No calendars match your search.')"
                />
            </template>

            <EmptyState
                v-else
                :title="$t('Create your first calendar')"
                :message="$t('A calendar holds your events. You need one before you can add an event.')"
            >
                <template #action>
                    <el-button
                        type="primary"
                        @click="goToCreate"
                    >
                        {{ $t('Create Calendar') }}
                    </el-button>
                </template>
            </EmptyState>
        </div>
    </transition>
</template>

<script type="text/javascript">
    import { Plus } from '@element-plus/icons-vue';
    import SearchInput from '@/components/SearchInput.vue';
    import RiIcon from '@/components/RiIcon.vue';
    import ErrorState from '@/components/ErrorState.vue';
    import EmptyState from '@/components/EmptyState.vue';
    import Skeleton from '@/components/Skeleton.vue';
    import SegmentedSwitch from '@/components/SegmentedSwitch.vue';
    import Storage from '@/utils/Storage';
    import CalendarRow from './parts/CalendarRow.vue';
    import CalendarsTable from './parts/CalendarsTable.vue';

    export default {
        name: 'Calendars',
        components: {
            Plus,
            SearchInput,
            RiIcon,
            ErrorState,
            EmptyState,
            Skeleton,
            SegmentedSwitch,
            CalendarRow,
            CalendarsTable,
        },
        data() {
            return {
                loading: false,
                fetched: false,
                error: '',
                calendars: [],
                counts: {},
                view: Storage.get('calendars_view') === 'cards' ? 'cards' : 'list',
                isNarrow: false,
                narrowQuery: null,
                query: {
                    search: '',
                    status: '',
                },
            };
        },
        computed: {
            statuses() {
                return [
                    { value: '', label: this.$t('All') },
                    ...this.$calendarStatuses(),
                ].map(({ value, label }) => ({
                    value,
                    label,
                    count: this.counts[value || 'all'] || 0,
                }));
            },
            views() {
                return [
                    { value: 'cards', label: this.$t('Cards'), icon: 'layout-grid-line' },
                    { value: 'list', label: this.$t('List'), icon: 'list-unordered' },
                ];
            },
            groups() {
                return [
                    {
                        key: 'site',
                        title: this.$t('Own calendars'),
                        description: this.$t('Calendars you create and manage here.'),
                        calendars: this.calendars.filter(calendar => !calendar.meta?.fcom_space_id && !calendar.meta?.fcom_global),
                    },
                    {
                        key: 'community',
                        title: this.$t('FluentCommunity Spaces'),
                        description: this.$t('Created automatically for your spaces.'),
                        calendars: this.calendars.filter(calendar => calendar.meta?.fcom_space_id || calendar.meta?.fcom_global),
                    },
                ].filter(group => group.calendars.length);
            },
            // A phone has no room for the table's five columns, so it gets the cards; the chosen view is kept for wider screens.
            shownView() {
                return this.isNarrow ? 'cards' : this.view;
            },
            isFiltered() {
                return !!this.query.search || !!this.query.status;
            },
            isOnboarding() {
                return this.fetched && !this.loading && !this.error && !this.calendars.length && !this.isFiltered;
            },
        },
        methods: {
            fetchCalendars() {
                this.$requestServer({
                    path: 'calendars',
                    payload: {
                        search: this.query.search,
                        status: this.query.status,
                    },
                    onSuccess: response => {
                        this.fetched = true;
                        this.calendars = response.calendars;
                        this.counts = response.counts;
                    },
                    onError: () => {
                        this.calendars = [];
                    },
                });
            },
            filterBy(status) {
                if (status === this.query.status) return;

                this.query.status = status;
                this.fetchCalendars();
            },
            rememberView(view) {
                Storage.set('calendars_view', view);
            },
            goToCreate() {
                this.$router.push({ name: 'calendar_create' });
            },
            syncNarrow() {
                this.isNarrow = !!this.narrowQuery?.matches;
            },
        },
        mounted() {
            this.$changeTitle(this.$t('Calendars'));
            this.fetchCalendars();

            if (window.matchMedia) {
                this.narrowQuery = window.matchMedia('(max-width: 782px)');
                this.syncNarrow();
                this.narrowQuery.addEventListener('change', this.syncNarrow);
            }
        },
        beforeUnmount() {
            this.narrowQuery?.removeEventListener('change', this.syncNarrow);
        },
    };
</script>
