<template>
    <section class="fe-event-settings" aria-labelledby="fe-event-settings-title">
        <header class="fe-event-settings__header">
            <div class="fe-event-settings__heading">
                <h2 id="fe-event-settings-title" class="fe-event-settings__title">{{ $t('Settings') }}</h2>
                <p class="fe-event-settings__description">{{ $t('How registration and the event page behave.') }}</p>
            </div>

            <el-button class="fe-event-settings__edit" @click="$router.push({ name: 'event_edit', params: { id: event.id } })">
                <RiIcon name="edit-line" class="fe-event-settings__edit-icon" />
                <span>{{ $t('Edit') }}</span>
            </el-button>
        </header>

        <div class="fe-event-settings__body">
            <div
                v-for="section in sections"
                :key="section.key"
                class="fe-event-settings__section"
            >
                <h3 class="fe-event-settings__section-title">{{ section.title }}</h3>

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
    </section>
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
                    { key: 'registration', title: this.$t('Registration'), rows: registration },
                    { key: 'page', title: this.$t('Event Page'), rows: page },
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
