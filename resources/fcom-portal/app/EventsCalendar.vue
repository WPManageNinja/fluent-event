<template>
    <div class="fe-events-calendar">
        <div class="fe-events-calendar__toolbar">
            <h2 class="fe-events-calendar__title">{{ titleLabel }}</h2>

            <segmented-switch
                v-model="currentMode"
                :options="modes"
                :label="$t('Switch between month, week and day view')"
            />

            <div class="fe-events-calendar__nav">
                <el-button class="fcom_secondary_button" size="small" :aria-label="$t('Previous')" :title="$t('Previous')" @click="moveStep(-1)">
                    <el-icon><ArrowLeft/></el-icon>
                </el-button>
                <el-button class="fcom_secondary_button" size="small" @click="moveTo(dayjs())">{{ $t('Today') }}</el-button>
                <el-button class="fcom_secondary_button" size="small" :aria-label="$t('Next')" :title="$t('Next')" @click="moveStep(1)">
                    <el-icon><ArrowRight/></el-icon>
                </el-button>
            </div>
        </div>

        <el-calendar v-if="mode === 'month'" v-model="selectedDate">
            <template #date-cell="{ data }">
                <div
                    class="fe-events-calendar__cell"
                    :class="{ 'fe-events-calendar__cell--outside': data.type !== 'current-month' }"
                >
                    <span class="fe-events-calendar__day">{{ data.day.slice(8) }}</span>

                    <div class="fe-events-calendar__entries">
                        <button
                            v-for="entry in entriesFor(data.day).slice(0, visiblePerDay)"
                            :key="entry.event.id"
                            type="button"
                            class="fe-events-calendar__event"
                            :title="entry.event.title"
                            :aria-label="$t('View %s', entry.event.title)"
                            @click.stop="$emit('open', entry.event)"
                        >
                            <span class="fe-events-calendar__event-time">{{ entryTime(entry) }}</span>
                            <span class="fe-events-calendar__event-title">{{ entry.event.title }}</span>
                        </button>

                        <el-popover
                            v-if="entriesFor(data.day).length > visiblePerDay"
                            :width="260"
                            trigger="click"
                            placement="right"
                            :persistent="false"
                            popper-class="fe-events-calendar__popover"
                        >
                            <template #reference>
                                <button type="button" class="fe-events-calendar__more" @click.stop>
                                    {{ $t('%d more', entriesFor(data.day).length - visiblePerDay) }}
                                </button>
                            </template>

                            <p class="fe-events-calendar__popover-title">{{ dayjs(data.day).format('dddd, MMM D') }}</p>

                            <button
                                v-for="entry in entriesFor(data.day)"
                                :key="entry.event.id"
                                type="button"
                                class="fe-events-calendar__event"
                                :title="entry.event.title"
                                :aria-label="$t('View %s', entry.event.title)"
                                @click="$emit('open', entry.event)"
                            >
                                <span class="fe-events-calendar__event-time">{{ entryTime(entry) }}</span>
                                <span class="fe-events-calendar__event-title">{{ entry.event.title }}</span>
                            </button>
                        </el-popover>
                    </div>

                    <!-- Phones: a bar per event; a tap lists the day's events below. -->
                    <button
                        type="button"
                        class="fe-events-calendar__day-button"
                        :aria-pressed="pickedDay === data.day ? 'true' : 'false'"
                        :aria-label="dayjs(data.day).format('dddd, MMM D')"
                        @click.stop="pickDay(data.day)"
                    >
                        <span
                            v-for="entry in entriesFor(data.day).slice(0, visiblePerDay)"
                            :key="`bar-${entry.event.id}`"
                            class="fe-events-calendar__bar"
                        ></span>
                    </button>
                </div>
            </template>
        </el-calendar>

        <div v-if="mode === 'month' && pickedDay" ref="agenda" class="fe-events-calendar__agenda" role="region" :aria-label="dayjs(pickedDay).format('dddd, MMM D')">
            <p class="fe-events-calendar__agenda-date">
                <span class="fe-events-calendar__agenda-number">{{ dayjs(pickedDay).format('D') }}</span>
                <span class="fe-events-calendar__agenda-weekday">{{ dayjs(pickedDay).format('ddd') }}</span>
            </p>

            <button
                v-for="entry in entriesFor(pickedDay)"
                :key="`agenda-${entry.event.id}`"
                type="button"
                class="fe-events-calendar__agenda-event"
                :aria-label="$t('View %s', entry.event.title)"
                @click="$emit('open', entry.event)"
            >
                <span class="fe-events-calendar__agenda-event-time">{{ entryTime(entry) }}</span>
                <span class="fe-events-calendar__agenda-event-title">{{ entry.event.title }}</span>
            </button>

            <p v-if="!entriesFor(pickedDay).length" class="fe-events-calendar__agenda-empty">{{ $t('No events on this day.') }}</p>
        </div>

        <div v-if="mode !== 'month'" class="fe-events-calendar__week">
            <div class="fe-events-calendar__week-head" :style="{ gridTemplateColumns: weekColumns }">
                <span aria-hidden="true"></span>

                <div
                    v-for="day in viewDays"
                    :key="`head-${day.format('YYYY-MM-DD')}`"
                    class="fe-events-calendar__week-day"
                    :class="{ 'fe-events-calendar__week-day--today': day.isSame(dayjs(), 'day') }"
                >
                    <span class="fe-events-calendar__week-day-name">{{ day.format('ddd') }}</span>
                    <span class="fe-events-calendar__week-day-number">{{ day.format('D') }}</span>
                </div>
            </div>

            <div class="fe-events-calendar__week-body" :style="{ gridTemplateColumns: weekColumns }">
                <div class="fe-events-calendar__week-times">
                    <span v-for="hour in hours" :key="`hour-${hour}`" class="fe-events-calendar__week-time">
                        <template v-if="hour">{{ dayjs(date).hour(hour).minute(0).format(hourFormat) }}</template>
                    </span>
                </div>

                <div
                    v-for="day in viewDays"
                    :key="`col-${day.format('YYYY-MM-DD')}`"
                    class="fe-events-calendar__week-col"
                >
                    <span v-for="hour in hours" :key="`cell-${hour}`" class="fe-events-calendar__week-cell" aria-hidden="true"></span>

                    <button
                        v-for="block in dayBlocks(day)"
                        :key="`block-${block.entry.event.id}`"
                        type="button"
                        class="fe-events-calendar__week-event"
                        :style="blockStyle(block)"
                        :title="block.entry.event.title"
                        :aria-label="$t('View %s', block.entry.event.title)"
                        @click="$emit('open', block.entry.event)"
                    >
                        <span class="fe-events-calendar__event-time">{{ dayjs(browserClock(block.entry.event.start_at)).format(timeFormat) }}</span>
                        <span class="fe-events-calendar__event-title">{{ block.entry.event.title }}</span>
                    </button>
                </div>
            </div>
        </div>

        <p class="fe-events-calendar__zone">{{ $t('All times are shown in %s timezone', zone) }}</p>
    </div>
</template>

<script>
import { ArrowLeft, ArrowRight } from '../element';
import SegmentedSwitch from '@/components/SegmentedSwitch.vue';
import { browserClock, browserZone, DAY_MS, lastDay, toDayKey, toUtcDay } from '@/utils/date';
import { timeFormat } from '../utils';

// Month / week / day grid, after the admin EventsGrid; dates come from fcom's own dayjs.
export default {
    name: 'EventsCalendar',
    components: { ArrowLeft, ArrowRight, SegmentedSwitch },
    props: {
        events: { type: Array, required: true },
        date: { type: String, required: true },
        mode: { type: String, default: 'month' },
    },
    emits: ['open', 'change-date', 'update:mode'],
    data() {
        return {
            visiblePerDay: 3,
            timeFormat: timeFormat(),
            // The day tapped on a phone; its events show below the grid.
            pickedDay: null,
        };
    },
    watch: {
        // Another month clears the picked day, even one picked from that month's days.
        date(date, previous) {
            if (date.slice(0, 7) !== String(previous).slice(0, 7)) {
                this.pickedDay = null;
            }
        },
        mode() {
            this.pickedDay = null;
        },
    },
    computed: {
        zone: browserZone,
        currentMode: {
            get() {
                return this.mode;
            },
            set(value) {
                this.$emit('update:mode', value);
            },
        },
        modes() {
            return [
                { value: 'month', label: this.$t('Month') },
                { value: 'week', label: this.$t('Week') },
                { value: 'day', label: this.$t('Day') },
            ];
        },
        selectedDate: {
            get() {
                return this.dayjs(this.date).toDate();
            },
            set(value) {
                this.moveTo(this.dayjs(value));
            },
        },
        titleLabel() {
            const anchor = this.dayjs(this.date);

            if (this.mode === 'day') {
                return anchor.format('dddd, MMM D, YYYY');
            }

            if (this.mode === 'week') {
                return `${anchor.startOf('week').format('MMM D')} – ${anchor.endOf('week').format('MMM D, YYYY')}`;
            }

            return anchor.format('MMMM YYYY');
        },
        viewDays() {
            const anchor = this.dayjs(this.date);

            if (this.mode === 'day') {
                return [anchor];
            }

            const start = anchor.startOf('week');

            return Array.from({ length: 7 }, (unused, index) => start.add(index, 'day'));
        },
        weekColumns() {
            return `64px repeat(${this.viewDays.length}, minmax(0, 1fr))`;
        },
        hours() {
            return Array.from({ length: 24 }, (unused, index) => index);
        },
        hourFormat() {
            return this.timeFormat.includes('H') ? 'HH:00' : 'h A';
        },
        // Each day of the visible month grid, with the events on it; a multi-day event lands on every day it spans.
        entriesByDay() {
            const month = this.dayjs(this.date);
            const first = toUtcDay(month.startOf('month').startOf('week').format('YYYY-MM-DD'));
            const last = toUtcDay(month.endOf('month').endOf('week').format('YYYY-MM-DD'));
            const days = {};

            this.events.forEach((event) => {
                const start = toUtcDay(browserClock(event.start_at));
                const end = toUtcDay(lastDay(browserClock(event.start_at), browserClock(event.end_at)));

                for (let day = Math.max(start, first); day <= Math.min(end, last); day += DAY_MS) {
                    const key = toDayKey(day);

                    days[key] = days[key] || [];
                    days[key].push({ event, dayIndex: (day - start) / DAY_MS + 1 });
                }
            });

            Object.values(days).forEach((entries) => entries.sort(
                (a, b) => a.event.start_at.localeCompare(b.event.start_at)
            ));

            return days;
        },
    },
    methods: {
        browserClock,
        dayjs(value) {
            return window.dayjs(value);
        },
        entriesFor(day) {
            return this.entriesByDay[day] || [];
        },
        entryTime(entry) {
            if (entry.dayIndex > 1) {
                return this.$t('Day %d', entry.dayIndex);
            }

            return this.dayjs(browserClock(entry.event.start_at)).format(this.timeFormat);
        },
        // Clock minutes, not minutes elapsed since midnight: a daylight-saving day still lines up with the hour labels.
        dayBlocks(day) {
            const key = day.format('YYYY-MM-DD');
            const clock = (time) => this.dayjs(time).hour() * 60 + this.dayjs(time).minute();

            return this.entriesFor(key).map((entry) => {
                const start = browserClock(entry.event.start_at);
                const end = browserClock(entry.event.end_at);
                const from = start.slice(0, 10) < key ? 0 : clock(start);
                const until = end.slice(0, 10) > key ? 24 * 60 : Math.max(clock(end), from + 30);

                return { entry, from, until };
            });
        },
        // In percent of the day column, so it follows the hour rows' CSS height.
        blockStyle(block) {
            return {
                top: `${(block.from / (24 * 60)) * 100}%`,
                height: `calc(${((block.until - block.from) / (24 * 60)) * 100}% - 2px)`,
            };
        },
        // Scrolls the list into view, no further than needed.
        pickDay(day) {
            this.pickedDay = day;

            this.$nextTick(() => {
                const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                this.$refs.agenda && this.$refs.agenda.scrollIntoView({ block: 'nearest', behavior: still ? 'auto' : 'smooth' });
            });
        },
        moveStep(step) {
            this.moveTo(this.dayjs(this.date).add(step, this.mode));
        },
        moveTo(date) {
            if (!date.isSame(this.dayjs(this.date), 'day')) {
                this.$emit('change-date', date.format('YYYY-MM-DD'));
            }
        },
    },
};
</script>
