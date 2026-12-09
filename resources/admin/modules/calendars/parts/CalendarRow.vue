<template>
    <!-- A mouse shortcut to the title link, which stays the keyboard and screen-reader route. -->
    <li class="fe-calendars__row" @click="openCalendarFromRow(calendar, $event)">
        <div class="fe-calendars__row-main">
            <div class="fe-calendars__row-name">
                <span class="fe-calendars__swatch" :style="{ backgroundColor: $calendarColor(calendar) }" aria-hidden="true"></span>
                <router-link
                    class="fe-calendars__row-link"
                    :title="calendar.title"
                    :to="{ name: 'calendar_detail', params: { id: calendar.id } }"
                >
                    {{ calendar.title }}
                </router-link>
            </div>
            <span class="fe-calendars__row-slug" :title="calendar.slug">{{ calendar.slug }}</span>
        </div>

        <div class="fe-calendars__row-stats" data-row-click="off">
            <span class="fe-calendars__row-status">
                <el-dropdown trigger="click" placement="bottom-start" @command="status => changeCalendarStatus(calendar, status)">
                    <el-tag
                        class="fe-calendars__status-tag"
                        :type="$calendarStatusType(calendar.status)"
                        size="small"
                        :aria-label="$t('Change status of %s', calendar.title)"
                    >
                        {{ $calendarStatusLabel(calendar.status) }}
                        <el-icon class="fe-calendars__status-arrow" aria-hidden="true">
                            <ArrowDown />
                        </el-icon>
                    </el-tag>

                    <template #dropdown>
                        <el-dropdown-menu>
                            <el-dropdown-item
                                v-for="option in $calendarStatuses()"
                                :key="option.value"
                                :command="option.value"
                                class="fe-calendars__status-option"
                                :class="{ 'fe-calendars__status-option--active': option.value === calendar.status }"
                            >
                                {{ option.label }}
                            </el-dropdown-item>
                        </el-dropdown-menu>
                    </template>
                </el-dropdown>
            </span>
            <span class="fe-calendars__row-stat">
                <el-icon aria-hidden="true"><Calendar /></el-icon>
                {{ $_n('%d event', '%d events', calendar.events_count) }}
            </span>
            <span class="fe-calendars__row-stat">
                <el-icon aria-hidden="true"><User /></el-icon>
                {{ $_n('%d guest', '%d guests', calendar.guests_count) }}
            </span>
        </div>

        <div class="fe-calendars__row-actions" data-row-click="off">
            <el-button size="small" @click="goToEventCreate(calendar)">
                <el-icon><Plus /></el-icon>
                <span>{{ $t('Add Event') }}</span>
            </el-button>

            <ActionPopover
                :items="calendarActions(calendar)"
                :subject="calendar.title"
                placement="bottom-end"
            />
        </div>
    </li>
</template>

<script type="text/javascript">
    import { ArrowDown, Calendar, Plus, User } from '@element-plus/icons-vue';
    import ActionPopover from '@/components/ActionPopover.vue';
    import calendarActions from '../calendarActions';

    // A calendar as a card in the card view; the list view is CalendarsTable. Both act through calendarActions.
    export default {
        name: 'CalendarRow',
        components: {
            ArrowDown,
            Calendar,
            Plus,
            User,
            ActionPopover,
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
