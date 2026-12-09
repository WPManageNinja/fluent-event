<template>
    <section class="fe-home__card">
        <div class="fe-home__card-head">
            <h2 class="fe-home__card-title">{{ $t('Latest Registrations') }}</h2>
            <router-link :to="{ name: 'events' }" class="fe-home__btn fe-home__btn--sm">{{ $t('View All') }}</router-link>
        </div>

        <ul v-if="guests.length" class="fe-home__list fe-home__list--roomy">
            <li v-for="guest in guests" :key="guest.id" class="fe-home__row fe-home__row--static">
                <span class="fe-home__avatar" aria-hidden="true">{{ initials(guest.name) }}</span>

                <span class="fe-home__row-main fe-home__row-main--tight">
                    <span class="fe-home__guest-name">{{ guest.name }}</span>
                    <span class="fe-home__guest-event">{{ guest.event_title }}</span>
                </span>

                <span class="fe-home__row-side">
                    <span class="fe-home__row-status">{{ statusLabel(guest.status) }}</span>
                    <span class="fe-home__row-note">{{ guest.created_ago }}</span>
                </span>
            </li>
        </ul>

        <p v-else class="fe-home__empty">{{ $t('No guests joined yet.') }}</p>
    </section>
</template>

<script type="text/javascript">
    export default {
        name: 'LatestRegistrations',
        props: {
            guests: {
                type: Array,
                required: true,
            },
        },
        methods: {
            initials(name) {
                const parts = String(name || '').trim().split(/\s+/).filter(Boolean);
                const letters = parts.length > 1 ? parts[0][0] + parts[parts.length - 1][0] : (parts[0] || '?').slice(0, 2);

                return letters.toUpperCase();
            },
            statusLabel(status) {
                const labels = {
                    going: this.$t('Going'),
                    checked_in: this.$t('Checked In'),
                    not_going: this.$t('Not Going'),
                    cancelled: this.$t('Cancelled'),
                    waitlisted: this.$t('Waitlisted'),
                };

                return labels[status] || status;
            },
        },
    };
</script>
