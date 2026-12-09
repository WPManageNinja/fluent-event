<template>
    <el-dialog
        :model-value="modelValue"
        :title="title"
        width="640px"
        class="fe-guest-modal"
        modal-class="fe-guest-modal-overlay"
        append-to-body
        @update:model-value="$emit('update:modelValue', $event)"
        @open="resetForm"
        @opened="moveIndicator"
    >
        <!-- How the guest is identified: line tabs, the picked one underlined by a bar that slides between them. -->
        <div ref="tabs" class="fe-guest-modal__tabs" role="tablist" :aria-label="$t('Choose how to identify the guest')">
            <button
                v-for="(option, index) in modes"
                :id="`fe-guest-mode-${option.value}`"
                :key="option.value"
                :ref="`tab-${option.value}`"
                type="button"
                role="tab"
                class="fe-guest-modal__tab"
                :class="{ 'fe-guest-modal__tab--active': option.value === mode }"
                :aria-selected="option.value === mode"
                aria-controls="fe-guest-mode-panel"
                :tabindex="option.value === mode ? 0 : -1"
                @click="selectMode(option.value)"
                @keydown="onTabKeydown($event, index)"
            >
                {{ option.label }}
            </button>

            <span
                class="fe-guest-modal__indicator"
                :style="indicatorStyle"
                aria-hidden="true"
            ></span>
        </div>

        <el-form
            id="fe-guest-mode-panel"
            class="fe-form fe-guest-modal__form"
            role="tabpanel"
            :aria-labelledby="`fe-guest-mode-${mode}`"
            label-position="top"
            require-asterisk-position="right"
            @submit.prevent="save"
        >
            <el-form-item v-if="mode === 'wp_user'" class="fe-reveal" :label="$t('WordPress User')" required>
                <el-select
                    v-model="selectedUserId"
                    filterable
                    remote
                    reserve-keyword
                    :remote-method="searchUsers"
                    :loading="loadingUsers"
                    :placeholder="$t('Search by name or email')"
                    @change="applyUser"
                >
                    <el-option
                        v-for="user in users"
                        :key="user.id"
                        :label="`${user.name} (${user.email})`"
                        :value="user.id"
                    />
                </el-select>
            </el-form-item>

            <el-form-item :label="$t('Name')" required>
                <el-input v-model="form.name" :placeholder="$t('e.g. Jane Cooper')" />
            </el-form-item>

            <el-form-item :label="$t('Email')" required>
                <el-input
                    v-model="form.email"
                    type="email"
                    :disabled="mode === 'wp_user'"
                    :placeholder="$t('e.g. jane@example.com')"
                />
            </el-form-item>

            <el-form-item :label="$t('Status')">
                <el-select v-model="form.status" :aria-label="$t('Status')">
                    <el-option
                        v-for="option in statuses"
                        :key="option.value"
                        :label="option.label"
                        :value="option.value"
                    />
                </el-select>
            </el-form-item>

            <el-form-item v-if="emailLabel">
                <el-checkbox v-model="form.send_email">{{ emailLabel }}</el-checkbox>
            </el-form-item>
        </el-form>

        <template #footer>
            <div class="fe-guest-modal__footer">
                <el-button :disabled="saving" @click="close">
                    {{ $t('Cancel') }}
                </el-button>

                <el-button type="primary" :loading="saving" :disabled="saving" @click="save">
                    {{ submitLabel }}
                </el-button>
            </div>
        </template>
    </el-dialog>
</template>

<script type="text/javascript">
    export default {
        name: 'GuestFormModal',
        props: {
            modelValue: {
                type: Boolean,
                required: true,
            },
            eventId: {
                type: [Number, String],
                required: true,
            },
            statuses: {
                type: Array,
                required: true,
            },
            guest: {
                type: Object,
                default: null,
            },
        },
        emits: ['update:modelValue', 'saved'],
        data() {
            return {
                saving: false,
                mode: 'manual',
                users: [],
                selectedUserId: null,
                loadingUsers: false,
                // Where the bar under the picked tab sits; it moves (and only then animates) once it has been placed.
                indicator: { left: 0, width: 0, placed: false },
                form: {
                    name: '',
                    email: '',
                    status: '',
                    send_email: false,
                },
            };
        },
        computed: {
            isEditing() {
                return !!this.guest;
            },
            modes() {
                return [
                    { value: 'manual', label: this.$t('Enter Manually') },
                    { value: 'wp_user', label: this.$t('WordPress User') },
                ];
            },
            indicatorStyle() {
                return {
                    width: `${this.indicator.width}px`,
                    transform: `translateX(${this.indicator.left}px)`,
                    transition: this.indicator.placed ? null : 'none',
                };
            },
            title() {
                return this.isEditing ? this.$t('Edit Guest') : this.$t('Add Guest');
            },
            submitLabel() {
                return this.isEditing ? this.$t('Update Guest') : this.$t('Add Guest');
            },
            emailLabel() {
                const notifications = window.fluentEventAdmin?.email_notifications || {};
                const confirmation = notifications.registration_confirmation?.enabled ? this.$t('Send Confirmation Email') : '';
                const cancellation = notifications.registration_cancellation?.enabled ? this.$t('Send Cancellation Email') : '';
                const waitlist = notifications.registration_waitlist?.enabled ? this.$t('Send Waitlist Email') : '';

                if (!this.isEditing) {
                    return { going: confirmation, waitlisted: waitlist }[this.form.status] || '';
                }

                if (this.form.status === this.guest.status) {
                    return '';
                }

                if (this.form.status === 'going') {
                    return confirmation;
                }

                if (['not_going', 'cancelled'].includes(this.form.status)) {
                    return cancellation;
                }

                if (this.form.status === 'waitlisted') {
                    return waitlist;
                }

                return '';
            },
        },
        methods: {
            resetForm() {
                this.selectedUserId = this.guest?.user_id || null;
                this.mode = this.selectedUserId ? 'wp_user' : 'manual';
                this.indicator.placed = false;
                // Under the opening tab before the dialog shows; @opened measures again once its animation is done.
                this.$nextTick(this.moveIndicator);
                this.form = {
                    name: this.guest?.name || '',
                    email: this.guest?.email || '',
                    status: this.guest?.status || this.statuses[0].value,
                    send_email: false,
                };

                this.users = this.selectedUserId
                    ? [{ id: this.selectedUserId, name: this.form.name, email: this.form.email }]
                    : [];
            },
            searchUsers(search) {
                this.$requestServer({
                    path: 'users',
                    payload: { search },
                    loadingState: 'loadingUsers',
                    errorState: null,
                    errorNotify: true,
                    onSuccess: response => {
                        this.users = response.users;
                    },
                });
            },
            applyUser(userId) {
                const user = this.users.find(item => item.id === userId);
                if (!user) return;

                this.form.name = user.name;
                this.form.email = user.email;
            },
            selectMode(value) {
                if (value === this.mode) {
                    return;
                }

                this.mode = value;
                this.onModeChange();
                this.$nextTick(this.moveIndicator);
            },
            // The tab pattern's keys: the arrows move between the two (wrapping), Home and End go to the ends.
            onTabKeydown(event, index) {
                const last = this.modes.length - 1;
                const next = {
                    ArrowRight: index === last ? 0 : index + 1,
                    ArrowLeft: index === 0 ? last : index - 1,
                    Home: 0,
                    End: last,
                }[event.key];

                if (next === undefined) {
                    return;
                }

                event.preventDefault();
                this.selectMode(this.modes[next].value);
                this.$nextTick(() => this.tabEl(this.modes[next].value)?.focus());
            },
            tabEl(value) {
                const ref = this.$refs[`tab-${value}`];

                return Array.isArray(ref) ? ref[0] : ref;
            },
            moveIndicator() {
                const tab = this.tabEl(this.mode);

                if (!tab) {
                    return;
                }

                this.indicator.left = tab.offsetLeft;
                this.indicator.width = tab.offsetWidth;
                // Placed without a slide the first time; from then on it glides to the picked tab.
                requestAnimationFrame(() => {
                    this.indicator.placed = true;
                });
            },
            onModeChange() {
                if (this.mode === 'wp_user' && !this.users.length) {
                    this.searchUsers('');
                }
            },
            close() {
                this.$emit('update:modelValue', false);
            },
            save() {
                const base = `events/${this.eventId}/guests`;

                this.$requestServer({
                    method: this.isEditing ? 'patch' : 'post',
                    path: this.isEditing ? `${base}/${this.guest.id}` : base,
                    payload: {
                        ...this.form,
                        send_email: !!this.emailLabel && this.form.send_email,
                        user_id: this.mode === 'wp_user' ? this.selectedUserId : null,
                    },
                    loadingState: 'saving',
                    errorState: null,
                    successNotify: true,
                    errorNotify: true,
                    onSuccess: (response) => {
                        this.close();
                        this.$emit('saved', response.guest);
                    },
                });
            },
        },
    };
</script>
