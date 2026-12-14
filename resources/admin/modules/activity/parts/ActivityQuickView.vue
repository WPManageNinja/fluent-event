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
            <dl class="fe-activity-view__meta">
                <dt>{{ $t('When') }}</dt>
                <dd>{{ $formatDateTime(activity.created_at) }}</dd>

                <dt>{{ $t('Who') }}</dt>
                <dd>{{ actorLabel(activity) }}</dd>

                <dt>{{ $t('On') }}</dt>
                <dd>
                    <router-link v-if="objectLink" :to="objectLink">{{ objectTitle }}</router-link>
                    <span v-else>{{ objectTitle }}</span>
                    <span class="fe-activity-view__type">{{ objectTypeLabel(activity.object_type) }}</span>
                </dd>

                <dt>{{ $t('Channel') }}</dt>
                <dd>{{ channels[activity.channel] || activity.channel }}</dd>
            </dl>

            <table v-if="fields.length" class="fe-activity-view__changes">
                <thead>
                    <tr>
                        <th scope="col">{{ $t('Field') }}</th>
                        <th v-if="activity.before_data" scope="col">{{ $t('Before') }}</th>
                        <th v-if="activity.after_data" scope="col">{{ $t('After') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="field in fields" :key="field">
                        <th scope="row">{{ fieldLabel(field) }}</th>
                        <td v-if="activity.before_data">{{ displayValue(field, activity.before_data[field]) }}</td>
                        <td v-if="activity.after_data">{{ displayValue(field, activity.after_data[field]) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </Drawer>
</template>

<script type="text/javascript">
    import Drawer from '@/components/Drawer.vue';
    import ErrorState from '@/components/ErrorState.vue';

    // Logged as `true` when too long to copy into the row, so `true` there means "changed", not "yes".
    const LONG_TEXT = ['description_md', 'email_footer'];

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
            objectTitle() {
                return this.activity.title || this.objectTypeLabel(this.activity.object_type);
            },
            objectLink() {
                const { object_type: type, object_id: id, source_id: sourceId, action } = this.activity;

                if (action.endsWith('/deleted')) {
                    return null;
                }

                return {
                    event: id && { name: 'event_detail', params: { id } },
                    guest: sourceId && { name: 'event_detail', params: { id: sourceId } },
                    calendar: id && { name: 'calendar_detail', params: { id } },
                    venue: { name: 'venues' },
                    settings: { name: 'settings_general' },
                }[type] || null;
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
                    address: this.$t('Address'),
                }[field] || field.replace(/_/g, ' ');
            },
            displayValue(field, value) {
                if (value === true && LONG_TEXT.includes(field)) {
                    return this.$t('Changed');
                }

                if (value === null || value === undefined || value === '') {
                    return '—';
                }

                if (typeof value === 'boolean') {
                    return value ? this.$t('Yes') : this.$t('No');
                }

                return typeof value === 'object' ? JSON.stringify(value) : String(value);
            },
        },
    };
</script>
