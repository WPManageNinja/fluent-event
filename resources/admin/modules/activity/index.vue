<template>
    <transition name="fade" mode="out-in" appear>
        <div class="fe-page fe-activity">
            <div class="fe-page__header">
                <h1 class="fe-page__title">{{ $t('Activity') }}</h1>
            </div>

            <div class="fe-card">
                <div class="fe-activity__filters">
                    <el-select
                        :model-value="filters.object_type"
                        class="fe-activity__filter"
                        :aria-label="$t('Type')"
                        :placeholder="$t('All types')"
                        clearable
                        @update:model-value="setObjectType"
                    >
                        <el-option v-for="type in objectTypes" :key="type.value" :label="type.label" :value="type.value" />
                    </el-select>

                    <el-select
                        v-if="pickerType"
                        :model-value="filters.object_id || null"
                        class="fe-activity__filter fe-activity__filter--wide"
                        :aria-label="pickerLabel"
                        :placeholder="pickerLabel"
                        filterable
                        clearable
                        :remote="pickerType === 'event'"
                        :remote-method="searchEvents"
                        :loading="loadingObjects"
                        @update:model-value="value => setFilters({ object_id: value || 0, include_guests: value ? filters.include_guests : false })"
                    >
                        <el-option v-for="option in objectOptions" :key="option.id" :label="option.label" :value="option.id" />
                    </el-select>

                    <el-checkbox
                        v-if="filters.object_type === 'event' && filters.object_id"
                        :model-value="filters.include_guests"
                        class="fe-activity__guests"
                        @update:model-value="value => setFilters({ include_guests: value })"
                    >{{ $t('Include guest activity') }}</el-checkbox>

                    <el-select
                        :model-value="filters.action"
                        class="fe-activity__filter fe-activity__filter--wide"
                        :aria-label="$t('Action')"
                        :placeholder="$t('All actions')"
                        filterable
                        clearable
                        @update:model-value="value => setFilters({ action: value || '' })"
                    >
                        <el-option v-for="action in actionOptions" :key="action" :label="actionLabel(action)" :value="action" />
                    </el-select>

                    <el-select
                        :model-value="filters.actor || null"
                        class="fe-activity__filter"
                        :aria-label="$t('Person')"
                        :placeholder="$t('Anyone')"
                        filterable
                        clearable
                        remote
                        :remote-method="searchUsers"
                        :loading="loadingUsers"
                        @update:model-value="value => setFilters({ actor: value || 0 })"
                    >
                        <el-option v-for="user in userOptions" :key="user.id" :label="user.name" :value="user.id" />
                    </el-select>

                    <el-select
                        :model-value="filters.channel"
                        class="fe-activity__filter"
                        :aria-label="$t('Channel')"
                        :placeholder="$t('All channels')"
                        clearable
                        @update:model-value="value => setFilters({ channel: value || '' })"
                    >
                        <el-option v-for="(label, value) in channels" :key="value" :label="label" :value="value" />
                    </el-select>

                    <el-date-picker
                        :model-value="dateRange"
                        class="fe-activity__dates"
                        type="daterange"
                        value-format="YYYY-MM-DD"
                        :start-placeholder="$t('From')"
                        :end-placeholder="$t('To')"
                        :aria-label="$t('Date range')"
                        @update:model-value="setDates"
                    />

                    <el-select
                        :model-value="filters.sort"
                        class="fe-activity__filter"
                        :aria-label="$t('Sort')"
                        @update:model-value="value => setFilters({ sort: value })"
                    >
                        <el-option :label="$t('Newest first')" value="desc" />
                        <el-option :label="$t('Oldest first')" value="asc" />
                    </el-select>

                    <SearchInput
                        v-model="searchText"
                        class="fe-activity__search"
                        :placeholder="$t('Search by name or title')"
                        type="search_on_enter"
                        @search="setSearch"
                    />
                </div>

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
                            <span class="fe-activity__who" role="columnheader">{{ $t('Who') }}</span>
                            <span class="fe-activity__what" role="columnheader">{{ $t('Activity') }}</span>
                            <span class="fe-activity__object" role="columnheader">{{ $t('On') }}</span>
                            <span class="fe-activity__channel" role="columnheader">{{ $t('Channel') }}</span>
                        </div>

                        <div v-for="row in activities" :key="row.id" class="fe-activity__row" role="row">
                            <span class="fe-activity__when" role="cell">{{ $formatDateTime(row.created_at) }}</span>
                            <span class="fe-activity__who" role="cell">{{ actorLabel(row) }}</span>
                            <span class="fe-activity__what" role="cell">
                                <button type="button" class="fe-activity__open" @click="openView(row.id)">{{ actionLabel(row.action) }}</button>
                            </span>
                            <span class="fe-activity__object" role="cell">
                                <span class="fe-activity__title">{{ row.title || objectTypeLabel(row.object_type) }}</span>
                                <span class="fe-activity__type">{{ objectTypeLabel(row.object_type) }}</span>
                            </span>
                            <span class="fe-activity__channel" role="cell">{{ channels[row.channel] || row.channel }}</span>
                        </div>
                    </div>

                    <div v-if="nextCursor" class="fe-activity__more">
                        <el-button :loading="loadingMore" @click="loadMore">{{ $t('Load more') }}</el-button>
                    </div>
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
    import EmptyState from '@/components/EmptyState.vue';
    import ErrorState from '@/components/ErrorState.vue';
    import SearchInput from '@/components/SearchInput.vue';
    import ActivityQuickView from './parts/ActivityQuickView.vue';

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
    const isDate = value => /^\d{4}-\d{2}-\d{2}$/.test(value || '');
    const toId = value => (/^\d+$/.test(String(value || '')) ? Number(value) : 0);

    export default {
        name: 'Activity',
        components: {
            EmptyState,
            ErrorState,
            SearchInput,
            ActivityQuickView,
        },
        data() {
            return {
                loading: false,
                loadingMore: false,
                loadingObjects: false,
                loadingUsers: false,
                fetched: false,
                error: '',
                activities: [],
                nextCursor: null,
                // Bumped by every fresh list, so a "Load more" answer for the old filters is dropped.
                listVersion: 0,
                filters: { ...DEFAULTS },
                searchText: '',
                viewId: 0,
                objectOptions: [],
                userOptions: [],
            };
        },
        computed: {
            objectTypes() {
                return Object.keys(ACTIONS).map(value => ({ value, label: this.objectTypeLabel(value) }));
            },
            channels() {
                return {
                    admin: this.$t('Admin'),
                    public: this.$t('Public page'),
                    fcom: this.$t('Community'),
                    portal: this.$t('Portal'),
                    system: this.$t('System'),
                };
            },
            actionOptions() {
                return this.filters.object_type ? ACTIONS[this.filters.object_type] : Object.values(ACTIONS).flat();
            },
            pickerType() {
                return ['event', 'calendar', 'venue'].includes(this.filters.object_type) ? this.filters.object_type : '';
            },
            pickerLabel() {
                return {
                    event: this.$t('All events'),
                    calendar: this.$t('All calendars'),
                    venue: this.$t('All venues'),
                }[this.pickerType];
            },
            dateRange() {
                return this.filters.from && this.filters.to ? [this.filters.from, this.filters.to] : null;
            },
        },
        watch: {
            '$route.query': {
                handler() {
                    if (this.$route.name !== 'activity') {
                        return;
                    }

                    const previous = JSON.stringify(this.filters);
                    this.readQuery();

                    if (JSON.stringify(this.filters) !== previous || !this.fetched) {
                        this.fetchActivities();
                    }
                },
            },
            pickerType() {
                this.loadObjectOptions();
            },
            'filters.object_id'() {
                if (this.pickerType === 'event') {
                    this.loadPickedEvent();
                }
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
            actorLabel(row) {
                if (!row.actor_id && row.channel === 'system') {
                    return this.$t('System');
                }

                return row.actor_id ? row.actor_name : this.$t('%s (visitor)', row.actor_name || '');
            },
            // The URL is the filters' source of truth; anything it holds that isn't valid is dropped.
            readQuery() {
                const query = this.$route.query;
                const objectType = ACTIONS[query.object_type] ? query.object_type : '';
                const objectId = objectType && objectType !== 'settings' && objectType !== 'guest' ? toId(query.object_id) : 0;
                const from = isDate(query.from) ? query.from : '';
                const to = isDate(query.to) ? query.to : '';

                this.filters = {
                    object_type: objectType,
                    object_id: objectId,
                    include_guests: objectType === 'event' && !!objectId && query.include_guests === '1',
                    action: (objectType ? ACTIONS[objectType] : Object.values(ACTIONS).flat()).includes(query.action) ? query.action : '',
                    actor: toId(query.actor),
                    channel: this.channels[query.channel] ? query.channel : '',
                    from: from && to ? from : '',
                    to: from && to ? to : '',
                    sort: query.sort === 'asc' ? 'asc' : 'desc',
                    search: typeof query.search === 'string' ? query.search.trim() : '',
                };

                this.searchText = this.filters.search;
                this.viewId = toId(query.view);
            },
            buildQuery(filters, view) {
                const query = {};

                Object.keys(DEFAULTS).forEach(key => {
                    if (filters[key] !== DEFAULTS[key]) {
                        query[key] = filters[key] === true ? '1' : String(filters[key]);
                    }
                });

                if (view) {
                    query.view = String(view);
                }

                return query;
            },
            // A filter is a step back can undo; the search box and the quick view only replace the entry.
            navigate(filters, view, replace = false) {
                this.$router[replace ? 'replace' : 'push']({ name: 'activity', query: this.buildQuery(filters, view) });
            },
            setFilters(changes) {
                this.navigate({ ...this.filters, ...changes }, 0);
            },
            setObjectType(type) {
                // What hangs off the old type can't carry over.
                this.setFilters({ object_type: type || '', object_id: 0, include_guests: false, action: '' });
            },
            setDates(range) {
                this.setFilters({ from: range ? range[0] : '', to: range ? range[1] : '' });
            },
            setSearch() {
                this.navigate({ ...this.filters, search: this.searchText.trim() }, 0, true);
            },
            openView(id) {
                this.navigate(this.filters, id, true);
            },
            closeView() {
                this.navigate(this.filters, 0, true);
            },
            payload(cursor) {
                const payload = { ...this.buildQuery(this.filters), per_page: PER_PAGE };

                if (cursor) {
                    payload.cursor = cursor;
                }

                return payload;
            },
            fetchActivities() {
                this.listVersion += 1;
                this.loadingMore = false;

                this.$requestServer({
                    path: 'activities',
                    payload: this.payload(),
                    onSuccess: response => {
                        this.fetched = true;
                        this.activities = response.activities;
                        this.nextCursor = response.next_cursor;
                        this.rememberActors(response.activities);
                    },
                    onError: () => {
                        this.activities = [];
                        this.nextCursor = null;
                    },
                });
            },
            loadMore() {
                const version = this.listVersion;

                this.$requestServer({
                    path: 'activities',
                    payload: this.payload(this.nextCursor),
                    loadingState: 'loadingMore',
                    errorState: null,
                    errorNotify: true,
                    onSuccess: response => {
                        if (version !== this.listVersion) {
                            return;
                        }

                        this.activities = this.activities.concat(response.activities);
                        this.nextCursor = response.next_cursor;
                        this.rememberActors(response.activities);
                    },
                });
            },
            // The person filter shows a name for an id from the URL once a row by them is on screen.
            rememberActors(rows) {
                rows.forEach(row => {
                    if (row.actor_id && !this.userOptions.some(user => user.id === row.actor_id)) {
                        this.userOptions.push({ id: row.actor_id, name: row.actor_name });
                    }
                });
            },
            searchUsers(search) {
                this.$requestServer({
                    path: 'users',
                    payload: { search },
                    loadingState: 'loadingUsers',
                    errorState: null,
                    errorNotify: true,
                    onSuccess: response => {
                        this.userOptions = response.users.map(user => ({ id: user.id, name: user.name }));
                    },
                });
            },
            loadObjectOptions() {
                this.objectOptions = [];

                if (this.pickerType === 'event') {
                    this.searchEvents('');
                    this.loadPickedEvent();
                    return;
                }

                if (!this.pickerType) {
                    return;
                }

                const path = this.pickerType === 'calendar' ? 'calendars/options' : 'venues/options';

                this.$requestServer({
                    path,
                    loadingState: 'loadingObjects',
                    errorState: null,
                    errorNotify: true,
                    onSuccess: response => {
                        const items = this.pickerType === 'calendar' ? response.calendars : response.venues;
                        this.objectOptions = (items || []).map(item => ({ id: item.id, label: item.title || item.name }));
                    },
                });
            },
            searchEvents(search) {
                this.$requestServer({
                    path: 'events',
                    payload: { search, per_page: 20 },
                    loadingState: 'loadingObjects',
                    errorState: null,
                    errorNotify: true,
                    onSuccess: response => {
                        const picked = this.objectOptions.find(option => option.id === this.filters.object_id);
                        const options = response.events.data.map(event => ({ id: event.id, label: event.title }));

                        this.objectOptions = picked && !options.some(option => option.id === picked.id) ? [picked, ...options] : options;
                    },
                });
            },
            // An event picked from the URL may not be in the first page of the list; its name comes from its own record.
            loadPickedEvent() {
                const id = this.filters.object_id;

                if (!id) {
                    return;
                }

                this.$requestServer({
                    path: `events/${id}`,
                    loadingState: null,
                    errorState: null,
                    onSuccess: response => {
                        if (this.filters.object_id === id && !this.objectOptions.some(option => option.id === id)) {
                            this.objectOptions = [{ id, label: response.event.title }, ...this.objectOptions];
                        }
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
