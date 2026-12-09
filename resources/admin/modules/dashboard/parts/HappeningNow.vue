<template>
    <section class="fe-home__card">
        <div class="fe-home__card-head">
            <h2 class="fe-home__card-title">{{ $t('Happening Now') }}</h2>
            <span class="fe-home__badge fe-home__badge--live">
                <span class="fe-home__badge-dot" aria-hidden="true"></span>
                {{ $t('Live') }}
            </span>
        </div>

        <div class="fe-home__body fe-home__body--stack">
            <div class="fe-home__now">
                <img v-if="event.meta?.cover_url" class="fe-home__cover fe-home__cover--now" :src="event.meta.cover_url" alt="" />
                <span v-else class="fe-home__cover fe-home__cover--now" aria-hidden="true"></span>

                <div class="fe-home__now-text">
                    <div class="fe-home__now-title">{{ event.title }}</div>
                    <div class="fe-home__meta-item">
                        <RiIcon name="time-line" />
                        {{ timeLabel }}
                    </div>
                </div>
            </div>

            <div class="fe-home__progress">
                <div class="fe-home__progress-line">
                    <span class="fe-home__progress-label">{{ $t('Checked in') }}</span>
                    <span class="fe-home__progress-value">
                        {{ $formatNumber(event.checked_in_count || 0) }}
                        <span class="fe-home__progress-of">{{ $t('of %s going', $formatNumber(event.going_count || 0)) }}</span>
                    </span>
                </div>
                <div class="fe-home__bar">
                    <span class="fe-home__bar-fill fe-home__bar-fill--check" :style="{ width: checkedShare }"></span>
                </div>
            </div>

            <div class="fe-home__actions">
                <router-link :to="{ name: 'event_detail', params: { id: event.id } }" class="fe-home__btn fe-home__btn--grow">
                    {{ $t('Manage') }}
                </router-link>
            </div>
        </div>
    </section>
</template>

<script type="text/javascript">
    import dayjs from 'dayjs';
    import RiIcon from '@/components/RiIcon.vue';

    export default {
        name: 'HappeningNow',
        components: { RiIcon },
        props: {
            event: {
                type: Object,
                required: true,
            },
        },
        computed: {
            checkedShare() {
                const going = this.event.going_count || 0;

                return `${going ? Math.min(100, ((this.event.checked_in_count || 0) / going) * 100).toFixed(1) : 0}%`;
            },
            // "2:00 – 3:30 PM · Online": the hours only, AM/PM once when both share it, then where.
            timeLabel() {
                const start = dayjs(this.event.start_at_site);
                const end = dayjs(this.event.end_at_site);
                const twelveHour = /a/i.test(this.appVars?.time_format || 'h:mm a');
                const clock = time => time.format(twelveHour ? 'h:mm' : 'HH:mm');
                const half = time => (twelveHour ? ` ${time.format('A')}` : '');
                const place = this.event.venue_type === 'online' ? this.$t('Online') : (this.event.meta?.venue || '');

                const hours = half(start) === half(end)
                    ? `${clock(start)} – ${clock(end)}${half(end)}`
                    : `${clock(start)}${half(start)} – ${clock(end)}${half(end)}`;

                return place ? `${hours} · ${place}` : hours;
            },
        },
    };
</script>
