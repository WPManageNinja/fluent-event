<template>
    <section class="fe-event-panel fe-attendance" :aria-busy="loading">
        <div class="fe-event-panel__head">
            <h2 class="fe-event-panel__title">{{ $t('Attendance') }}</h2>

            <span v-if="live" class="fe-attendance__live">
                <span class="fe-attendance__live-dot" aria-hidden="true"></span>
                {{ $t('Live') }}
            </span>
        </div>

        <p v-if="error" class="fe-attendance__error" role="alert">
            {{ error }}
            <el-button link type="primary" @click="fetchCounts">{{ $t('Try Again') }}</el-button>
        </p>

        <template v-else>
            <div class="fe-attendance__summary">
                <div
                    class="fe-attendance__ring"
                    role="img"
                    :aria-label="$t('%s arrived', `${percent}%`)"
                >
                    <svg class="fe-attendance__ring-svg" viewBox="0 0 104 104" aria-hidden="true" focusable="false">
                        <circle class="fe-attendance__ring-track" cx="52" cy="52" :r="radius" />
                        <circle
                            v-if="percent"
                            class="fe-attendance__ring-value"
                            cx="52"
                            cy="52"
                            :r="radius"
                            :stroke-dasharray="`${arc} ${circumference}`"
                        />
                    </svg>

                    <span class="fe-attendance__ring-label" aria-hidden="true">
                        <span class="fe-attendance__percent">{{ loaded ? `${percent}%` : PLACEHOLDER }}</span>
                        <span class="fe-attendance__arrived">{{ $t('arrived') }}</span>
                    </span>
                </div>

                <div class="fe-attendance__total">
                    <p class="fe-attendance__count">{{ loaded ? $t('%d of %d', checkedIn, expectedTotal) : PLACEHOLDER }}</p>
                    <p class="fe-attendance__text">{{ summaryText }}</p>
                </div>
            </div>

            <ul class="fe-attendance__list">
                <li
                    v-for="row in rows"
                    :key="row.key"
                    class="fe-attendance__row"
                >
                    <span class="fe-attendance__dot" :class="`fe-attendance__dot--${row.key}`" aria-hidden="true"></span>
                    <span class="fe-attendance__label">{{ row.label }}</span>
                    <span class="fe-attendance__value">{{ loaded ? row.value : PLACEHOLDER }}</span>
                </li>
            </ul>
        </template>

        <el-button class="fe-attendance__check-in" type="primary" @click="$emit('check-in')">
            <RiIcon name="qr-scan-2-line" class="fe-attendance__check-in-icon" />
            <span>{{ $t('Check in guests') }}</span>
        </el-button>
    </section>
</template>

<script type="text/javascript">
    import RiIcon from '@/components/RiIcon.vue';

    const RADIUS = 46;
    const PLACEHOLDER = '–';

    // How many of the guests going have arrived, from the guest list's own stage counts.
    export default {
        name: 'EventAttendance',
        components: { RiIcon },
        props: {
            eventId: {
                type: [Number, String],
                required: true,
            },
            // Under way now: the card says so.
            live: {
                type: Boolean,
                default: false,
            },
        },
        emits: ['check-in'],
        data() {
            return {
                loading: false,
                error: '',
                // Until the counts arrive, "0 of 0" would be a wrong answer: show a dash instead.
                loaded: false,
                counts: {},
            };
        },
        computed: {
            PLACEHOLDER() {
                return PLACEHOLDER;
            },
            radius() {
                return RADIUS;
            },
            circumference() {
                return 2 * Math.PI * RADIUS;
            },
            checkedIn() {
                return this.counts.checked_in || 0;
            },
            // Going and not yet here.
            stillExpected() {
                return this.counts.going || 0;
            },
            expectedTotal() {
                return this.checkedIn + this.stillExpected;
            },
            percent() {
                return this.expectedTotal ? Math.round((this.checkedIn / this.expectedTotal) * 100) : 0;
            },
            arc() {
                return (this.percent / 100) * this.circumference;
            },
            summaryText() {
                if (!this.loaded) {
                    return '';
                }

                if (!this.expectedTotal) {
                    return this.$t('No guests are going yet.');
                }

                if (!this.stillExpected) {
                    return this.$t('Every guest going has checked in.');
                }

                return this.$t('going guests checked in. %d still expected.', this.stillExpected);
            },
            rows() {
                const rows = [
                    { key: 'checked_in', label: this.$t('Checked in'), value: this.checkedIn },
                    { key: 'going', label: this.$t('Going, not yet arrived'), value: this.stillExpected },
                    { key: 'not_going', label: this.$t('Not going'), value: this.counts.not_going || 0 },
                    { key: 'cancelled', label: this.$t('Cancelled'), value: this.counts.cancelled || 0 },
                ];

                // A waitlist only shows once somebody is on it.
                if (this.counts.waitlisted) {
                    rows.push({ key: 'waitlisted', label: this.$t('Waitlisted'), value: this.counts.waitlisted });
                }

                return rows;
            },
        },
        methods: {
            fetchCounts() {
                this.$requestServer({
                    path: `events/${this.eventId}/guests`,
                    payload: { page: 1, per_page: 1 },
                    onSuccess: response => {
                        this.counts = response.counts || {};
                        this.loaded = true;
                    },
                });
            },
        },
        mounted() {
            this.fetchCounts();
        },
    };
</script>
