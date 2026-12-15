<template>
    <span class="fe-activity-sentence">
        <template v-for="(part, index) in parts" :key="index">
            <router-link v-if="part.route" :to="part.route" class="fe-activity-sentence__name" @click.stop>{{ part.text }}</router-link>
            <strong v-else-if="part.strong" class="fe-activity-sentence__name">{{ part.text }}</strong>
            <template v-else>{{ part.text }}</template>
        </template>
    </span>
</template>

<script type="text/javascript">
    import { activityParts } from '../sentence';

    export default {
        name: 'ActivitySentence',
        props: {
            row: { type: Object, required: true },
            actor: { type: String, required: true },
        },
        computed: {
            parts() {
                return activityParts(this.$t, this.row, this.actor);
            },
        },
    };
</script>
