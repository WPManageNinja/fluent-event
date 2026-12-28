<?php

namespace FluentEvent\Tests\Integration;

use FluentEvent\App\Models\Activity;
use FluentEvent\App\Models\Guest;
use FluentEvent\App\Models\Meta;
use FluentEvent\App\Services\ActivityService;
use FluentEvent\App\Services\Settings;
use FluentEvent\Modules\FluentCommunity\CommunityEvents;
use FluentEvent\Modules\FluentCommunity\FeedHandler;
use FluentEvent\Modules\FluentCommunity\SpaceHandler;
use FluentEvent\App\Services\CalendarService;
use FluentEvent\Tests\IntegrationTestCase;

class ActivityLogTest extends IntegrationTestCase
{
    private $adminId;

    // Rows from before the test; the site's own log may hold some.
    private $lastId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lastId = (int) Activity::query()->max('id');
        // A request's channel is static; one test's must not reach the next.
        ActivityService::setChannel(null);
        $this->adminId = $this->createAdmin();
        $this->actAs($this->adminId);
    }

    private function logged()
    {
        return Activity::query()->where('id', '>', $this->lastId)->orderBy('id')->get()->all();
    }

    public function test_an_event_update_logs_only_what_changed_and_a_calendar_move_on_its_own_row()
    {
        $event = $this->createEvent();
        $calendar = $this->createCalendar();
        $previousCalendarId = (int) $event->calendar_id;

        $response = $this->rest('PATCH', "events/{$event->id}", $this->eventPayload($event, [
            'title'       => 'Renamed',
            'calendar_id' => $calendar->id,
        ]));
        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));

        $rows = $this->logged();
        $this->assertSame(['event/calendar_changed', 'event/updated'], array_map(function ($row) {
            return $row->action;
        }, $rows));

        list($moved, $updated) = $rows;
        $this->assertSame((int) $event->id, $updated->object_id);
        $this->assertSame((int) $calendar->id, $updated->source_id);
        $this->assertSame($this->adminId, $updated->actor_id);
        $this->assertSame('admin', $updated->channel);
        $this->assertSame('Renamed', $updated->title);
        $this->assertSame('Integration event', $updated->before_data['title']);
        $this->assertSame('Renamed', $updated->after_data['title']);
        $this->assertArrayNotHasKey('calendar_id', $updated->after_data);

        $this->assertSame(['calendar_id' => $previousCalendarId], $moved->before_data);
        $this->assertSame(['calendar_id' => (int) $calendar->id], $moved->after_data);
    }

    public function test_a_save_that_changes_nothing_logs_nothing()
    {
        $calendar = $this->createCalendar();

        $response = $this->rest('PATCH', "calendars/{$calendar->id}", [
            'title'       => $calendar->title,
            'slug'        => $calendar->slug,
            'status'      => $calendar->status,
            'theme_color' => $calendar->meta['theme_color'],
        ]);
        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));

        $this->assertSame([], $this->logged());
    }

    public function test_a_deleted_event_keeps_its_title_and_last_values()
    {
        $event = $this->createEvent(['title' => 'Going away']);

        $this->assertSame(200, $this->rest('DELETE', "events/{$event->id}")['status']);

        $rows = $this->logged();
        $this->assertCount(1, $rows);
        $this->assertSame('event/deleted', $rows[0]->action);
        $this->assertSame('Going away', $rows[0]->title);
        $this->assertSame('Going away', $rows[0]->before_data['title']);
        $this->assertNull($rows[0]->after_data);
    }

    public function test_a_settings_save_logs_the_group_and_flags_long_text()
    {
        $before = Settings::get(Settings::EMAIL);

        do_action('fluent_event/settings/email_updated', array_merge($before, [
            'from_name'    => 'Changed sender',
            'email_footer' => str_repeat('A long footer. ', 20),
        ]), $before);

        $rows = $this->logged();
        $this->assertCount(1, $rows);
        $this->assertSame('settings/email/updated', $rows[0]->action);
        $this->assertNull($rows[0]->object_id);
        $this->assertSame('Changed sender', $rows[0]->after_data['from_name']);
        $this->assertTrue($rows[0]->after_data['email_footer']);
    }

    private function actions(array $rows)
    {
        return array_map(function ($row) {
            return $row->action;
        }, $rows);
    }

    public function test_a_visitor_registering_and_coming_back_is_logged_by_their_own_name()
    {
        $this->createPublicPages();
        $this->actAs(0);
        $event = $this->createEvent([], ['entry_type' => 'open']);
        $nonce = wp_create_nonce('fevent_portal_register_' . $event->id);

        $response = $this->rest('POST', "portal/events/{$event->id}/register-guest", [
            'name' => 'Walk-in Visitor', 'email' => 'visitor@example.test', 'nonce' => $nonce,
        ]);
        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));

        $guest = Guest::query()->where('event_id', $event->id)->first();
        $guest->fill(['status' => 'not_going'])->save();

        $this->rest('POST', "portal/events/{$event->id}/register-guest", [
            'name' => 'Walk-in Visitor', 'email' => 'visitor@example.test', 'nonce' => $nonce,
        ]);

        $rows = $this->logged();
        $this->assertSame(['guest/registered', 'guest/rejoined'], $this->actions($rows));
        $this->assertSame((int) $guest->id, $rows[0]->object_id);
        $this->assertSame((int) $event->id, $rows[0]->source_id);
        $this->assertNull($rows[0]->actor_id);
        $this->assertSame('Walk-in Visitor', $rows[0]->actor_name);
        $this->assertSame('public', $rows[0]->channel);
        $this->assertSame(['status' => 'not_going'], $rows[1]->before_data);
    }

    public function test_a_visitor_with_a_long_valid_name_is_logged_in_full()
    {
        $this->createPublicPages();
        $this->actAs(0);
        $event = $this->createEvent([], ['entry_type' => 'open']);
        $name = str_repeat('b', 255);

        $response = $this->rest('POST', "portal/events/{$event->id}/register-guest", [
            'name' => $name, 'email' => 'long@example.test', 'nonce' => wp_create_nonce('fevent_portal_register_' . $event->id),
        ]);
        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));

        $row = $this->logged()[0];
        $this->assertSame($name, $row->actor_name);
        $this->assertSame($name, $row->title);
    }

    public function test_a_visitor_named_zero_is_logged_by_that_name()
    {
        $this->createPublicPages();
        $this->actAs(0);
        $event = $this->createEvent([], ['entry_type' => 'open']);

        $response = $this->rest('POST', "portal/events/{$event->id}/register-guest", [
            'name' => '0', 'email' => 'zero@example.test', 'nonce' => wp_create_nonce('fevent_portal_register_' . $event->id),
        ]);
        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));

        $this->assertSame('0', $this->logged()[0]->actor_name);
    }

    public function test_a_returning_visitor_is_saved_and_logged_under_the_name_they_give()
    {
        $this->createPublicPages();
        $this->actAs(0);
        $event = $this->createEvent([], ['entry_type' => 'open']);
        $nonce = wp_create_nonce('fevent_portal_register_' . $event->id);

        $this->rest('POST', "portal/events/{$event->id}/register-guest", [
            'name' => 'Walk-in Visitor', 'email' => 'visitor@example.test', 'nonce' => $nonce,
        ]);
        $guest = Guest::query()->where('event_id', $event->id)->first();
        $guest->fill(['status' => 'not_going'])->save();

        $response = $this->rest('POST', "portal/events/{$event->id}/register-guest", [
            'name' => 'Renamed Visitor', 'email' => 'visitor@example.test', 'nonce' => $nonce,
        ]);
        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));

        $this->assertSame('Renamed Visitor', Guest::query()->find($guest->id)->name);
        $rows = $this->logged();
        $this->assertSame('guest/rejoined', $rows[1]->action);
        $this->assertSame('Renamed Visitor', $rows[1]->actor_name);
    }

    public function test_an_admin_status_change_and_edit_are_told_apart()
    {
        $event = $this->createEvent();
        $guest = $this->createGuest($event, ['name' => 'Ada']);

        $this->assertSame(200, $this->rest('PATCH', "events/{$event->id}/guests/{$guest->id}", ['status' => 'cancelled'])['status']);
        $this->assertSame(200, $this->rest('PATCH', "events/{$event->id}/guests/{$guest->id}", ['name' => 'Ada L'])['status']);

        $rows = $this->logged();
        $this->assertSame(['guest/status_changed', 'guest/updated'], $this->actions($rows));
        $this->assertSame(['status' => 'cancelled'], $rows[0]->after_data);
        $this->assertSame(['name' => 'Ada L'], $rows[1]->after_data);
        $this->assertSame($this->adminId, $rows[1]->actor_id);
        $this->assertSame('admin', $rows[1]->channel);
    }

    public function test_a_guest_renamed_to_a_long_valid_name_logs_the_name()
    {
        $event = $this->createEvent();
        $guest = $this->createGuest($event, ['name' => 'Ada']);
        $name = str_repeat('a', 255);

        $this->assertSame(200, $this->rest('PATCH', "events/{$event->id}/guests/{$guest->id}", ['name' => $name])['status']);
        $this->assertSame(422, $this->rest('PATCH', "events/{$event->id}/guests/{$guest->id}", ['name' => $name . 'a'])['status']);

        $this->assertSame(['name' => $name], $this->logged()[0]->after_data);
    }

    public function test_a_deleted_event_logs_itself_not_each_guest()
    {
        $event = $this->createEvent();
        $this->createGuest($event);
        $this->createGuest($event);

        $this->assertSame(200, $this->rest('DELETE', "events/{$event->id}")['status']);

        $this->assertSame(['event/deleted'], $this->actions($this->logged()));
    }

    public function test_the_activity_api_marks_gone_items_and_names_a_guests_event()
    {
        $event = $this->createEvent();
        $guest = $this->createGuest($event, ['name' => 'Ada']);

        ActivityService::record('guest', $guest->id, 'updated', ['source_id' => $event->id, 'title' => 'Ada']);
        ActivityService::record('guest', 999999, 'deleted', ['source_id' => 999998, 'title' => 'Gone']);
        ActivityService::record('settings', null, 'general/updated', []);

        $rows = $this->rest('GET', 'activities', ['per_page' => 3])['data']['activities']['data'];
        $byTitle = array_column($rows, null, 'title');

        $this->assertTrue($byTitle['Ada']['object_exists']);
        $this->assertSame($event->title, $byTitle['Ada']['source_title']);
        $this->assertFalse($byTitle['Gone']['object_exists']);
        $this->assertNull($byTitle['Gone']['source_title']);
        $this->assertTrue($byTitle['']['object_exists']);
    }

    public function test_one_activity_names_the_calendars_and_venues_it_logged_by_id()
    {
        $event = $this->createEvent();
        $from = (int) $event->calendar_id;
        $to = $this->createCalendar();
        $venue = $this->rest('POST', 'venues', ['name' => 'Bar & Grill', 'address' => '1 High Street'])['data']['venue'];

        $response = $this->rest('PATCH', "events/{$event->id}", $this->eventPayload($event, [
            'calendar_id' => $to->id,
            'venue_type'  => 'offline',
            'venue_id'    => $venue['id'],
        ]));
        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));

        list(, $moved, $updated) = $this->logged();

        $names = $this->rest('GET', "activities/{$moved->id}")['data']['activity']['names'];
        $this->assertSame([$from, (int) $to->id], array_keys($names['calendar_id']));
        $this->assertSame($to->title, $names['calendar_id'][$to->id]);

        $names = $this->rest('GET', "activities/{$updated->id}")['data']['activity']['names'];
        $this->assertSame([$venue['id'] => 'Bar & Grill'], $names['venue_id']);
        $this->assertSame([], $names['calendar_id']);
    }

    public function test_the_activity_api_filters_an_event_with_its_guests_and_pages()
    {
        $event = $this->createEvent();
        $other = $this->createEvent();
        $guest = $this->createGuest($event, ['name' => 'Ada']);

        foreach ([['event', $event->id, null], ['guest', $guest->id, $event->id], ['event', $other->id, null], ['event', $event->id, null]] as $i => [$type, $id, $source]) {
            ActivityService::record($type, $id, 'updated', ['source_id' => $source, 'title' => 'Row ' . $i]);
        }

        $response = $this->rest('GET', 'activities', [
            'object_type' => 'event', 'object_id' => $event->id, 'include_guests' => 1, 'per_page' => 2,
        ]);
        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));
        $this->assertSame(['Row 3', 'Row 1'], array_column($response['data']['activities']['data'], 'title'));
        $this->assertSame(3, (int) $response['data']['activities']['total']);

        $next = $this->rest('GET', 'activities', [
            'object_type' => 'event', 'object_id' => $event->id, 'include_guests' => 1, 'per_page' => 2, 'page' => 2,
        ]);
        $this->assertSame(['Row 0'], array_column($next['data']['activities']['data'], 'title'));

        $without = $this->rest('GET', 'activities', ['object_type' => 'event', 'object_id' => $event->id]);
        $this->assertSame(['Row 3', 'Row 0'], array_column($without['data']['activities']['data'], 'title'));

        $searched = $this->rest('GET', 'activities', ['search' => 'Row 2', 'object_type' => 'event', 'object_id' => $other->id]);
        $this->assertSame(['Row 2'], array_column($searched['data']['activities']['data'], 'title'));

        $this->assertSame(422, $this->rest('GET', 'activities', ['channel' => 'email'])['status']);
        $this->assertSame(200, $this->rest('GET', 'activities', ['from' => '14/12/2026'])['status']);
        $this->assertSame([], $this->rest('GET', 'activities', ['from' => wp_date('Y-m-d', strtotime('+1 day'))])['data']['activities']['data']);
    }

    public function test_a_search_finds_names_however_their_source_escaped_them()
    {
        // Every form a source may hand over: raw (event, venue), sanitize_text_field (calendar, guest), fully escaped.
        $names = ['Seats < 10 & up', 'Tom & Jerry < 3', "Bob's < 5 \"x\""];
        foreach ($names as $i => $name) {
            foreach ([$name, sanitize_text_field($name), esc_html($name)] as $stored) {
                ActivityService::record('calendar', 999001 + $i, 'updated', ['title' => $stored, 'actor_name' => $stored]);
            }
        }

        foreach ($names as $i => $name) {
            $response = $this->rest('GET', 'activities', ['search' => $name, 'object_type' => 'calendar', 'object_id' => 999001 + $i]);

            $this->assertSame(200, $response['status'], wp_json_encode($response['data']));
            $this->assertSame([$name, $name, $name], array_column($response['data']['activities']['data'], 'title'), $name);
        }

        // Tag-shaped text is searched as typed: never stripped to nothing, never narrowed to its last word.
        ActivityService::record('calendar', 999009, 'updated', ['title' => '<3> Party']);
        ActivityService::record('calendar', 999009, 'updated', ['title' => 'Party time']);

        foreach (['<3>', '<3> Party'] as $search) {
            $tagged = $this->rest('GET', 'activities', ['search' => $search, 'object_type' => 'calendar', 'object_id' => 999009]);
            $this->assertSame(['<3> Party'], array_column($tagged['data']['activities']['data'], 'title'), $search);
        }
    }

    public function test_a_search_with_a_literal_entity_code_finds_the_name()
    {
        // The log stores "Rock & Roll" for this name, so the term must go through the same decoding.
        ActivityService::record('calendar', 999010, 'updated', ['title' => 'Rock &amp; Roll']);
        ActivityService::record('calendar', 999010, 'updated', ['title' => 'Jazz Night']);

        foreach (['Rock &amp; Roll', 'Rock & Roll'] as $search) {
            $response = $this->rest('GET', 'activities', ['search' => $search, 'object_type' => 'calendar', 'object_id' => 999010]);

            $this->assertSame(200, $response['status'], wp_json_encode($response['data']));
            $this->assertSame(['Rock & Roll'], array_column($response['data']['activities']['data'], 'title'), $search);
        }
    }

    public function test_a_request_cannot_choose_the_channel_of_an_admin_edit()
    {
        $event = $this->createEvent();

        $response = $this->rest('PATCH', "events/{$event->id}", $this->eventPayload($event, [
            'title'   => 'Edited through the API',
            'channel' => 'fcom',
        ]));
        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));

        $rows = $this->logged();
        $this->assertSame('event/updated', $rows[0]->action);
        $this->assertSame('admin', $rows[0]->channel);
    }

    public function test_a_created_and_deleted_event_flags_a_long_description()
    {
        $event = $this->createEvent([], ['description_md' => str_repeat('A long description. ', 20)]);

        do_action('fluent_event/event/created', $event);
        $this->assertSame(200, $this->rest('DELETE', "events/{$event->id}")['status']);

        list($created, $deleted) = $this->logged();
        $this->assertTrue($created->after_data['description_md']);
        $this->assertTrue($deleted->before_data['description_md']);
    }

    public function test_an_event_post_deleted_outside_the_plugin_keeps_its_title()
    {
        $event = $this->createEvent(['title' => 'Deleted by WP-CLI']);

        wp_delete_post($event->post_id, true);

        $rows = $this->logged();
        $this->assertCount(1, $rows);
        $this->assertSame('event/deleted', $rows[0]->action);
        $this->assertSame('Deleted by WP-CLI', $rows[0]->title);
        $this->assertSame('Deleted by WP-CLI', $rows[0]->before_data['title']);
    }

    public function test_a_calendar_title_is_logged_as_entered_not_escaped()
    {
        $calendar = $this->createCalendar();

        $response = $this->rest('PATCH', "calendars/{$calendar->id}", [
            'title'       => 'Seats < 10 & up',
            'slug'        => $calendar->slug,
            'status'      => $calendar->status,
            'theme_color' => $calendar->meta['theme_color'],
        ]);
        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));

        $this->assertSame('Seats < 10 & up', $this->logged()[0]->after_data['title']);
    }

    public function test_names_are_logged_as_plain_text_however_their_source_escaped_them()
    {
        // Every form a source may hand over: raw (event, venue), sanitize_text_field (calendar, guest), fully escaped.
        $name = "Tom & Jerry's < 3";
        foreach ([$name, sanitize_text_field($name), esc_html($name)] as $stored) {
            ActivityService::record('calendar', 999001, 'updated', ['title' => $stored, 'actor_name' => $stored]);
        }

        // Logged out, so the row takes the given actor_name.
        wp_set_current_user(0);
        ActivityService::record('calendar', 999001, 'updated', ['actor_name' => sanitize_text_field($name)]);

        $rows = $this->logged();
        $this->assertSame([$name, $name, $name, null], array_map(function ($row) {
            return $row->title;
        }, $rows));
        $this->assertSame($name, $rows[3]->actor_name);
    }

    public function test_deleting_the_post_of_a_draft_event_logs_the_unlink()
    {
        $event = $this->createEvent(['status' => 'draft']);
        Meta::create([
            'object_type' => Meta::OBJECT_TYPE_EVENT,
            'object_id'   => $event->id,
            'meta_key'    => CommunityEvents::FEED_META_KEY,
            'value'       => 987654,
        ]);

        (new FeedHandler())->parkEvent((object) ['id' => 987654, 'meta' => ['event_id' => $event->id]]);

        $rows = $this->logged();
        $this->assertCount(1, $rows);
        $this->assertSame('event/updated', $rows[0]->action);
        $this->assertSame('fcom', $rows[0]->channel);
        $this->assertSame(['community_post_id' => 987654], $rows[0]->before_data);
        $this->assertSame(['community_post_id' => null], $rows[0]->after_data);
    }

    public function test_a_venue_title_is_logged_as_entered_not_escaped()
    {
        $response = $this->rest('POST', 'venues', ['name' => 'Bar & Grill', 'address' => '1 High Street']);
        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));

        $row = $this->logged()[0];
        $this->assertSame('venue/created', $row->action);
        $this->assertSame('Bar & Grill', $row->title);
    }

    public function test_deleting_a_space_logs_the_unlink_of_its_draft_events()
    {
        $calendar = $this->createCalendar(['meta' => [CalendarService::SPACE_META_KEY => 987650]]);
        $event = $this->createEvent(['calendar_id' => $calendar->id, 'status' => 'draft']);
        Meta::create([
            'object_type' => Meta::OBJECT_TYPE_EVENT,
            'object_id'   => $event->id,
            'meta_key'    => CommunityEvents::FEED_META_KEY,
            'value'       => 987651,
        ]);

        (new SpaceHandler())->parkCalendar((object) ['id' => 987650]);

        $rows = array_values(array_filter($this->logged(), function ($row) {
            return $row->object_type === 'event';
        }));
        $this->assertCount(1, $rows);
        $this->assertSame(['community_post_id' => 987651], $rows[0]->before_data);
        $this->assertSame(['community_post_id' => null], $rows[0]->after_data);
    }
}
