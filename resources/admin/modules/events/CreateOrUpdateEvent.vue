<template>
    <transition name="fade" mode="out-in" appear>
        <div class="fe-page fe-event-create">
            <!-- FluentCart's save bar: fixed over the top bar, it slides down once the form holds changes and stays
                 while they are unsaved. It holds no focusable control while hidden. On <body>: the app's own layer
                 (#fluent-event-app is fixed at z-index 1 on phones) would keep it under the admin bar. -->
            <Teleport to="body">
                <div
                    class="fe-save-bar"
                    :class="{ 'fe-save-bar--active': showSaveBar }"
                    role="region"
                    :aria-label="$t('Unsaved Changes')"
                    :aria-hidden="showSaveBar ? null : 'true'"
                    :inert="showSaveBar ? null : ''"
                >
                    <div class="fe-save-bar__inner">
                        <span class="fe-save-bar__title">{{ $t('Unsaved Changes') }}</span>

                        <!-- FluentCart's pair: a soft Discard, then the primary with its shortcut ahead of the label. -->
                        <div class="fe-save-bar__actions">
                            <el-button class="fe-save-bar__discard" :disabled="saving" @click="discardChanges">
                                {{ $t('Discard') }}
                            </el-button>

                            <el-button
                                type="primary"
                                class="fe-save-bar__save"
                                :loading="saving"
                                :disabled="saving"
                                aria-keyshortcuts="Meta+S Control+S"
                                @click="saveEvent()"
                            >
                                <span v-if="!saving" class="fe-save-bar__shortcut" aria-hidden="true">{{ saveShortcut }}</span>
                                {{ saving ? savingLabel : submitLabel }}
                            </el-button>
                        </div>
                    </div>
                </div>
            </Teleport>

            <!-- As FluentCart's product page: a back arrow just left of the title, in place of a Go Back button. It goes back
                 the same way, so leaving with unsaved changes still asks first. -->
            <div class="fe-page__header">
                <div class="fe-event-create__heading">
                    <button
                        type="button"
                        class="fe-page__back"
                        :aria-label="$t('Go Back')"
                        :title="$t('Go Back')"
                        @click="goBack"
                    >
                        <RiIcon name="arrow-left-line" />
                    </button>

                    <h1 class="fe-page__title">{{ pageTitle }}</h1>
                </div>

                <!-- Edit only: More Actions, the menu every action list here uses (FluentCRM's), with Preview and Delete. -->
                <ActionPopover
                    v-if="isEditing && savedEvent"
                    :items="moreActions"
                    :subject="savedEvent.title"
                    placement="bottom-end"
                >
                    <template #trigger>
                        <el-button class="fe-event-create__more" aria-haspopup="menu">
                            <span>{{ $t('More Actions') }}</span>
                            <el-icon class="fe-event-create__more-icon"><ArrowDown /></el-icon>
                        </el-button>
                    </template>
                </ActionPopover>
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

            <!-- One column of cards, as FluentCart's Product Edit main column: the cover first, then what the event is,
                 when and where, and who can find and join it. -->
            <el-form
                v-else
                id="fe-event-form"
                class="fe-form fe-event-editor"
                label-position="top"
                require-asterisk-position="right"
                novalidate
                @submit.prevent="saveEvent"
            >
                <!-- The cover leads the page as in the design: the image alone in its card, 256px tall, with Change
                     cover and a delete button in its corner. With no image the whole area picks one. -->
                <section
                    class="fe-editor-card fe-editor-card--cover"
                    data-field="cover_url"
                    :aria-label="$t('Cover Image')"
                >
                    <MediaPicker
                        v-model="event.cover_url"
                        class="fe-cover-picker fe-cover-picker--banner"
                        :frame-title="$t('Select a cover image')"
                        :action-label="$t('Use this image')"
                        :alt="$t('Event cover image')"
                        :add-label="$t('Add a cover image')"
                        :change-label="$t('Change cover')"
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

                        <template #remove="{ open, remove }">
                            <div class="fe-cover-picker__actions">
                                <el-button class="fe-cover-picker__action" @click="open">
                                    <RiIcon name="image-add-line" class="fe-cover-picker__action-icon" />
                                    <span>{{ $t('Change cover') }}</span>
                                </el-button>

                                <el-button
                                    class="fe-cover-picker__action fe-cover-picker__action--icon"
                                    :aria-label="$t('Remove cover image')"
                                    :title="$t('Remove cover image')"
                                    @click="remove"
                                >
                                    <RiIcon name="delete-bin-line" class="fe-cover-picker__action-icon" />
                                </el-button>
                            </div>
                        </template>
                    </MediaPicker>
                </section>

                <section class="fe-editor-card">
                    <header class="fe-editor-card__header">
                        <h2 class="fe-editor-card__title">{{ $t('Basics') }}</h2>
                    </header>

                    <div class="fe-editor-card__body">
                        <p class="fe-editor-card__lead">{{ $t('What the event is called and which calendar it belongs to.') }}</p>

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

                        <div class="fe-editor-card__field" data-field="description">
                            <span id="fe-event-description-label" class="fe-editor-card__label">
                                {{ $t('Description') }}
                            </span>

                            <!-- Keyed: the editor reads its value once, so a discard builds it afresh from the restored text. -->
                            <MarkdownEditor
                                :key="editorKey"
                                v-model="event.description_md"
                                :upload="uploadImage"
                                :placeholder="$t('Describe the event, or type / to add images, lists and more')"
                                aria-labelledby="fe-event-description-label"
                            />
                        </div>
                    </div>
                </section>

                <section class="fe-editor-card">
                    <header class="fe-editor-card__header">
                        <h2 class="fe-editor-card__title">{{ $t('Date and Time') }}</h2>
                    </header>

                    <div class="fe-editor-card__body" data-field="start_at end_at timezone">
                        <p class="fe-editor-card__lead">{{ $t('Reminder emails are scheduled from the start time.') }}</p>

                        <!-- Starts, at, Ends, at: one row of four, two by two on a narrow screen. Each input keeps its full name
                             (Start time, End date) for a screen reader; the "at" is only what the eye reads. -->
                        <div class="fe-event-editor__when">
                            <template v-for="bound in bounds" :key="bound.key">
                                <el-form-item :label="bound.label" :for="`fe-event-${bound.key}-date`">
                                    <el-date-picker
                                        :id="`fe-event-${bound.key}-date`"
                                        v-model="event[bound.dateKey]"
                                        class="fe-event-form__date"
                                        popper-class="fe-date-popper"
                                        type="date"
                                        :format="pickerDateFormat"
                                        :prefix-icon="pickerIcons.date"
                                        value-format="YYYY-MM-DD"
                                        :clearable="false"
                                        :aria-label="bound.dateLabel"
                                        :disabled-date="bound.disabledDate"
                                        @change="syncEndDate"
                                    />
                                </el-form-item>

                                <el-form-item :label="$t('at')" :for="`fe-event-${bound.key}-time`">
                                    <el-time-picker
                                        :id="`fe-event-${bound.key}-time`"
                                        v-model="event[bound.timeKey]"
                                        class="fe-event-form__time"
                                        :format="timeFormat"
                                        :prefix-icon="pickerIcons.time"
                                        value-format="HH:mm"
                                        :clearable="false"
                                        :aria-label="bound.timeLabel"
                                    />
                                </el-form-item>
                            </template>
                        </div>

                        <el-form-item :label="$t('Timezone')">
                            <el-select-v2
                                v-model="event.timezone"
                                class="fe-event-form__timezone"
                                :options="timezones"
                                filterable
                                :aria-label="$t('Timezone')"
                            >
                                <template #prefix>
                                    <RiIcon name="earth-fill" class="fe-event-editor__field-icon" />
                                </template>
                            </el-select-v2>
                        </el-form-item>

                        <!-- The site's clock when it reads differently, and how long the event runs; updates as the fields change. -->
                        <p v-if="whenHint" class="fe-event-editor__hint" aria-live="polite">
                            <RiIcon name="information-line" class="fe-event-editor__hint-icon" />
                            <span>{{ whenHint }}</span>
                        </p>
                    </div>
                </section>

                <!-- Start Time Display in its own card again (Figma 1364:9048), after Date and Time: the line under the
                     header, then the radios, each with its line in brackets. The "?" beside the title keeps the help. -->
                <section class="fe-editor-card" data-field="start_display">
                    <header class="fe-editor-card__header">
                        <h2 class="fe-editor-card__title fe-event-editor__title-help">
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
                    </header>

                    <div class="fe-editor-card__body">
                        <p class="fe-editor-card__lead">{{ $t('How the event page shows the time until the start.') }}</p>

                        <el-radio-group
                            v-model="event.start_display"
                            class="fe-event-editor__checklist fe-event-editor__checklist--inline"
                            :aria-label="$t('Start Time Display')"
                        >
                            <el-radio
                                v-for="option in startDisplays"
                                :key="option.value"
                                :value="option.value"
                            >
                                <span class="fe-event-editor__checklist-title">{{ option.label }}</span>
                                <span class="fe-event-editor__checklist-hint">{{ $t('(%s)', option.hint.replace(/\.$/, '')) }}</span>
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

                <section class="fe-editor-card" data-field="venue_type">
                    <header class="fe-editor-card__header">
                        <h2 class="fe-editor-card__title">{{ $t('Location') }}</h2>
                    </header>

                    <div class="fe-editor-card__body">
                        <p class="fe-editor-card__lead">{{ $t('Where guests show up.') }}</p>

                        <!-- In person or online: two cards, the mark on the left, the radio on the right, as in the design. -->
                        <el-radio-group
                            v-model="event.venue_type"
                            class="fe-form__choices fe-event-editor__venue"
                            :aria-label="$t('Venue Type')"
                        >
                            <el-radio
                                v-for="option in venueTypes"
                                :key="option.value"
                                :value="option.value"
                                border
                            >
                                <span class="fe-event-editor__venue-icon" aria-hidden="true">
                                    <RiIcon :name="option.icon" />
                                </span>
                                <span class="fe-event-editor__venue-text">
                                    <span class="fe-form__choice-title">{{ option.label }}</span>
                                    <span class="fe-form__hint">{{ option.hint }}</span>
                                </span>
                            </el-radio>
                        </el-radio-group>

                        <template v-if="event.venue_type !== 'online'">
                            <el-radio-group
                                v-if="venues.length"
                                v-model="event.venue_source"
                                class="fe-event-editor__checklist fe-event-editor__checklist--inline fe-event-editor__venue-source"
                                :aria-label="$t('Venue')"
                            >
                                <el-radio value="saved">
                                    <span class="fe-event-editor__checklist-title">{{ $t('Saved Venue') }}</span>
                                </el-radio>
                                <el-radio value="new">
                                    <span class="fe-event-editor__checklist-title">{{ $t('New Venue') }}</span>
                                </el-radio>
                            </el-radio-group>

                            <VenueSelect
                                v-if="venueSource === 'saved'"
                                id="fe-event-venue-id"
                                v-model="event.venue_id"
                                :venues="venues"
                                data-field="venue_id"
                            />

                            <template v-else>
                                <div class="fe-event-editor__pair">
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
                                        >
                                            <template #prefix>
                                                <RiIcon name="building-line" class="fe-event-editor__field-icon" />
                                            </template>
                                        </el-input>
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
                                            :placeholder="$t('Street and number')"
                                        >
                                            <template #prefix>
                                                <RiIcon name="map-pin-line" class="fe-event-editor__field-icon" />
                                            </template>
                                        </el-input>
                                    </el-form-item>
                                </div>

                                <VenueAddressFields
                                    v-model:city="event.city"
                                    v-model:zip-code="event.zip_code"
                                    v-model:country="event.country"
                                    v-model:map-url="event.map_url"
                                    id-prefix="fe-event"
                                />
                            </template>
                        </template>

                        <el-form-item
                            v-if="event.venue_type !== 'offline'"
                            :label="$t('Meeting Link')"
                            for="fe-event-meeting-link"
                            required
                            data-field="online_meeting_url"
                        >
                            <el-input
                                id="fe-event-meeting-link"
                                v-model="event.online_meeting_url"
                                type="url"
                                placeholder="https://meet.example.com/standup"
                            >
                                <template #prefix>
                                    <RiIcon name="link" class="fe-event-editor__field-icon" />
                                </template>
                            </el-input>
                            <span class="fe-form__hint">
                                {{ $t('Only http and https links are accepted.') }}
                            </span>
                        </el-form-item>
                    </div>
                </section>

                <section class="fe-editor-card">
                    <header class="fe-editor-card__header">
                        <h2 class="fe-editor-card__title">{{ $t('Registration') }}</h2>
                    </header>

                    <div class="fe-editor-card__body">
                        <p class="fe-editor-card__lead">{{ $t('How people sign up. You can change this later.') }}</p>

                        <!-- RSVP, Open, None as three cards, each its mark at the top left and its radio at the top right,
                             as in the design. -->
                        <el-radio-group
                            v-model="event.entry_type"
                            class="fe-form__choices fe-event-editor__entry"
                            :aria-label="$t('Entry Type')"
                            data-field="entry_type"
                        >
                            <el-radio
                                v-for="option in entryChoices"
                                :key="option.value"
                                :value="option.value"
                                border
                            >
                                <span class="fe-event-editor__choice-icon" aria-hidden="true">
                                    <RiIcon :name="option.icon" />
                                </span>
                                <span class="fe-form__choice-title">{{ option.label }}</span>
                                <span class="fe-form__hint">{{ option.hint }}</span>
                            </el-radio>
                        </el-radio-group>

                        <!-- The count sits with the way guests join: only an RSVP or Open event has guests to count. -->
                        <div
                            v-if="['rsvp', 'open'].includes(event.entry_type)"
                            class="fe-event-editor__toggle"
                            data-field="show_guest_count"
                        >
                            <label class="fe-event-editor__toggle-text" for="fe-event-show-guest-count">
                                <span class="fe-event-editor__toggle-title">{{ $t('Show how many guests are going') }}</span>
                                <span class="fe-event-editor__toggle-hint">{{ $t('Guests see a count like "86 going".') }}</span>
                            </label>

                            <el-switch
                                id="fe-event-show-guest-count"
                                v-model="event.show_guest_count"
                                active-value="yes"
                                inactive-value="no"
                            />
                        </div>
                    </div>
                </section>

                <section class="fe-editor-card" data-field="status">
                    <header class="fe-editor-card__header">
                        <h2 class="fe-editor-card__title">{{ $t('Visibility') }}</h2>
                    </header>

                    <div class="fe-editor-card__body">
                        <p class="fe-editor-card__lead">{{ $t('A public page needs a Public or Unlisted event in a public calendar.') }}</p>

                        <!-- A list of radios as in the design (Figma 1364:8783): the radio, the name, its line in brackets. -->
                        <el-radio-group
                            v-model="event.status"
                            class="fe-event-editor__checklist fe-event-editor__checklist--inline"
                            :aria-label="$t('Visibility')"
                        >
                            <el-radio
                                v-for="option in statuses"
                                :key="option.value"
                                :value="option.value"
                            >
                                <span class="fe-event-editor__checklist-title">{{ option.label }}</span>
                                <span class="fe-event-editor__checklist-hint">{{ $t('(%s)', option.hint.replace(/\.$/, '')) }}</span>
                            </el-radio>
                        </el-radio-group>
                    </div>
                </section>

                <section v-if="['rsvp', 'open'].includes(event.entry_type)" class="fe-editor-card">
                    <header class="fe-editor-card__header">
                        <h2 class="fe-editor-card__title">{{ $t('Guest control') }}</h2>
                    </header>

                    <div class="fe-editor-card__body">
                        <p class="fe-editor-card__lead">{{ $t('Seats, spots left and the waitlist.') }}</p>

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
            </el-form>

            <!-- Leaving with unsaved changes: save them and go on, discard them and go on, or stay. Closing the dialog
                 any way (Cancel, Escape, the cross, outside) stays, the edits intact. -->
            <el-dialog
                v-model="leaveDialog"
                :title="$t('Unsaved Changes')"
                width="460px"
                append-to-body
                :close-on-click-modal="!saving"
                :close-on-press-escape="!saving"
                :show-close="!saving"
                @closed="pendingRoute = null"
            >
                <p class="fe-leave-dialog__text">
                    {{ $t('This event has changes that are not saved yet. Save them before you leave, or discard them.') }}
                </p>

                <template #footer>
                    <el-button :disabled="saving" @click="leaveDialog = false">
                        {{ $t('Cancel') }}
                    </el-button>

                    <el-button :disabled="saving" @click="discardAndLeave">
                        {{ $t('Discard Changes') }}
                    </el-button>

                    <el-button type="primary" :loading="saving" :disabled="saving" @click="saveAndLeave">
                        {{ $t('Save & Update') }}
                    </el-button>
                </template>
            </el-dialog>
        </div>
    </transition>
</template>

<script type="text/javascript">
    import dayjs from 'dayjs';
    import { h, markRaw } from 'vue';
    import { ElNotification } from 'element-plus';
    import { ArrowDown, Picture, QuestionFilled } from '@element-plus/icons-vue';
    import ActionPopover from '@/components/ActionPopover.vue';
    import RiIcon from '@/components/RiIcon.vue';
    import MarkdownEditor from '@/components/MarkdownEditor.vue';
    import ErrorState from '@/components/ErrorState.vue';
    import MediaPicker from '@/components/MediaPicker.vue';
    import StartDisplayPreview from '@/components/StartDisplayPreview.vue';
    import Skeleton from '@/components/Skeleton.vue';
    import VenueAddressFields from '@/components/VenueAddressFields.vue';
    import VenueSelect from '@/components/VenueSelect.vue';

    // Built once per page load: ~420 zones each need their own Intl formatter.
    let timezoneOptions = null;

    // The pickers' dates as in the design, "Thu, Dec 3, 2026"; the hint under the timezone drops the year. Times keep the
    // site's own format, since 12 or 24 hours is the site's choice.
    const PICKER_DATE = 'ddd, MMM D, YYYY';
    const HINT_DATE = 'ddd, MMM D';

    // The pickers' lead icons, from our Remix set so they match the rest of the form.
    const remixIcon = name => markRaw({ name: `FeRemix-${name}`, render: () => h(RiIcon, { name }) });
    const PICKER_ICONS = { date: remixIcon('calendar-line'), time: remixIcon('time-line') };

    export default {
        name: 'CreateOrUpdateEvent',
        components: {
            ActionPopover,
            ArrowDown,
            Picture,
            QuestionFilled,
            MarkdownEditor,
            ErrorState,
            MediaPicker,
            RiIcon,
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
                // The form as it was loaded (JSON of the save payload): the save bar shows while the form differs from it.
                savedPayload: null,
                // The form itself as it loaded, for Discard to put back.
                savedEvent: null,
                // A clone is unsaved from the start; discarding takes it back to the copy it began as.
                cloneDiscarded: false,
                // Bumped by Discard: the description editor reads its value once, so it is built afresh.
                editorKey: 0,
                // Leaving with unsaved changes: the dialog, where the admin was headed, and a pass for the one navigation
                // that follows a save or a discard.
                leaveDialog: false,
                pendingRoute: null,
                publicUrl: '',
                deleting: false,
                leaveApproved: false,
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
            // The entry types in the design's order, RSVP first, each with its mark. Labels and lines are the shared ones.
            entryChoices() {
                const icons = { rsvp: 'user-follow-line', open: 'door-open-line', none: 'eye-line' };
                const types = this.$entryTypes();

                return ['rsvp', 'open', 'none']
                    .map(value => types.find(type => type.value === value))
                    .filter(Boolean)
                    .map(type => ({ ...type, icon: icons[type.value] }));
            },
            // More Actions on the Edit page: Preview opens the event's page, Delete removes it after the usual confirm.
            moreActions() {
                return [
                    { label: this.$t('Preview'), action: () => this.previewEvent() },
                    { label: this.$t('Delete'), type: 'danger', action: () => this.promptDelete() },
                ];
            },
            // The saved event has a page to open: Public or Unlisted, in a public calendar (as the event page reads it).
            hasPublicPage() {
                const saved = this.savedEvent;
                const calendar = this.calendars.find(item => item.id === saved?.calendar_id);

                return !!saved && ['public', 'unlisted'].includes(saved.status) && calendar?.status === 'public';
            },
            pickerDateFormat() {
                return PICKER_DATE;
            },
            pickerIcons() {
                return PICKER_ICONS;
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
            // The save bar's button, one word as FluentCart's: Update, or Create for a new event.
            submitLabel() {
                return this.isEditing ? this.$t('Update') : this.$t('Create');
            },
            // The shortcut as the keyboard in hand writes it, shown ahead of the save label as FluentCart does.
            saveShortcut() {
                const platform = navigator.userAgentData?.platform || navigator.platform || navigator.userAgent || '';

                return /mac|iphone|ipad/i.test(platform) ? '⌘S' : 'Ctrl+S';
            },
            savingLabel() {
                return this.isEditing ? this.$t('Updating') : this.$t('Creating');
            },
            // The calendars and the event (when one is edited or cloned) are in, and the form is on screen.
            formReady() {
                return !this.loadingEvent && !this.loadingCalendars && !this.error && this.calendars.length > 0;
            },
            // A clone is a new, unsaved event from the start; otherwise the form has changes once it differs from how it loaded.
            hasChanges() {
                if (!this.formReady || this.savedPayload === null) {
                    return false;
                }

                if (!this.isEditing && this.cloneSourceSlug && !this.cloneDiscarded) {
                    return true;
                }

                return JSON.stringify(this.payload) !== this.savedPayload;
            },
            // Stays while a save is on its way, so the button showing its progress does not slide away.
            showSaveBar() {
                return this.hasChanges || this.saving;
            },
            payload() {
                return {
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
                    // The server keeps an old event's own details when they come back untouched.
                    venue_source: this.venueSource,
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
                };
            },
            statuses() {
                return this.$eventStatuses();
            },
            venueTypes() {
                return [
                    { value: 'offline', label: this.$t('In Person'), hint: this.$t('A venue and address'), icon: 'map-pin-line' },
                    { value: 'online', label: this.$t('Online'), hint: this.$t('A meeting link for guests'), icon: 'video-on-line' },
                    { value: 'hybrid', label: this.$t('Hybrid'), hint: this.$t('A venue and a meeting link'), icon: 'global-line' },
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
                        label: this.$t('Starts'),
                        dateKey: 'start_date',
                        timeKey: 'start_time',
                        dateLabel: this.$t('Start date'),
                        timeLabel: this.$t('Start time'),
                    },
                    {
                        key: 'end',
                        label: this.$t('Ends'),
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
                    label: this.timezoneLabel(zone),
                }));
            },
            defaultTimezone() {
                return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
            },
            // Under the timezone: the window on the site's clock when that reads differently (the event page shows
            // guests the same second line), then how long the event runs.
            whenHint() {
                const { start_date: startDate, start_time: startTime, end_date: endDate, end_time: endTime, timezone } = this.event;
                if (!startDate || !startTime || !endDate || !endTime || !this.isValidTimezone(timezone)) return '';

                const start = this.zonedInstant(startDate, startTime, timezone);
                const end = this.zonedInstant(endDate, endTime, timezone);
                const lasts = end > start ? this.$t('Lasts %s.', this.durationLabel(end - start)) : '';
                const site = window.fluentEventAdmin?.timezone;

                if (!this.isValidTimezone(site)) return lasts;

                const siteStart = this.wallClock(start, site);
                const siteEnd = this.wallClock(end, site);
                const sameClock = siteStart.format('YYYY-MM-DD HH:mm') === `${startDate} ${startTime}`
                    && siteEnd.format('YYYY-MM-DD HH:mm') === `${endDate} ${endTime}`;

                if (sameClock) return lasts;

                const range = siteStart.isSame(siteEnd, 'day')
                    ? `${siteStart.format(HINT_DATE)} · ${siteStart.format(this.timeFormat)} – ${siteEnd.format(this.timeFormat)}`
                    : `${siteStart.format(HINT_DATE)}, ${siteStart.format(this.timeFormat)} – ${siteEnd.format(HINT_DATE)}, ${siteEnd.format(this.timeFormat)}`;
                const differs = this.$t('Differs from your site\'s timezone, so guests also see %1$s (%2$s).', range, site);

                return lasts ? `${differs} ${lasts}` : differs;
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
                        this.publicUrl = response.public_url || '';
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
            // The wall clock of an instant in a timezone, as a plain dayjs date to format.
            wallClock(at, timezone) {
                const parts = new Intl.DateTimeFormat('en-US', {
                    timeZone: timezone,
                    hourCycle: 'h23',
                    year: 'numeric',
                    month: 'numeric',
                    day: 'numeric',
                    hour: 'numeric',
                    minute: 'numeric',
                }).formatToParts(new Date(at));
                const part = type => Number(parts.find(item => item.type === type)?.value);

                return dayjs(new Date(part('year'), part('month') - 1, part('day'), part('hour'), part('minute')));
            },
            // The instant a date and time read in a timezone: guess it as UTC, then correct by the zone's offset there,
            // twice so a guess across a DST change settles.
            zonedInstant(date, time, timezone) {
                const [year, month, day] = date.split('-').map(Number);
                const [hour, minute] = time.split(':').map(Number);
                const guess = Date.UTC(year, month - 1, day, hour, minute);
                const offsetAt = at => {
                    const wall = this.wallClock(at, timezone);
                    return Date.UTC(wall.year(), wall.month(), wall.date(), wall.hour(), wall.minute()) - at;
                };
                const first = guess - offsetAt(guess);

                return guess - offsetAt(first);
            },
            // "21 days", "2 h 30 min", "45 min".
            durationLabel(ms) {
                const minutes = Math.round(ms / 60000);
                const days = Math.floor(minutes / 1440);
                const hours = Math.floor((minutes % 1440) / 60);
                const rest = minutes % 60;

                return [
                    days && this.$_n('%d day', '%d days', days),
                    hours && this.$t('%d h', hours),
                    rest && this.$t('%d min', rest),
                ].filter(Boolean).join(' ');
            },
            // "America/New_York (ET, GMT−5)": the short name when the zone has one (Dhaka's is "Bangladesh Time", left out),
            // then the offset, with a true minus sign.
            timezoneLabel(timezone) {
                const name = this.zoneName(timezone, 'shortGeneric');
                const offset = this.zoneName(timezone, 'shortOffset').replace('-', '\u2212');
                const short = name && !/\s/.test(name) && !name.startsWith('GMT') ? `${name}, ` : '';

                return offset ? `${timezone} (${short}${offset})` : timezone;
            },
            zoneName(timezone, style) {
                try {
                    return new Intl.DateTimeFormat('en-US', { timeZone: timezone, timeZoneName: style })
                        .formatToParts(new Date())
                        .find(part => part.type === 'timeZoneName')?.value || '';
                } catch {
                    return '';
                }
            },
            // One save at a time: a second click, or Ctrl/Cmd+S, while one is on its way does nothing. Saved, as FluentCart's
            // Product Edit: a toast at the top, the page stays and reloads the stored values (a new event moves to its own
            // edit page, so the next save updates it). Asked for on the way out, it goes on to `next`. Failed, it stays with
            // the edits as they are.
            saveEvent(next = null) {
                if (this.saving) {
                    return;
                }

                this.$requestServer({
                    method: this.isEditing ? 'patch' : 'post',
                    path: this.isEditing ? `events/${this.eventId}` : 'events',
                    payload: this.payload,
                    loadingState: 'saving',
                    errorState: null,
                    errorNotify: true,
                    onSuccess: response => {
                        this.notifySaved(response.message);

                        if (next) {
                            this.leaveTo(next);
                            return;
                        }

                        this.markSaved();

                        if (!this.isEditing) {
                            this.leaveTo({ name: 'event_edit', params: { id: response.event.id } });
                            return;
                        }

                        this.refreshFromServer();
                    },
                    onError: () => {
                        this.leaveDialog = false;
                    },
                });
            },
            // The route guards' check: with unsaved changes the way out waits on the dialog; without, it is open.
            // The back arrow. With unsaved changes it asks first, before touching the history: a held Back can't be put back
            // on a WordPress page (it replaces the history state), so it would leave the app altogether. Saved or
            // discarded, the dialog then goes on to the page before, or the event (the events list for a new one).
            goBack() {
                const back = window.history.state?.back;
                const fallback = this.isEditing
                    ? { name: 'event_detail', params: { id: this.eventId } }
                    : { name: 'events' };

                if (this.hasChanges && !this.leaveApproved) {
                    this.pendingRoute = this.$router.resolve(back || fallback);
                    this.leaveDialog = true;
                    return;
                }

                this.$goBack(fallback);
            },
            previewEvent() {
                if (!this.hasPublicPage || !/^https?:/i.test(this.publicUrl)) {
                    this.$notifyError(this.$t('This event has no public page yet. Save it as Public or Unlisted, in a public calendar, to preview it.'));
                    return;
                }

                window.open(this.publicUrl, '_blank', 'noopener');
            },
            // The Danger Zone's delete: the same confirm and request; once gone, on to the events list.
            promptDelete() {
                const title = this.savedEvent?.title || '';

                this.$confirm(
                    this.$t('The event and all of its data — guests and settings — are removed for good and cannot be undone.'),
                    this.$t('Delete %s?', title),
                    {
                        type: 'warning',
                        confirmButtonText: this.$t('Delete'),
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
                    path: `events/${this.eventId}`,
                    loadingState: 'deleting',
                    errorState: null,
                    successNotify: true,
                    errorNotify: true,
                    onSuccess: () => {
                        this.leaveTo({ name: 'events' });
                    },
                });
            },
            confirmLeave(to) {
                if (this.leaveApproved || !this.hasChanges) {
                    return true;
                }

                this.pendingRoute = to;
                this.leaveDialog = true;
                this.keepAddress();

                return false;
            },
            // A held Back or Forward has already moved the address bar. The router puts it back itself when it can tell
            // how far it moved, but WordPress replaces the history state and a plain hash link sets none, so then it
            // cannot: once it has had its turn, a page whose address is still elsewhere has this one written back, as a
            // new entry, so the next Back asks again rather than slipping past.
            keepAddress() {
                setTimeout(() => {
                    const here = this.$route?.fullPath;
                    const history = this.$router?.options?.history;

                    if (here && history && decodeURI(window.location.hash.replace(/^#/, '')) !== here) {
                        history.push(here);
                    }
                }, 100);
            },
            // The one navigation a save or discard allows; the pass lapses once it settles, so a blocked one still guards.
            leaveTo(route) {
                this.leaveApproved = true;
                this.leaveDialog = false;
                Promise.resolve(this.$router.push(route)).finally(() => {
                    this.leaveApproved = false;
                });
            },
            saveAndLeave() {
                if (this.pendingRoute) {
                    this.saveEvent(this.pendingRoute.fullPath);
                }
            },
            discardAndLeave() {
                const route = this.pendingRoute;

                this.discardChanges();

                if (route) {
                    this.leaveTo(route.fullPath);
                }
            },
            // A reload, a closed tab or a link out of the app: only the browser's own warning can stop those.
            onBeforeUnload(event) {
                if (this.hasChanges && !this.leaveApproved) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            },
            // After an update the form is reloaded from the server, as FluentCart's Product Edit does (getProduct() after a
            // save), so it shows the values as stored. Quietly: no skeleton, and only while nothing has been typed since
            // the save, so a quick edit is never overwritten.
            refreshFromServer() {
                this.$requestServer({
                    path: `events/${this.eventId}`,
                    loadingState: null,
                    errorState: null,
                    onSuccess: response => {
                        if (this.hasChanges) {
                            return;
                        }

                        const description = this.event.description_md;

                        this.event = this.initForm(response.event);
                        this.publicUrl = response.public_url || this.publicUrl;

                        if (this.event.description_md !== description) {
                            this.editorKey += 1;
                        }

                        this.markSaved();
                    },
                });
            },
            // What is on the form is now what is stored: the bar goes, and Discard returns here.
            markSaved() {
                this.savedPayload = JSON.stringify(this.payload);
                this.savedEvent = JSON.parse(JSON.stringify(this.event));
                this.cloneDiscarded = true;
            },
            // FluentCart's save toast (Bits/common.js handleSuccess): a success notification at the top right for 2s, here
            // 20px under the top bar rather than over it.
            notifySaved(message) {
                const bar = document.querySelector('.fe-navbar')?.getBoundingClientRect().bottom || 0;

                ElNotification({
                    type: 'success',
                    title: this.$t('Success'),
                    message,
                    position: 'top-right',
                    offset: Math.max(bar, 0) + 20,
                    duration: 2000,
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
            // Puts the form back as it loaded: nothing is sent, and the stored event is untouched. A save on its way is
            // left to finish.
            discardChanges() {
                if (this.saving || !this.savedEvent) {
                    return;
                }

                this.event = JSON.parse(JSON.stringify(this.savedEvent));
                this.cloneDiscarded = true;
                this.editorKey += 1;
            },
            // FluentCart's Ctrl/Cmd+S: saves when there is something to save, and never opens the browser's Save Page.
            onSaveShortcut(event) {
                if (!(event.ctrlKey || event.metaKey) || event.shiftKey || event.altKey || (event.key || '').toLowerCase() !== 's') {
                    return;
                }

                event.preventDefault();

                if (this.hasChanges) {
                    this.saveEvent();
                }
            },
        },
        watch: {
            // Once everything has loaded (and a calendar has been picked for a new event), the form is the baseline.
            formReady(ready) {
                if (ready) {
                    this.$nextTick(() => {
                        this.savedPayload = JSON.stringify(this.payload);
                        this.savedEvent = JSON.parse(JSON.stringify(this.event));
                    });
                }
            },
        },
        mounted() {
            this.$changeTitle(this.pageTitle);
            this.loadForm();
            document.addEventListener('keydown', this.onSaveShortcut);
            window.addEventListener('beforeunload', this.onBeforeUnload);
        },
        beforeUnmount() {
            document.removeEventListener('keydown', this.onSaveShortcut);
            window.removeEventListener('beforeunload', this.onBeforeUnload);
        },
        // Every way out of the page (Back, Forward, a link, the breadcrumb, another event's edit form) asks first
        // while there are unsaved changes.
        beforeRouteLeave(to) {
            return this.confirmLeave(to);
        },
        beforeRouteUpdate(to) {
            return this.confirmLeave(to);
        },
    };
</script>
