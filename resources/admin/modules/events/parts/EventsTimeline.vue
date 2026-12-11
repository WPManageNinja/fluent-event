<template>
    <div class="fe-events-timeline">
        <div class="fe-events-timeline__rows">
            <div
                v-for="row in rows"
                :key="row.event.id"
                class="fe-events-timeline__row"
            >
                <div class="fe-events-timeline__gutter">
                    <span class="fe-events-timeline__date">{{ row.date }}</span>
                    <span class="fe-events-timeline__weekday">{{ row.weekday }}</span>
                    <span v-if="row.year" class="fe-events-timeline__weekday">{{ row.year }}</span>
                </div>

                <span class="fe-events-timeline__rail" aria-hidden="true"></span>

                <EventCard
                    :event="row.event"
                    :show-calendar="showCalendar"
                    @open="$emit('open', $event)"
                />
            </div>
        </div>

        <Pagination
            :pagination="pagination"
            hide_on_single
            @fetch="$emit('fetch')"
        />
    </div>
</template>

<script type="text/javascript">
    import dayjs from 'dayjs';
    import Pagination from '@/components/Pagination.vue';
    import EventCard from './EventCard.vue';
    import { browserClock } from '@/utils/date';

    export default {
        name: 'EventsTimeline',
        components: {
            Pagination,
            EventCard,
        },
        props: {
            events: {
                type: Array,
                required: true,
            },
            pagination: {
                type: Object,
                required: true,
            },
            showCalendar: {
                type: Boolean,
                default: false,
            },
        },
        emits: ['open', 'fetch'],
        computed: {
            // "Apr 10" over "Sunday", and the year beneath when it isn't this one.
            rows() {
                const thisYear = dayjs().year();

                // In the viewer's own time, as develop's admin lists show it.
                return this.events.map(event => {
                    const start = dayjs(browserClock(event.start_at));

                    return {
                        event,
                        date: start.format('MMM D'),
                        weekday: start.format('dddd'),
                        year: start.year() === thisYear ? '' : start.format('YYYY'),
                    };
                });
            },
        },
    };
</script>
