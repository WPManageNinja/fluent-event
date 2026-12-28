<template>
    <el-dialog
        :model-value="modelValue"
        :title="$t('Guest Details')"
        width="460px"
        append-to-body
        @update:model-value="$emit('update:modelValue', $event)"
    >
        <div v-if="guest" class="fe-guest-details">
            <div class="fe-guest-details__identity">
                <img
                    v-if="guest.avatar"
                    class="fe-guest-details__avatar"
                    :src="guest.avatar"
                    :alt="guest.name"
                />

                <div>
                    <p class="fe-guest-details__name">{{ guest.name }}</p>
                    <p class="fe-guest-details__email">{{ guest.email }}</p>
                </div>
            </div>

            <dl class="fe-guest-details__list">
                <div class="fe-guest-details__row">
                    <dt class="fe-guest-details__label">{{ $t('Status') }}</dt>

                    <dd class="fe-guest-details__value">
                        <el-tag :type="guest.tagType" size="small">
                            {{ guest.statusLabel }}
                        </el-tag>
                    </dd>
                </div>

                <div class="fe-guest-details__row">
                    <dt class="fe-guest-details__label">{{ $t('Source') }}</dt>

                    <dd class="fe-guest-details__value">
                        {{ guest.source ? $guestSourceLabel(guest.source) : $t('Not set') }}
                    </dd>
                </div>

                <div class="fe-guest-details__row">
                    <dt class="fe-guest-details__label">{{ $t('Responded') }}</dt>

                    <dd class="fe-guest-details__value">
                        {{ $formatDateTime(guest.created_at) }}
                    </dd>
                </div>

                <div v-if="guest.checked_in_at" class="fe-guest-details__row">
                    <dt class="fe-guest-details__label">{{ $t('Checked In') }}</dt>

                    <dd class="fe-guest-details__value">
                        {{ $formatDateTime(guest.checked_in_at) }}
                    </dd>
                </div>

                <div class="fe-guest-details__row">
                    <dt class="fe-guest-details__label">{{ $t('Last Updated') }}</dt>

                    <dd class="fe-guest-details__value">
                        {{ $formatDateTime(guest.updated_at) }}
                    </dd>
                </div>

                <div class="fe-guest-details__row">
                    <dt class="fe-guest-details__label">{{ $t('WP User') }}</dt>

                    <dd class="fe-guest-details__value">
                        {{ guest.user_id ? $t('Yes') : $t('No') }}
                    </dd>
                </div>
            </dl>

            <el-collapse v-model="openPanels" class="fe-guest-details__history" @change="loadHistory">
                <el-collapse-item :title="$t('History')" name="history">
                    <el-skeleton v-if="loadingHistory && !history" :rows="3" animated />

                    <ErrorState v-else-if="historyError" :message="historyError" @retry="fetchHistory" />

                    <ol v-else-if="history && history.length" class="fe-guest-details__timeline">
                        <li v-for="row in history" :key="row.id" class="fe-guest-details__event">
                            <span class="fe-guest-details__event-title">{{ row.title }}</span>
                            <span class="fe-guest-details__event-text">{{ row.description }}</span>
                            <span class="fe-guest-details__event-date">{{ $formatDateTime(row.created_at) }} · {{ channelLabel(row.channel) }}</span>
                        </li>
                    </ol>

                    <p v-else-if="history" class="fe-guest-details__empty">{{ $t('No history yet.') }}</p>
                </el-collapse-item>
            </el-collapse>
        </div>

        <template #footer>
            <el-button @click="$emit('update:modelValue', false)">
                {{ $t('Close') }}
            </el-button>
        </template>
    </el-dialog>
</template>

<script type="text/javascript">
    import ErrorState from '@/components/ErrorState.vue';

    export default {
        name: 'GuestDetailsModal',
        components: {
            ErrorState,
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
        },
        emits: ['update:modelValue'],
        data() {
            return {
                openPanels: [],
                history: null,
                loadingHistory: false,
                historyError: '',
                historyToken: 0,
            };
        },
        watch: {
            // Another guest, or the same one opened again: closed, and read fresh when opened.
            'guest.id'() {
                this.openPanels = [];
                this.history = null;
                this.historyError = '';
                this.historyToken++;
            },
            modelValue(open) {
                if (open) {
                    this.openPanels = [];
                    this.history = null;
                    this.historyError = '';
                    this.historyToken++;
                }
            },
        },
        methods: {
            channelLabel(channel) {
                return {
                    admin: this.$t('Admin'),
                    public: this.$t('Public Page'),
                    fcom: this.$t('FluentCommunity'),
                    system: this.$t('System'),
                }[channel] || channel;
            },
            loadHistory(panels) {
                if (panels.includes('history') && !this.history) {
                    this.fetchHistory();
                }
            },
            fetchHistory() {
                // A reply from an earlier open of this guest must not fill the fresh one.
                const token = this.historyToken;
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
