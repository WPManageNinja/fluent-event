<template>
    <!-- A calendar as a card in the grid view: the list's facts in the same order. The square and name with the row
         menu on top, then the visibility and counts, then Add Event. A click on the card is a mouse shortcut to the
         title link, which stays the keyboard and screen-reader route. -->
    <li class="fe-calendars__row" @click="openCalendarFromRow(calendar, $event)">
        <div class="fe-calendars__row-main">
            <CalendarMark :calendar="calendar" />
            <div class="fe-calendars__row-name">
                <router-link
                    class="fe-calendars__row-link"
                    :title="calendar.title"
                    :to="{ name: 'calendar_detail', params: { id: calendar.id } }"
                >
                    {{ calendar.title }}
                </router-link>
                <span class="fe-calendars__row-slug" :title="calendar.slug">{{ calendar.slug }}</span>
            </div>
        </div>

        <div class="fe-calendars__row-menu" data-row-click="off">
            <ActionPopover :items="calendarActions(calendar)" :subject="calendar.title" placement="bottom-end">
                <template #trigger="{ visible }">
                    <button
                        type="button"
                        class="fe-data-table__menu-trigger"
                        :aria-label="$t('Actions for %s', calendar.title)"
                        :title="$t('Actions for %s', calendar.title)"
                        aria-haspopup="menu"
                        :aria-expanded="visible"
                    >
                        <RiIcon name="more-2-line" class="fe-data-table__menu-icon" />
                    </button>
                </template>
            </ActionPopover>
        </div>

        <div class="fe-calendars__row-stats" data-row-click="off">
            <span class="fe-calendars__row-status">
                <CalendarStatusChip :calendar="calendar" @change="status => changeCalendarStatus(calendar, status)" />
            </span>
            <span class="fe-calendars__row-stat">
                {{ $_n('%d event', '%d events', Number(calendar.events_count) || 0) }}
            </span>
            <span class="fe-calendars__row-stat">
                {{ $_n('%d guest', '%d guests', Number(calendar.guests_count) || 0) }}
            </span>
        </div>

        <div class="fe-calendars__row-actions" data-row-click="off">
            <el-button size="small" @click="goToEventCreate(calendar)">
                <el-icon><Plus /></el-icon>
                <span>{{ $t('Add Event') }}</span>
            </el-button>
        </div>
    </li>
</template>

<script type="text/javascript">
    import { Plus } from '@element-plus/icons-vue';
    import ActionPopover from '@/components/ActionPopover.vue';
    import RiIcon from '@/components/RiIcon.vue';
    import calendarActions from '../calendarActions';
    import CalendarMark from './CalendarMark.vue';
    import CalendarStatusChip from './CalendarStatusChip.vue';

    // A calendar as a card in the grid view; the list view is CalendarsTable. Both act through calendarActions.
    export default {
        name: 'CalendarRow',
        components: {
            Plus,
            ActionPopover,
            RiIcon,
            CalendarMark,
            CalendarStatusChip,
        },
        mixins: [calendarActions],
        props: {
            calendar: {
                type: Object,
                required: true,
            },
        },
        emits: ['updated'],
    };
</script>
