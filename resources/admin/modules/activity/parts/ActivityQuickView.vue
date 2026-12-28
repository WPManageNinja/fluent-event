<template>
    <Drawer
        :model-value="modelValue"
        :title="activity ? actionLabel(activity.action) : $t('Activity')"
        size="520px"
        @update:model-value="$emit('update:modelValue', $event)"
    >
        <el-skeleton v-if="loading" :rows="5" animated />

        <ErrorState v-else-if="error" :message="error" @retry="fetchActivity" />

        <div v-else-if="activity" class="fe-activity-view">
            <dl class="fe-activity-view__props">
                <dt>{{ $t('When') }}</dt>
                <dd>{{ $formatDateTime(activity.created_at) }}</dd>

                <dt>{{ $t('By') }}</dt>
                <dd>{{ actorLabel(activity) }}</dd>

                <dt>{{ $t('Type') }}</dt>
                <dd>{{ objectTypeLabel(activity.object_type) }}</dd>

                <dt>{{ $t('Item') }}</dt>
                <dd>
                    <router-link v-if="itemLink" :to="itemLink" class="fe-activity-view__link">{{ itemTitle }}</router-link>
                    <span v-else>{{ itemTitle }}</span>
                </dd>

                <template v-if="activity.object_type === 'guest'">
                    <dt>{{ $t('Event') }}</dt>
                    <dd>
                        <router-link v-if="activity.source_title" :to="{ name: 'event_detail', params: { id: activity.source_id } }" class="fe-activity-view__link">{{ activity.source_title }}</router-link>
                        <span v-else>{{ $t('a deleted event') }}</span>
                    </dd>
                </template>

                <dt>{{ $t('Channel') }}</dt>
                <dd>{{ channels[activity.channel] || activity.channel }}</dd>
            </dl>

            <template v-if="fields.length">
                <h3 class="fe-activity-view__heading">{{ heading }}</h3>

                <table class="fe-activity-view__table">
                    <thead v-if="isChange">
                        <tr>
                            <th scope="col">{{ $t('Field') }}</th>
                            <th scope="col">{{ $t('Before') }}</th>
                            <th scope="col">{{ $t('After') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="field in fields" :key="field">
                            <th scope="row">{{ fieldLabel(field) }}</th>
                            <template v-if="isChange">
                                <td class="fe-activity-view__old">{{ displayValue(field, activity.before_data[field]) }}</td>
                                <td>{{ displayValue(field, activity.after_data[field]) }}</td>
                            </template>
                            <td v-else>{{ displayValue(field, (activity.after_data || activity.before_data)[field]) }}</td>
                        </tr>
                    </tbody>
                </table>
            </template>
        </div>
    </Drawer>
</template>

<script type="text/javascript">
    import Drawer from '@/components/Drawer.vue';
    import ErrorState from '@/components/ErrorState.vue';
    import { itemRoute, statusLabel } from '../sentence';

    // Logged as `true` when too long to copy into the row, so `true` there means "changed", not "yes".
    const LONG_TEXT = ['description_md', 'email_footer', 'online_meeting_url', 'cover_url', 'map_url', 'address'];

    export default {
        name: 'ActivityQuickView',
        components: {
            Drawer,
            ErrorState,
        },
        props: {
            modelValue: { type: Boolean, required: true },
            activityId: { type: Number, default: 0 },
            actionLabel: { type: Function, required: true },
            actorLabel: { type: Function, required: true },
            objectTypeLabel: { type: Function, required: true },
            channels: { type: Object, required: true },
        },
        emits: ['update:modelValue'],
        data() {
            return {
                loading: false,
                error: '',
                activity: null,
            };
        },
        computed: {
            fields() {
                const { before_data: before, after_data: after } = this.activity;

                return [...new Set([...Object.keys(before || {}), ...Object.keys(after || {})])];
            },
            // Both sides logged means an edit; one side is a record created or removed.
            isChange() {
                return !!(this.activity.before_data && this.activity.after_data);
            },
            heading() {
                if (this.isChange) {
                    return this.$t('Changes');
                }

                return this.activity.after_data ? this.$t('Details') : this.$t('Details when deleted');
            },
            itemTitle() {
                return this.activity.title || this.objectTypeLabel(this.activity.object_type);
            },
            itemLink() {
                return itemRoute(this.activity);
            },
        },
        watch: {
            activityId: {
                immediate: true,
                handler(id) {
                    if (id) {
                        this.fetchActivity();
                    }
                },
            },
        },
        methods: {
            fetchActivity() {
                const id = this.activityId;
                this.activity = null;

                this.$requestServer({
                    path: `activities/${id}`,
                    onSuccess: response => {
                        if (id === this.activityId) {
                            this.activity = response.activity;
                        }
                    },
                });
            },
            fieldLabel(field) {
                return {
                    title: this.$t('Title'),
                    name: this.$t('Name'),
                    email: this.$t('Email'),
                    status: this.$t('Status'),
                    user_id: this.$t('WordPress user'),
                    calendar_id: this.$t('Calendar'),
                    community_post_id: this.$t('Community post'),
                    start_at: this.$t('Starts'),
                    end_at: this.$t('Ends'),
                    timezone: this.$t('Timezone'),
                    venue_type: this.$t('Venue type'),
                    venue_id: this.$t('Venue'),
                    entry_type: this.$t('Entry type'),
                    capacity: this.$t('Capacity'),
                    waitlist: this.$t('Waitlist'),
                    show_guest_count: this.$t('Show guest count'),
                    show_spots_left: this.$t('Show spots left'),
                    online_meeting_url: this.$t('Meeting link'),
                    cover_url: this.$t('Cover image'),
                    description_md: this.$t('Description'),
                    slug: this.$t('Slug'),
                    theme_color: this.$t('Theme color'),
                    venue: this.$t('Venue Name'),
                    address: this.$t('Address'),
                    city: this.$t('City'),
                    zip_code: this.$t('ZIP Code'),
                    country: this.$t('Country'),
                    map_url: this.$t('Map Link'),
                }[field] || (field.charAt(0).toUpperCase() + field.slice(1)).replace(/_/g, ' ');
            },
            displayValue(field, value) {
                if (value === true && LONG_TEXT.includes(field)) {
                    return this.$t('Changed');
                }

                if (value === null || value === undefined || value === '') {
                    return '—';
                }

                if (field === 'status') {
                    return statusLabel(this.$t, value);
                }

                if (field === 'calendar_id' || field === 'venue_id') {
                    return value ? this.activity.names?.[field]?.[value] || `#${value}` : '—';
                }

                // Stored in UTC.
                if (field === 'start_at' || field === 'end_at') {
                    return this.$formatDateTime(this.$browserClock(value));
                }

                const label = {
                    venue_type: { offline: this.$t('In Person'), online: this.$t('Online'), hybrid: this.$t('Hybrid') },
                    entry_type: { open: this.$t('Open'), rsvp: this.$t('RSVP'), none: this.$t('None') },
                    capacity: { 0: this.$t('Unlimited') },
                }[field]?.[value];

                if (label) {
                    return label;
                }

                if (['waitlist', 'show_guest_count', 'show_spots_left'].includes(field)) {
                    return value === 'yes' ? this.$t('Yes') : this.$t('No');
                }

                if (typeof value === 'boolean') {
                    return value ? this.$t('Yes') : this.$t('No');
                }

                // The editor saves a line's edge space as "&#x20;"; the event page drops it the same way.
                if (field === 'description_md') {
                    return String(value).replace(/&#x20;/g, ' ').trim();
                }

                return typeof value === 'object' ? JSON.stringify(value) : String(value);
            },
        },
    };
</script>
