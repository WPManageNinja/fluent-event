<template>
    <svg
        class="fe-ri-icon"
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 24 24"
        fill="currentColor"
        aria-hidden="true"
        focusable="false"
    >
        <path :d="path" />
    </svg>
</template>

<script type="text/javascript">
    import icons from '@/utils/remixIcons';

    // A Remix icon by name, drawn in the text colour at 1em. Decorative: give the control its own label.
    export default {
        name: 'RiIcon',
        props: {
            name: {
                type: String,
                required: true,
            },
        },
        computed: {
            path() {
                return icons[this.name] || '';
            },
        },
    };
</script>
