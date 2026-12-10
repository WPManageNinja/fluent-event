<template>
    <el-form-item :label="$t('Select Venue')" label-position="top" :for="id" required>
        <el-select
            :id="id"
            :model-value="selected ? modelValue : null"
            class="fe-venue-select"
            popper-class="fe-venue-select__popper"
            fit-input-width
            filterable
            clearable
            :placeholder="$t('Choose a saved venue')"
            @update:model-value="pick"
        >
            <el-option v-for="venue in venues" :key="venue.id" :label="venue.name" :value="venue.id">
                <span class="fe-venue-select__name">{{ venue.name }}</span>
                <span class="fe-venue-select__address">{{ venue.full_address }}</span>
            </el-option>
        </el-select>
    </el-form-item>
</template>

<script type="text/babel">
export default {
    name: 'VenueSelect',
    props: {
        modelValue: {
            type: Number,
            default: null
        },
        venues: {
            type: Array,
            required: true
        },
        id: {
            type: String,
            required: true
        }
    },
    emits: ['update:modelValue'],
    computed: {
        selected() {
            return this.venues.find(venue => venue.id === this.modelValue) || null;
        }
    },
    methods: {
        // Clearing the select gives '', and the form means "no saved venue" by null.
        pick(venueId) {
            this.$emit('update:modelValue', venueId || null);
        }
    }
};
</script>
