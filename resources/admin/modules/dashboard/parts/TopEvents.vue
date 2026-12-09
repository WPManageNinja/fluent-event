<template>
    <section class="fe-home__card">
        <div class="fe-home__card-head">
            <h2 class="fe-home__card-title">{{ $t('Top Events') }}</h2>
            <router-link :to="{ name: 'events' }" class="fe-home__btn fe-home__btn--sm">{{ $t('View All') }}</router-link>
        </div>

        <ol v-if="events.length" class="fe-home__list">
            <li v-for="(event, index) in events" :key="event.id">
                <router-link :to="{ name: 'event_detail', params: { id: event.id } }" class="fe-home__row">
                    <span class="fe-home__rank">{{ index + 1 }}</span>
                    <span class="fe-home__rank-main">
                        <span class="fe-home__rank-line">
                            <span class="fe-home__rank-title">{{ event.title }}</span>
                            <span class="fe-home__rank-count">{{ $formatNumber(event.guests_count) }}</span>
                        </span>
                        <span class="fe-home__bar">
                            <span
                                class="fe-home__bar-fill"
                                :class="`fe-home__bar-fill--series-${(index % 5) + 1}`"
                                :style="{ width: share(event) }"
                            ></span>
                        </span>
                    </span>
                </router-link>
            </li>
        </ol>

        <p v-else class="fe-home__empty">{{ $t('No guests joined yet.') }}</p>
    </section>
</template>

<script type="text/javascript">
    export default {
        name: 'TopEvents',
        props: {
            events: {
                type: Array,
                required: true,
            },
        },
        computed: {
            most() {
                return Math.max(1, ...this.events.map(event => event.guests_count || 0));
            },
        },
        methods: {
            share(event) {
                return `${(((event.guests_count || 0) / this.most) * 100).toFixed(1)}%`;
            },
        },
    };
</script>
