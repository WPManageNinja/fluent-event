<template>
    <section class="fe-home__card" :aria-busy="loading">
        <div class="fe-home__card-head fe-trend__head">
            <h2 class="fe-home__card-title">{{ $t('Guest Trends') }}</h2>

            <div class="fe-trend__controls">

                <!-- The picker lies invisibly over the button: it takes the click and keyboard focus, the button shows the range. -->
                <div class="fe-trend__range">
                    <span class="fe-home__btn fe-home__btn--sm fe-trend__range-btn" aria-hidden="true">
                        <RiIcon name="calendar-line" />
                        {{ rangeLabel }}
                    </span>

                    <el-date-picker
                        v-model="range"
                        type="daterange"
                        class="fe-trend__range-picker"
                        popper-class="fe-date-popper"
                        value-format="YYYY-MM-DD"
                        :clearable="false"
                        :disabled-date="outsideReportWindow"
                        :aria-label="$t('Date range')"
                        :start-placeholder="$t('From')"
                        :end-placeholder="$t('To')"
                        @change="fetchChartData"
                    />
                </div>
            </div>
        </div>

        <div class="fe-trend__body">
            <div class="fe-trend__legend">
                <span v-for="line in lines" :key="line.key" class="fe-trend__legend-item">
                    <span class="fe-trend__swatch" :class="`fe-trend__swatch--${line.key}`"></span>
                    <span class="fe-trend__legend-label">{{ line.label }}</span>
                    <span class="fe-trend__legend-sum">{{ $formatNumber(line.sum) }}</span>
                </span>
            </div>

            <p v-if="!hasData && !loading" class="fe-home__empty">
                {{ $t('No guest activity in this period.') }}
            </p>

            <div v-else class="fe-trend__chart fe-loadable" :class="{ 'fe-is-loading': loading }">
                <div class="fe-trend__y" aria-hidden="true">
                    <span v-for="tick in yTicks" :key="tick">{{ $formatNumber(tick) }}</span>
                </div>

                <div class="fe-trend__plot-wrap">
                    <div class="fe-trend__plot" role="img" :aria-label="chartLabel">
                        <div
                            v-for="row in gridRows"
                            :key="row"
                            class="fe-trend__grid"
                            :class="{ 'fe-trend__grid--base': row === 100 }"
                            :style="{ top: `${row}%` }"
                        ></div>

                        <div
                            v-for="tick in xTicks"
                            :key="`v-${tick.index}`"
                            class="fe-trend__grid fe-trend__grid--day"
                            :style="{ left: tick.left }"
                        ></div>

                        <svg class="fe-trend__svg" viewBox="0 0 1000 240" preserveAspectRatio="none" aria-hidden="true">
                            <path :d="paths.cancel" class="fe-trend__line fe-trend__line--cancel" vector-effect="non-scaling-stroke"></path>
                            <path :d="paths.check" class="fe-trend__line fe-trend__line--check" vector-effect="non-scaling-stroke"></path>
                            <path :d="paths.total" class="fe-trend__line fe-trend__line--total" vector-effect="non-scaling-stroke"></path>
                        </svg>

                        <template v-if="hover !== null">
                            <div class="fe-trend__cursor" :style="{ left: hoverLeft }"></div>
                            <span
                                v-for="line in lines"
                                :key="`dot-${line.key}`"
                                class="fe-trend__dot"
                                :class="`fe-trend__dot--${line.key}`"
                                :style="{ left: hoverLeft, top: pct(line.data[hover]) }"
                            ></span>
                            <div class="fe-trend__tip" :style="{ left: tipLeft }">
                                <div class="fe-trend__tip-date">{{ bucketLabel(hover, true) }}</div>
                                <div v-for="line in lines" :key="`tip-${line.key}`" class="fe-trend__tip-row">
                                    <span class="fe-trend__swatch fe-trend__swatch--sm" :class="`fe-trend__swatch--${line.key}`"></span>
                                    <span class="fe-trend__tip-label">{{ line.label }}</span>
                                    <span class="fe-trend__tip-value">{{ $formatNumber(line.data[hover]) }}</span>
                                </div>
                            </div>
                        </template>

                        <div class="fe-trend__hits" @mouseleave="hover = null">
                            <div
                                v-for="(bucket, index) in buckets"
                                :key="bucket"
                                class="fe-trend__hit"
                                @mouseenter="hover = index"
                            ></div>
                        </div>
                    </div>

                    <div class="fe-trend__x" aria-hidden="true">
                        <span v-for="tick in xTicks" :key="tick.index" class="fe-trend__x-tick" :style="{ left: tick.left }">
                            {{ tick.label }}
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>

<script type="text/javascript">
    import dayjs from 'dayjs';
    import { siteToday } from '@/utils/date';
    import RiIcon from '@/components/RiIcon.vue';

    const VIEW_W = 1000;
    const VIEW_H = 240;

    // Smooth through every point without overshooting it (Fritsch–Carlson monotone cubic), as the redesign draws it.
    const monotonePath = (values, maxY) => {
        const n = values.length;
        if (!n) return '';

        const points = values.map((v, i) => [n === 1 ? 0 : (i * VIEW_W) / (n - 1), VIEW_H - (v / maxY) * VIEW_H]);
        if (n === 1) return `M0 ${points[0][1]} L${VIEW_W} ${points[0][1]}`;

        const d = [];
        const m = [];
        for (let i = 0; i < n - 1; i++) d.push((points[i + 1][1] - points[i][1]) / (points[i + 1][0] - points[i][0]));
        m.push(d[0]);
        for (let i = 1; i < n - 1; i++) m.push(d[i - 1] * d[i] <= 0 ? 0 : (d[i - 1] + d[i]) / 2);
        m.push(d[n - 2]);
        for (let i = 0; i < n - 1; i++) {
            if (d[i] === 0) {
                m[i] = 0;
                m[i + 1] = 0;
                continue;
            }
            const a = m[i] / d[i];
            const b = m[i + 1] / d[i];
            const h = a * a + b * b;
            if (h > 9) {
                const t = 3 / Math.sqrt(h);
                m[i] = t * a * d[i];
                m[i + 1] = t * b * d[i];
            }
        }

        let path = `M${points[0][0].toFixed(1)} ${points[0][1].toFixed(1)}`;
        for (let i = 0; i < n - 1; i++) {
            const dx = (points[i + 1][0] - points[i][0]) / 3;
            path += ` C${(points[i][0] + dx).toFixed(1)} ${(points[i][1] + m[i] * dx).toFixed(1)}`
                + ` ${(points[i + 1][0] - dx).toFixed(1)} ${(points[i + 1][1] - m[i + 1] * dx).toFixed(1)}`
                + ` ${points[i + 1][0].toFixed(1)} ${points[i + 1][1].toFixed(1)}`;
        }

        return path;
    };

    // A round top for the y axis, split in four.
    const niceMax = (value) => {
        const raw = Math.max(value, 4) / 4;
        const power = 10 ** Math.floor(Math.log10(raw));
        const step = [1, 2, 2.5, 5, 10].map(f => f * power).find(s => s >= raw);

        return step * 4;
    };

    export default {
        name: 'GuestTrends',
        components: { RiIcon },
        data() {
            return {
                loading: false,
                range: this.defaultRange(),
                hover: null,
                buckets: [],
                granularity: 'day',
                series: [[], [], []],
            };
        },
        computed: {

            lines() {
                const sum = data => data.reduce((total, v) => total + v, 0);

                return [
                    { key: 'total', label: this.$t('Total guests'), data: this.series[0], sum: sum(this.series[0]) },
                    { key: 'check', label: this.$t('Checked in'), data: this.series[1], sum: sum(this.series[1]) },
                    { key: 'cancel', label: this.$t('Cancelled'), data: this.series[2], sum: sum(this.series[2]) },
                ];
            },
            hasData() {
                return this.series.some(data => data.some(v => v > 0));
            },
            maxY() {
                return niceMax(Math.max(0, ...this.series.flat()));
            },
            yTicks() {
                return [4, 3, 2, 1, 0].map(k => (this.maxY / 4) * k);
            },
            gridRows() {
                return [0, 25, 50, 75, 100];
            },
            paths() {
                return {
                    total: monotonePath(this.series[0], this.maxY),
                    check: monotonePath(this.series[1], this.maxY),
                    cancel: monotonePath(this.series[2], this.maxY),
                };
            },
            // Five labels, a whole step apart; every one when the range is short.
            xTicks() {
                const n = this.buckets.length;
                if (!n) return [];

                const step = n <= 8 ? 1 : Math.floor((n - 1) / 4);
                const ticks = [];
                for (let i = 0; i < n && ticks.length < (n <= 8 ? n : 5); i += step) {
                    ticks.push({ index: i, label: this.bucketLabel(i), left: this.leftOf(i) });
                }

                return ticks;
            },
            hoverLeft() {
                return this.leftOf(this.hover);
            },
            tipLeft() {
                const n = this.buckets.length;
                const at = n > 1 ? (this.hover / (n - 1)) * 100 : 50;

                return `${Math.min(Math.max(at, 14), 86).toFixed(2)}%`;
            },
            rangeLabel() {
                const [start, end] = this.range;

                return `${this.$formatDate(start, 'MMM D')} – ${this.$formatDate(end, 'MMM D, YYYY')}`;
            },
            chartLabel() {
                const [start, end] = this.range;

                return this.$t(
                    'Guests per day from %1$s to %2$s: %3$s total, %4$s checked in, %5$s cancelled.',
                    this.$formatDate(start, 'MMM D'),
                    this.$formatDate(end, 'MMM D, YYYY'),
                    this.$formatNumber(this.lines[0].sum),
                    this.$formatNumber(this.lines[1].sum),
                    this.$formatNumber(this.lines[2].sum)
                );
            },
        },
        methods: {
            // The last 30 days, today included, on the site clock.
            defaultRange() {
                const today = siteToday();

                return [today.subtract(29, 'day').format('YYYY-MM-DD'), today.format('YYYY-MM-DD')];
            },
            // Guests are never created in the future, and the server draws at most five years.
            outsideReportWindow(date) {
                const day = dayjs(date);
                const today = siteToday();

                return day.isAfter(today, 'day') || day.isBefore(today.subtract(5, 'year'), 'day');
            },
            pct(value) {
                return `${(100 - ((value || 0) / this.maxY) * 100).toFixed(2)}%`;
            },
            leftOf(index) {
                const n = this.buckets.length;

                return `${(n > 1 ? (index / (n - 1)) * 100 : 50).toFixed(2)}%`;
            },
            bucketLabel(index, long = false) {
                const bucket = this.buckets[index];
                if (!bucket) return '';

                if (this.granularity === 'month') {
                    return this.$formatDate(`${bucket}-01`, 'MMM YYYY');
                }

                return this.$formatDate(bucket, long ? 'MMM D, YYYY' : 'MMM D');
            },
            fetchChartData() {
                const [start, end] = this.range;
                this.hover = null;

                this.$requestServer({
                    path: 'reports/guest-trends',
                    payload: { start_date: start, end_date: end },
                    errorState: null,
                    errorNotify: true,
                    onSuccess: response => {
                        const series = response.series || [];
                        this.buckets = response.xAxisData || [];
                        this.granularity = response.granularity || 'day';
                        this.series = [0, 1, 2].map(i => (series[i]?.data || []).map(Number));
                    },
                });
            },
        },
        mounted() {
            this.fetchChartData();
        },
    };
</script>
