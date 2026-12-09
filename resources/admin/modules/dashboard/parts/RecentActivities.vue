<template>
    <section class="fe-home__card">
        <div class="fe-home__card-head">
            <h2 class="fe-home__card-title">{{ $t('Recent Activities') }}</h2>
        </div>

        <ActivityList v-if="items.length" :items="items" />
        <p v-else class="fe-home__empty">{{ $t('Activity across your events will show here.') }}</p>
    </section>
</template>

<script type="text/javascript">
    import ActivityList from './ActivityList.vue';

    export default {
        name: 'RecentActivities',
        components: { ActivityList },
        props: {
            items: {
                type: Array,
                required: true,
            },
        },
    };
</script>
