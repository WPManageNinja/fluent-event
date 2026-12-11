<template>
    <!-- The list view in the Guests table's system (EventGuests): the grey header band, 64px rows, the colour square and
         name over the slug, the visibility chip with its menu, the counts, then Add Event and the
         more-2 row menu. A row click opens the calendar, as the title link does. -->
    <div class="fe-data-table">
        <el-table
            :data="sortedCalendars"
            row-key="id"
            class="fe-data-table__table fe-calendars-table"
            @row-click="(row, column, event) => openCalendarFromRow(row, event)"
        >
            <el-table-column :label="$t('Calendar')" min-width="300">
                <template #header>
                    <button
                        type="button"
                        class="fe-calendars-table__sort"
                        :class="{ 'fe-calendars-table__sort--active': sort.column === 'title' }"
                        :aria-label="sortLabel('title', $t('Calendar'))"
                        @click="sortBy('title')"
                    >
                        {{ $t('Calendar') }}
                        <RiIcon :name="sortIcon('title')" class="fe-calendars-table__sort-icon" />
                    </button>
                </template>
                <template #default="{ row }">
                    <div class="fe-calendars-table__name">
                        <CalendarMark :calendar="row" />
                        <div class="fe-calendars-table__identity">
                            <router-link
                                class="fe-calendars-table__link"
                                :title="row.title"
                                :to="{ name: 'calendar_detail', params: { id: row.id } }"
                            >
                                {{ row.title }}
                            </router-link>
                            <span class="fe-calendars-table__slug" :title="row.slug">{{ row.slug }}</span>
                        </div>
                    </div>
                </template>
            </el-table-column>

            <el-table-column :label="$t('Visibility')" width="150">
                <template #header>
                    <button
                        type="button"
                        class="fe-calendars-table__sort"
                        :class="{ 'fe-calendars-table__sort--active': sort.column === 'status' }"
                        :aria-label="sortLabel('status', $t('Visibility'))"
                        @click="sortBy('status')"
                    >
                        {{ $t('Visibility') }}
                        <RiIcon :name="sortIcon('status')" class="fe-calendars-table__sort-icon" />
                    </button>
                </template>
                <template #default="{ row }">
                    <div data-row-click="off">
                        <CalendarStatusChip :calendar="row" @change="status => changeCalendarStatus(row, status)" />
                    </div>
                </template>
            </el-table-column>

            <el-table-column :label="$t('Events')" width="150">
                <template #header>
                    <button
                        type="button"
                        class="fe-calendars-table__sort"
                        :class="{ 'fe-calendars-table__sort--active': sort.column === 'events_count' }"
                        :aria-label="sortLabel('events_count', $t('Events'))"
                        @click="sortBy('events_count')"
                    >
                        {{ $t('Events') }}
                        <RiIcon :name="sortIcon('events_count')" class="fe-calendars-table__sort-icon" />
                    </button>
                </template>
                <template #default="{ row }">
                    <span class="fe-calendars-table__count" :class="{ 'fe-calendars-table__count--none': !Number(row.events_count) }">
                        {{ $formatNumber(Number(row.events_count) || 0) }}
                    </span>
                </template>
            </el-table-column>

            <el-table-column :label="$t('Guests')" width="150">
                <template #header>
                    <button
                        type="button"
                        class="fe-calendars-table__sort"
                        :class="{ 'fe-calendars-table__sort--active': sort.column === 'guests_count' }"
                        :aria-label="sortLabel('guests_count', $t('Guests'))"
                        @click="sortBy('guests_count')"
                    >
                        {{ $t('Guests') }}
                        <RiIcon :name="sortIcon('guests_count')" class="fe-calendars-table__sort-icon" />
                    </button>
                </template>
                <template #default="{ row }">
                    <span class="fe-calendars-table__count" :class="{ 'fe-calendars-table__count--none': !Number(row.guests_count) }">
                        {{ $formatNumber(Number(row.guests_count) || 0) }}
                    </span>
                </template>
            </el-table-column>

            <el-table-column width="150">
                <template #default="{ row }">
                    <div data-row-click="off">
                        <button type="button" class="fe-calendars-table__add" @click="goToEventCreate(row)">
                            <RiIcon name="add-line" class="fe-calendars-table__add-icon" />
                            <span>{{ $t('Add Event') }}</span>
                        </button>
                    </div>
                </template>
            </el-table-column>

            <el-table-column width="56" align="center" class-name="fe-calendars-table__menu-cell">
                <template #default="{ row }">
                    <div data-row-click="off">
                        <ActionPopover :items="calendarActions(row)" :subject="row.title" placement="bottom-end">
                            <template #trigger="{ visible }">
                                <button
                                    type="button"
                                    class="fe-calendars-table__menu"
                                    :aria-label="$t('Actions for %s', row.title)"
                                    :title="$t('Actions for %s', row.title)"
                                    aria-haspopup="menu"
                                    :aria-expanded="visible"
                                >
                                    <RiIcon name="more-2-line" class="fe-calendars-table__menu-icon" />
                                </button>
                            </template>
                        </ActionPopover>
                    </div>
                </template>
            </el-table-column>
        </el-table>
    </div>
</template>

<script type="text/javascript">
    import ActionPopover from '@/components/ActionPopover.vue';
    import RiIcon from '@/components/RiIcon.vue';
    import calendarActions from '../calendarActions';
    import CalendarMark from './CalendarMark.vue';
    import CalendarStatusChip from './CalendarStatusChip.vue';

    // Visibility sorts in the order the filters list it.
    const STATUS_ORDER = ['public', 'private', 'draft'];

    export default {
        name: 'CalendarsTable',
        components: {
            ActionPopover,
            RiIcon,
            CalendarMark,
            CalendarStatusChip,
        },
        mixins: [calendarActions],
        props: {
            calendars: {
                type: Array,
                required: true,
            },
        },
        emits: ['updated'],
        data() {
            return {
                sort: { column: '', direction: '' },
            };
        },
        computed: {
            // Sorted here: the page already holds every calendar of the section. Unsorted, the server's order.
            sortedCalendars() {
                const { column, direction } = this.sort;

                if (!column) {
                    return this.calendars;
                }

                const value = calendar => {
                    if (column === 'title') return String(calendar.title || '').toLocaleLowerCase();
                    if (column === 'status') return STATUS_ORDER.indexOf(calendar.status);

                    return Number(calendar[column]) || 0;
                };
                const sign = direction === 'ASC' ? 1 : -1;

                return [...this.calendars].sort((a, b) => {
                    const left = value(a);
                    const right = value(b);
                    const order = typeof left === 'string' ? left.localeCompare(right) : left - right;

                    return order * sign;
                });
            },
        },
        methods: {
            // A header cycles ascending, descending, then back to the server's order, as the Guests table's.
            sortBy(column) {
                if (this.sort.column !== column) {
                    this.sort = { column, direction: 'ASC' };
                } else if (this.sort.direction === 'ASC') {
                    this.sort = { column, direction: 'DESC' };
                } else {
                    this.sort = { column: '', direction: '' };
                }
            },
            sortIcon(column) {
                if (this.sort.column !== column) {
                    return 'expand-up-down-fill';
                }

                return this.sort.direction === 'ASC' ? 'arrow-up-s-fill' : 'arrow-down-s-fill';
            },
            sortLabel(column, label) {
                if (this.sort.column !== column) {
                    return this.$t('Sort by %s', label);
                }

                return this.sort.direction === 'ASC'
                    ? this.$t('%s, sorted ascending', label)
                    : this.$t('%s, sorted descending', label);
            },
        },
    };
</script>
