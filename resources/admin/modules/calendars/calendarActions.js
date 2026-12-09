// What a calendar row can do, shared by the list's table and the card view, so the two can't drift apart.
// The component using it declares `emits: ['updated']`; a status change emits it once saved.
export default {
    data() {
        return {
            saving: false,
        };
    },
    methods: {
        calendarActions(calendar) {
            const actions = [
                { label: this.$t('Edit'), action: () => this.goToCalendarEdit(calendar) },
            ];

            if (this.calendarSpaceHref(calendar)) {
                actions.push({ label: this.$t('View in Community'), action: () => this.openCalendarSpace(calendar) });
            }

            return actions;
        },
        calendarSpaceHref(calendar) {
            return /^https?:\/\//.test(calendar.space_url || '') ? calendar.space_url : '';
        },
        // A row click is a mouse shortcut to the title link; links and the controls marked off keep their own clicks.
        openCalendarFromRow(calendar, event) {
            if (event?.target?.closest('a, button, [data-row-click="off"]')) return;

            this.$router.push({ name: 'calendar_detail', params: { id: calendar.id } });
        },
        // The update endpoint validates the whole calendar, so the unchanged fields go along.
        changeCalendarStatus(calendar, status) {
            if (status === calendar.status) return;

            this.$requestServer({
                method: 'patch',
                path: `calendars/${calendar.id}`,
                payload: {
                    title: calendar.title,
                    slug: calendar.slug,
                    status,
                    theme_color: calendar.meta?.theme_color,
                },
                loadingState: 'saving',
                errorState: null,
                successNotify: true,
                errorNotify: true,
                onSuccess: () => this.$emit('updated'),
            });
        },
        goToEventCreate(calendar) {
            this.$router.push({
                name: 'event_create',
                query: { calendar_id: calendar.id },
            });
        },
        goToCalendarEdit(calendar) {
            this.$router.push({
                name: 'calendar_edit',
                params: { id: calendar.id },
            });
        },
        openCalendarSpace(calendar) {
            window.open(this.calendarSpaceHref(calendar), '_blank', 'noopener');
        },
    },
};
