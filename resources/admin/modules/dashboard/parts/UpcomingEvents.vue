<template>
    <section class="fe-home__card">
        <div class="fe-home__card-head">
            <h2 class="fe-home__card-title">{{ $t('Upcoming Events') }}</h2>
            <router-link :to="{ name: 'events' }" class="fe-home__btn fe-home__btn--sm">{{ $t('View All') }}</router-link>
        </div>

        <div v-if="events.length" class="fe-home__list">
            <router-link
                v-for="event in events"
                :key="event.id"
                :to="{ name: 'event_detail', params: { id: event.id } }"
                class="fe-home__row"
            >
                <img
                    v-if="event.meta?.cover_url"
                    class="fe-home__cover fe-home__cover--row"
                    :src="event.meta.cover_url"
                    alt=""
                />
                <span v-else class="fe-home__cover fe-home__cover--row" aria-hidden="true"></span>

                <span class="fe-home__row-main">
                    <span class="fe-home__row-title">{{ event.title }}</span>
                    <span class="fe-home__meta">
                        <span class="fe-home__meta-item">
                            <RiIcon name="calendar-line" />
                            {{ whenLabel(event) }}
                        </span>
                        <span v-if="placeLabel(event)" class="fe-home__meta-item">
                            <RiIcon :name="event.venue_type === 'online' ? 'video-on-line' : 'map-pin-line'" />
                            {{ placeLabel(event) }}
                        </span>
                        <span v-if="event.calendar" class="fe-home__meta-item">
                            <span class="fe-home__cal-dot" :style="{ background: calendarColor(event) }"></span>
                            {{ event.calendar.title }}
                        </span>
                    </span>
                </span>

                <span class="fe-home__row-side">
                    <span v-if="takesRegistrations(event)" class="fe-home__row-count">
                        {{ $t('%s going', $formatNumber(event.going_count || 0)) }}
                    </span>
                    <span class="fe-home__row-note">{{ entryLabel(event) }}</span>
                </span>
            </router-link>
        </div>

        <p v-else class="fe-home__empty">{{ $t('Upcoming events will be shown here.') }}</p>
    </section>
</template>

<script type="text/javascript">
    import { daySpan } from '@/utils/date';
    import RiIcon from '@/components/RiIcon.vue';

    export default {
        name: 'UpcomingEvents',
        components: { RiIcon },
        props: {
            events: {
                type: Array,
                required: true,
            },
        },
        methods: {
            whenLabel(event) {
                const day = this.$formatDate(event.start_at_site, 'ddd, MMM D');
                const span = daySpan(event.start_at_site, event.end_at_site);
                const rest = span > 1 ? this.$_n('%d day', '%d days', span) : this.$formatTime(event.start_at_site);

                return `${day} · ${rest}`;
            },
            placeLabel(event) {
                if (event.venue_type === 'online') {
                    return this.$t('Online');
                }

                return event.meta?.venue || event.meta?.address || '';
            },
            calendarColor(event) {
                return event.calendar?.meta?.theme_color || 'var(--fe-fg-soft, #99a0ae)';
            },
            takesRegistrations(event) {
                return ['rsvp', 'open'].includes(event.meta?.entry_type);
            },
            entryLabel(event) {
                const labels = {
                    rsvp: this.$t('RSVP'),
                    open: this.$t('Open registration'),
                    none: this.$t('No registration'),
                };

                return labels[event.meta?.entry_type] || '';
            },
        },
    };
</script>
