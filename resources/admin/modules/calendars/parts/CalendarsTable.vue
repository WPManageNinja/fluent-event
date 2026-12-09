<template>
    <!-- The list view in the Guests table's system (EventGuests): the grey header band, 64px rows, the name over its
         second line, the status chip with its menu, and the more-2 row menu. A row click opens the calendar, as the
         title link does. -->
    <div class="fe-data-table">
        <el-table
            :data="calendars"
            row-key="id"
            class="fe-data-table__table"
            @row-click="(row, column, event) => openCalendarFromRow(row, event)"
        >
            <el-table-column :label="$t('Title')" min-width="260">
                <template #default="{ row }">
                    <div class="fe-calendars-table__name">
                        <span class="fe-calendars__swatch" :style="{ backgroundColor: $calendarColor(row) }" aria-hidden="true"></span>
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

            <el-table-column :label="$t('Status')" width="160">
                <template #default="{ row }">
                    <div data-row-click="off">
                        <ActionPopover :width="184" placement="bottom-start">
                            <template #trigger="{ visible }">
                                <button
                                    type="button"
                                    class="fe-guest-status"
                                    :class="[`fe-guest-status--${statusTone(row.status)}`, { 'fe-guest-status--open': visible }]"
                                    aria-haspopup="menu"
                                    :aria-expanded="visible"
                                    :aria-label="$t('Change status of %s', row.title)"
                                >
                                    <span class="fe-guest-status__dot" aria-hidden="true"></span>
                                    <span class="fe-guest-status__label">{{ $calendarStatusLabel(row.status) }}</span>
                                    <RiIcon name="arrow-down-s-line" class="fe-guest-status__chevron" />
                                </button>
                            </template>

                            <template #default="{ hide }">
                                <ul
                                    class="fe-action-popover__menu fe-guest-status-menu"
                                    role="menu"
                                    :aria-label="$t('Change status of %s', row.title)"
                                >
                                    <li
                                        v-for="option in $calendarStatuses()"
                                        :key="option.value"
                                        class="fe-action-popover__item fe-guest-status-menu__item"
                                        :class="{ 'fe-guest-status-menu__item--active': option.value === row.status }"
                                        role="menuitemradio"
                                        :aria-checked="String(option.value === row.status)"
                                        tabindex="0"
                                        @click="pickStatus(row, option.value, hide)"
                                        @keydown.enter.prevent="pickStatus(row, option.value, hide)"
                                        @keydown.space.prevent="pickStatus(row, option.value, hide)"
                                    >
                                        <span
                                            class="fe-guest-status-menu__dot"
                                            :class="`fe-guest-status-menu__dot--${statusTone(option.value)}`"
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
                    </div>
                </template>
            </el-table-column>

            <el-table-column :label="$t('Events')" width="130">
                <template #default="{ row }">
                    {{ $_n('%d event', '%d events', row.events_count) }}
                </template>
            </el-table-column>

            <el-table-column :label="$t('Guests')" width="140">
                <template #default="{ row }">
                    {{ $_n('%d guest', '%d guests', row.guests_count) }}
                </template>
            </el-table-column>

            <el-table-column width="172" align="right">
                <template #default="{ row }">
                    <div class="fe-data-table__actions" data-row-click="off">
                        <el-button size="small" @click="goToEventCreate(row)">
                            <el-icon><Plus /></el-icon>
                            <span>{{ $t('Add Event') }}</span>
                        </el-button>

                        <ActionPopover :items="calendarActions(row)" :subject="row.title" placement="bottom-end">
                            <template #trigger="{ visible }">
                                <button
                                    type="button"
                                    class="fe-data-table__menu-trigger"
                                    :aria-label="$t('Actions for %s', row.title)"
                                    :title="$t('Actions for %s', row.title)"
                                    aria-haspopup="menu"
                                    :aria-expanded="visible"
                                >
                                    <RiIcon name="more-2-line" class="fe-data-table__menu-icon" />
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
    import { Plus } from '@element-plus/icons-vue';
    import ActionPopover from '@/components/ActionPopover.vue';
    import RiIcon from '@/components/RiIcon.vue';
    import calendarActions from '../calendarActions';

    // A calendar status in the Guests badge's colours: Public green, Private blue, Draft the plain grey.
    const STATUS_TONES = { public: 'checked_in', private: 'going', draft: 'not_going' };

    export default {
        name: 'CalendarsTable',
        components: {
            Plus,
            ActionPopover,
            RiIcon,
        },
        mixins: [calendarActions],
        props: {
            calendars: {
                type: Array,
                required: true,
            },
        },
        emits: ['updated'],
        methods: {
            statusTone(status) {
                return STATUS_TONES[status] || 'not_going';
            },
            pickStatus(calendar, status, hide) {
                hide();
                this.changeCalendarStatus(calendar, status);
            },
        },
    };
</script>
