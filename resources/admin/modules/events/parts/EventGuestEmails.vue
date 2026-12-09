<template>
    <section class="fe-event-panel fe-guest-emails" :aria-busy="loading">
        <div class="fe-event-panel__head">
            <h2 class="fe-event-panel__title">{{ $t('Guest emails') }}</h2>

            <router-link class="fe-guest-emails__settings" :to="{ name: 'settings_email_notifications' }">
                {{ $t('Settings') }}
            </router-link>
        </div>

        <p v-if="error" class="fe-guest-emails__error" role="alert">
            {{ error }}
            <el-button link type="primary" @click="fetchSettings">{{ $t('Try Again') }}</el-button>
        </p>

        <ul v-else class="fe-guest-emails__list">
            <li v-for="email in emails" :key="email.key" class="fe-guest-emails__row">
                <span class="fe-guest-emails__icon" aria-hidden="true">
                    <RiIcon :name="email.icon" />
                </span>

                <span class="fe-guest-emails__text">
                    <span class="fe-guest-emails__name">{{ email.name }}</span>
                    <span class="fe-guest-emails__when">{{ email.when }}</span>
                </span>

                <span
                    v-if="loaded"
                    class="fe-guest-emails__state"
                    :class="{ 'fe-guest-emails__state--off': !email.enabled }"
                >
                    {{ email.enabled ? $t('On') : $t('Off') }}
                </span>
            </li>
        </ul>
    </section>
</template>

<script type="text/javascript">
    import RiIcon from '@/components/RiIcon.vue';

    // The guest emails this event sends, from the site-wide email settings.
    export default {
        name: 'EventGuestEmails',
        components: { RiIcon },
        props: {
            // A capacity-limited event with its waitlist on also sends the waitlist email.
            waitlist: {
                type: Boolean,
                default: false,
            },
        },
        data() {
            return {
                loading: false,
                error: '',
                // Until the settings arrive there is no On or Off to show.
                loaded: false,
                settings: {},
            };
        },
        computed: {
            reminderWhen() {
                const times = this.settings.reminder_to_guest?.times || [];

                if (!times.length) {
                    return this.$t('Before the event starts');
                }

                // "24 hours before, 1 hour before": each reminder whole, so a translation can order its words.
                const units = {
                    minutes: count => this.$_n('%d minute before', '%d minutes before', count),
                    hours: count => this.$_n('%d hour before', '%d hours before', count),
                    days: count => this.$_n('%d day before', '%d days before', count),
                };

                return times
                    .map(time => (units[time.unit] || units.hours)(Number(time.value) || 0))
                    .join(', ');
            },
            emails() {
                const enabled = key => !!this.settings[key]?.enabled;
                const emails = [
                    {
                        key: 'confirmation',
                        icon: 'mail-check-line',
                        name: this.$t('Confirmation'),
                        when: this.$t('When a guest becomes Going'),
                        enabled: enabled('registration_confirmation'),
                    },
                    {
                        key: 'reminder',
                        icon: 'notification-3-line',
                        name: this.$t('Reminder'),
                        when: this.reminderWhen,
                        enabled: enabled('reminder_to_guest'),
                    },
                    {
                        key: 'cancellation',
                        icon: 'close-circle-line',
                        name: this.$t('Cancellation'),
                        when: this.$t('When a guest leaves Going'),
                        enabled: enabled('registration_cancellation'),
                    },
                ];

                if (this.waitlist) {
                    emails.push({
                        key: 'waitlist',
                        icon: 'hourglass-line',
                        name: this.$t('Waitlist'),
                        when: this.$t('When a guest joins the waitlist'),
                        enabled: enabled('registration_waitlist'),
                    });
                }

                return emails;
            },
        },
        methods: {
            fetchSettings() {
                this.$requestServer({
                    path: 'settings/email-notifications',
                    onSuccess: response => {
                        this.settings = response.settings || {};
                        this.loaded = true;
                    },
                });
            },
        },
        mounted() {
            this.fetchSettings();
        },
    };
</script>
