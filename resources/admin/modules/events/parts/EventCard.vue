<template>
    <article class="fe-event-card" @click="$emit('open', event)">
        <div class="fe-event-card__body">
            <div class="fe-event-card__content">
                <div class="fe-event-card__heading">
                    <div v-if="isLive || (showCalendar && event.calendar) || event.status !== 'public'" class="fe-event-card__badges">
                        <span v-if="isLive" class="fe-event-card__badge fe-event-card__badge--live">
                            <span class="fe-event-card__dot" aria-hidden="true"></span>
                            {{ $t('Live') }}
                        </span>

                        <span
                            v-if="showCalendar && event.calendar"
                            class="fe-event-card__badge fe-event-card__badge--calendar"
                            :style="{ '--fe-calendar-hue': calendarColor }"
                        >
                            <span class="fe-event-card__dot" aria-hidden="true"></span>
                            <span class="fe-event-card__badge-label" :title="event.calendar.title">{{ event.calendar.title }}</span>
                        </span>

                        <!-- Public is the default, so only the statuses that hide the event get a badge. -->
                        <span
                            v-if="event.status !== 'public'"
                            class="fe-event-card__badge"
                            :class="`fe-event-card__badge--${$eventStatusType(event.status)}`"
                        >
                            <span class="fe-event-card__dot" aria-hidden="true"></span>
                            {{ $eventStatusLabel(event.status) }}
                        </span>
                    </div>

                    <p class="fe-event-card__when">
                        <span>{{ dateLabel }}</span>
                        <span class="fe-event-card__when-part">{{ timeLabel }}</span>
                        <span v-if="dayCount" class="fe-event-card__when-part">{{ $_n('%d day', '%d days', dayCount) }}</span>
                    </p>

                    <h3 class="fe-event-card__title">
                        <button
                            type="button"
                            class="fe-event-card__open"
                            @click.stop="$emit('open', event)"
                        >
                            <span class="fe-event-card__title-text">{{ event.title }}</span>
                        </button>
                    </h3>
                </div>

                <ul class="fe-event-card__facts">
                    <li class="fe-event-card__fact">
                        <RiIcon :name="isOnline ? 'video-on-line' : 'map-pin-line'" class="fe-event-card__fact-icon" />
                        <span class="fe-event-card__fact-text">{{ venueLabel }}</span>
                    </li>

                    <li class="fe-event-card__fact">
                        <RiIcon name="group-line" class="fe-event-card__fact-icon" />
                        <span class="fe-event-card__fact-text">{{ guestsLabel }}</span>
                    </li>
                </ul>
            </div>

            <img
                v-if="coverUrl"
                class="fe-event-card__cover"
                :src="coverUrl"
                :alt="$t('Cover image of %s', event.title)"
            />

            <div v-else class="fe-event-card__cover fe-event-card__cover--empty" aria-hidden="true">
                <RiIcon name="calendar-line" />
            </div>
        </div>

        <div class="fe-event-card__footer">
            <router-link
                class="fe-event-card__manage"
                :to="{ name: 'event_detail', params: { id: event.id } }"
                @click.stop
            >
                {{ $t('Manage Event') }}
                <RiIcon name="arrow-right-line" class="fe-event-card__manage-icon" />
            </router-link>

            <router-link
                class="fe-event-card__edit"
                :to="{ name: 'event_edit', params: { id: event.id } }"
                :aria-label="$t('Edit %s', event.title)"
                @click.stop
            >
                {{ $t('Edit') }}
            </router-link>

            <el-tooltip
                v-if="feedUrl"
                :content="$t('Open the community post in a new tab')"
                :trigger="['hover', 'focus']"
                placement="top"
            >
                <a
                    class="fe-community-mark"
                    :href="feedUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    :aria-label="$t('Open the community post in a new tab')"
                    @click.stop
                >
                    <img class="fe-community-mark__logo" :src="appVars.fcom_logo" alt="" />
                </a>
            </el-tooltip>
        </div>
    </article>
</template>

<script type="text/javascript">
    import RiIcon from '@/components/RiIcon.vue';
    import eventFacts from '@/mixins/eventFacts';

    // An event in the Timeline: badges, when, what, where and how many beside a square cover, then
    // Manage / Edit. The Cards view's is EventTile.
    export default {
        name: 'EventCard',
        components: { RiIcon },
        mixins: [eventFacts],
        props: {
            event: {
                type: Object,
                required: true,
            },
            showCalendar: {
                type: Boolean,
                default: false,
            },
        },
        emits: ['open'],
    };
</script>
