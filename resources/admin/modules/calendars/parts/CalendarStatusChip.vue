<template>
    <!-- The visibility as the Guests table's status chip, its icon naming it beside the colour; the chip opens the
         menu to change it. -->
    <ActionPopover :width="184" placement="bottom-start">
        <template #trigger="{ visible }">
            <button
                type="button"
                class="fe-guest-status fe-calendar-status"
                :class="[`fe-guest-status--${tone(calendar.status)}`, { 'fe-guest-status--open': visible }]"
                aria-haspopup="menu"
                :aria-expanded="visible"
                :aria-label="$t('Change status of %s', calendar.title)"
            >
                <RiIcon :name="icon(calendar.status)" class="fe-calendar-status__icon" />
                <span class="fe-guest-status__label">{{ $calendarStatusLabel(calendar.status) }}</span>
                <RiIcon name="arrow-down-s-line" class="fe-guest-status__chevron" />
            </button>
        </template>

        <template #default="{ hide }">
            <ul
                class="fe-action-popover__menu fe-guest-status-menu"
                role="menu"
                :aria-label="$t('Change status of %s', calendar.title)"
            >
                <li
                    v-for="option in $calendarStatuses()"
                    :key="option.value"
                    class="fe-action-popover__item fe-guest-status-menu__item"
                    :class="{ 'fe-guest-status-menu__item--active': option.value === calendar.status }"
                    role="menuitemradio"
                    :aria-checked="String(option.value === calendar.status)"
                    tabindex="0"
                    @click="pick(option.value, hide)"
                    @keydown.enter.prevent="pick(option.value, hide)"
                    @keydown.space.prevent="pick(option.value, hide)"
                >
                    <span
                        class="fe-guest-status-menu__dot"
                        :class="`fe-guest-status-menu__dot--${tone(option.value)}`"
                        aria-hidden="true"
                    ></span>
                    <span class="fe-guest-status-menu__label">{{ option.label }}</span>
                    <RiIcon
                        v-if="option.value === calendar.status"
                        name="check-line"
                        class="fe-guest-status-menu__check"
                    />
                </li>
            </ul>
        </template>
    </ActionPopover>
</template>

<script type="text/javascript">
    import ActionPopover from '@/components/ActionPopover.vue';
    import RiIcon from '@/components/RiIcon.vue';

    // A calendar status in the Guests badge's colours: Public green, Private blue, Draft the plain grey.
    const TONES = { public: 'checked_in', private: 'going', draft: 'not_going' };
    const ICONS = { public: 'global-line', private: 'lock-line', draft: 'todo-line' };

    export default {
        name: 'CalendarStatusChip',
        components: {
            ActionPopover,
            RiIcon,
        },
        props: {
            calendar: {
                type: Object,
                required: true,
            },
        },
        emits: ['change'],
        methods: {
            tone(status) {
                return TONES[status] || 'not_going';
            },
            icon(status) {
                return ICONS[status] || 'todo-line';
            },
            pick(status, hide) {
                hide();
                this.$emit('change', status);
            },
        },
    };
</script>
