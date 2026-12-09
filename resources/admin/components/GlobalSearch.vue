<template>
    <el-dialog
        v-model="visible"
        class="fe-search"
        modal-class="fe-search-modal"
        :append-to-body="true"
        :title="$t('Search')"
        @opened="focusInput"
        @closed="onClosed"
    >
        <template #header>
            <div class="fe-search__field">
                <span class="fe-search__field-icon" aria-hidden="true"><RiIcon name="search-line" /></span>

                <span v-if="scopeTag" class="fe-search__scope-tag">
                    {{ scopeTag.label }}
                    <button
                        type="button"
                        class="fe-search__scope-remove"
                        :aria-label="$t('Search everything')"
                        @click="clearScope"
                    >
                        <RiIcon name="close-line" />
                    </button>
                </span>

                <el-input
                    ref="input"
                    v-model="query"
                    class="fe-search__input"
                    :placeholder="placeholder"
                    :aria-label="$t('Search')"
                    role="combobox"
                    aria-autocomplete="list"
                    :aria-expanded="String(hasList)"
                    aria-controls="fe-search-list"
                    :aria-activedescendant="activeOptionId"
                    clearable
                    @input="onInput"
                    @clear="onClear"
                    @keydown="onKeydown"
                />
            </div>
        </template>

        <!-- "/" filters: pick the kind of record to search. -->
        <div v-if="isCommandMode" class="fe-search__commands">
            <div class="fe-search__label">{{ $t('Filter by') }}</div>
            <ul v-if="filteredScopes.length" id="fe-search-list" class="fe-search__command-list" role="listbox">
                <li
                    v-for="(scope, index) in filteredScopes"
                    :id="`fe-search-option-${index}`"
                    :key="scope.key"
                    class="fe-search__command"
                    :class="{ 'fe-search__command--active': index === activeIndex }"
                    role="option"
                    :aria-selected="index === activeIndex"
                    @click="selectScope(scope)"
                    @mouseenter="activeIndex = index"
                >
                    <span class="fe-search__command-slash">/{{ scope.label.toLowerCase() }}</span>
                    <span class="fe-search__command-desc">{{ $t('Search in %s', scope.label) }}</span>
                </li>
            </ul>
            <p v-else class="fe-search__commands-empty">{{ $t('No matching filters') }}</p>
        </div>

        <!-- Nothing typed yet: the kinds there are to search. -->
        <template v-else-if="!term">
            <div class="fe-search__scopes">
                <div class="fe-search__label">{{ $t('Searching for') }}</div>
                <div class="fe-search__scope-list">
                    <button
                        v-for="scope in scopes"
                        :key="scope.key"
                        type="button"
                        class="fe-search__scope"
                        :class="{ 'fe-search__scope--active': scopeTag && scopeTag.key === scope.key }"
                        :aria-pressed="String(!!scopeTag && scopeTag.key === scope.key)"
                        @click="selectScope(scope)"
                    >
                        {{ scope.label }}
                    </button>
                </div>
            </div>

            <div class="fe-search__state">
                <span class="fe-search__state-icon" aria-hidden="true"><RiIcon name="search-line" /></span>
                <p class="fe-search__state-text">{{ $t('Search events, guests and calendars') }}</p>
            </div>
        </template>

        <div v-else class="fe-search__results" :aria-busy="String(stale)">
            <div v-if="error" class="fe-search__state" role="alert">
                <p class="fe-search__state-text">{{ error }}</p>
                <button type="button" class="fe-search__retry" @click="search">{{ $t('Try again') }}</button>
            </div>

            <div v-else-if="showLoading" class="fe-search__state" role="status">
                <span class="fe-search__spinner" aria-hidden="true"></span>
                <p class="fe-search__state-text">{{ $t('Searching…') }}</p>
            </div>

            <div v-else-if="!items.length" class="fe-search__state" role="status">
                <span class="fe-search__state-icon" aria-hidden="true"><RiIcon name="search-line" /></span>
                <p class="fe-search__state-title">{{ $t('No matches found') }}</p>
                <p class="fe-search__state-text">{{ $t('Try another name, email or title.') }}</p>
            </div>

            <ul
                v-else
                id="fe-search-list"
                ref="list"
                class="fe-search__list"
                :class="{ 'fe-search__list--busy': stale }"
                role="listbox"
                :aria-label="$t('Search results')"
            >
                <template v-for="group in groups" :key="group.key">
                    <li class="fe-search__group" role="presentation">{{ group.label }}</li>

                    <li
                        v-for="item in group.items"
                        :id="`fe-search-option-${item.index}`"
                        :key="`${group.key}-${item.record.id}`"
                        class="fe-search__item"
                        :class="{ 'fe-search__item--active': item.index === activeIndex }"
                        role="option"
                        :aria-selected="item.index === activeIndex"
                        @click="open(item)"
                        @mouseenter="activeIndex = item.index"
                    >
                        <!-- Guest: avatar, name, then email and event. -->
                        <div v-if="item.type === 'guest'" class="fe-search__record">
                            <span class="fe-search__avatar">
                                <img v-if="item.record.avatar" class="fe-search__avatar-img" :src="item.record.avatar" alt="" />
                                <span v-else class="fe-search__avatar-initial">{{ initial(item.record.name || item.record.email) }}</span>
                            </span>
                            <span class="fe-search__info">
                                <span class="fe-search__name"><SearchMark :text="item.record.name || item.record.email" :term="matched" /></span>
                                <span class="fe-search__meta">
                                    <span class="fe-search__sub"><SearchMark :text="item.record.email" :term="matched" /></span>
                                    <span v-if="item.record.event_title" class="fe-search__sub">{{ item.record.event_title }}</span>
                                    <span class="fe-search__type">{{ typeLabels.guest }}</span>
                                </span>
                            </span>
                        </div>

                        <!-- Event: title, then date, calendar and status. -->
                        <div v-else-if="item.type === 'event'" class="fe-search__record">
                            <span class="fe-search__info">
                                <span class="fe-search__name"><SearchMark :text="item.record.title" :term="matched" /></span>
                                <span class="fe-search__meta">
                                    <span class="fe-search__sub">{{ $formatDate(item.record.start_at_site) }}</span>
                                    <span v-if="item.record.calendar" class="fe-search__sub fe-search__calendar">
                                        <span class="fe-search__dot" :style="{ backgroundColor: $calendarColor(item.record.calendar) }" aria-hidden="true"></span>
                                        {{ item.record.calendar.title }}
                                    </span>
                                    <span v-if="item.record.status !== 'public'" class="fe-search__sub">({{ $eventStatusLabel(item.record.status) }})</span>
                                    <span class="fe-search__type">{{ typeLabels.event }}</span>
                                </span>
                            </span>
                        </div>

                        <!-- Calendar: title, then its event count and status. -->
                        <div v-else class="fe-search__record">
                            <span class="fe-search__info">
                                <span class="fe-search__name">
                                    <span class="fe-search__dot" :style="{ backgroundColor: $calendarColor(item.record) }" aria-hidden="true"></span>
                                    <SearchMark :text="item.record.title" :term="matched" />
                                </span>
                                <span class="fe-search__meta">
                                    <span class="fe-search__sub">{{ $_n('%d event', '%d events', item.record.events_count) }}</span>
                                    <span v-if="item.record.status !== 'public'" class="fe-search__sub">({{ $calendarStatusLabel(item.record.status) }})</span>
                                    <span class="fe-search__type">{{ typeLabels.calendar }}</span>
                                </span>
                            </span>
                        </div>

                        <span class="fe-search__action" aria-hidden="true"><RiIcon name="arrow-right-s-line" /></span>
                    </li>
                </template>
            </ul>
        </div>

        <div class="fe-search__footer">
            <p class="fe-search__tip">
                <span class="fe-search__tip-label">{{ $t('Tip') }}:</span>
                <span class="fe-search__tip-text">{{ tip }}</span>
            </p>
            <ul class="fe-search__keys">
                <li class="fe-search__key-item">
                    <span class="fe-search__key">↑</span>
                    <span class="fe-search__key">↓</span>
                    <span class="fe-search__key-label">{{ $t('Navigate') }}</span>
                </li>
                <li class="fe-search__key-item">
                    <span class="fe-search__key">↵</span>
                    <span class="fe-search__key-label">{{ $t('Select') }}</span>
                </li>
                <li class="fe-search__key-item">
                    <span class="fe-search__key">/</span>
                    <span class="fe-search__key-label">{{ $t('Filter') }}</span>
                </li>
                <li class="fe-search__key-item">
                    <span class="fe-search__key fe-search__key--wide">esc</span>
                    <span class="fe-search__key-label">{{ $t('Close') }}</span>
                </li>
            </ul>
        </div>
    </el-dialog>
</template>

<script type="text/javascript">
    import RiIcon from '@/components/RiIcon.vue';
    import SearchMark from '@/components/SearchMark.vue';

    const TYPES = { events: 'event', guests: 'guest', calendars: 'calendar' };

    // The top bar's search, FluentCRM's global search for FluentEvent's records. The top bar is PHP, so its
    // search pill (data-fe-search) opens this dialog, as does "/" anywhere outside a text field.
    export default {
        name: 'GlobalSearch',
        components: { RiIcon, SearchMark },
        data() {
            return {
                visible: false,
                query: '',
                scopeTag: null,
                loading: false,
                error: '',
                // The answer to `matched`: what the list shows and highlights.
                results: { events: [], guests: [], calendars: [] },
                matched: '',
                matchedScope: '',
                activeIndex: -1,
                tip: '',
                timer: null,
                trigger: null,
            };
        },
        computed: {
            scopes() {
                return [
                    { key: 'events', label: this.$t('Events') },
                    { key: 'guests', label: this.$t('Guests') },
                    { key: 'calendars', label: this.$t('Calendars') },
                ];
            },
            typeLabels() {
                return { event: this.$t('Event'), guest: this.$t('Guest'), calendar: this.$t('Calendar') };
            },
            term() {
                return this.query.trim();
            },
            scope() {
                return this.scopeTag ? this.scopeTag.key : '';
            },
            placeholder() {
                return this.scopeTag
                    ? this.$t('Search in %s', this.scopeTag.label)
                    : this.$t('Type to search or / to filter');
            },
            isCommandMode() {
                return this.query.startsWith('/');
            },
            filteredScopes() {
                const filter = this.query.slice(1).trim().toLowerCase();

                return this.scopes.filter(scope => !filter || scope.label.toLowerCase().includes(filter));
            },
            // Results grouped by kind, each row numbered in reading order for the keyboard.
            groups() {
                let index = 0;

                return this.scopes
                    .filter(scope => this.results[scope.key]?.length)
                    .map(scope => ({
                        key: scope.key,
                        label: scope.label,
                        items: this.results[scope.key].map(record => ({ type: TYPES[scope.key], record, index: index++ })),
                    }));
            },
            items() {
                return this.groups.flatMap(group => group.items);
            },
            // The list answers another term or kind than the one asked: typed since, or still on its way.
            stale() {
                return this.term !== this.matched || this.scope !== this.matchedScope;
            },
            // A spinner while there is nothing to show yet; otherwise the last rows stay, dimmed, until the answer.
            showLoading() {
                return this.stale && !this.items.length;
            },
            hasList() {
                return this.isCommandMode ? this.filteredScopes.length > 0 : this.items.length > 0;
            },
            activeOptionId() {
                return this.hasList && this.activeIndex >= 0 ? `fe-search-option-${this.activeIndex}` : null;
            },
        },
        watch: {
            scopeTag() {
                if (this.term && !this.isCommandMode) {
                    this.search();
                }
            },
            // In "/" mode the filters own the highlight; clearing the results there must not take it.
            items() {
                if (!this.isCommandMode) {
                    this.activeIndex = this.items.length ? 0 : -1;
                }
            },
            filteredScopes() {
                if (this.isCommandMode) {
                    this.activeIndex = this.filteredScopes.length ? 0 : -1;
                }
            },
        },
        mounted() {
            this.trigger = document.querySelector('[data-fe-search]');
            this.trigger?.addEventListener('click', this.show);
            window.addEventListener('keydown', this.onShortcut);
        },
        beforeUnmount() {
            clearTimeout(this.timer);
            this.trigger?.removeEventListener('click', this.show);
            window.removeEventListener('keydown', this.onShortcut);
        },
        methods: {
            show() {
                const tips = [
                    this.$t('Press "/" anywhere to open search'),
                    this.$t('Type "/" to search only events, guests or calendars'),
                    this.$t('Search guests by name or email'),
                    this.$t('Use ↑ and ↓ to move through results, Enter to open one'),
                ];

                this.tip = tips[Math.floor(Math.random() * tips.length)];
                this.visible = true;
            },
            // "/" opens search from anywhere but a field the admin is typing in.
            onShortcut(event) {
                if (event.key !== '/' || event.metaKey || event.ctrlKey || event.altKey || this.visible) {
                    return;
                }

                const target = event.target;
                const tag = target?.tagName ? target.tagName.toUpperCase() : '';
                if (target?.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(tag)) {
                    return;
                }

                event.preventDefault();
                this.show();
            },
            focusInput() {
                this.$nextTick(() => this.$refs.input?.focus());
            },
            onClosed() {
                clearTimeout(this.timer);
                this.query = '';
                this.scopeTag = null;
                this.reset();
            },
            reset() {
                this.results = { events: [], guests: [], calendars: [] };
                this.matched = '';
                this.matchedScope = '';
                this.error = '';
                this.loading = false;
            },
            onInput() {
                clearTimeout(this.timer);
                this.error = '';

                if (this.isCommandMode || !this.term) {
                    this.reset();
                    return;
                }

                this.timer = setTimeout(this.search, 300);
            },
            onClear() {
                clearTimeout(this.timer);
                this.reset();
                this.focusInput();
            },
            search() {
                clearTimeout(this.timer);

                const term = this.term;
                const scope = this.scope;

                if (!term) {
                    this.reset();
                    return;
                }

                // Newest request wins: $requestServer drops an answer that a later search overtook.
                this.$requestServer({
                    path: 'search',
                    payload: { search: term, scope },
                    onSuccess: response => {
                        // Closed, cleared or retyped while it ran: the search for what is there now will answer.
                        if (!this.visible || this.term !== term || this.scope !== scope) {
                            return;
                        }

                        this.results = {
                            events: response.events || [],
                            guests: response.guests || [],
                            calendars: response.calendars || [],
                        };
                        this.matched = term;
                        this.matchedScope = scope;
                    },
                    onError: () => {
                        this.results = { events: [], guests: [], calendars: [] };
                    },
                });
            },
            onKeydown(event) {
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    this.move(event.key === 'ArrowDown' ? 1 : -1);
                } else if (event.key === 'Enter' && !event.isComposing) {
                    event.preventDefault();
                    this.choose();
                } else if (event.key === 'Backspace' && this.query === '' && this.scopeTag) {
                    this.clearScope();
                }
            },
            move(step) {
                const count = this.isCommandMode ? this.filteredScopes.length : this.items.length;
                if (!count) {
                    return;
                }

                this.activeIndex = (this.activeIndex + step + count) % count;
                this.$nextTick(() => {
                    document.getElementById(`fe-search-option-${this.activeIndex}`)?.scrollIntoView({ block: 'nearest' });
                });
            },
            choose() {
                if (this.isCommandMode) {
                    const scope = this.filteredScopes[this.activeIndex];
                    if (scope) {
                        this.selectScope(scope);
                    }
                    return;
                }

                // Enter before the answer arrives searches now rather than waiting out the pause.
                if (this.term && (this.term !== this.matched || this.scope !== this.matchedScope)) {
                    this.search();
                    return;
                }

                const item = this.items[this.activeIndex];
                if (item) {
                    this.open(item);
                }
            },
            selectScope(scope) {
                const isCommand = this.isCommandMode;

                this.scopeTag = this.scopeTag && this.scopeTag.key === scope.key && !isCommand ? null : scope;
                if (isCommand) {
                    this.query = '';
                    this.reset();
                }
                this.focusInput();
            },
            clearScope() {
                this.scopeTag = null;
                this.focusInput();
            },
            open(item) {
                const record = item.record;
                const routes = {
                    event: { name: 'event_detail', params: { id: record.id } },
                    // The guest's event, on its Guests tab, narrowed to them with their details open.
                    guest: {
                        name: 'event_detail',
                        params: { id: record.event_id },
                        query: { tab: 'guests', guest: record.id, search: record.email },
                    },
                    calendar: { name: 'calendar_detail', params: { id: record.id } },
                };

                this.visible = false;
                this.$router.push(routes[item.type]);
            },
            initial(text) {
                return (text || '?').charAt(0).toUpperCase();
            },
        },
    };
</script>
