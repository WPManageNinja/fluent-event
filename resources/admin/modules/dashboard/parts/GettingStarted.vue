<template>
    <section class="fe-home__card">
        <div class="fe-home__card-head">
            <h2 class="fe-home__card-title">{{ $t('Getting Started') }}</h2>
            <span class="fe-home__card-note">{{ $t('%1$s out of %2$s done!', done, items.length) }}</span>
        </div>

        <ul class="fe-home__checklist">
            <li v-for="item in items" :key="item.key" class="fe-home__check" :class="{ 'fe-home__check--done': item.done }">
                <span class="fe-home__check-mark" :class="{ 'fe-home__check-mark--done': item.done }" aria-hidden="true">
                    <RiIcon v-if="item.done" name="check-line" />
                </span>
                <span class="screen-reader-text">{{ item.done ? $t('Done:') : $t('To do:') }}</span>
                <router-link v-if="!item.done && item.to" :to="item.to" class="fe-home__check-link">{{ item.label }}</router-link>
                <span v-else>{{ item.label }}</span>
            </li>
        </ul>
    </section>
</template>

<script type="text/javascript">
    import RiIcon from '@/components/RiIcon.vue';

    export default {
        name: 'GettingStarted',
        components: { RiIcon },
        props: {
            steps: {
                type: Object,
                required: true,
            },
        },
        computed: {
            items() {
                return [
                    { key: 'calendar', label: this.$t('Create a calendar'), done: !!this.steps.calendar, to: { name: 'calendar_create' } },
                    { key: 'event', label: this.$t('Create your first event'), done: !!this.steps.event, to: { name: 'event_create' } },
                    // Switched on from FluentCommunity's own settings, so there is no page here to send the admin to.
                    { key: 'community', label: this.$t('Turn on events in FluentCommunity'), done: !!this.steps.community, to: null },
                    { key: 'events_page', label: this.$t('Set up your public events page'), done: !!this.steps.events_page, to: { name: 'settings_general' } },
                ];
            },
            done() {
                return this.items.filter(item => item.done).length;
            },
        },
    };
</script>
