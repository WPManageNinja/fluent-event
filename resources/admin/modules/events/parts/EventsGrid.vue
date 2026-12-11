<template>
    <div class="fe-events-grid">
        <div class="fe-events-grid__toolbar">
            <div class="fe-events-grid__nav">
                <el-button
                    class="fe-events-grid__step"
                    :aria-label="$t('Previous')"
                    :title="$t('Previous')"
                    @click="moveStep(-1)"
                >
                    <RiIcon name="arrow-left-s-line" class="fe-events-grid__step-icon" />
                </el-button>

                <el-button
                    class="fe-events-grid__step"
                    :aria-label="$t('Next')"
                    :title="$t('Next')"
                    @click="moveStep(1)"
                >
                    <RiIcon name="arrow-right-s-line" class="fe-events-grid__step-icon" />
                </el-button>

                <h2 class="fe-events-grid__month">{{ titleLabel }}</h2>

                <el-button class="fe-events-grid__today" @click="moveToday">{{ $t('Today') }}</el-button>
            </div>

            <SegmentedSwitch
                v-model="mode"
                class="fe-switch--soft"
                :options="viewModes"
                :label="$t('Switch between month, week and day view')"
            />
        </div>

        <el-calendar v-if="isMonthView" v-model="selectedDate">
            <template #header>
                <span aria-hidden="true"></span>
            </template>

            <template #date-cell="{ data }">
                <div
                    class="fe-events-grid__cell"
                    :class="{
                        'fe-events-grid__cell--outside': data.type !== 'current-month',
                        'fe-events-grid__cell--today': isToday(dayjs(data.day)),
                    }"
                >
                    <span class="fe-events-grid__day">{{ dayLabel(data.day) }}</span>

                    <div class="fe-events-grid__entries">
                        <button
                            v-for="entry in visibleEntries(data.day)"
                            :key="entry.event.id"
                            type="button"
                            class="fe-events-grid__event"
                            :class="{ 'fe-events-grid__event--past': isPast(entry.event) }"
                            :style="{ '--fe-event-color': entryColor(entry) }"
                            :title="entry.event.title"
                            :aria-label="$t('View %s', entry.event.title)"
                            @click="$emit('open', entry.event)"
                        >
                            <span class="fe-events-grid__event-time">
                                {{ entryTime(entry) }}
                            </span>
                            <span class="fe-events-grid__event-title">
                                {{ entry.event.title }}
                            </span>
                        </button>

                        <el-popover
                            v-if="hiddenEntries(data.day).length"
                            :width="260"
                            trigger="click"
                            placement="right"
                            :persistent="false"
                            popper-class="fe-events-grid__popover"
                        >
                            <template #reference>
                                <button type="button" class="fe-events-grid__more">
                                    {{ $t('+%d more', hiddenEntries(data.day).length) }}
                                </button>
                            </template>

                            <template #default>
                                <p class="fe-events-grid__popover-title">
                                    {{ $formatDate(data.day, 'dddd, MMM D') }}
                                </p>

                                <div class="fe-events-grid__entries">
                                    <button
                                        v-for="entry in entriesFor(data.day)"
                                        :key="entry.event.id"
                                        type="button"
                                        class="fe-events-grid__event"
                                        :class="{ 'fe-events-grid__event--past': isPast(entry.event) }"
                                        :style="{ '--fe-event-color': entryColor(entry) }"
                                        :title="entry.event.title"
                                        :aria-label="$t('View %s', entry.event.title)"
                                        @click="$emit('open', entry.event)"
                                    >
                                        <span class="fe-events-grid__event-time">
                                            {{ entryTime(entry) }}
                                        </span>
                                        <span class="fe-events-grid__event-title">
                                            {{ entry.event.title }}
                                        </span>
                                    </button>
                                </div>
                            </template>
                        </el-popover>
                    </div>

                    <!-- Phones: a bar per event; a tap lists the day's events below. -->
                    <button
                        type="button"
                        class="fe-events-grid__day-button"
                        :aria-pressed="pickedDay === data.day ? 'true' : 'false'"
                        :aria-label="$formatDate(data.day, 'dddd, MMM D')"
                        @click.stop="pickDay(data.day)"
                    >
                        <span
                            v-for="entry in visibleEntries(data.day)"
                            :key="`bar-${entry.event.id}`"
                            class="fe-events-grid__bar"
                            :style="{ '--fe-event-color': entryColor(entry) }"
                        ></span>
                    </button>
                </div>
            </template>
        </el-calendar>

        <div
            v-if="isMonthView && pickedDay"
            ref="agenda"
            class="fe-events-grid__agenda"
            role="region"
            :aria-label="$formatDate(pickedDay, 'dddd, MMM D')"
        >
            <p class="fe-events-grid__agenda-date">
                <span class="fe-events-grid__agenda-number">{{ dayNumber(pickedDay) }}</span>
                <span class="fe-events-grid__agenda-weekday">{{ $formatDate(pickedDay, 'ddd') }}</span>
            </p>

            <button
                v-for="entry in entriesFor(pickedDay)"
                :key="`agenda-${entry.event.id}`"
                type="button"
                class="fe-events-grid__agenda-event"
                :style="{ '--fe-event-color': entryColor(entry) }"
                :aria-label="$t('View %s', entry.event.title)"
                @click="$emit('open', entry.event)"
            >
                <span class="fe-events-grid__agenda-event-time">{{ entryTime(entry) }}</span>
                <span class="fe-events-grid__agenda-event-title">{{ entry.event.title }}</span>
            </button>

            <p v-if="!entriesFor(pickedDay).length" class="fe-events-grid__agenda-empty">
                {{ $t('No events on this day.') }}
            </p>
        </div>

        <div v-if="!isMonthView" class="fe-events-grid__week">
            <div class="fe-events-grid__week-head" :style="{ gridTemplateColumns: weekColumns }">
                <span class="fe-events-grid__week-gutter" aria-hidden="true"></span>

                <div
                    v-for="day in viewDays"
                    :key="`head-${day.format('YYYY-MM-DD')}`"
                    class="fe-events-grid__week-day"
                    :class="{ 'fe-events-grid__week-day--today': isToday(day) }"
                >
                    <span class="fe-events-grid__week-day-name">{{ day.format('ddd') }}</span>
                    <span class="fe-events-grid__week-day-number">{{ day.format('D') }}</span>
                </div>
            </div>

            <div class="fe-events-grid__week-body" :style="{ gridTemplateColumns: weekColumns }">
                <div class="fe-events-grid__week-times">
                    <span
                        v-for="hour in hours"
                        :key="`hour-${hour}`"
                        class="fe-events-grid__week-time"
                    >
                        <template v-if="hour">{{ hourLabel(hour) }}</template>
                    </span>
                </div>

                <div
                    v-for="day in viewDays"
                    :key="`col-${day.format('YYYY-MM-DD')}`"
                    class="fe-events-grid__week-col"
                >
                    <span
                        v-for="hour in hours"
                        :key="`cell-${hour}`"
                        class="fe-events-grid__week-cell"
                        aria-hidden="true"
                    ></span>

                    <button
                        v-for="block in dayBlocks(day)"
                        :key="`block-${block.entry.event.id}`"
                        type="button"
                        class="fe-events-grid__week-event"
                        :style="blockStyle(block)"
                        :title="block.entry.event.title"
                        :aria-label="$t('View %s', block.entry.event.title)"
                        @click="$emit('open', block.entry.event)"
                    >
                        <span class="fe-events-grid__event-time">
                            {{ $formatTime($browserClock(block.entry.event.start_at)) }}
                        </span>
                        <span class="fe-events-grid__event-title">
                            {{ block.entry.event.title }}
                        </span>
                    </button>
                </div>
            </div>
        </div>

        <p class="fe-events-grid__zone">{{ $t('All times are shown in %s timezone', zone) }}</p>
    </div>
</template>

<script type="text/javascript">
    import dayjs from 'dayjs';
    import RiIcon from '@/components/RiIcon.vue';
    import SegmentedSwitch from '@/components/SegmentedSwitch.vue';
    import { browserClock, browserZone, DAY_MS, lastDay, siteToday, toDayKey, toUtcDay } from '@/utils/date';

    const VISIBLE_PER_DAY = 3;
    const HOUR_PX = 48;
    const MINUTES_PER_DAY = 1440;

    export default {
        name: 'EventsGrid',
        components: {
            RiIcon,
            SegmentedSwitch,
        },
        props: {
            events: {
                type: Array,
                required: true,
            },
            month: {
                type: String,
                required: true,
            },
            viewMode: {
                type: String,
                default: 'month',
            },
        },
        emits: ['open', 'change-month', 'update:viewMode'],
        data() {
            return {
                // The day tapped on a phone; its events show below the grid.
                pickedDay: null,
            };
        },
        watch: {
            // Another month clears the picked day, even one picked from that month's days.
            month(month, previous) {
                if (month.slice(0, 7) !== String(previous).slice(0, 7)) {
                    this.pickedDay = null;
                }
            },
            viewMode() {
                this.pickedDay = null;
            },
        },
        computed: {
            zone: browserZone,
            mode: {
                get() {
                    return this.viewMode;
                },
                set(value) {
                    this.$emit('update:viewMode', value);
                },
            },
            isMonthView() {
                return this.viewMode === 'month';
            },
            viewModes() {
                return [
                    { value: 'month', label: this.$t('Month') },
                    { value: 'week', label: this.$t('Week') },
                    { value: 'day', label: this.$t('Day') },
                ];
            },
            selectedDate: {
                get() {
                    return dayjs(this.month).toDate();
                },
                set(value) {
                    this.moveTo(dayjs(value));
                },
            },
            titleLabel() {
                const anchor = dayjs(this.month);

                if (this.viewMode === 'day') {
                    return this.$formatDate(this.month);
                }

                if (this.viewMode === 'week') {
                    const start = anchor.startOf('week');
                    const end = anchor.endOf('week');

                    return `${start.format('MMM D')} – ${end.format('MMM D, YYYY')}`;
                }

                return this.$formatDate(this.month, 'MMMM YYYY');
            },
            viewDays() {
                const anchor = dayjs(this.month);

                if (this.viewMode === 'day') {
                    return [anchor];
                }

                const start = anchor.startOf('week');

                return Array.from({ length: 7 }, (unused, index) => start.add(index, 'day'));
            },
            weekColumns() {
                return `64px repeat(${this.viewDays.length}, 1fr)`;
            },
            hours() {
                return Array.from({ length: 24 }, (unused, index) => index);
            },
            visibleFrom() {
                return dayjs(this.month).startOf('month').startOf('week').format('YYYY-MM-DD');
            },
            visibleTo() {
                return dayjs(this.month).endOf('month').endOf('week').format('YYYY-MM-DD');
            },
            entriesByDay() {
                const first = toUtcDay(this.visibleFrom);
                const last = toUtcDay(this.visibleTo);
                const days = {};

                this.events.forEach(event => {
                    const start = toUtcDay(browserClock(event.start_at));
                    const end = toUtcDay(lastDay(browserClock(event.start_at), browserClock(event.end_at)));

                    for (
                        let day = Math.max(start, first);
                        day <= Math.min(end, last);
                        day += DAY_MS
                    ) {
                        const key = toDayKey(day);

                        days[key] = days[key] || [];
                        days[key].push({
                            event,
                            dayIndex: (day - start) / DAY_MS + 1,
                        });
                    }
                });

                Object.values(days).forEach(entries => entries.sort(
                    (a, b) => a.event.start_at.localeCompare(b.event.start_at)
                ));

                return days;
            },
        },
        methods: {
            dayjs,
            dayNumber(day) {
                return this.$formatDate(day, 'D');
            },
            // "Nov 1" on the first of a month, so the grid shows where one month gives way to the next.
            dayLabel(day) {
                return this.$formatDate(day, dayjs(day).date() === 1 ? 'MMM D' : 'D');
            },
            // Over: ended (or, without an end, started) before now. The API's times are UTC.
            isPast(event) {
                const at = event.end_at || event.start_at;

                return !!at && Date.parse(`${at.replace(' ', 'T')}Z`) < Date.now();
            },
            isToday(day) {
                // The site's today, as event dates are: the browser's can be a day off.
                return day.isSame(siteToday(), 'day');
            },
            entriesFor(day) {
                return this.entriesByDay[day] || [];
            },
            visibleEntries(day) {
                return this.entriesFor(day).slice(0, VISIBLE_PER_DAY);
            },
            hiddenEntries(day) {
                return this.entriesFor(day).slice(VISIBLE_PER_DAY);
            },
            // "4p", "6:30p", "11a" on a 12-hour site; "16:00" on a 24-hour one.
            entryTime(entry) {
                if (entry.dayIndex > 1) return this.$t('Day %d', entry.dayIndex);

                // In the viewer's own time, as develop's admin lists show it.
                const start = dayjs(browserClock(entry.event.start_at));

                if (!/a/i.test(window.fluentEventAdmin?.time_format || 'h:mm a')) {
                    return start.format('HH:mm');
                }

                return start.format(start.minute() ? 'h:mm' : 'h') + start.format('a').charAt(0);
            },
            entryColor(entry) {
                return entry.event.calendar?.meta?.theme_color || null;
            },
            hourLabel(hour) {
                const timeFormat = window.fluentEventAdmin?.time_format || 'h:mm a';
                const format = timeFormat.includes('H') ? 'HH:00' : 'h A';

                return dayjs(this.month).hour(hour).minute(0).format(format);
            },
            // Clock minutes, not minutes elapsed since midnight: a daylight-saving day still lines up with the hour labels.
            dayBlocks(day) {
                const key = day.format('YYYY-MM-DD');
                const clock = time => dayjs(time).hour() * 60 + dayjs(time).minute();

                return this.entriesFor(key).map(entry => {
                    const start = browserClock(entry.event.start_at);
                    const end = browserClock(entry.event.end_at);

                    const from = start.slice(0, 10) < key ? 0 : clock(start);
                    const until = end.slice(0, 10) > key
                        ? MINUTES_PER_DAY
                        : Math.max(clock(end), from + 30);

                    return { entry, from, until };
                });
            },
            blockStyle(block) {
                return {
                    top: `${(block.from / 60) * HOUR_PX}px`,
                    height: `${((block.until - block.from) / 60) * HOUR_PX - 2}px`,
                    '--fe-event-color': this.entryColor(block.entry),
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
                this.moveTo(dayjs(this.month).add(step, this.viewMode));
            },
            moveToday() {
                this.moveTo(dayjs());
            },
            moveTo(date) {
                if (date.isSame(dayjs(this.month), 'day')) return;
                this.$emit('change-month', date.format('YYYY-MM-DD'));
            },
        },
    };
</script>
