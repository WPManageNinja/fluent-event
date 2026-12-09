<template>
    <section class="fe-danger-zone fe-danger-zone--card" aria-labelledby="fe-danger-zone-title">
        <header class="fe-danger-zone__header">
            <h2 id="fe-danger-zone-title" class="fe-danger-zone__title">{{ $t('Danger Zone') }}</h2>
            <p class="fe-danger-zone__description">{{ $t("Actions here are permanent and can't be undone.") }}</p>
        </header>

        <div class="fe-danger-zone__body">
            <h3 class="fe-danger-zone__heading">{{ $t('Delete this event') }}</h3>

            <p class="fe-danger-zone__text">
                {{ $t('Deleting an event is permanent. The event and all of its data — guests and settings — are removed for good and cannot be undone.') }}
            </p>

            <!-- The title in bold inside the translated sentence: split on a marker, so no HTML comes from a translation. -->
            <label class="fe-danger-zone__label" for="fe-delete-confirm">
                {{ confirmLabel[0] }}<strong class="fe-danger-zone__subject">{{ event.title }}</strong>{{ confirmLabel[1] }}
            </label>

            <el-input
                id="fe-delete-confirm"
                v-model="typedTitle"
                class="fe-danger-zone__input"
                :disabled="deleting"
            />

            <el-button
                type="danger"
                class="fe-danger-zone__delete"
                :disabled="!canDelete"
                :loading="deleting"
                @click="promptDelete"
            >
                <RiIcon v-if="!deleting" name="delete-bin-line" class="fe-danger-zone__delete-icon" />
                <span>{{ $t('Delete Event') }}</span>
            </el-button>
        </div>
    </section>
</template>

<script type="text/javascript">
    import RiIcon from '@/components/RiIcon.vue';

    // Stands in for the title in the translated sentence, then splits it, so the title can sit in its own <strong>.
    const TITLE_MARK = '\u0000';

    export default {
        name: 'EventDangerZone',
        components: {
            RiIcon,
        },
        props: {
            event: {
                type: Object,
                required: true,
            },
        },
        emits: ['deleted'],
        data() {
            return {
                typedTitle: '',
                deleting: false,
            };
        },
        computed: {
            // [before, after]: the sentence on either side of the title.
            confirmLabel() {
                const [before = '', after = ''] = this.$t('Type "%s" to confirm (without quotes).', TITLE_MARK).split(TITLE_MARK);

                return [before, after];
            },
            canDelete() {
                return this.typedTitle.trim() === this.event.title && !this.deleting;
            },
        },
        methods: {
            promptDelete() {
                if (!this.canDelete) return;
                this.$confirm(
                    this.$t('The event and all of its data — guests and settings — are removed for good and cannot be undone.'),
                    this.$t('Delete %s?', this.event.title),
                    {
                        type: 'warning',
                        confirmButtonText: this.$t('Delete'),
                        // Red, as the Delete Event button that opened it; Cancel keeps the plain look.
                        confirmButtonClass: 'fe-confirm-delete',
                        cancelButtonText: this.$t('Cancel'),
                    }
                )
                    .then(this.deleteEvent)
                    .catch(() => {});
            },
            deleteEvent() {
                this.$requestServer({
                    method: 'delete',
                    path: `events/${this.event.id}`,
                    loadingState: 'deleting',
                    errorState: null,
                    successNotify: true,
                    errorNotify: true,
                    onSuccess: () => {
                        this.$emit('deleted');
                    },
                });
            },
        },
    };
</script>
