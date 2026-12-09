<template>
    <span class="fe-search-mark"><template v-for="(part, index) in parts" :key="index"><mark v-if="part.match" class="fe-search-mark__hit">{{ part.text }}</mark><template v-else>{{ part.text }}</template></template></span>
</template>

<script type="text/javascript">
    // Text with each case-insensitive match of the term marked: split into parts, so nothing renders as HTML.
    export default {
        name: 'SearchMark',
        props: {
            text: {
                type: String,
                default: '',
            },
            term: {
                type: String,
                default: '',
            },
        },
        computed: {
            parts() {
                const text = this.text || '';
                const term = (this.term || '').trim();

                if (!term || !text) {
                    return [{ text, match: false }];
                }

                const escaped = term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

                // A capturing split keeps the matches at the odd indexes.
                return text
                    .split(new RegExp(`(${escaped})`, 'gi'))
                    .filter(part => part !== '')
                    .map(part => ({ text: part, match: part.toLowerCase() === term.toLowerCase() }));
            },
        },
    };
</script>
