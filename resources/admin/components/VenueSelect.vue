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

        <address v-if="selected" class="fe-venue-preview">
            <span class="fe-venue-preview__name">{{ selected.name }}</span>
            <span v-if="selected.full_address" class="fe-venue-preview__address">{{ selected.full_address }}</span>
            <a
                v-if="mapLink"
                class="fe-venue-preview__map"
                :href="mapLink"
                target="_blank"
                rel="noopener noreferrer"
            >
                <el-icon aria-hidden="true"><MapLocation /></el-icon>
                {{ $t('Open map') }}
            </a>
        </address>
    </el-form-item>
</template>

<script type="text/babel">
import { MapLocation } from '@element-plus/icons-vue';

export default {
    name: 'VenueSelect',
    components: { MapLocation },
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
        },
        // Inline, not $httpUrl: the portal bundle reuses this component without the admin mixin.
        mapLink() {
            const url = this.selected?.map_url || '';
            return /^https?:\/\//i.test(url) ? url : '';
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
