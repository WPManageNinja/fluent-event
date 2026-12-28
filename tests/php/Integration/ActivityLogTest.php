<?php

namespace FluentEvent\Tests\Integration;

use FluentEvent\App\Models\Activity;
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
        $event = $this->createEvent([], ['description_md' => str_repeat('A long description. ', 12)]);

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
