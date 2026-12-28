<template>
    <transition name="fade" mode="out-in" appear>
        <div class="fe-page fe-activity">
            <div class="fe-page__header">
                <h1 class="fe-page__title">{{ $t('Activity') }}</h1>
            </div>

            <div class="fe-card">
                <ActivityFilters
                    :filters="filters"
                    :activities="activities"
                    :actions="actions"
                    :channels="channels"
                    :action-label="actionLabel"
                    :object-type-label="objectTypeLabel"
                    @change="setFilters"
                    @reset="resetFilters"
                    @search="setSearch"
                />

                <el-skeleton v-if="loading && !fetched" :rows="6" animated />

                <ErrorState v-else-if="error" :message="error" @retry="fetchActivities" />

                <template v-else-if="activities.length">
                    <div
                        class="fe-activity__table"
                        :class="{ 'fe-is-loading': loading }"
                        role="table"
                        :aria-label="$t('Activity')"
                        :aria-busy="loading"
                    >
                        <div class="fe-activity__row fe-activity__row--head" role="row">
                            <span class="fe-activity__when" role="columnheader">{{ $t('When') }}</span>
                            <span class="fe-activity__what" role="columnheader">{{ $t('Activity') }}</span>
                            <span class="fe-activity__channel" role="columnheader">{{ $t('Channel') }}</span>
                        </div>

                        <div
                            v-for="row in activities"
                            :key="row.id"
                            class="fe-activity__row fe-activity__row--link"
                            role="row"
                            @click="openView(row.id)"
                        >
                            <span class="fe-activity__when" role="cell">
                                <button
                                    type="button"
                                    class="fe-activity__open"
                                    :aria-label="$t('View activity from %s', $formatDateTime(row.created_at))"
                                    @click.stop="openView(row.id)"
                                >{{ $formatDateTime(row.created_at) }}</button>
                            </span>
                            <span class="fe-activity__what" role="cell">
                                <span class="fe-activity-sentence">
                                    <template v-for="(part, index) in sentenceParts(row)" :key="index">
                                        <router-link v-if="part.route" :to="part.route" class="fe-activity-sentence__name" @click.stop>{{ part.text }}</router-link>
                                        <strong v-else-if="part.strong" class="fe-activity-sentence__name">{{ part.text }}</strong>
                                        <template v-else>{{ part.text }}</template>
                                    </template>
                                </span>
                            </span>
                            <span class="fe-activity__channel" role="cell">{{ channels[row.channel] || row.channel }}</span>
                        </div>
                    </div>

                    <Pagination :pagination="pagination" hide_on_single @fetch="changePage" />
                </template>

                <EmptyState
                    v-else
                    :title="$t('No activity found')"
                    :message="$t('Changes to events, calendars, venues, settings and guests show up here.')"
                />
            </div>

            <ActivityQuickView
                :model-value="!!viewId"
                :activity-id="viewId"
                :action-label="actionLabel"
                :actor-label="actorLabel"
                :object-type-label="objectTypeLabel"
                :channels="channels"
                @update:model-value="value => !value && closeView()"
            />
        </div>
    </transition>
</template>

<script type="text/javascript">
    import dayjs from 'dayjs';
    import EmptyState from '@/components/EmptyState.vue';
    import ErrorState from '@/components/ErrorState.vue';
    import Pagination from '@/components/Pagination.vue';
    import ActivityFilters from './parts/ActivityFilters.vue';
    import ActivityQuickView from './parts/ActivityQuickView.vue';
    import { activityParts } from './sentence';

    const ACTIONS = {
        event: ['event/created', 'event/updated', 'event/calendar_changed', 'event/deleted'],
        guest: [
            'guest/rsvp_going', 'guest/registered', 'guest/waitlisted', 'guest/left', 'guest/rejoined',
            'guest/created', 'guest/updated', 'guest/status_changed', 'guest/deleted', 'guest/bulk_updated', 'guest/bulk_deleted',
        ],
        calendar: ['calendar/created', 'calendar/updated', 'calendar/deleted'],
        venue: ['venue/created', 'venue/updated', 'venue/deleted'],
        settings: ['settings/general/updated', 'settings/email/updated', 'settings/email_notifications/updated'],
    };

    const DEFAULTS = {
        object_type: '',
        object_id: 0,
        include_guests: false,
        action: '',
        actor: 0,
        channel: '',
        from: '',
        to: '',
        sort: 'desc',
        search: '',
    };

    const PER_PAGE = 20;
    const PAGE_SIZES = [10, 20, 50, 80, 100];
    // dayjs rolls "2026-02-30" over to March, so a real date is one that comes back unchanged.
    const isDate = value => /^\d{4}-\d{2}-\d{2}$/.test(value || '') && dayjs(value).format('YYYY-MM-DD') === value;
    const toId = value => (/^\d+$/.test(String(value || '')) ? Number(value) : 0);

    export default {
        name: 'Activity',
        components: {
            EmptyState,
            ErrorState,
            Pagination,
            ActivityFilters,
            ActivityQuickView,
        },
        data() {
            return {
                actions: ACTIONS,
                loading: false,
                fetched: false,
                error: '',
                activities: [],
                pagination: {
                    total: 0,
                    per_page: PER_PAGE,
                    current_page: 1,
                },
                // Bumped by every request, so an answer for an older page or filter is dropped.
                listVersion: 0,
                fetchedKey: '',
                filters: { ...DEFAULTS },
                viewId: 0,
            };
        },
        computed: {
            channels() {
                return {
                    admin: this.$t('Admin'),
                    public: this.$t('Public page'),
                    fcom: this.$t('Community'),
                    portal: this.$t('Portal'),
                    system: this.$t('System'),
                };
            },
        },
        watch: {
            '$route.query': {
                handler() {
                    if (this.$route.name !== 'activity') {
                        return;
                    }

                    this.readQuery();

                    if (this.listKey() !== this.fetchedKey) {
                        this.fetchActivities();
                    }
                },
            },
        },
        methods: {
            actionLabel(action) {
                return {
                    'event/created': this.$t('Event created'),
                    'event/updated': this.$t('Event updated'),
                    'event/calendar_changed': this.$t('Event moved to another calendar'),
                    'event/deleted': this.$t('Event deleted'),
                    'guest/rsvp_going': this.$t('Said going'),
                    'guest/registered': this.$t('Registered'),
                    'guest/waitlisted': this.$t('Joined the waitlist'),
                    'guest/left': this.$t('Said not going'),
                    'guest/rejoined': this.$t('Came back'),
                    'guest/created': this.$t('Guest added'),
                    'guest/updated': this.$t('Guest details updated'),
                    'guest/status_changed': this.$t('Guest status changed'),
                    'guest/deleted': this.$t('Guest removed'),
                    'guest/bulk_updated': this.$t('Guest status changed in bulk'),
                    'guest/bulk_deleted': this.$t('Guest removed in bulk'),
                    'calendar/created': this.$t('Calendar created'),
                    'calendar/updated': this.$t('Calendar updated'),
                    'calendar/deleted': this.$t('Calendar deleted'),
                    'venue/created': this.$t('Venue created'),
                    'venue/updated': this.$t('Venue updated'),
                    'venue/deleted': this.$t('Venue deleted'),
                    'settings/general/updated': this.$t('General settings updated'),
                    'settings/email/updated': this.$t('Email settings updated'),
                    'settings/email_notifications/updated': this.$t('Email notification settings updated'),
                }[action] || action;
            },
            objectTypeLabel(type) {
                return {
                    event: this.$t('Event'),
                    guest: this.$t('Guest'),
                    calendar: this.$t('Calendar'),
                    venue: this.$t('Venue'),
                    settings: this.$t('Settings'),
                }[type] || type;
            },
            sentenceParts(row) {
                return activityParts(this.$t, row, this.actorLabel(row));
            },
            actorLabel(row) {
                // Only a guest row names a visitor.
                if (!row.actor_id && (row.channel === 'system' || row.object_type !== 'guest')) {
                    return this.$t('System');
                }

                return row.actor_id ? row.actor_name : this.$t('%s (visitor)', row.actor_name || '');
            },
            // The URL is the filters' source of truth; anything it holds that isn't valid is dropped.
            readQuery() {
                const query = this.$route.query;
                const objectType = Object.keys(ACTIONS).includes(query.object_type) ? query.object_type : '';
                const objectId = objectType && objectType !== 'settings' && objectType !== 'guest' ? toId(query.object_id) : 0;
                const from = isDate(query.from) ? query.from : '';
                const to = isDate(query.to) ? query.to : '';

                this.filters = {
                    object_type: objectType,
                    object_id: objectId,
                    include_guests: objectType === 'event' && !!objectId && query.include_guests === '1',
                    action: (objectType ? ACTIONS[objectType] : Object.values(ACTIONS).flat()).includes(query.action) ? query.action : '',
                    actor: toId(query.actor),
                    channel: Object.keys(this.channels).includes(query.channel) ? query.channel : '',
                    from: from && to ? from : '',
                    to: from && to ? to : '',
                    sort: query.sort === 'asc' ? 'asc' : 'desc',
                    search: typeof query.search === 'string' ? query.search.trim() : '',
                };

                this.viewId = toId(query.view);
                this.pagination.current_page = toId(query.page) || 1;
                this.pagination.per_page = PAGE_SIZES.includes(toId(query.per_page)) ? toId(query.per_page) : PER_PAGE;
            },
            buildQuery(filters, view, page = 1) {
                const query = {};

                Object.keys(DEFAULTS).forEach(key => {
                    if (filters[key] !== DEFAULTS[key]) {
                        query[key] = filters[key] === true ? '1' : String(filters[key]);
                    }
                });

                if (page > 1) {
                    query.page = String(page);
                }

                if (this.pagination.per_page !== PER_PAGE) {
                    query.per_page = String(this.pagination.per_page);
                }

                if (view) {
                    query.view = String(view);
                }

                return query;
            },
            // A filter is a step back can undo; the search box and the quick view only replace the entry.
            navigate(filters, view, replace = false, page = 1) {
                this.$router[replace ? 'replace' : 'push']({ name: 'activity', query: this.buildQuery(filters, view, page) });
            },
            changePage() {
                this.navigate(this.filters, 0, false, this.pagination.current_page);
            },
            listKey() {
                return JSON.stringify([this.filters, this.pagination.current_page, this.pagination.per_page]);
            },
            setFilters(changes) {
                this.navigate({ ...this.filters, ...changes }, 0);
            },
            resetFilters() {
                this.setFilters({ ...DEFAULTS, sort: this.filters.sort, search: this.filters.search });
            },
            setSearch(search) {
                this.navigate({ ...this.filters, search: search.trim() }, 0, true);
            },
            openView(id) {
                this.navigate(this.filters, id, true, this.pagination.current_page);
            },
            closeView() {
                this.navigate(this.filters, 0, true, this.pagination.current_page);
            },
            fetchActivities() {
                const version = ++this.listVersion;
                this.fetchedKey = this.listKey();

                this.$requestServer({
                    path: 'activities',
                    payload: {
                        ...this.buildQuery(this.filters),
                        page: this.pagination.current_page,
                        per_page: this.pagination.per_page,
                    },
                    onSuccess: response => {
                        if (version !== this.listVersion) {
                            return;
                        }

                        const lastPage = response.activities.last_page;

                        if (!response.activities.data.length && this.pagination.current_page > lastPage) {
                            this.navigate(this.filters, this.viewId, true, lastPage);
                            return;
                        }

                        this.fetched = true;
                        this.activities = response.activities.data;
                        this.pagination.total = response.activities.total;
                    },
                    onError: () => {
                        this.activities = [];
                        this.pagination.total = 0;
                    },
                });
            },
        },
        mounted() {
            this.$changeTitle(this.$t('Activity'));
            this.readQuery();
            this.fetchActivities();
        },
    };
</script>
