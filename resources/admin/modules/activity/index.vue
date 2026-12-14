<template>
    <transition name="fade" mode="out-in" appear>
        <div class="fe-page fe-activity">
            <div class="fe-page__header">
                <h1 class="fe-page__title">{{ $t('Activity') }}</h1>
            </div>

            <div class="fe-card">
                <div class="fe-activity__toolbar">
                    <SearchInput
                        v-model="searchText"
                        class="fe-activity__search"
                        :placeholder="$t('Search by name or title')"
                        type="search_on_enter"
                        @search="setSearch"
                    />

                    <el-select
                        :model-value="filters.sort"
                        class="fe-activity__sort"
                        :aria-label="$t('Sort')"
                        @update:model-value="value => setFilters({ sort: value })"
                    >
                        <el-option :label="$t('Newest first')" value="desc" />
                        <el-option :label="$t('Oldest first')" value="asc" />
                    </el-select>

                    <el-dropdown trigger="click" :disabled="!availableFilters.length" @command="addFilter">
                        <el-button
                            class="fe-activity__filter-btn"
                            :class="{ 'fe-activity__filter-btn--active': shownFilters.length }"
                            :aria-label="$t('Add filter')"
                        >
                            <el-icon><Filter /></el-icon>
                        </el-button>
                        <template #dropdown>
                            <el-dropdown-menu>
                                <el-dropdown-item v-for="item in availableFilters" :key="item.key" :command="item.key">{{ item.label }}</el-dropdown-item>
                            </el-dropdown-menu>
                        </template>
                    </el-dropdown>
                </div>

                <div v-if="shownFilters.length" class="fe-activity__chips">
                    <div v-for="item in shownFilters" :key="item.key" class="fe-filter-chip">
                        <span class="fe-filter-chip__label">{{ item.label }}</span>

                        <el-select
                            v-if="item.key === 'type'"
                            :ref="setFilterRef(item.key)"
                            :model-value="filters.object_type || null"
                            class="fe-filter-chip__control"
                            :aria-label="item.label"
                            :placeholder="$t('All types')"
                            automatic-dropdown
                            @update:model-value="setObjectType"
                        >
                            <el-option v-for="type in objectTypes" :key="type.value" :label="type.label" :value="type.value" />
                        </el-select>

                        <template v-else-if="item.key === 'object'">
                            <el-select
                                :ref="setFilterRef(item.key)"
                                :model-value="filters.object_id || null"
                                class="fe-filter-chip__control fe-filter-chip__control--wide"
                                :aria-label="item.label"
                                :placeholder="pickerLabel"
                                filterable
                                automatic-dropdown
                                :remote="pickerType === 'event'"
                                :remote-method="searchEvents"
                                :loading="loadingObjects"
                                @update:model-value="value => setFilters({ object_id: value || 0, include_guests: value ? filters.include_guests : false })"
                            >
                                <el-option v-for="option in objectOptions" :key="option.id" :label="option.label" :value="option.id" />
                            </el-select>

                            <el-checkbox
                                v-if="pickerType === 'event' && filters.object_id"
                                :model-value="filters.include_guests"
                                class="fe-filter-chip__check"
                                @update:model-value="value => setFilters({ include_guests: value })"
                            >{{ $t('Include guest activity') }}</el-checkbox>
                        </template>

                        <el-select
                            v-else-if="item.key === 'action'"
                            :ref="setFilterRef(item.key)"
                            :model-value="filters.action || null"
                            class="fe-filter-chip__control fe-filter-chip__control--wide"
                            :aria-label="item.label"
                            :placeholder="$t('All actions')"
                            filterable
                            automatic-dropdown
                            @update:model-value="value => setFilters({ action: value || '' })"
                        >
                            <el-option v-for="action in actionOptions" :key="action" :label="actionLabel(action)" :value="action" />
                        </el-select>

                        <el-select
                            v-else-if="item.key === 'actor'"
                            :ref="setFilterRef(item.key)"
                            :model-value="filters.actor || null"
                            class="fe-filter-chip__control"
                            :aria-label="item.label"
                            :placeholder="$t('Anyone')"
                            filterable
                            remote
                            automatic-dropdown
                            :remote-method="searchUsers"
                            :loading="loadingUsers"
                            @update:model-value="value => setFilters({ actor: value || 0 })"
                        >
                            <el-option v-for="user in userOptions" :key="user.id" :label="user.name" :value="user.id" />
                        </el-select>

                        <el-select
                            v-else-if="item.key === 'channel'"
                            :ref="setFilterRef(item.key)"
                            :model-value="filters.channel || null"
                            class="fe-filter-chip__control"
                            :aria-label="item.label"
                            :placeholder="$t('All channels')"
                            automatic-dropdown
                            @update:model-value="value => setFilters({ channel: value || '' })"
                        >
                            <el-option v-for="(label, value) in channels" :key="value" :label="label" :value="value" />
                        </el-select>

                        <el-date-picker
                            v-else-if="item.key === 'dates'"
                            :ref="setFilterRef(item.key)"
                            :model-value="dateRange"
                            class="fe-filter-chip__dates"
                            type="daterange"
                            :format="dateFormat"
                            value-format="YYYY-MM-DD"
                            :clearable="false"
                            :start-placeholder="$t('From')"
                            :end-placeholder="$t('To')"
                            :aria-label="item.label"
                            @update:model-value="setDates"
                        />

                        <button
                            type="button"
                            class="fe-filter-chip__remove"
                            :aria-label="$t('Remove %s filter', item.label)"
                            @click="removeFilter(item.key)"
                        >
                            <el-icon><Close /></el-icon>
                        </button>
                    </div>

                    <el-dropdown v-if="availableFilters.length" trigger="click" @command="addFilter">
                        <el-button class="fe-activity__add-filter" :aria-label="$t('Add filter')">
                            <el-icon><Plus /></el-icon>
                        </el-button>
                        <template #dropdown>
                            <el-dropdown-menu>
                                <el-dropdown-item v-for="filter in availableFilters" :key="filter.key" :command="filter.key">{{ filter.label }}</el-dropdown-item>
                            </el-dropdown-menu>
                        </template>
                    </el-dropdown>

                    <el-button link class="fe-activity__reset" @click="resetFilters">{{ $t('Reset all filters') }}</el-button>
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

                        <div
                            v-for="row in activities"
                            :key="row.id"
                            class="fe-activity__row fe-activity__row--link"
                            role="row"
                            @click="openView(row.id)"
                        >
                            <span class="fe-activity__when" role="cell">{{ $formatDateTime(row.created_at) }}</span>
                            <span class="fe-activity__who" role="cell">{{ actorLabel(row) }}</span>
                            <span class="fe-activity__what" role="cell">
                                <button type="button" class="fe-activity__open" @click.stop="openView(row.id)">{{ actionLabel(row.action) }}</button>
                            </span>
                            <span class="fe-activity__object" role="cell">
                                <router-link v-if="objectRoute(row)" :to="objectRoute(row)" class="fe-activity__title" @click.stop>{{ objectTitle(row) }}</router-link>
                                <span v-else class="fe-activity__title">{{ objectTitle(row) }}</span>
                                <span class="fe-activity__type">
                                    {{ objectTypeLabel(row.object_type) }}<template v-if="row.source_title"> · {{ row.source_title }}</template>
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
    import { Close, Filter, Plus } from '@element-plus/icons-vue';
    import EmptyState from '@/components/EmptyState.vue';
    import ErrorState from '@/components/ErrorState.vue';
    import Pagination from '@/components/Pagination.vue';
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
    const PAGE_SIZES = [10, 20, 50, 80, 100];
    const isDate = value => /^\d{4}-\d{2}-\d{2}$/.test(value || '');
    const toId = value => (/^\d+$/.test(String(value || '')) ? Number(value) : 0);

    export default {
        name: 'Activity',
        components: {
            Close,
            Filter,
            Plus,
            EmptyState,
            ErrorState,
            Pagination,
            SearchInput,
            ActivityQuickView,
        },
        data() {
            return {
                loading: false,
                loadingObjects: false,
                loadingUsers: false,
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
                searchText: '',
                viewId: 0,
                objectOptions: [],
                userOptions: [],
                // Chips keep the order they were added in; pending ones have no value yet.
                filterOrder: [],
                pendingFilters: [],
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
            filterKinds() {
                return [
                    { key: 'type', label: this.$t('Type'), set: !!this.filters.object_type },
                    { key: 'object', label: this.objectTypeLabel(this.pickerType), set: !!this.filters.object_id, hidden: !this.pickerType },
                    { key: 'action', label: this.$t('Action'), set: !!this.filters.action },
                    { key: 'actor', label: this.$t('Person'), set: !!this.filters.actor },
                    { key: 'channel', label: this.$t('Channel'), set: !!this.filters.channel },
                    { key: 'dates', label: this.$t('Date'), set: !!this.filters.from },
                ].filter(item => !item.hidden);
            },
            shownFilters() {
                return this.filterOrder
                    .map(key => this.filterKinds.find(item => item.key === key))
                    .filter(item => item && (item.set || this.pendingFilters.includes(item.key)));
            },
            availableFilters() {
                return this.filterKinds.filter(item => !this.shownFilters.includes(item));
            },
            dateFormat() {
                return window.fluentEventAdmin?.date_format || 'MMM D, YYYY';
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

                    this.readQuery();

                    if (this.listKey() !== this.fetchedKey) {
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
            objectTitle(row) {
                if (row.object_type === 'settings') {
                    return row.action === 'settings/general/updated' ? this.$t('General Settings') : this.$t('Email Notifications');
                }

                return row.title || this.objectTypeLabel(row.object_type);
            },
            // A guest opens its event; a gone item, or a guest whose event is gone, has nowhere to go.
            objectRoute(row) {
                if (!row.object_exists) {
                    return null;
                }

                switch (row.object_type) {
                    case 'event':
                        return { name: 'event_detail', params: { id: row.object_id } };
                    case 'calendar':
                        return { name: 'calendar_detail', params: { id: row.object_id } };
                    case 'guest':
                        return row.source_title !== null ? { name: 'event_detail', params: { id: row.source_id } } : null;
                    case 'venue':
                        return { name: 'venues' };
                    case 'settings':
                        return { name: row.action === 'settings/general/updated' ? 'settings_general' : 'settings_email_notifications' };
                    default:
                        return null;
                }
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

                this.filterKinds.forEach(item => {
                    if (item.set && !this.filterOrder.includes(item.key)) {
                        this.filterOrder.push(item.key);
                    }
                });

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
            setObjectType(type) {
                this.filterOrder = this.filterOrder.filter(key => key !== 'object' && key !== 'action');
                this.pendingFilters = this.pendingFilters.filter(key => key !== 'object' && key !== 'action');
                // What hangs off the old type can't carry over.
                this.setFilters({ object_type: type || '', object_id: 0, include_guests: false, action: '' });
            },
            setFilterRef(key) {
                return el => {
                    this.filterRefs[key] = el;
                };
            },
            addFilter(key) {
                this.filterOrder = this.filterOrder.filter(item => item !== key).concat(key);
                this.pendingFilters.push(key);

                // Open the new chip's picker so a click on the menu goes straight to choosing a value.
                this.$nextTick(() => {
                    const control = this.filterRefs[key];

                    if (control && control.handleOpen) {
                        control.handleOpen();
                    } else if (control) {
                        control.focus();
                    }
                });
            },
            removeFilter(key) {
                this.filterOrder = this.filterOrder.filter(item => item !== key);
                this.pendingFilters = this.pendingFilters.filter(item => item !== key);

                if (key === 'type') {
                    this.setObjectType('');
                    return;
                }

                this.setFilters({
                    object: { object_id: 0, include_guests: false },
                    action: { action: '' },
                    actor: { actor: 0 },
                    channel: { channel: '' },
                    dates: { from: '', to: '' },
                }[key]);
            },
            resetFilters() {
                this.filterOrder = [];
                this.pendingFilters = [];
                this.setFilters({ ...DEFAULTS, sort: this.filters.sort, search: this.filters.search });
            },
            setDates(range) {
                this.setFilters({ from: range ? range[0] : '', to: range ? range[1] : '' });
            },
            setSearch() {
                this.navigate({ ...this.filters, search: this.searchText.trim() }, 0, true);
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

                        this.fetched = true;
                        this.activities = response.activities.data;
                        this.pagination.total = response.activities.total;
                        this.rememberActors(this.activities);
                    },
                    onError: () => {
                        this.activities = [];
                        this.pagination.total = 0;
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
        created() {
            // Picker instances, kept out of reactive data.
            this.filterRefs = {};
        },
        mounted() {
            this.$changeTitle(this.$t('Activity'));
            this.readQuery();
            this.fetchActivities();
        },
    };
</script>
