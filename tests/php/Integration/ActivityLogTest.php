<?php

namespace FluentEvent\Tests\Integration;

use FluentEvent\App\Models\Activity;
use FluentEvent\App\Models\Guest;
use FluentEvent\App\Services\ActivityService;
use FluentEvent\Facade\DB;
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
        wp_get_current_user()->display_name = 'Boss';
    }

    private function logged()
    {
        return Activity::query()->where('id', '>', $this->lastId)->orderBy('id')->get()->all();
    }

    private function texts()
    {
        return array_map(function ($row) {
            return [$row->action, $row->title, $row->description];
        }, $this->logged());
    }

    private function registerVisitor($event, $name, $email = 'visitor@example.test')
    {
        // Each call is its own request, so the last one's channel must not carry over.
        ActivityService::setChannel(null);

        $response = $this->rest('POST', "portal/events/{$event->id}/register-guest", [
            'name' => $name, 'email' => $email, 'nonce' => wp_create_nonce('fevent_portal_register_' . $event->id),
        ]);
        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));
    }

    public function test_a_visitor_registering_and_coming_back_is_logged_by_name()
    {
        $this->createPublicPages();
        $this->actAs(0);
        $event = $this->createEvent(['title' => 'Launch'], ['entry_type' => 'open']);

        $this->registerVisitor($event, 'Jane');
        $guest = Guest::query()->where('event_id', $event->id)->first();
        $guest->fill(['status' => 'not_going'])->save();
        $this->registerVisitor($event, 'Jane D');

        $this->assertSame([
            ['guest/registered', 'Registered', 'Jane (visitor) registered for Launch'],
            ['guest/rejoined', 'Going again', 'Jane (visitor) is going to Launch again'],
        ], $this->texts());

        $row = $this->logged()[0];
        $this->assertSame((int) $guest->id, $row->object_id);
        $this->assertSame((int) $event->id, $row->parent_id);
        $this->assertNull($row->actor_id);
        $this->assertSame('public', $row->channel);
        $this->assertNotEmpty($row->created_at);
    }

    public function test_a_visitor_on_a_full_event_is_logged_as_joining_the_waitlist()
    {
        $this->createPublicPages();
        $this->actAs(0);
        $event = $this->createEvent(['title' => 'Launch'], ['entry_type' => 'open', 'capacity' => 1, 'waitlist' => 'yes']);
        $this->createGuest($event);

        $this->registerVisitor($event, 'Jane');

        $this->assertSame([
            ['guest/waitlisted', 'Joined the waitlist', 'Jane (visitor) joined the waitlist for Launch'],
        ], $this->texts());
    }

    public function test_a_signed_in_person_registering_someone_else_is_named()
    {
        $this->createPublicPages();
        $event = $this->createEvent(['title' => 'Launch'], ['entry_type' => 'open']);

        $this->registerVisitor($event, 'Jane');

        $this->assertSame([['guest/registered', 'Registered', 'Boss registered Jane for Launch']], $this->texts());
        $this->assertSame($this->adminId, $this->logged()[0]->actor_id);
    }

    public function test_a_member_rsvp_is_logged_going_then_not_going()
    {
        $event = $this->createEvent(['title' => 'Launch'], ['entry_type' => 'rsvp']);
        $guest = $this->createGuest($event, ['name' => 'Boss', 'user_id' => $this->adminId]);
        ActivityService::setChannel('fcom');

        do_action('fluent_event/guest/created', $guest);
        $guest->fill(['status' => 'not_going'])->save();
        do_action('fluent_event/guest/updated', $guest, 'going');

        $this->assertSame([
            ['guest/rsvp_going', 'Going', 'Boss is going to Launch'],
            ['guest/left', 'Not going', 'Boss is not going to Launch'],
        ], $this->texts());
    }

    public function test_an_admin_adding_and_editing_a_guest_is_logged_and_an_empty_save_is_not()
    {
        $event = $this->createEvent(['title' => 'Launch']);

        $this->assertSame(200, $this->rest('POST', "events/{$event->id}/guests", ['name' => 'Ada', 'email' => 'ada@example.test'])['status']);
        $guest = Guest::query()->where('event_id', $event->id)->first();
        $url = "events/{$event->id}/guests/{$guest->id}";

        foreach ([
            ['name' => 'Ada', 'email' => 'ada@example.test', 'status' => 'going'],
            ['status' => 'checked_in'],
            ['name' => 'Ada L', 'email' => 'l@example.test'],
            ['name' => 'Ada B', 'status' => 'cancelled'],
        ] as $data) {
            $response = $this->rest('PATCH', $url, $data);
            $this->assertSame(200, $response['status'], wp_json_encode($response['data']));
        }

        $this->assertSame([
            ['guest/created', 'Added by an admin', 'Boss added Ada to Launch as Going'],
            ['guest/status_changed', 'Marked as Checked In', "Boss changed Ada's status from Going to Checked In"],
            ['guest/updated', 'Details updated', "Boss changed Ada L's name and email"],
            ['guest/updated', 'Details updated', "Boss changed Ada B's name and changed the status from Checked In to Cancelled"],
        ], $this->texts());
        $this->assertSame('admin', $this->logged()[0]->channel);
    }

    public function test_a_bulk_status_change_logs_each_changed_guest()
    {
        $event = $this->createEvent();
        $ada = $this->createGuest($event, ['name' => 'Ada']);
        $bob = $this->createGuest($event, ['name' => 'Bob', 'status' => 'cancelled']);

        $response = $this->rest('POST', "events/{$event->id}/guests/bulk-action", [
            'action' => 'change_status', 'status' => 'cancelled', 'guest_ids' => [$ada->id, $bob->id],
        ]);
        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));

        $this->assertSame([
            ['guest/bulk_updated', 'Marked as Cancelled', "Boss changed Ada's status from Going to Cancelled"],
        ], $this->texts());
    }

    public function test_a_typed_entity_and_a_long_name_are_logged_as_the_guest_list_shows_them()
    {
        $this->createPublicPages();
        $this->actAs(0);
        $event = $this->createEvent(['title' => 'Q & A'], ['entry_type' => 'open']);
        $long = str_repeat('b', 255);

        $this->registerVisitor($event, 'Tom &amp; Co');
        $this->registerVisitor($event, $long, 'long@example.test');

        $this->assertSame('Tom &amp; Co (visitor) registered for Q & A', $this->logged()[0]->description);
        $this->assertSame($long . ' (visitor) registered for Q & A', $this->logged()[1]->description);
    }

    public function test_a_members_escaped_display_name_is_logged_as_plain_text()
    {
        $this->createPublicPages();
        $event = $this->createEvent(['title' => 'Launch'], ['entry_type' => 'rsvp']);
        $userId = $this->createUser('subscriber');
        wp_update_user(['ID' => $userId, 'display_name' => 'Tom & Jerry']);
        $this->actAs($userId);

        $response = $this->rest('POST', "portal/events/{$event->id}/register", [
            'status' => 'going', 'nonce' => wp_create_nonce('fevent_portal_register_' . $event->id),
        ]);
        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));

        $this->assertSame([['guest/rsvp_going', 'Going', 'Tom & Jerry is going to Launch']], $this->texts());
    }

    public function test_an_edit_logs_the_status_it_replaced_when_another_admin_changed_it_meanwhile()
    {
        $event = $this->createEvent();
        $guest = $this->createGuest($event, ['name' => 'Ada']);

        // Lands after the request has loaded the guest and before it saves.
        $this->addTestFilter('sanitize_text_field', function ($value) use ($guest) {
            if ($value === 'checked_in') {
                Guest::query()->where('id', $guest->id)->update(['status' => 'waitlisted']);
            }

            return $value;
        });

        $response = $this->rest('PATCH', "events/{$event->id}/guests/{$guest->id}", ['status' => 'checked_in']);
        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));

        $this->assertSame("Boss changed Ada's status from Waitlisted to Checked In", $this->logged()[0]->description);
    }

    public function test_guest_hooks_fire_after_the_change_is_committed()
    {
        $event = $this->createEvent();
        $guest = $this->createGuest($event);
        $outside = DB::transactionLevel();
        $levels = [];

        foreach (['updated', 'bulk_updated', 'bulk_deleted'] as $hook) {
            $this->addTestFilter("fluent_event/guest/$hook", function ($value) use (&$levels, $hook) {
                $levels[$hook] = DB::transactionLevel();

                return $value;
            });
        }

        $this->rest('PATCH', "events/{$event->id}/guests/{$guest->id}", ['status' => 'waitlisted']);
        $bulk = "events/{$event->id}/guests/bulk-action";
        $this->rest('POST', $bulk, ['action' => 'change_status', 'status' => 'cancelled', 'guest_ids' => [$guest->id]]);
        $this->rest('POST', $bulk, ['action' => 'delete', 'guest_ids' => [$guest->id]]);

        $this->assertSame(['updated' => $outside, 'bulk_updated' => $outside, 'bulk_deleted' => $outside], $levels);
    }

    public function test_a_guests_history_is_newest_first_and_only_theirs()
    {
        $event = $this->createEvent();
        $ada = $this->createGuest($event);
        $bob = $this->createGuest($event);
        ActivityService::record($ada, 'registered', 'First', 'a');
        ActivityService::record($bob, 'registered', 'Other', 'b');
        ActivityService::record($ada, 'left', 'Second', 'c');

        $response = $this->rest('GET', "events/{$event->id}/guests/{$ada->id}/activities");

        $this->assertSame(200, $response['status']);
        $rows = json_decode(wp_json_encode($response['data']), true)['activities'];
        $this->assertSame(['Second', 'First'], array_column($rows, 'title'));
        $this->assertSame(ActivityService::channel(), $rows[0]['channel']);

        $other = $this->createEvent();
        $this->assertSame(404, $this->rest('GET', "events/{$other->id}/guests/{$ada->id}/activities")['status']);
    }

    /**
     * @dataProvider deletions
     */
    public function test_deleting_takes_the_guests_history_and_leaves_others($how)
    {
        $event = $this->createEvent();
        $guest = $this->createGuest($event);
        $kept = $this->createGuest($this->createEvent(['calendar_id' => $this->createCalendar()->id]));
        ActivityService::record($guest, 'registered', 'Registered', 'x');
        ActivityService::record($kept, 'registered', 'Registered', 'y');

        if ($how === 'post') {
            wp_delete_post($event->post_id, true);
        } else {
            $response = [
                'guest'    => ['DELETE', "events/{$event->id}/guests/{$guest->id}", []],
                'bulk'     => ['POST', "events/{$event->id}/guests/bulk-action", ['action' => 'delete', 'guest_ids' => [$guest->id]]],
                'event'    => ['DELETE', "events/{$event->id}", []],
                'calendar' => ['DELETE', "calendars/{$event->calendar_id}", []],
            ][$how];
            $response = $this->rest(...$response);
            $this->assertSame(200, $response['status'], wp_json_encode($response['data']));
        }

        $this->assertNull(Guest::query()->find($guest->id));
        $this->assertSame([(int) $kept->id], array_map(function ($row) {
            return $row->object_id;
        }, $this->logged()));
    }

    public function deletions()
    {
        return ['guest' => ['guest'], 'bulk' => ['bulk'], 'event' => ['event'], 'calendar' => ['calendar'], 'post outside the plugin' => ['post']];
    }
}
