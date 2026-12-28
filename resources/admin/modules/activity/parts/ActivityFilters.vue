<template>
    <div class="fe-activity__toolbar">
        <SearchInput
            v-model="searchText"
            class="fe-activity__search"
            :placeholder="$t('Search by person or item name')"
            type="search_on_enter"
            @search="$emit('search', searchText)"
        />

        <el-select
            :model-value="filters.sort"
            class="fe-activity__sort"
            :aria-label="$t('Sort')"
            @update:model-value="value => $emit('change', { sort: value })"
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
                    @update:model-value="value => $emit('change', { object_id: value || 0, include_guests: value ? filters.include_guests : false })"
                >
                    <el-option v-for="option in shownObjects" :key="`${option.id}-${option.label}`" :label="option.label" :value="option.id" />
                </el-select>

                <el-checkbox
                    v-if="pickerType === 'event' && filters.object_id"
                    :model-value="filters.include_guests"
                    class="fe-filter-chip__check"
                    @update:model-value="value => $emit('change', { include_guests: value })"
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
                @update:model-value="value => $emit('change', { action: value || '' })"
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
                @update:model-value="value => $emit('change', { actor: value || 0 })"
            >
                <el-option v-for="user in shownUsers" :key="`${user.id}-${user.name}`" :label="user.name" :value="user.id" />
            </el-select>

            <el-select
                v-else-if="item.key === 'channel'"
                :ref="setFilterRef(item.key)"
                :model-value="filters.channel || null"
                class="fe-filter-chip__control"
                :aria-label="item.label"
                :placeholder="$t('All channels')"
                automatic-dropdown
                @update:model-value="value => $emit('change', { channel: value || '' })"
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
</template>

<script type="text/javascript">
    import { Close, Filter, Plus } from '@element-plus/icons-vue';
    import SearchInput from '@/components/SearchInput.vue';

    export default {
        name: 'ActivityFilters',
        components: {
            Close,
            Filter,
            Plus,
            SearchInput,
        },
        props: {
            filters: { type: Object, required: true },
            // The rows on screen: they name a picked item or person the options don't have.
            activities: { type: Array, required: true },
            actions: { type: Object, required: true },
            channels: { type: Object, required: true },
            actionLabel: { type: Function, required: true },
            objectTypeLabel: { type: Function, required: true },
        },
        emits: ['change', 'reset', 'search'],
        data() {
            return {
                loadingObjects: false,
                loadingUsers: false,
                searchText: '',
                objectOptions: [],
                userOptions: [],
                // Chips keep the order they were added in; pending ones have no value yet.
                filterOrder: [],
                pendingFilters: [],
            };
        },
        computed: {
            objectTypes() {
                return Object.keys(this.actions).map(value => ({ value, label: this.objectTypeLabel(value) }));
            },
            actionOptions() {
                return this.filters.object_type ? this.actions[this.filters.object_type] : Object.values(this.actions).flat();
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
            // A picked item or person missing from the loaded options (deleted, or from the URL) still needs a label.
            // The options are keyed by label too: el-select only re-reads the picked one's text when an option is added.
            shownObjects() {
                const id = this.filters.object_id;

                if (!id || this.objectOptions.some(option => option.id === id)) {
                    return this.objectOptions;
                }

                const row = this.activities.find(item => item.object_type === this.pickerType && item.object_id === id);

                return [{ id, label: row?.title || `#${id}` }, ...this.objectOptions];
            },
            shownUsers() {
                const id = this.filters.actor;

                return !id || this.userOptions.some(user => user.id === id) ? this.userOptions : [{ id, name: `#${id}` }, ...this.userOptions];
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
            filters: {
                immediate: true,
                handler() {
                    this.searchText = this.filters.search;

                    this.filterKinds.forEach(item => {
                        if (item.set && !this.filterOrder.includes(item.key)) {
                            this.filterOrder.push(item.key);
                        }
                    });

                    // A chip with a value isn't pending any more, so going back to before it removes it.
                    this.pendingFilters = this.pendingFilters.filter(key => !this.filterKinds.some(item => item.key === key && item.set));
                },
            },
            // The person filter shows a name for an id from the URL once a row by them is on screen.
            activities(rows) {
                rows.forEach(row => {
                    if (row.actor_id && !this.userOptions.some(user => user.id === row.actor_id)) {
                        this.userOptions.push({ id: row.actor_id, name: row.actor_name });
                    }
                });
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
            setObjectType(type) {
                this.filterOrder = this.filterOrder.filter(key => key !== 'object' && key !== 'action');
                this.pendingFilters = this.pendingFilters.filter(key => key !== 'object' && key !== 'action');
                // What hangs off the old type can't carry over.
                this.$emit('change', { object_type: type || '', object_id: 0, include_guests: false, action: '' });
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

                this.$emit('change', {
                    object: { object_id: 0, include_guests: false },
                    action: { action: '' },
                    actor: { actor: 0 },
                    channel: { channel: '' },
                    dates: { from: '', to: '' },
                }[key]);
            },
            setDates(range) {
                this.$emit('change', { from: range ? range[0] : '', to: range ? range[1] : '' });
            },
            resetFilters() {
                this.filterOrder = [];
                this.pendingFilters = [];
                this.$emit('reset');
            },
            searchUsers(search) {
                this.$requestServer({
                    path: 'users',
                    payload: { search },
                    loadingState: 'loadingUsers',
                    errorState: null,
                    errorNotify: true,
                    onSuccess: response => {
                        const picked = this.userOptions.find(user => user.id === this.filters.actor);
                        const users = response.users.map(user => ({ id: user.id, name: user.name }));

                        this.userOptions = picked && !users.some(user => user.id === picked.id) ? [picked, ...users] : users;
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
    };
</script>
