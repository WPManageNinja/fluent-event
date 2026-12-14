<?php

namespace FluentEvent\Tests\Integration;

use FluentEvent\App\Models\Activity;
use FluentEvent\App\Services\ActivityService;
use FluentEvent\App\Services\Settings;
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
        $this->adminId = $this->createAdmin();
        $this->actAs($this->adminId);
    }

    private function logged()
    {
        ActivityService::flush();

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
}
