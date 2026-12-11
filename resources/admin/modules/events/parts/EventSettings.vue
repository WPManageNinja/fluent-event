<template>
    <!-- Registration and the event page at a glance, on the Overview under its "Registration & Event Page" heading:
         two columns of settings, each with its icon and what it is set to. -->
    <div class="fe-event-settings">
        <div class="fe-event-settings__body">
            <div
                v-for="section in sections"
                :key="section.key"
                class="fe-event-settings__section"
            >
                <dl class="fe-event-settings__list">
                    <div v-for="row in section.rows" :key="row.key" class="fe-event-settings__row">
                        <dt class="fe-event-settings__label">
                            <RiIcon :name="row.icon" class="fe-event-settings__icon" />
                            {{ row.label }}
                        </dt>

                        <dd class="fe-event-settings__value">
                            <!-- An on/off value carries a dot as well as its colour, so colour is never the only sign. -->
                            <span class="fe-event-settings__badge" :class="`fe-event-settings__badge--${row.tone}`">
                                <span v-if="row.tone !== 'plain'" class="fe-event-settings__dot" aria-hidden="true"></span>
                                {{ row.value }}
                            </span>
                        </dd>
                    </div>
                </dl>
            </div>
        </div>
    </div>
</template>

<script type="text/javascript">
    import RiIcon from '@/components/RiIcon.vue';

    export default {
        name: 'EventSettings',
        components: {
            RiIcon,
        },
        props: {
            event: {
                type: Object,
                required: true,
            },
        },
        computed: {
            entryType() {
                return this.event.meta?.entry_type || 'none';
            },
            takesRegistrations() {
                return ['rsvp', 'open'].includes(this.entryType);
            },
            capacity() {
                return parseInt(this.event.meta?.capacity, 10) || 0;
            },
            countShown() {
                return this.event.meta?.show_guest_count !== 'no';
            },
            // Two columns, each row with its icon and its value. The rows an event's entry type and capacity
            // leave no meaning to stay out: no capacity without registration, no waitlist or spots left without a cap.
            sections() {
                const registration = [
                    { key: 'entry_type', icon: 'user-follow-line', label: this.$t('Entry Type'), value: this.$entryTypeLabel(this.entryType), tone: 'plain' },
                ];
                const page = [
                    {
                        key: 'start_display',
                        icon: 'timer-line',
                        label: this.$t('Start Time Display'),
                        value: this.event.meta?.start_display === 'countdown' ? this.$t('Countdown') : this.$t('Time Left'),
                        tone: 'plain',
                    },
                ];

                if (this.takesRegistrations) {
                    registration.push({ key: 'capacity', icon: 'group-line', label: this.$t('Capacity'), value: this.capacity || this.$t('Unlimited'), tone: 'plain' });
                    page.push(this.toggleRow('guest_count', 'eye-line', this.$t('Guest count'), this.countShown, this.$t('Shown'), this.$t('Hidden')));

                    if (this.capacity) {
                        registration.push(this.toggleRow('waitlist', 'hourglass-line', this.$t('Waitlist'), this.event.meta?.waitlist === 'yes', this.$t('On'), this.$t('Off')));
                        page.push(this.toggleRow('spots_left', 'ticket-2-line', this.$t('Spots left'), this.event.meta?.show_spots_left === 'yes', this.$t('Shown'), this.$t('Hidden')));
                    }
                }

                return [
                    { key: 'registration', rows: registration },
                    { key: 'page', rows: page },
                ];
            },
        },
        methods: {
            toggleRow(key, icon, label, on, onText, offText) {
                return { key, icon, label, value: on ? onText : offText, tone: on ? 'on' : 'off' };
            },
        },
    };
</script>
