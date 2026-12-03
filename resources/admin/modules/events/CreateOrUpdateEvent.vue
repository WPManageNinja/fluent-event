<template>
    <transition name="fade" mode="out-in" appear>
        <div class="fe-page fe-page--narrow fe-event-create">
            <div class="fe-page__header">
                <div>
                    <h1 class="fe-page__title">{{ pageTitle }}</h1>
                    <p class="fe-page__subtitle">{{ pageSubtitle }}</p>
                </div>

                <div class="fe-page__actions">
                    <el-button @click="$goBack()">
                        {{ $t('Go Back') }}
                    </el-button>
                </div>
            </div>

            <Skeleton v-if="loadingEvent" type="event-form" />

            <ErrorState v-else-if="error" :message="error" @retry="loadForm" />

            <div v-else-if="!loadingCalendars && !calendars.length" class="fe-card">
                <el-empty :description="$t('An event needs a calendar to live in, and there are none yet.')">
                    <el-button
                        type="primary"
                        @click="goToCalendarCreate"
                    >
                        {{ $t('Create a Calendar') }}
                    </el-button>
                </el-empty>
            </div>

            <div v-else class="fe-card fe-card--flush">
                <el-form
                    id="fe-event-form"
                    class="fe-form fe-form--sectioned fe-event-form"
                    label-position="top"
                    novalidate
                    @submit.prevent="saveEvent"
                >
                    <section class="fe-form__section" data-field="cover_url">
                        <div class="fe-form__section-rail">
                            <h2 class="fe-form__section-title">{{ $t('Cover Image') }}</h2>
                            <p class="fe-form__section-desc">
                                {{ $t('Shown at the top of the event page and on event cards.') }}
                            </p>
                        </div>

                        <div class="fe-form__section-fields">
                            <MediaPicker
                                v-model="event.cover_url"
                                class="fe-cover-picker"
                                :frame-title="$t('Select a cover image')"
                                :action-label="$t('Use this image')"
                                :alt="$t('Event cover image')"
                                :add-label="$t('Add a cover image')"
                                :change-label="$t('Change Cover Image')"
                                :remove-label="$t('Remove cover image')"
                            >
                                <template #placeholder>
                                    <div class="fe-cover-picker__placeholder">
                                        <el-icon class="fe-cover-picker__placeholder-icon" aria-hidden="true">
                                            <Picture />
                                        </el-icon>
                                        <span class="fe-cover-picker__placeholder-text">
                                            {{ $t('Click to add a cover image') }}
                                        </span>
                                    </div>
                                </template>
                            </MediaPicker>
                        </div>
                    </section>

                    <section class="fe-form__section">
                        <div class="fe-form__section-rail">
                            <h2 class="fe-form__section-title">{{ $t('Basics') }}</h2>
                            <p class="fe-form__section-desc">
                                {{ $t('What the event is called and which calendar it belongs to.') }}
                            </p>
                        </div>

                        <div class="fe-form__section-fields">
                            <el-form-item
                                :label="$t('Event Name')"
                                for="fe-event-title"
                                required
                                data-field="title"
                            >
                                <el-input
                                    id="fe-event-title"
                                    ref="titleInput"
                                    v-model="event.title"
                                    :placeholder="$t('e.g. Friday Q&A')"
                                />
                            </el-form-item>

                            <el-form-item
                                :label="$t('Calendar')"
                                required
                                data-field="calendar_id"
                            >
                                <el-select
                                    v-model="event.calendar_id"
                                    :aria-label="$t('Calendar')"
                                    :placeholder="$t('Choose a calendar')"
                                    filterable
                                    fit-input-width
                                    :loading="loadingCalendars"
                                    :loading-text="$t('Loading…')"
                                >
                                    <template #prefix>
                                        <span
                                            class="fe-color-swatch fe-event-form__calendar-swatch"
                                            :style="{ background: calendarColor }"
                                        ></span>
                                    </template>

                                    <el-option
                                        v-for="calendar in calendars"
                                        :key="calendar.id"
                                        :label="calendar.title"
                                        :value="calendar.id"
                                    >
                                        <span class="fe-event-form__calendar-option">
                                            <span
                                                class="fe-color-swatch fe-event-form__calendar-swatch"
                                                :style="{ background: calendar.meta?.theme_color }"
                                            ></span>
                                            <span class="fe-event-form__calendar-name" :title="calendar.title">{{ calendar.title }}</span>
                                            <el-tag
                                                v-if="calendar.status !== 'public'"
                                                class="fe-event-form__calendar-status"
                                                :type="$calendarStatusType(calendar.status)"
                                                size="small"
                                            >
                                                {{ $calendarStatusLabel(calendar.status) }}
                                            </el-tag>
                                        </span>
                                    </el-option>
                                </el-select>
                            </el-form-item>
                        </div>
                    </section>

                    <section class="fe-form__section" data-field="status">
                        <div class="fe-form__section-rail">
                            <h2 class="fe-form__section-title">{{ $t('Visibility') }}</h2>
                            <p class="fe-form__section-desc">
                                {{ $t('Choose who can find this event.') }}
                            </p>
                        </div>

                        <div class="fe-form__section-fields">
                            <el-radio-group
                                v-model="event.status"
                                class="fe-form__choices"
                                :aria-label="$t('Visibility')"
                            >
                                <el-radio
                                    v-for="option in statuses"
                                    :key="option.value"
                                    :value="option.value"
                                    border
                                >
                                    <span class="fe-form__choice-title">{{ option.label }}</span>
                                    <span class="fe-form__hint">{{ option.hint }}</span>
                                </el-radio>
                            </el-radio-group>

                            <el-dialog
                                v-model="startDisplayHelp"
                                :title="$t('Start Time Display')"
                                width="560px"
                                append-to-body
                                destroy-on-close
                            >
                                <figure
                                    v-for="option in startDisplays"
                                    :key="option.value"
                                    class="fe-start-display-help__item"
                                >
                                    <figcaption class="fe-start-display-help__caption">
                                        <span class="fe-start-display-help__title">{{ option.label }}</span>
                                        <span class="fe-start-display-help__text">{{ option.details }}</span>
                                    </figcaption>
                                    <StartDisplayPreview
                                        :value="option.value"
                                        role="img"
                                        :aria-label="$t('%s on the event page', option.label)"
                                    />
                                </figure>
                            </el-dialog>
                        </div>
                    </section>

                    <section class="fe-form__section" data-field="description">
                        <div class="fe-form__section-rail">
                            <h2 id="fe-event-description-label" class="fe-form__section-title">
                                {{ $t('Description') }}
                            </h2>
                            <p class="fe-form__section-desc">
                                {{ $t('Optional. Shown on the event page.') }}
                            </p>
                        </div>

                        <div class="fe-form__section-fields">
                            <MarkdownEditor
                                v-model="event.description_md"
                                :upload="uploadImage"
                                :placeholder="$t('Describe the event, or type / to add images, lists and more')"
                                aria-labelledby="fe-event-description-label"
                            />
                        </div>
                    </section>

                    <section class="fe-form__section">
                        <div class="fe-form__section-rail">
                            <h2 class="fe-form__section-title">{{ $t('Date and Time') }}</h2>
                            <p class="fe-form__section-desc">
                                {{ $t('When the event starts and ends.') }}
                            </p>
                        </div>

                        <div class="fe-form__section-fields">
                            <el-form-item
                                data-field="start_at end_at timezone"
                            >
                                <div class="fe-event-form__window">
                                    <div
                                        v-for="bound in bounds"
                                        :key="bound.key"
                                        class="fe-event-form__window-row"
                                    >
                                        <span class="fe-event-form__window-label">{{ bound.label }}</span>

                                        <el-date-picker
                                            v-model="event[bound.dateKey]"
                                            class="fe-event-form__date"
                                            popper-class="fe-date-popper"
                                            type="date"
                                            :format="dateFormat"
                                            value-format="YYYY-MM-DD"
                                            :clearable="false"
                                            :aria-label="bound.dateLabel"
                                            :disabled-date="bound.disabledDate"
                                            @change="syncEndDate"
                                        />

                                        <el-time-picker
                                            v-model="event[bound.timeKey]"
                                            class="fe-event-form__time"
                                            :format="timeFormat"
                                            value-format="HH:mm"
                                            :clearable="false"
                                            :aria-label="bound.timeLabel"
                                        />
                                    </div>

                                    <div class="fe-event-form__window-row">
                                        <span class="fe-event-form__window-label">
                                            {{ $t('Timezone') }}
                                        </span>

                                        <el-select-v2
                                            v-model="event.timezone"
                                            class="fe-event-form__timezone"
                                            :options="timezones"
                                            filterable
                                            :aria-label="$t('Timezone')"
                                        />
                                    </div>
                                </div>
                            </el-form-item>
                        </div>
                    </section>

                    <section class="fe-form__section" data-field="start_display">
                        <div class="fe-form__section-rail">
                            <h2 class="fe-form__section-title fe-form__section-title--info">
                                {{ $t('Start Time Display') }}
                                <button
                                    type="button"
                                    class="fe-form__label-info"
                                    :aria-label="$t('What the two choices look like')"
                                    @click="startDisplayHelp = true"
                                >
                                    <el-icon><QuestionFilled /></el-icon>
                                </button>
                            </h2>
                            <p class="fe-form__section-desc">
                                {{ $t('How the event page shows the time until the start.') }}
                            </p>
                        </div>

                        <div class="fe-form__section-fields">
                            <el-radio-group
                                v-model="event.start_display"
                                class="fe-form__choices"
                                :aria-label="$t('Start Time Display')"
                            >
                                <el-radio
                                    v-for="option in startDisplays"
                                    :key="option.value"
                                    :value="option.value"
                                    border
                                >
                                    <span class="fe-form__choice-title">{{ option.label }}</span>
                                    <span class="fe-form__hint">{{ option.hint }}</span>
                                </el-radio>
                            </el-radio-group>
                        </div>
                    </section>

                    <section class="fe-form__section" data-field="venue_type">
                        <div class="fe-form__section-rail">
                            <h2 class="fe-form__section-title">{{ $t('Venue Type') }}</h2>
                            <p class="fe-form__section-desc">
                                {{ $t('A venue for in-person events, a link for online ones, both for hybrid.') }}
                            </p>
                        </div>

                        <div class="fe-form__section-fields">
                            <SegmentedSwitch
                                v-model="event.venue_type"
                                class="fe-event-form__venue-switch"
                                :options="venueTypes"
                                :label="$t('Venue Type')"
                                show-labels
                            />

                            <template v-if="event.venue_type !== 'online'">
                                <el-radio-group
                                    v-if="venues.length"
                                    v-model="event.venue_source"
                                    class="fe-venue-source"
                                    :aria-label="$t('Venue')"
                                >
                                    <el-radio value="saved">{{ $t('Saved Venue') }}</el-radio>
                                    <el-radio value="new">{{ $t('New Venue') }}</el-radio>
                                </el-radio-group>

                                <VenueSelect
                                    v-if="venueSource === 'saved'"
                                    id="fe-event-venue-id"
                                    v-model="event.venue_id"
                                    :venues="venues"
                                    data-field="venue_id"
                                />

                                <template v-else>
                                    <el-form-item
                                        :label="$t('Venue Name')"
                                        for="fe-event-venue"
                                        required
                                        data-field="venue"
                                    >
                                        <el-input
                                            id="fe-event-venue"
                                            v-model="event.venue"
                                            :maxlength="appVars.event_venue_max_length"
                                            :placeholder="$t('e.g. Kingsway Hall')"
                                        />
                                    </el-form-item>

                                    <el-form-item
                                        :label="$t('Address')"
                                        for="fe-event-address"
                                        required
                                        data-field="address"
                                    >
                                        <el-input
                                            id="fe-event-address"
                                            v-model="event.address"
                                            type="textarea"
                                            :rows="2"
                                            :placeholder="$t('Street and number')"
                                        />
                                    </el-form-item>

                                    <VenueAddressFields
                                        v-model:city="event.city"
                                        v-model:zip-code="event.zip_code"
                                        v-model:country="event.country"
                                        v-model:map-url="event.map_url"
                                        id-prefix="fe-event"
                                    />

                                    <span class="fe-form__hint">
                                        {{ keepsOldVenue ? $t('Kept on this event as it is. Change any detail to save it as a venue.') : $t('Saved to Venues, so you can pick it for other events.') }}
                                    </span>
                                </template>
                            </template>

                            <el-form-item
                                v-if="event.venue_type !== 'offline'"
                                :label="$t('Online URL')"
                                for="fe-event-meeting-link"
                                required
                                data-field="online_meeting_url"
                            >
                                <el-input
                                    id="fe-event-meeting-link"
                                    v-model="event.online_meeting_url"
                                    type="url"
                                    placeholder="https://meet.example.com/standup"
                                />
                                <span class="fe-form__hint">
                                    {{ $t('Only http and https links are accepted.') }}
                                </span>
                            </el-form-item>
                        </div>
                    </section>

                    <section class="fe-form__section">
                        <div class="fe-form__section-rail">
                            <h2 class="fe-form__section-title">{{ $t('Registration') }}</h2>
                            <p class="fe-form__section-desc">
                                {{ $t('How guests join and what they see.') }}
                            </p>
                        </div>

                        <div class="fe-form__section-fields">
                            <el-form-item :label="$t('Entry Type')" data-field="entry_type">
                                <el-radio-group
                                    v-model="event.entry_type"
                                    class="fe-form__choices"
                                    :aria-label="$t('Entry Type')"
                                >
                                    <el-radio
                                        v-for="option in $entryTypes()"
                                        :key="option.value"
                                        :value="option.value"
                                        border
                                    >
                                        <span class="fe-form__choice-title">{{ option.label }}</span>
                                        <span class="fe-form__hint">{{ option.hint }}</span>
                                    </el-radio>
                                </el-radio-group>
                            </el-form-item>

                        </div>
                    </section>

                    <section v-if="['rsvp', 'open'].includes(event.entry_type)" class="fe-form__section">
                        <div class="fe-form__section-rail">
                            <h2 class="fe-form__section-title">{{ $t('Guest control') }}</h2>
                            <p class="fe-form__section-desc">
                                {{ $t('Seats and the guest count guests see.') }}
                            </p>
                        </div>

                        <div class="fe-form__section-fields">
                            <el-form-item :label="$t('Capacity')" for="fe-event-capacity" data-field="capacity">
                                <el-input-number
                                    id="fe-event-capacity"
                                    v-model="event.capacity"
                                    class="fe-event-form__capacity"
                                    align="left"
                                    :min="1"
                                    step-strictly
                                    :controls="false"
                                    :placeholder="$t('Unlimited')"
                                />
                                <span class="fe-form__hint">
                                    {{ $t('How many guests can be going at once. Leave empty for no limit.') }}
                                </span>
                            </el-form-item>

                            <div class="fe-form__switch-row" data-field="show_guest_count">
                                <label class="fe-form__switch-text" for="fe-event-show-guest-count">
                                    {{ $t('Show how many guests are going') }}
                                </label>

                                <el-switch
                                    id="fe-event-show-guest-count"
                                    v-model="event.show_guest_count"
                                    active-value="yes"
                                    inactive-value="no"
                                />
                            </div>

                            <div v-if="event.capacity" class="fe-form__switch-row" data-field="show_spots_left">
                                <label class="fe-form__switch-text" for="fe-event-show-spots-left">
                                    {{ $t('Show how many spots are left') }}
                                </label>

                                <el-switch
                                    id="fe-event-show-spots-left"
                                    v-model="event.show_spots_left"
                                    active-value="yes"
                                    inactive-value="no"
                                />
                            </div>

                            <div v-if="event.capacity" class="fe-form__switch-row" data-field="waitlist">
                                <label class="fe-form__switch-text" for="fe-event-waitlist">
                                    {{ $t('Let guests join a waitlist when the event is full') }}
                                </label>

                                <el-switch
                                    id="fe-event-waitlist"
                                    v-model="event.waitlist"
                                    active-value="yes"
                                    inactive-value="no"
                                />
                            </div>
                        </div>
                    </section>

                    <div class="fe-form__actions fe-form__actions--bar">
                        <el-button
                            type="primary"
                            native-type="submit"
                            :loading="saving"
                            :disabled="saving"
                        >
                            {{ submitLabel }}
                        </el-button>
                    </div>
                </el-form>
            </div>
        </div>
    </transition>
</template>

<script type="text/javascript">
    import dayjs from 'dayjs';
    import { Connection, MapLocation, Picture, QuestionFilled, VideoCamera } from '@element-plus/icons-vue';
    import MarkdownEditor from '@/components/MarkdownEditor.vue';
    import ErrorState from '@/components/ErrorState.vue';
    import MediaPicker from '@/components/MediaPicker.vue';
    import SegmentedSwitch from '@/components/SegmentedSwitch.vue';
    import StartDisplayPreview from '@/components/StartDisplayPreview.vue';
    import Skeleton from '@/components/Skeleton.vue';
    import VenueAddressFields from '@/components/VenueAddressFields.vue';
    import VenueSelect from '@/components/VenueSelect.vue';

    const PLACE_FIELDS = ['venue', 'address', 'city', 'zip_code', 'country', 'map_url'];

    const config = window.fluentEventAdmin;

    // Built once per page load: ~420 zones each need their own Intl formatter.
    let timezoneOptions = null;

    export default {
        name: 'CreateOrUpdateEvent',
        components: {
            Picture,
            QuestionFilled,
            MarkdownEditor,
            ErrorState,
            MediaPicker,
            SegmentedSwitch,
            StartDisplayPreview,
            Skeleton,
            VenueAddressFields,
            VenueSelect,
        },
        data() {
            return {
                loadingCalendars: false,
                loadingEvent: false,
                calendarError: '',
                eventError: '',
                saving: false,
                startDisplayHelp: false,
                calendars: [],
                venues: [],
                venuesLoaded: false,
                venuesFailed: false,
                event: {},
            };
        },
        computed: {
            error() {
                return this.eventError || this.calendarError;
            },
            eventId() {
                return this.$route.params.id;
            },
            selectedVenue() {
                return this.venues.find(venue => venue.id === this.event.venue_id) || null;
            },
            // An event from before saved venues, its details untouched: they stay on the event and no venue is made.
            keepsOldVenue() {
                const old = this.event.old_place;

                return this.venueSource === 'new' && !!old
                    && PLACE_FIELDS.every(key => String(this.event[key] || '').trim() === String(old[key] || '').trim());
            },
            // Saved with nothing to pick falls back to New, and so does a failed list, unless the event is
            // linked: until the list has loaded (or if it fails) a linked event stays on Saved and keeps its venue.
            venueSource() {
                const nothingToPick = (this.venuesLoaded && !this.venues.length) || (this.venuesFailed && !this.event.venue_id);

                if (this.event.venue_source === 'saved' && nothingToPick) {
                    return 'new';
                }

                return this.event.venue_source;
            },
            dateFormat() {
                return window.fluentEventAdmin?.date_format || 'ddd, MMM D';
            },
            timeFormat() {
                return window.fluentEventAdmin?.time_format || 'hh:mm A';
            },
            isEditing() {
                return !!this.eventId;
            },
            // "Clone Event" opens the create form with ?clone=<slug> to start from that event.
            cloneSourceSlug() {
                return this.isEditing ? '' : (this.$route.query.clone || '');
            },
            pageTitle() {
                return this.isEditing ? this.$t('Edit Event') : this.$t('Create Event');
            },
            pageSubtitle() {
                return this.isEditing
                    ? this.$t('Update the event details. Guests already registered are not affected.')
                    : this.$t('Events live inside a calendar. Pick one, say when it happens, and publish.');
            },
            submitLabel() {
                return this.isEditing ? this.$t('Update Event') : this.$t('Create Event');
            },
            statuses() {
                return this.$eventStatuses();
            },
            venueTypes() {
                return [
                    { value: 'offline', label: this.$t('In Person'), icon: MapLocation },
                    { value: 'online', label: this.$t('Online'), icon: VideoCamera },
                    { value: 'hybrid', label: this.$t('Hybrid'), icon: Connection },
                ];
            },
            startDisplays() {
                return [
                    {
                        value: 'relative',
                        label: this.$t('Time Left'),
                        hint: this.$t('A short line, like "Starts in 3 days".'),
                        details: this.$t('A short line with the time left, worked out when the page opens. It reads in the largest unit, like "Starts in 2 days" or "Starts in 5 hours".'),
                    },
                    {
                        value: 'countdown',
                        label: this.$t('Countdown'),
                        hint: this.$t('Days, hours, minutes and seconds, ticking down to the start.'),
                        details: this.$t('Days, hours, minutes and seconds, ticking down every second while the page is open. Anything over a day stays in days, so six weeks reads 42 days.'),
                    },
                ];
            },
            bounds() {
                return [
                    {
                        key: 'start',
                        label: this.$t('Start'),
                        dateKey: 'start_date',
                        timeKey: 'start_time',
                        dateLabel: this.$t('Start date'),
                        timeLabel: this.$t('Start time'),
                    },
                    {
                        key: 'end',
                        label: this.$t('End'),
                        dateKey: 'end_date',
                        timeKey: 'end_time',
                        dateLabel: this.$t('End date'),
                        timeLabel: this.$t('End time'),
                        disabledDate: date => dayjs(date).isBefore(this.event.start_date, 'day'),
                    },
                ];
            },
            timezones() {
                if (timezoneOptions) return timezoneOptions;

                const zones = Intl.supportedValuesOf?.('timeZone') || [];
                const list = zones.includes(this.defaultTimezone)
                    ? zones
                    : [this.defaultTimezone, ...zones];

                return timezoneOptions = list.map(zone => ({
                    value: zone,
                    label: `${zone} (${this.offsetOf(zone)})`,
                }));
            },
            defaultTimezone() {
                const timezone = config?.timezone || '';
                if (this.isValidTimezone(timezone)) return timezone;

                return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
            },
            calendarColor() {
                const selected = this.calendars.find(
                    calendar => calendar.id === this.event.calendar_id
                );

                return selected?.meta?.theme_color;
            },
        },
        methods: {
            initForm(event = null) {
                const meta = event?.meta || {};
                const place = event?.location || meta;
                const hasOldVenue = !!event && !event.venue_id && event.venue_type !== 'online' && !!(meta.venue || meta.address);
                const start = event ? dayjs(event.start_at_local) : dayjs().add(1, 'hour').startOf('hour');
                const end = event ? dayjs(event.end_at_local) : start.add(1, 'hour');

                return {
                    calendar_id: event?.calendar_id || null,
                    status: event?.status || this.statuses[0].value,
                    title: event?.title || '',
                    description_md: meta.description_md || '',
                    start_date: start.format('YYYY-MM-DD'),
                    start_time: start.format('HH:mm'),
                    end_date: end.format('YYYY-MM-DD'),
                    end_time: end.format('HH:mm'),
                    timezone: event?.timezone || this.defaultTimezone,
                    venue_type: event?.venue_type || this.venueTypes[0].value,
                    online_meeting_url: meta.online_meeting_url || '',
                    venue_id: event?.venue_id || null,
                    // An old event opens on New Venue with its own details filled in.
                    venue_source: hasOldVenue ? 'new' : 'saved',
                    old_place: hasOldVenue ? Object.fromEntries(PLACE_FIELDS.map(key => [key, meta[key] || ''])) : null,
                    // A linked event's fields start from its venue, so New Venue can begin from it.
                    venue: place.venue || '',
                    address: place.address || '',
                    city: place.city || '',
                    zip_code: place.zip_code || '',
                    country: place.country || '',
                    map_url: place.map_url || '',
                    cover_url: meta.cover_url || '',
                    entry_type: meta.entry_type || 'open',
                    show_guest_count: meta.show_guest_count || 'yes',
                    capacity: meta.capacity || null,
                    show_spots_left: meta.show_spots_left || 'no',
                    waitlist: meta.waitlist || 'no',
                    start_display: meta.start_display || 'relative',
                };
            },
            loadForm() {
                this.event = this.initForm();
                this.fetchCalendars();
                this.fetchVenues();

                if (this.isEditing || this.cloneSourceSlug) {
                    this.fetchEvent();
                    return;
                }

                this.focusTitle();
            },
            fetchCalendars() {
                this.$requestServer({
                    path: 'calendars/options',
                    loadingState: 'loadingCalendars',
                    errorState: 'calendarError',
                    onSuccess: response => {
                        this.calendars = response.calendars;
                        this.preSelectCalendar();
                    },
                    onError: () => {
                        this.calendars = [];
                    },

                });
            },
            // Without saved venues the form offers New Venue (and an old event's own details).
            fetchVenues() {
                this.$requestServer({
                    path: 'venues/options',
                    loadingState: null,
                    errorState: null,
                    onSuccess: response => {
                        this.venues = response.venues;
                        this.venuesLoaded = true;
                    },
                    onError: () => {
                        this.venuesFailed = true;
                    },
                });
            },
            fetchEvent() {
                this.$requestServer({
                    path: this.isEditing ? `events/${this.eventId}` : 'events/by-slug',
                    payload: this.isEditing ? undefined : { slug: this.cloneSourceSlug },
                    loadingState: 'loadingEvent',
                    errorState: this.isEditing ? 'eventError' : null,
                    notFoundPage: this.isEditing,
                    onSuccess: response => {
                        this.event = this.initForm(response.event);
                    },
                    // A clone source that cannot be loaded leaves the blank create form usable; the toast says why.
                    onError: error => {
                        if (this.isEditing) return;

                        this.$handleError(error?.status === 404 ? this.$t('The event to clone was not found.') : error);
                        this.preSelectCalendar();
                    },
                    // loadingEvent drops after onSuccess, so the title input only exists from here.
                    onFinally: () => this.focusTitle(),
                });
            },
            focusTitle() {
                this.$nextTick(() => this.$refs.titleInput?.focus());
            },
            preSelectCalendar() {
                // A loaded event (edited or cloned) brings its own calendar.
                if (this.isEditing || this.event.calendar_id) return;
                const requested = Number(this.$route.query.calendar_id);
                const preSelected = this.calendars.find(calendar => calendar.id === requested);
                this.event.calendar_id = preSelected?.id || this.calendars[0]?.id;
            },
            syncEndDate() {
                if (dayjs(this.event.end_date).isBefore(this.event.start_date)) {
                    this.event.end_date = this.event.start_date;
                }
            },
            isValidTimezone(timezone) {
                if (!timezone) return false;

                try {
                    new Intl.DateTimeFormat('en-US', { timeZone: timezone });
                    return true;
                } catch {
                    return false;
                }
            },
            offsetOf(timezone) {
                if (!timezone) return '';

                try {
                    return new Intl.DateTimeFormat('en-US', {
                        timeZone: timezone,
                        timeZoneName: 'longOffset',
                    })
                        .formatToParts(new Date())
                        .find(part => part.type === 'timeZoneName')?.value || '';
                } catch {
                    return '';
                }
            },
            saveEvent() {
                this.$requestServer({
                    method: this.isEditing ? 'patch' : 'post',
                    path: this.isEditing ? `events/${this.eventId}` : 'events',
                    payload: {
                        calendar_id: this.event.calendar_id,
                        status: this.event.status,
                        title: this.event.title,
                        description_md: this.event.description_md,
                        start_at: `${this.event.start_date} ${this.event.start_time}:00`,
                        end_at: `${this.event.end_date} ${this.event.end_time}:00`,
                        timezone: this.event.timezone,
                        venue_type: this.event.venue_type,
                        cover_url: this.event.cover_url,
                        online_meeting_url: this.event.online_meeting_url,
                        // Untouched old details go back without a source, so they stay as they are.
                        venue_source: this.keepsOldVenue ? null : this.venueSource,
                        venue_id: this.venueSource === 'saved' && (this.selectedVenue || !this.venuesLoaded) ? this.event.venue_id : null,
                        venue: this.event.venue,
                        address: this.event.address,
                        city: this.event.city,
                        zip_code: this.event.zip_code,
                        country: this.event.country,
                        map_url: this.event.map_url,
                        entry_type: this.event.entry_type,
                        show_guest_count: this.event.show_guest_count,
                        capacity: this.event.capacity || 0,
                        show_spots_left: this.event.show_spots_left,
                        waitlist: this.event.waitlist,
                        start_display: this.event.start_display,
                    },
                    loadingState: 'saving',
                    errorState: null,
                    successNotify: true,
                    errorNotify: true,
                    onSuccess: response => {
                        this.$router.push({ name: 'event_detail', params: { id: this.eventId || response.event.id } });
                    },
                });
            },
            // Description images go to the media library, as the cover does.
            async uploadImage(file) {
                const data = new FormData();
                data.append('file', file);

                try {
                    return (await wp.apiFetch({ path: '/wp/v2/media', method: 'POST', body: data })).source_url;
                } catch (error) {
                    this.$handleError(error);
                    throw error;
                }
            },
            goToCalendarCreate() {
                this.$router.push({ name: 'calendar_create' });
            },
        },
        mounted() {
            this.$changeTitle(this.pageTitle);
            this.loadForm();
        },
    };
</script>
