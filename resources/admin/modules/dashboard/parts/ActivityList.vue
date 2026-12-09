<template>
    <ul class="fe-activity">
        <li v-for="item in items" :key="item.key" class="fe-activity__item">
            <span class="fe-activity__marker" aria-hidden="true"></span>

            <span class="fe-activity__text">
                <span class="fe-activity__line">
                    <template v-for="(part, index) in sentence(item)" :key="index">
                        <router-link
                            v-if="part.event"
                            :to="{ name: 'event_detail', params: { id: item.event_id } }"
                            class="fe-activity__event"
                        >{{ part.text }}</router-link>
                        <strong v-else-if="part.guest" class="fe-activity__guest">{{ part.text }}</strong>
                        <template v-else>{{ part.text }}</template>
                    </template>
                </span>
                <span class="fe-activity__time">{{ item.ago }}</span>
            </span>
        </li>
    </ul>
</template>

<script type="text/javascript">
    // A list of activities, as the dashboard card and the Activities page both show it.
    export default {
        name: 'ActivityList',
        props: {
            items: {
                type: Array,
                required: true,
            },
        },
        methods: {
            template(type) {
                const templates = {
                    /* translators: %s: event name */
                    event_created: this.$t('%s was created'),
                    /* translators: %s: event name */
                    event_updated: this.$t('%s was updated'),
                    /* translators: %s: event name */
                    event_completed: this.$t('%s has ended'),
                    /* translators: 1: guest name, 2: event name */
                    guest_registered: this.$t('%1$s registered for %2$s'),
                    /* translators: 1: guest name, 2: event name */
                    guest_cancelled: this.$t("%1$s's registration for %2$s was cancelled"),
                    /* translators: 1: guest name, 2: event name */
                    guest_checked_in: this.$t('%1$s checked in to %2$s'),
                };

                return templates[type] || '%s';
            },
            // The translated sentence split at its placeholders, so the names render as elements, not HTML.
            sentence(item) {
                const isEventOnly = item.type.startsWith('event_');
                const args = isEventOnly
                    ? [{ text: item.event_title, event: true }]
                    : [{ text: item.guest_name, guest: true }, { text: item.event_title, event: true }];

                let next = 0;
                return this.template(item.type)
                    .split(/(%(?:\d+\$)?s)/)
                    .filter(piece => piece !== '')
                    .map(piece => {
                        const match = piece.match(/^%(?:(\d+)\$)?s$/);
                        if (!match) {
                            return { text: piece };
                        }

                        return args[match[1] ? match[1] - 1 : next++] || { text: '' };
                    });
            },
        },
    };
</script>
