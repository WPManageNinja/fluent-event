<?php

namespace FluentEvent\App\Hooks\Handlers;

use FluentEvent\App\CPT\EventPost;
use FluentEvent\App\Models\Event;
use FluentEvent\App\Services\ActivityService;

/**
 * Turns the plugin's own hooks into activity rows. An update hook passes the record as it was
 * before the save, so the row holds only the fields that changed.
 */
class ActivityHandler
{
    // Snapshots taken on before_deleted, while the post and term still exist, for the deleted hook.
    protected $deleting = [];

    public function register()
    {
        add_action('fluent_event/event/created', [$this, 'eventCreated']);
        add_action('fluent_event/event/updated', [$this, 'eventUpdated'], 10, 2);
        // Before CleanupHandler (10) and the fcom bridge (5) remove the post and its links.
        add_action('fluent_event/event/before_deleted', [$this, 'eventDeleting'], 1);
        add_action('fluent_event/event/deleted', [$this, 'eventDeleted']);
        // A post deleted outside the plugin is gone, venue link and all, before its event's before_deleted.
        add_action('before_delete_post', [$this, 'eventPostDeleting'], 10, 2);

        add_action('fluent_event/calendar/created', [$this, 'calendarCreated']);
        add_action('fluent_event/calendar/updated', [$this, 'calendarUpdated'], 10, 2);
        add_action('fluent_event/calendar/before_deleted', [$this, 'calendarDeleting'], 1);
        add_action('fluent_event/calendar/deleted', [$this, 'calendarDeleted']);

        add_action('fluent_event/venue/created', [$this, 'venueCreated']);
        add_action('fluent_event/venue/updated', [$this, 'venueUpdated'], 10, 2);
        add_action('fluent_event/venue/before_deleted', [$this, 'venueDeleting'], 1);
        add_action('fluent_event/venue/deleted', [$this, 'venueDeleted']);

        add_action('fluent_event/guest/created', [$this, 'guestCreated']);
        add_action('fluent_event/guest/updated', [$this, 'guestUpdated'], 10, 3);
        add_action('fluent_event/guest/deleted', [$this, 'guestDeleted']);
        add_action('fluent_event/guest/bulk_updated', [$this, 'guestsBulkUpdated'], 10, 3);
        add_action('fluent_event/guest/bulk_deleted', [$this, 'guestsBulkDeleted'], 10, 2);

        add_action('fluent_event/settings/general_updated', [$this, 'generalSettingsUpdated'], 10, 2);
        add_action('fluent_event/settings/email_updated', [$this, 'emailSettingsUpdated'], 10, 2);
        add_action('fluent_event/settings/email_notifications_updated', [$this, 'emailNotificationsUpdated'], 10, 2);
    }

    public function eventCreated($event)
    {
        $snapshot = ActivityService::eventSnapshot($event);

        ActivityService::record('event', $event->id, 'created', [
            'source_id' => $event->calendar_id,
            'title'     => $snapshot['title'],
            'after'     => $snapshot,
        ]);
    }

    public function eventUpdated($event, $before = null)
    {
        $snapshot = ActivityService::eventSnapshot($event);

        if (!is_array($before)) {
            ActivityService::record('event', $event->id, 'updated', [
                'source_id' => $event->calendar_id,
                'title'     => $snapshot['title'],
            ]);

            return;
        }

        list($old, $new) = ActivityService::diff($before, $snapshot);

        // A move between calendars is its own row; the calendar it left is only in before_data.
        if (array_key_exists('calendar_id', $new)) {
            ActivityService::record('event', $event->id, 'calendar_changed', [
                'source_id' => $event->calendar_id,
                'title'     => $snapshot['title'],
                'before'    => ['calendar_id' => $old['calendar_id']],
                'after'     => ['calendar_id' => $new['calendar_id']],
            ]);

            unset($old['calendar_id'], $new['calendar_id']);
        }

        if (!$new) {
            return;
        }

        ActivityService::record('event', $event->id, 'updated', [
            'source_id' => $event->calendar_id,
            'title'     => $snapshot['title'],
            'before'    => $old,
            'after'     => $new,
        ]);
    }

    public function eventDeleting($event)
    {
        $this->deleting['event'][$event->id] ??= ActivityService::eventSnapshot($event);
    }

    public function eventPostDeleting($postId, $post)
    {
        if (!$post || $post->post_type !== EventPost::POST_TYPE) {
            return;
        }

        $event = Event::query()->where('post_id', $postId)->first();

        if ($event) {
            $this->eventDeleting($event);
        }
    }

    public function eventDeleted($event)
    {
        $snapshot = $this->pull('event', $event->id);

        ActivityService::record('event', $event->id, 'deleted', [
            'source_id' => $event->calendar_id,
            'title'     => $snapshot ? $snapshot['title'] : null,
            'before'    => $snapshot,
        ]);
    }

    public function calendarCreated($calendar)
    {
        ActivityService::record('calendar', $calendar->id, 'created', [
            'title' => $calendar->title,
            'after' => ActivityService::calendarSnapshot($calendar),
        ]);
    }

    public function calendarUpdated($calendar, $before = null)
    {
        $this->recordUpdate('calendar', $calendar->id, $calendar->title, $before, ActivityService::calendarSnapshot($calendar));
    }

    public function calendarDeleting($calendar)
    {
        $this->deleting['calendar'][$calendar->id] = ActivityService::calendarSnapshot($calendar);
    }

    public function calendarDeleted($calendar)
    {
        ActivityService::record('calendar', $calendar->id, 'deleted', [
            'title'  => $calendar->title,
            'before' => $this->pull('calendar', $calendar->id),
        ]);
    }

    public function venueCreated($venue)
    {
        $snapshot = ActivityService::venueSnapshot($venue);

        ActivityService::record('venue', $venue->term_id, 'created', [
            'title' => $snapshot['name'],
            'after' => $snapshot,
        ]);
    }

    public function venueUpdated($venue, $before = null)
    {
        $snapshot = ActivityService::venueSnapshot($venue);

        $this->recordUpdate('venue', $venue->term_id, $snapshot['name'], $before, $snapshot);
    }

    public function venueDeleting($venue)
    {
        $this->deleting['venue'][$venue->term_id] = ActivityService::venueSnapshot($venue);
    }

    public function venueDeleted($venue)
    {
        $snapshot = $this->pull('venue', $venue->term_id);

        ActivityService::record('venue', $venue->term_id, 'deleted', [
            'title'  => $snapshot ? $snapshot['name'] : $venue->name,
            'before' => $snapshot,
        ]);
    }

    public function guestCreated($guest)
    {
        $snapshot = ActivityService::guestSnapshot($guest);

        $this->recordGuest($guest, $this->bySelf() ? $this->selfAction($guest, null) : 'created', [
            'after' => $snapshot,
        ]);
    }

    public function guestUpdated($guest, $previousStatus = null, $before = null)
    {
        if ($this->bySelf()) {
            $this->recordGuest($guest, $this->selfAction($guest, $previousStatus), [
                'before' => ['status' => $previousStatus],
                'after'  => ['status' => $guest->status],
            ]);

            return;
        }

        list($old, $new) = ActivityService::diff((array) $before, ActivityService::guestSnapshot($guest));

        if (!$new) {
            return;
        }

        $this->recordGuest($guest, array_keys($new) === ['status'] ? 'status_changed' : 'updated', [
            'before' => $old,
            'after'  => $new,
        ]);
    }

    public function guestDeleted($guest)
    {
        $this->recordGuest($guest, 'deleted', ['before' => ActivityService::guestSnapshot($guest)]);
    }

    public function guestsBulkUpdated($event, $guests, $previousStatuses)
    {
        foreach ($guests as $guest) {
            $this->recordGuest($guest, 'bulk_updated', [
                'before' => ['status' => $previousStatuses[$guest->id] ?? null],
                'after'  => ['status' => $guest->status],
            ]);
        }
    }

    public function guestsBulkDeleted($event, $guests)
    {
        // The event's own deleted row covers the guests it takes with it.
        if (doing_action('fluent_event/event/before_deleted')) {
            return;
        }

        foreach ($guests as $guest) {
            $this->recordGuest($guest, 'bulk_deleted', ['before' => ActivityService::guestSnapshot($guest)]);
        }
    }

    public function generalSettingsUpdated($settings, $before = [])
    {
        $this->settingsUpdated('general', $settings, $before);
    }

    public function emailSettingsUpdated($settings, $before = [])
    {
        $this->settingsUpdated('email', $settings, $before);
    }

    public function emailNotificationsUpdated($settings, $before = [])
    {
        $this->settingsUpdated('email_notifications', $settings, $before);
    }

    protected function settingsUpdated($group, $settings, $before)
    {
        list($old, $new) = ActivityService::diff((array) $before, (array) $settings);

        if (!$new) {
            return;
        }

        ActivityService::record('settings', null, $group . '/updated', [
            'before' => $old,
            'after'  => $new,
        ]);
    }

    // A guest answering for themselves, on the public page or in the community portal.
    protected function bySelf()
    {
        return in_array(ActivityService::channel(), ['public', 'portal', 'fcom'], true);
    }

    protected function selfAction($guest, $previousStatus)
    {
        if ($guest->status === 'waitlisted') {
            return 'waitlisted';
        }

        if ($guest->status === 'not_going') {
            return 'left';
        }

        if ($previousStatus === 'not_going') {
            return 'rejoined';
        }

        $event = Event::query()->find($guest->event_id);
        $entryType = $event ? ((array) $event->meta)['entry_type'] ?? '' : '';

        return $entryType === 'rsvp' ? 'rsvp_going' : 'registered';
    }

    protected function recordGuest($guest, $verb, array $data)
    {
        ActivityService::record('guest', $guest->id, $verb, array_merge([
            'source_id'  => $guest->event_id,
            'title'      => $guest->name,
            // A visitor has no account; the row names them by the name they gave.
            'actor_name' => $guest->name,
        ], $data));
    }

    protected function recordUpdate($type, $id, $title, $before, array $after)
    {
        $data = ['title' => $title];

        if (is_array($before)) {
            list($data['before'], $data['after']) = ActivityService::diff($before, $after);

            if (!$data['after']) {
                return;
            }
        }

        ActivityService::record($type, $id, 'updated', $data);
    }

    protected function pull($type, $id)
    {
        $snapshot = $this->deleting[$type][$id] ?? null;
        unset($this->deleting[$type][$id]);

        return $snapshot;
    }
}
