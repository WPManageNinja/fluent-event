<template>
    <Drawer
        :model-value="modelValue"
        class="fe-guest-drawer"
        :title="$t('Guest Details')"
        @update:model-value="$emit('update:modelValue', $event)"
    >
        <template #header="{ titleId, titleClass }">
            <h4 :id="titleId" :class="titleClass">{{ $t('Guest Details') }}</h4>

            <div class="fe-guest-drawer__nav">
                <el-button
                    class="fe-guest-drawer__nav-button"
                    :disabled="!hasPrevious"
                    :aria-label="$t('Previous guest')"
                    :title="$t('Previous guest')"
                    @click="$emit('step', -1)"
                >
                    <el-icon aria-hidden="true"><ArrowUp /></el-icon>
                </el-button>

                <el-button
                    class="fe-guest-drawer__nav-button"
                    :disabled="!hasNext"
                    :aria-label="$t('Next guest')"
                    :title="$t('Next guest')"
                    @click="$emit('step', 1)"
                >
                    <el-icon aria-hidden="true"><ArrowDown /></el-icon>
                </el-button>
            </div>
        </template>

        <div v-if="guest" class="fe-guest-details">
            <div class="fe-guest-details__identity">
                <img
                    v-if="guest.avatar"
                    class="fe-guest-details__avatar"
                    :src="guest.avatar"
                    :alt="guest.name"
                />

                <div class="fe-guest-details__who">
                    <p class="fe-guest-details__name">
                        {{ guest.name }}
                        <a
                            v-if="guest.user_id"
                            class="fe-guest-details__profile"
                            :href="`user-edit.php?user_id=${guest.user_id}`"
                            target="_blank"
                            rel="noopener"
                            :aria-label="$t('Open the WordPress profile of %s', guest.name)"
                            :title="$t('Open the WordPress profile of %s', guest.name)"
                        >
                            <el-icon aria-hidden="true"><TopRight /></el-icon>
                        </a>
                    </p>
                    <p class="fe-guest-details__email">{{ guest.email }}</p>
                </div>

                <ActionPopover :key="guest.id" :width="160" placement="bottom-end">
                    <template #trigger>
                        <el-tag
                            class="fe-guests__tag"
                            :type="guest.tagType"
                            :aria-label="$t('Change status of %s', guest.name)"
                        >
                            {{ guest.statusLabel }}
                            <el-icon class="fe-guests__tag-arrow" aria-hidden="true"><ArrowDown /></el-icon>
                        </el-tag>
                    </template>

                    <template #default="{ hide }">
                        <ul class="fe-action-popover__menu" role="menu">
                            <li
                                v-for="option in statuses"
                                :key="option.value"
                                class="fe-action-popover__item fe-guests__status-option"
                                :class="{ 'fe-guests__status-option--active': option.value === guest.status }"
                                role="menuitem"
                                tabindex="0"
                                @click="$emit('change-status', guest, option.value, hide)"
                                @keydown.enter.prevent="$emit('change-status', guest, option.value, hide)"
                            >
                                {{ option.label }}
                            </li>
                        </ul>
                    </template>
                </ActionPopover>
            </div>

            <dl class="fe-guest-details__list">
                <div v-for="field in fields" :key="field.label" class="fe-guest-details__row">
                    <dt class="fe-guest-details__label">{{ field.label }}</dt>
                    <dd class="fe-guest-details__value">{{ field.value }}</dd>
                </div>
            </dl>

            <h5 class="fe-guest-details__heading">{{ $t('Timeline') }}</h5>

            <ErrorState v-if="historyError" :message="historyError" @retry="fetchHistory" />

            <el-skeleton v-else-if="!history" :rows="3" animated />

            <ol v-else-if="history.length" class="fe-guest-details__timeline">
                <li v-for="row in history" :key="row.id" class="fe-guest-details__event">
                    <span
                        class="fe-guest-details__event-icon"
                        :class="`fe-guest-details__event-icon--${look(row.action).type}`"
                        aria-hidden="true"
                    >
                        <el-icon><component :is="look(row.action).icon" /></el-icon>
                    </span>

                    <div class="fe-guest-details__event-body">
                        <p class="fe-guest-details__event-title">{{ row.title }}</p>
                        <p class="fe-guest-details__event-text">{{ row.description }}</p>
                        <p class="fe-guest-details__event-date">{{ $formatDateTime(row.created_at) }} · {{ channelLabel(row.channel) }}</p>
                    </div>
                </li>
            </ol>

            <p v-else class="fe-guest-details__empty">{{ $t('No activity yet.') }}</p>
        </div>
    </Drawer>
</template>

<script type="text/javascript">
    import { ArrowDown, ArrowUp, CircleCheck, CircleClose, Clock, Edit, Plus, Refresh, TopRight } from '@element-plus/icons-vue';
    import { markRaw } from 'vue';
    import ActionPopover from '@/components/ActionPopover.vue';
    import Drawer from '@/components/Drawer.vue';
    import ErrorState from '@/components/ErrorState.vue';

    const going = { icon: markRaw(CircleCheck), type: 'success' };
    const looks = {
        'guest/registered': going,
        'guest/rsvp_going': going,
        'guest/rejoined': going,
        'guest/waitlisted': { icon: markRaw(Clock), type: 'warning' },
        'guest/left': { icon: markRaw(CircleClose), type: 'danger' },
        'guest/created': { icon: markRaw(Plus), type: 'neutral' },
        'guest/updated': { icon: markRaw(Edit), type: 'neutral' },
    };
    const statusLook = { icon: markRaw(Refresh), type: 'neutral' };

    export default {
        name: 'GuestDetailsDrawer',
        components: {
            ActionPopover,
            ArrowDown,
            ArrowUp,
            Drawer,
            ErrorState,
            TopRight,
        },
        props: {
            modelValue: {
                type: Boolean,
                required: true,
            },
            guest: {
                type: Object,
                default: null,
            },
            statuses: {
                type: Array,
                default: () => [],
            },
            hasPrevious: {
                type: Boolean,
                default: false,
            },
            hasNext: {
                type: Boolean,
                default: false,
            },
        },
        emits: ['update:modelValue', 'step', 'change-status'],
        data() {
            return {
                history: null,
                loadingHistory: false,
                historyError: '',
                historyToken: 0,
            };
        },
        computed: {
            fields() {
                const { guest } = this;

                return [
                    { label: this.$t('Responded'), value: this.$formatDateTime(guest.created_at) },
                    guest.checked_in_at && { label: this.$t('Checked In'), value: this.$formatDateTime(guest.checked_in_at) },
                    { label: this.$t('Last Updated'), value: this.$formatDateTime(guest.updated_at) },
                    { label: this.$t('Source'), value: guest.source ? this.$guestSourceLabel(guest.source) : this.$t('Not set') },
                ].filter(Boolean);
            },
            // Changes when the drawer opens, moves to another guest, or this guest is saved.
            historyKey() {
                return this.modelValue && this.guest ? `${this.guest.id}|${this.guest.status}|${this.guest.updated_at}` : '';
            },
        },
        watch: {
            historyKey: {
                immediate: true,
                handler(key, previous) {
                    if (!key) return;

                    // The same guest saved keeps its rows on screen until the new ones arrive.
                    if (key.split('|')[0] !== (previous || '').split('|')[0]) {
                        this.history = null;
                    }

                    this.fetchHistory();
                },
            },
        },
        methods: {
            look(action) {
                return looks[action] || statusLook;
            },
            channelLabel(channel) {
                return {
                    admin: this.$t('Admin'),
                    public: this.$t('Public Page'),
                    fcom: this.$t('FluentCommunity'),
                    system: this.$t('System'),
                }[channel] || channel;
            },
            fetchHistory() {
                // Only the latest request may fill the timeline: moving fast between guests leaves older ones in flight.
                const token = ++this.historyToken;
                this.historyError = '';

                this.$requestServer({
                    path: `events/${this.guest.event_id}/guests/${this.guest.id}/activities`,
                    loadingState: 'loadingHistory',
                    errorState: false,
                    onSuccess: response => {
                        if (token === this.historyToken) {
                            this.history = response.activities;
                        }
                    },
                    onError: error => {
                        if (token === this.historyToken) {
                            this.historyError = error?.message || this.$t('Something went wrong');
                        }
                    },
                });
            },
        },
    };
</script>
