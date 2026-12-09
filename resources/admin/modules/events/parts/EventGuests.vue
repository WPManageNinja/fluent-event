<template>
    <div class="fe-guests" :class="{ 'fe-guests--selecting': selectedIds.length > 0 }">
        <div class="fe-guests__toolbar">
            <div class="fe-guests__filters" role="group" :aria-label="$t('Filter guests by stage')">
                <button
                    v-for="stage in filters"
                    :key="stage.value"
                    type="button"
                    class="fe-guests__filter"
                    :class="{ 'fe-guests__filter--active': stage.value === query.status }"
                    :aria-pressed="stage.value === query.status"
                    @click="showStage(stage.value)"
                >
                    <span class="fe-guests__filter-label">{{ stage.label }}</span>
                    <span v-if="stage.count" class="fe-guests__filter-count">{{ stage.count }}</span>
                </button>

                <!-- The stages past the bar's room; the chip names the one picked from it. -->
                <ActionPopover :width="184" placement="bottom-start">
                    <template #trigger="{ visible }">
                        <button
                            type="button"
                            class="fe-guests__filter"
                            :class="{ 'fe-guests__filter--active': moreStage }"
                            aria-haspopup="menu"
                            :aria-expanded="visible"
                        >
                            <span class="fe-guests__filter-label">{{ moreStage ? moreStage.label : $t('More') }}</span>
                            <span v-if="moreStage && moreStage.count" class="fe-guests__filter-count">{{ moreStage.count }}</span>
                            <RiIcon name="arrow-down-s-line" class="fe-guests__filter-chevron" />
                        </button>
                    </template>

                    <template #default="{ hide }">
                        <ul class="fe-action-popover__menu" role="menu" :aria-label="$t('Filter guests by stage')">
                            <li
                                v-for="stage in moreFilters"
                                :key="stage.value"
                                class="fe-action-popover__item"
                                role="menuitemradio"
                                :aria-checked="String(stage.value === query.status)"
                                tabindex="0"
                                @click="hide(); showStage(stage.value)"
                                @keydown.enter.prevent="hide(); showStage(stage.value)"
                                @keydown.space.prevent="hide(); showStage(stage.value)"
                            >
                                {{ $t('%s (%d)', stage.label, stage.count || 0) }}
                            </li>
                        </ul>
                    </template>
                </ActionPopover>
            </div>

            <div class="fe-guests__tools">
                <SearchInput
                    v-if="searchOpen"
                    ref="search"
                    v-model="query.search"
                    class="fe-guests__search"
                    :placeholder="$t('Search guests')"
                    type="search_on_enter"
                    @search="refetch"
                />

                <el-button
                    class="fe-guests__tool"
                    :class="{ 'fe-guests__tool--active': searchOpen }"
                    :aria-label="$t('Search guests')"
                    :title="$t('Search guests')"
                    :aria-pressed="searchOpen"
                    @click="toggleSearch"
                >
                    <RiIcon name="search-line" class="fe-guests__tool-icon" />
                </el-button>

                <el-button type="primary" class="fe-guests__add" @click="openCreate">
                    <RiIcon name="add-line" class="fe-guests__tool-icon" />
                    <span class="fe-guests__add-text">{{ $t('Add Guest') }}</span>
                </el-button>
            </div>
        </div>

        <Skeleton v-if="loading && !fetched" type="guests" />

        <ErrorState v-else-if="error" class="fe-guests__state" :message="error" @retry="fetchGuests" />

        <el-empty v-else-if="!rows.length" class="fe-guests__state" :description="emptyMessage" />

        <template v-else>
            <div
                class="fe-guests__table fe-loadable"
                :class="{ 'fe-is-loading': loading }"
                role="table"
                :aria-label="$t('Guests')"
                :aria-busy="loading"
            >
                <div class="fe-guests__row fe-guests__row--head" role="row">
                    <!-- Its own 60px column, as in the design: the checkbox 20px in from the edge. -->
                    <div class="fe-guests__select" role="columnheader">
                        <el-checkbox
                            :model-value="allSelected"
                            :indeterminate="!allSelected && selectedIds.length > 0"
                            :aria-label="$t('Select all guests on this page')"
                            @change="toggleAll"
                        />
                    </div>

                    <div class="fe-guests__guest" role="columnheader" :aria-sort="ariaSort('name')">
                        <button type="button" class="fe-guests__sort" @click="sortBy('name')">
                            {{ $t('Guest') }}
                            <RiIcon :name="sortIcon('name')" class="fe-guests__sort-icon" />
                        </button>
                    </div>

                    <div class="fe-guests__source" role="columnheader" :aria-sort="ariaSort('source')">
                        <button type="button" class="fe-guests__sort" @click="sortBy('source')">
                            {{ $t('Source') }}
                            <RiIcon :name="sortIcon('source')" class="fe-guests__sort-icon" />
                        </button>
                    </div>

                    <div class="fe-guests__stage" role="columnheader" :aria-sort="ariaSort('status')">
                        <button type="button" class="fe-guests__sort" @click="sortBy('status')">
                            {{ $t('Status') }}
                            <RiIcon :name="sortIcon('status')" class="fe-guests__sort-icon" />
                        </button>
                    </div>

                    <span class="fe-guests__actions" role="columnheader">
                        <span class="screen-reader-text">{{ $t('More') }}</span>
                    </span>
                </div>

                <div v-for="row in rows" :key="row.id" class="fe-guests__row" role="row">
                    <div class="fe-guests__select" role="cell">
                        <el-checkbox
                            :model-value="selectedIds.includes(row.id)"
                            :aria-label="$t('Select %s', row.name)"
                            @change="toggleGuest(row.id)"
                        />
                    </div>

                    <div class="fe-guests__guest" role="cell">
                        <img v-if="row.avatar" class="fe-guests__avatar" :src="row.avatar" alt="" />

                        <span v-else class="fe-guests__avatar fe-guests__avatar--empty" aria-hidden="true">
                            {{ row.initial }}
                        </span>

                        <div class="fe-guests__identity">
                            <p class="fe-guests__name">{{ row.name }}</p>
                            <p class="fe-guests__email">{{ row.email }}</p>
                        </div>
                    </div>

                    <p class="fe-guests__source" role="cell">{{ row.sourceLabel }}</p>

                    <div class="fe-guests__stage" role="cell">
                        <ActionPopover :width="184" placement="bottom-start">
                            <!-- A real button: the status in its colour, a chevron saying it opens, a spinner while saving. -->
                            <template #trigger="{ visible }">
                                <button
                                    type="button"
                                    class="fe-guest-status"
                                    :class="[
                                        `fe-guest-status--${row.status}`,
                                        {
                                            'fe-guest-status--open': visible,
                                            'fe-guest-status--saving': row.saving,
                                        },
                                    ]"
                                    aria-haspopup="menu"
                                    :aria-expanded="visible"
                                    :aria-busy="row.saving"
                                    :aria-label="$t('Status: %1$s. Change status of %2$s', row.statusLabel, row.name)"
                                >
                                    <span class="fe-guest-status__dot" aria-hidden="true"></span>
                                    <span class="fe-guest-status__label">{{ row.statusLabel }}</span>
                                    <span v-if="row.saving" class="fe-guest-status__spinner" aria-hidden="true"></span>
                                    <RiIcon v-else name="arrow-down-s-line" class="fe-guest-status__chevron" />
                                </button>
                            </template>

                            <template #default="{ hide }">
                                <ul
                                    class="fe-action-popover__menu fe-guest-status-menu"
                                    role="menu"
                                    :aria-label="$t('Change status of %s', row.name)"
                                >
                                    <li
                                        v-for="option in statuses"
                                        :key="option.value"
                                        class="fe-action-popover__item fe-guest-status-menu__item"
                                        :class="{
                                            'fe-guest-status-menu__item--active': option.value === row.status,
                                        }"
                                        role="menuitemradio"
                                        :aria-checked="String(option.value === row.status)"
                                        tabindex="0"
                                        @click="changeStatus(row, option.value, hide)"
                                        @keydown.enter.prevent="changeStatus(row, option.value, hide)"
                                        @keydown.space.prevent="changeStatus(row, option.value, hide)"
                                    >
                                        <span
                                            class="fe-guest-status-menu__dot"
                                            :class="`fe-guest-status-menu__dot--${option.value}`"
                                            aria-hidden="true"
                                        ></span>
                                        <span class="fe-guest-status-menu__label">{{ option.label }}</span>
                                        <RiIcon
                                            v-if="option.value === row.status"
                                            name="check-line"
                                            class="fe-guest-status-menu__check"
                                        />
                                    </li>
                                </ul>
                            </template>
                        </ActionPopover>

                        <!-- Under the badge, as in the design; the full date is in the tooltip. -->
                        <span v-if="row.checkedInAt" class="fe-guests__time" :title="row.checkedInFull">
                            {{ row.checkedInAt }}
                        </span>
                    </div>

                    <div class="fe-guests__actions" role="cell">
                        <ActionPopover :items="row.actions" placement="bottom-end">
                            <template #trigger="{ visible }">
                                <button
                                    type="button"
                                    class="fe-guests__more"
                                    :aria-label="$t('Actions for %s', row.name)"
                                    :title="$t('Actions for %s', row.name)"
                                    aria-haspopup="menu"
                                    :aria-expanded="visible"
                                >
                                    <RiIcon name="more-2-line" class="fe-guests__more-icon" />
                                </button>
                            </template>
                        </ActionPopover>
                    </div>
                </div>
            </div>

            <div class="fe-guests__footer">
                <Pagination :pagination="pagination" hide_on_single @fetch="fetchGuests" />
            </div>
        </template>

        <GuestFormModal
            v-model="formOpen"
            :event-id="eventId"
            :guest="activeGuest"
            :statuses="statuses"
            @saved="onGuestSaved"
        />

        <GuestDetailsModal v-model="detailsOpen" :guest="activeGuest" />

        <GuestDeleteModal
            v-model="deleteOpen"
            :event-id="eventId"
            :guest="activeGuest"
            @deleted="onGuestDeleted"
        />

        <GuestBulkModal
            v-model="bulkOpen"
            :event-id="eventId"
            :guest-ids="selectedIds"
            :bulk="bulk"
            @done="onBulkDone"
        />

        <!-- The bulk action bar: floats at the foot of the screen, centred on the page, while guests are picked, so it
             stays in reach however far the list scrolls. It slides up as the first guest is picked and away when the
             last is unpicked. -->
        <Transition name="fe-bulk-bar">
            <div
                v-if="selectedIds.length"
                class="fe-guests__bulk"
                role="toolbar"
                :aria-label="bulkLabel"
            >
                <ActionPopover :width="184" placement="top-start">
                    <template #trigger="{ visible }">
                        <button
                            type="button"
                            class="fe-guests__bulk-status"
                            :class="{ 'fe-guests__bulk-status--open': visible }"
                            aria-haspopup="menu"
                            :aria-expanded="visible"
                        >
                            {{ $t('Change status') }}
                            <RiIcon name="arrow-down-s-line" class="fe-guests__bulk-chevron" />
                        </button>
                    </template>

                    <template #default="{ hide }">
                        <ul class="fe-action-popover__menu fe-guest-status-menu" role="menu" :aria-label="$t('Change status')">
                            <li
                                v-for="option in statuses"
                                :key="option.value"
                                class="fe-action-popover__item fe-guest-status-menu__item"
                                role="menuitem"
                                tabindex="0"
                                @click="openBulk({ action: 'change_status', status: option.value, label: option.label }, hide)"
                                @keydown.enter.prevent="openBulk({ action: 'change_status', status: option.value, label: option.label }, hide)"
                                @keydown.space.prevent="openBulk({ action: 'change_status', status: option.value, label: option.label }, hide)"
                            >
                                <span
                                    class="fe-guest-status-menu__dot"
                                    :class="`fe-guest-status-menu__dot--${option.value}`"
                                    aria-hidden="true"
                                ></span>
                                <span class="fe-guest-status-menu__label">{{ option.label }}</span>
                            </li>
                        </ul>
                    </template>
                </ActionPopover>

                <button type="button" class="fe-guests__bulk-delete" @click="openBulk({ action: 'delete' })">
                    <RiIcon name="delete-bin-line" class="fe-guests__bulk-delete-icon" />
                    {{ $t('Delete') }}
                </button>

                <span class="fe-guests__bulk-divider" aria-hidden="true"></span>

                <span class="fe-guests__bulk-count" role="status">{{ bulkCount[0] }}<span class="fe-guests__bulk-number">{{ selectedIds.length }}</span>{{ bulkCount[1] }}</span>
            </div>
        </Transition>
    </div>
</template>

<script type="text/javascript">
    import RiIcon from '@/components/RiIcon.vue';
    import ErrorState from '@/components/ErrorState.vue';
    import Skeleton from '@/components/Skeleton.vue';
    import SearchInput from '@/components/SearchInput.vue';
    import ActionPopover from '@/components/ActionPopover.vue';
    import Pagination from '@/components/Pagination.vue';
    import GuestFormModal from './GuestFormModal.vue';
    import GuestDetailsModal from './GuestDetailsModal.vue';
    import GuestDeleteModal from './GuestDeleteModal.vue';
    import GuestBulkModal from './GuestBulkModal.vue';

    // Stages the filter bar keeps under More.
    const MORE_STAGES = ['waitlisted', 'cancelled'];

    export default {
        name: 'EventGuests',
        components: {
            RiIcon,
            ErrorState,
            Skeleton,
            SearchInput,
            ActionPopover,
            Pagination,
            GuestFormModal,
            GuestDetailsModal,
            GuestDeleteModal,
            GuestBulkModal,
        },
        props: {
            eventId: {
                type: [Number, String],
                required: true,
            },
            // { id, search }: a guest to find and open, as the global search sends one.
            focus: {
                type: Object,
                default: null,
            },
            // The stage to open on, as the overview's "Check in guests" asks for the guests going.
            status: {
                type: String,
                default: '',
            },
        },
        data() {
            return {
                loading: false,
                fetched: false,
                error: '',
                guests: [],
                counts: {},
                activeGuest: null,
                formOpen: false,
                detailsOpen: false,
                deleteOpen: false,
                bulkOpen: false,
                bulk: null,
                selectedIds: [],
                // Guests whose status change is on its way: their pill spins and takes no second change until it lands.
                savingIds: [],
                query: {
                    search: this.focus?.search || '',
                    status: this.status,
                    // A column the admin sorted by, or none for the server's newest first.
                    order_by: '',
                    order_type: '',
                },
                focusId: this.focus?.id || 0,
                // Open while a search is in use, so the term it holds is always on screen.
                searchOpen: !!this.focus?.search,
                pagination: {
                    total: 0,
                    per_page: 20,
                    current_page: 1,
                },
            };
        },
        computed: {
            // "3 guests selected", the toolbar's name for screen readers.
            bulkLabel() {
                return this.$_n('%d guest selected', '%d guests selected', this.selectedIds.length);
            },
            // [before, after]: the same sentence either side of its number, which FluentCRM sets in medium weight.
            bulkCount() {
                const count = String(this.selectedIds.length);
                const text = this.bulkLabel;
                const at = text.indexOf(count);

                return at === -1 ? ['', text] : [text.slice(0, at), text.slice(at + count.length)];
            },
            allSelected() {
                return this.guests.length > 0 && this.guests.every(guest => this.selectedIds.includes(guest.id));
            },
            emptyMessage() {
                return this.query.search || this.query.status
                    ? this.$t('No guests match your search or filter.')
                    : this.$t('No guests yet.');
            },
            statusLabels() {
                return {
                    going: this.$t('Going'),
                    not_going: this.$t('Not Going'),
                    checked_in: this.$t('Checked In'),
                    waitlisted: this.$t('Waitlisted'),
                    cancelled: this.$t('Cancelled'),
                };
            },
            statuses() {
                return Object.keys(this.statusLabels).map(status => ({
                    value: status,
                    label: this.statusLabels[status],
                }));
            },
            // Every stage with its count: All first, then each status.
            stages() {
                return [
                    { value: '', label: this.$t('All'), count: this.counts.all },
                    ...this.statuses.map(status => ({
                        value: status.value,
                        label: status.label,
                        count: this.counts[status.value],
                    })),
                ];
            },
            // The bar shows All, Going, Not Going and Checked In; Waitlisted and Cancelled go under More.
            filters() {
                return this.stages.filter(stage => !MORE_STAGES.includes(stage.value));
            },
            moreFilters() {
                return this.stages.filter(stage => MORE_STAGES.includes(stage.value));
            },
            moreStage() {
                return this.moreFilters.find(stage => stage.value === this.query.status) || null;
            },
            rows() {
                const offset = (this.pagination.current_page - 1) * this.pagination.per_page;

                return this.guests.map((guest, index) => {
                    const checkedIn = guest.status === 'checked_in' && guest.checked_in_at;

                    const row = {
                        ...guest,
                        serial: offset + index + 1,
                        // "21 Nov 2026, 10:13 am": one line under the status badge.
                        checkedInAt: checkedIn ? this.shortDateTime(guest.checked_in_at) : '',
                        checkedInFull: checkedIn ? this.$t('at: %s', this.$formatDateTime(guest.checked_in_at)) : '',
                        saving: this.savingIds.includes(guest.id),
                        initial: (guest.name || guest.email || '?').charAt(0).toUpperCase(),
                        sourceLabel: guest.source ? this.$guestSourceLabel(guest.source) : '—',
                        statusLabel: this.statusLabels[guest.status] || guest.status,
                        tagType: {
                            going: 'success',
                            not_going: 'info',
                            checked_in: 'primary',
                            waitlisted: 'warning',
                            cancelled: 'danger',
                        }[guest.status] || 'info',
                    };

                    row.actions = this.actionsFor(row);

                    return row;
                });
            },
        },
        methods: {
            actionsFor(row) {
                return [
                    { label: this.$t('View'), action: () => this.openDetails(row) },
                    { label: this.$t('Edit'), action: () => this.openEdit(row) },
                    // The badge's menu sets any status; a waitlist move is offered here too, except to a guest already on it.
                    ...(row.status === 'waitlisted' ? [] : [
                        { label: this.$t('Move to waitlist'), action: () => this.changeStatus(row, 'waitlisted', () => {}) },
                    ]),
                    { label: this.$t('Delete'), type: 'danger', action: () => this.promptDelete(row) },
                ];
            },
            openCreate() {
                this.activeGuest = null;
                this.formOpen = true;
            },
            openEdit(row) {
                this.activeGuest = row;
                this.formOpen = true;
            },
            openDetails(row) {
                this.activeGuest = row;
                this.detailsOpen = true;
            },
            // The pill and the tab counts change at once; the server's answer then settles the row (its check-in
            // time included), or a failure puts the old status back and says why.
            changeStatus(row, status, hide) {
                hide();

                const before = this.guests.find(guest => guest.id === row.id);

                if (!before || status === before.status || this.savingIds.includes(row.id)) {
                    return;
                }

                // The check-in time is the server's to stamp: none shows until it answers.
                this.onGuestSaved({ ...before, status, checked_in_at: status === 'checked_in' ? null : before.checked_in_at });
                this.savingIds = [...this.savingIds, row.id];

                this.$requestServer({
                    method: 'patch',
                    path: `events/${this.eventId}/guests/${row.id}`,
                    payload: { status },
                    // Per row, so changing a second guest never waits on (or is dropped behind) the first.
                    loadingState: null,
                    errorState: null,
                    successNotify: true,
                    errorNotify: true,
                    // Only while the row is still listed: paged or filtered away meanwhile, the next load is right already.
                    onSuccess: response => this.isListed(row.id) && this.onGuestSaved(response.guest),
                    onError: () => this.isListed(row.id) && this.onGuestSaved(before),
                    onFinally: () => {
                        this.savingIds = this.savingIds.filter(id => id !== row.id);
                    },
                });
            },
            isListed(id) {
                return this.guests.some(guest => guest.id === id);
            },
            // "21 Nov 2026, 10:13 am", as the design writes it; the time keeps the site's clock format.
            shortDateTime(value) {
                return `${this.$formatDate(value, 'D MMM YYYY')}, ${this.$formatTime(value)}`;
            },
            // No refetch: the tab counts move with the saved guest, and its row stays in the current tab until the next load.
            onGuestSaved(guest) {
                const index = this.guests.findIndex(item => item.id === guest.id);
                const previous = index !== -1 ? this.guests[index].status : null;

                if (index !== -1) {
                    this.guests.splice(index, 1, guest);
                } else {
                    this.guests.unshift(guest);
                    this.counts.all = (this.counts.all || 0) + 1;
                }

                if (previous !== guest.status) {
                    if (previous) {
                        this.counts[previous] = Math.max(0, (this.counts[previous] || 0) - 1);
                    }
                    this.counts[guest.status] = (this.counts[guest.status] || 0) + 1;
                }
            },
            toggleGuest(id) {
                this.selectedIds = this.selectedIds.includes(id)
                    ? this.selectedIds.filter(selected => selected !== id)
                    : [...this.selectedIds, id];
            },
            toggleAll() {
                this.selectedIds = this.allSelected ? [] : this.guests.map(guest => guest.id);
            },
            openBulk(bulk, hide) {
                hide?.();
                this.bulk = bulk;
                this.bulkOpen = true;
            },
            // A status change updates the rows in place, as the inline change does; a delete has rows to drop, so it reloads.
            onBulkDone(response) {
                if (this.bulk.action === 'delete') {
                    this.fetchGuests();
                    return;
                }

                (response.guests || []).forEach(guest => this.onGuestSaved(guest));
                this.selectedIds = [];
            },
            promptDelete(row) {
                this.activeGuest = row;
                this.deleteOpen = true;
            },
            onGuestDeleted() {
                this.goToLastPageIfEmptied();
                this.fetchGuests();
            },
            goToLastPageIfEmptied() {
                if (this.guests.length === 1 && this.pagination.current_page > 1) {
                    this.pagination.current_page -= 1;
                }
            },
            // Selection is per page: a new page, filter or search starts from none.
            fetchGuests() {
                this.selectedIds = [];

                this.$requestServer({
                    path: `events/${this.eventId}/guests`,
                    payload: {
                        search: this.query.search,
                        status: this.query.status,
                        order_by: this.query.order_by,
                        order_type: this.query.order_type,
                        page: this.pagination.current_page,
                        per_page: this.pagination.per_page,
                    },
                    onSuccess: response => {
                        // A bulk delete, or a status change out of the active filter, can empty the last page.
                        const lastPage = Math.max(1, Math.ceil(response.guests.total / response.guests.per_page));

                        if (!response.guests.data.length && this.pagination.current_page > lastPage) {
                            this.pagination.current_page = lastPage;
                            this.fetchGuests();
                            return;
                        }

                        this.fetched = true;
                        this.guests = response.guests.data;
                        this.counts = response.counts;
                        this.pagination.total = response.guests.total;
                        this.pagination.per_page = +response.guests.per_page;
                        this.openFocused();
                    },
                    onError: () => {
                        this.guests = [];
                    },
                });
            },
            refetch() {
                this.pagination.current_page = 1;
                this.fetchGuests();
            },
            // Shows one stage: a filter chip, or the overview's "Check in guests" once the list is open.
            showStage(status) {
                if (status === this.query.status) {
                    return;
                }

                this.query.status = status;
                this.refetch();
            },
            // A column header cycles A→Z, Z→A, then back to the server's newest first.
            sortBy(column) {
                if (this.query.order_by !== column) {
                    this.query.order_by = column;
                    this.query.order_type = 'ASC';
                } else if (this.query.order_type === 'ASC') {
                    this.query.order_type = 'DESC';
                } else {
                    this.query.order_by = '';
                    this.query.order_type = '';
                }

                this.refetch();
            },
            sortIcon(column) {
                if (this.query.order_by !== column) {
                    return 'expand-up-down-fill';
                }

                return this.query.order_type === 'ASC' ? 'arrow-up-s-fill' : 'arrow-down-s-fill';
            },
            ariaSort(column) {
                if (this.query.order_by !== column) {
                    return 'none';
                }

                return this.query.order_type === 'ASC' ? 'ascending' : 'descending';
            },
            // Opens the search field and puts the cursor in it; closing it drops the search it held.
            toggleSearch() {
                this.searchOpen = !this.searchOpen;

                if (this.searchOpen) {
                    this.$nextTick(() => this.$refs.search?.$el.querySelector('input')?.focus());
                    return;
                }

                if (this.query.search) {
                    this.query.search = '';
                    this.refetch();
                }
            },
            openFocused() {
                if (!this.focusId) {
                    return;
                }

                const row = this.rows.find(guest => guest.id === this.focusId);
                this.focusId = 0;

                // Spent: off the address, so picking the same guest in the search again is a new navigation.
                if (this.$route?.query.guest) {
                    this.$router.replace({ query: { tab: 'guests' } });
                }

                if (row) {
                    this.openDetails(row);
                }
            },
        },
        watch: {
            // Another guest of this event picked in the search while the tab is open.
            focus(focus) {
                if (!focus) {
                    return;
                }

                this.query.search = focus.search;
                this.query.status = '';
                this.searchOpen = true;
                this.focusId = focus.id;
                this.refetch();
            },
        },
        mounted() {
            this.fetchGuests();
        },
    };
</script>
