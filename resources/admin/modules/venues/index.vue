<template>
    <transition name="fade" mode="out-in" appear>
        <div class="fe-page fe-venues">
            <div class="fe-page__header">
                <h1 class="fe-page__title">{{ $t('Venues') }}</h1>

                <div class="fe-page__actions">
                    <el-button type="primary" @click="openCreate">
                        <el-icon><Plus /></el-icon>
                        <span>{{ $t('Add Venue') }}</span>
                    </el-button>
                </div>
            </div>

            <!-- As the design (Figma 1379:17482): one white card, the search on top, the table's head, then the rows or the empty state. -->
            <div class="fe-venues__card">
                <div class="fe-venues__toolbar">
                    <SearchInput
                        v-model="query.search"
                        class="fe-venues__search"
                        :placeholder="$t('Search venues')"
                        type="search_on_enter"
                        @search="search"
                    >
                        <template #prefix>
                            <RiIcon name="search-line" class="fe-venues__search-icon" />
                        </template>
                    </SearchInput>
                </div>

                <el-skeleton v-if="loading && !fetched" class="fe-venues__skeleton" :rows="4" animated />

                <ErrorState v-else-if="error" :message="error" @retry="fetchVenues" />

                <template v-else>
                    <div
                        class="fe-venues__table"
                        :class="{ 'fe-is-loading': loading }"
                        role="table"
                        :aria-label="$t('Venues')"
                        :aria-busy="loading"
                    >
                        <div class="fe-venues__row fe-venues__row--head" role="row">
                            <span class="fe-venues__name" role="columnheader">{{ $t('Venue Name') }}</span>
                            <span class="fe-venues__address" role="columnheader">{{ $t('Full Address') }}</span>
                            <span class="fe-venues__actions" role="columnheader">
                                <span class="screen-reader-text">{{ $t('More') }}</span>
                            </span>
                        </div>

                        <div v-for="row in rows" :key="row.id" class="fe-venues__row" role="row">
                            <div class="fe-venues__name" role="cell">
                                <span class="fe-venues__name-text" :title="row.name">{{ row.name }}</span>
                            </div>

                            <p class="fe-venues__address" role="cell" :title="row.location">{{ row.location }}</p>

                            <div class="fe-venues__actions" role="cell">
                                <ActionPopover :items="row.actions" :subject="row.name" placement="bottom-end">
                                    <template #trigger="{ visible }">
                                        <button
                                            type="button"
                                            class="fe-venues__menu-trigger"
                                            :aria-label="$t('Actions for %s', row.name)"
                                            :title="$t('Actions for %s', row.name)"
                                            aria-haspopup="menu"
                                            :aria-expanded="visible"
                                        >
                                            <RiIcon name="more-2-line" class="fe-venues__menu-icon" />
                                        </button>
                                    </template>
                                </ActionPopover>
                            </div>
                        </div>
                    </div>

                    <div v-if="!venues.length" class="fe-venues__empty" role="status">
                        <span class="fe-venues__empty-art" aria-hidden="true">
                            <img class="fe-venues__empty-backdrop" :src="appVars.empty_list_images?.backdrop" alt="" />
                            <img class="fe-venues__empty-document" :src="appVars.empty_list_images?.document" alt="" />
                        </span>
                        <p class="fe-venues__empty-text">
                            {{ query.search ? $t('No venues match your search.') : $t('Please create a venue to view') }}
                        </p>
                    </div>

                    <div v-else-if="pagination.total > pagination.per_page" class="fe-venues__footer">
                        <Pagination :pagination="pagination" hide_on_single @fetch="fetchVenues" />
                    </div>
                </template>
            </div>

            <VenueFormModal v-model="formOpen" :venue="activeVenue" @saved="onSaved" />
        </div>
    </transition>
</template>

<script type="text/javascript">
    import { Plus } from '@element-plus/icons-vue';
    import ActionPopover from '@/components/ActionPopover.vue';
    import ErrorState from '@/components/ErrorState.vue';
    import Pagination from '@/components/Pagination.vue';
    import RiIcon from '@/components/RiIcon.vue';
    import SearchInput from '@/components/SearchInput.vue';
    import VenueFormModal from './parts/VenueFormModal.vue';

    export default {
        name: 'Venues',
        components: {
            Plus,
            ActionPopover,
            ErrorState,
            Pagination,
            RiIcon,
            SearchInput,
            VenueFormModal,
        },
        data() {
            return {
                loading: false,
                fetched: false,
                deleting: false,
                error: '',
                venues: [],
                formOpen: false,
                activeVenue: null,
                query: {
                    search: '',
                },
                pagination: {
                    total: 0,
                    per_page: 20,
                    current_page: 1,
                },
            };
        },
        computed: {
            rows() {
                return this.venues.map(venue => {
                    const row = {
                        ...venue,
                        location: venue.full_address,
                        mapUrl: this.$httpUrl(venue.map_url),
                    };

                    row.actions = [
                        { label: this.$t('Edit'), action: () => this.openEdit(row) },
                        ...(row.mapUrl ? [{ label: this.$t('Open map'), action: () => window.open(row.mapUrl, '_blank', 'noopener') }] : []),
                        { label: this.$t('Delete'), type: 'danger', action: () => this.confirmDelete(row) },
                    ];

                    return row;
                });
            },
        },
        methods: {
            fetchVenues() {
                this.$requestServer({
                    path: 'venues',
                    payload: {
                        search: this.query.search,
                        page: this.pagination.current_page,
                        per_page: this.pagination.per_page,
                    },
                    onSuccess: response => {
                        this.fetched = true;
                        this.venues = response.venues.data;
                        this.pagination.total = response.venues.total;
                    },
                    onError: () => {
                        this.venues = [];
                    },
                });
            },
            search() {
                this.pagination.current_page = 1;
                this.fetchVenues();
            },
            openCreate() {
                this.activeVenue = null;
                this.formOpen = true;
            },
            openEdit(row) {
                this.activeVenue = row;
                this.formOpen = true;
            },
            // Reloads rather than patching the row, so an edit that no longer matches the search drops out.
            onSaved(venue) {
                if (!this.venues.some(item => item.id === venue.id)) {
                    // Newest first: a new venue tops page 1 of the unfiltered list.
                    this.query.search = '';
                    this.pagination.current_page = 1;
                }

                this.fetchVenues();
            },
            confirmDelete(row) {
                this.$confirm(
                    this.$t('%s will be deleted. Events that use it keep its name and address.', row.name),
                    this.$t('Delete venue'),
                    {
                        type: 'warning',
                        confirmButtonText: this.$t('Delete'),
                        cancelButtonText: this.$t('Cancel'),
                    }
                )
                    .then(() => this.deleteVenue(row))
                    .catch(() => {});
            },
            deleteVenue(row) {
                this.$requestServer({
                    method: 'delete',
                    path: `venues/${row.id}`,
                    loadingState: 'deleting',
                    errorState: null,
                    successNotify: true,
                    errorNotify: true,
                    onSuccess: () => {
                        if (this.venues.length === 1 && this.pagination.current_page > 1) {
                            this.pagination.current_page -= 1;
                        }

                        this.fetchVenues();
                    },
                });
            },
        },
        mounted() {
            this.$changeTitle(this.$t('Venues'));
            this.fetchVenues();
        },
    };
</script>
