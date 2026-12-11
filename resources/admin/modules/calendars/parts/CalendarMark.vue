<template>
    <!-- The calendar's colour as a small square before its name. -->
    <span class="fe-calendar-mark" :style="{ backgroundColor: $calendarColor(calendar) }" aria-hidden="true"></span>
</template>

<script type="text/javascript">
    export default {
        name: 'CalendarMark',
        props: {
            calendar: {
                type: Object,
                required: true,
            },
        },
    };
</script>
