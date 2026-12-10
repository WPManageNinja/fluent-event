<?php

namespace FluentEvent\Tests\Integration;

use FluentCommunity\App\Http\Controllers\FeedsController as FcomFeedsController;
use FluentCommunity\App\Http\Controllers\SpaceController as FcomSpaceController;
use FluentCommunity\App\Models\Feed as FcomFeed;
use FluentCommunity\App\Models\Space as FcomSpace;
use FluentCommunity\App\Services\FeedsHelper as FcomFeedsHelper;
use FluentEvent\App\Models\Calendar;
use FluentEvent\App\Models\Event;
use FluentEvent\App\Models\Meta;
use FluentEvent\App\Services\CalendarService;
use FluentEvent\App\Services\Settings;
use FluentEvent\App\Services\VenueService;
use FluentEvent\Modules\FluentCommunity\CommunityEvents;
use FluentEvent\Modules\FluentCommunity\PortalHandler;
use FluentEvent\Tests\IntegrationTestCase;

/**
 * Posting an event from the FluentCommunity composer — the only way an event is created in v1.
 *
 * The hooks are fired the way FeedsController::store() fires them, not through its REST route:
 * fcom's own framework opens a raw START TRANSACTION, which would commit this test's data.
 * test_fcom_still_fires_the_hooks_event_creation_hangs_on guards against fcom renaming them.
 */
class CommunityEventCreationTest extends IntegrationTestCase
{
    /** @var int */
    private $host;

    protected function setUp(): void
    {
        parent::setUp();

        if (!defined('FLUENT_COMMUNITY_PLUGIN_VERSION')) {
            $this->markTestSkipped('FluentCommunity is not active.');
        }

        $this->host = $this->createAdmin();
        $this->actAs($this->host);
    }

    public function test_posting_an_event_creates_the_event_its_space_calendar_and_reminder()
    {
        Settings::update(Settings::EMAIL_NOTIFICATIONS, Settings::DEFAULTS[Settings::EMAIL_NOTIFICATIONS]);
        $spaceId = $this->createSpace();
        $request = $this->postRequest(['title' => 'Community meetup']);

        $data = $this->validate(['space_id' => $spaceId], $request);
        $this->assertNotWPError($data);
        $this->assertSame(CommunityEvents::CONTENT_TYPE, $data['content_type']);

        $feed = $this->savePost($data);
        do_action('fluent_community/feed/just_created_type_event', $feed, $request);

        $eventId = (int) (FcomFeed::query()->find($feed->id)->meta['event_id'] ?? 0);
        $event = Event::query()->find($eventId);
        $this->assertNotNull($event, 'The post was not linked to a new event.');
        $this->assertSame('Community meetup', $event->title);
        $this->assertSame('private', $event->status);
        $this->assertSame('private', get_post($event->post_id)->post_status);
        $this->assertSame($this->host, (int) get_post($event->post_id)->post_author);

        $calendar = Calendar::query()->find($event->calendar_id);
        $this->assertSame('private', $calendar->status);
        $this->assertSame($spaceId, (int) $calendar->meta[CalendarService::SPACE_META_KEY]);

        $link = Meta::query()
            ->where('object_type', Meta::OBJECT_TYPE_EVENT)
            ->where('object_id', $event->id)
            ->byKey(CommunityEvents::FEED_META_KEY)
            ->first();
        $this->assertSame((int) $feed->id, (int) $link->value);

        $this->assertTrue($this->hasQueuedAction('fluent_event/send_event_reminders_to_guests', [(int) $event->id, DAY_IN_SECONDS]));
    }

    public function test_a_post_whose_event_fails_to_save_is_deleted()
    {
        $spaceId = $this->createSpace();
        $request = $this->postRequest();
        $feed = $this->savePost($this->validate(['space_id' => $spaceId], $request));
        $eventsBefore = $this->rowCount($this->table('fevent_event_details'));
        $deletedHooks = did_action('fluent_community/feed/deleted');

        // wp_insert_post() then returns a WP_Error, which PostService turns into an exception.
        $this->addTestFilter('wp_insert_post_empty_content', '__return_true');

        try {
            do_action('fluent_community/feed/just_created_type_event', $feed, $request);
            $this->fail('A failed event save must not be swallowed.');
        } catch (\Throwable $e) {
            $this->assertSame('The event could not be saved. Please try again.', $e->getMessage());
        }

        $this->assertNull(FcomFeed::query()->find($feed->id), 'An event post without its event would render a dead card.');
        $this->assertSame($eventsBefore, $this->rowCount($this->table('fevent_event_details')));
        $this->assertSame($deletedHooks + 1, did_action('fluent_community/feed/deleted'), 'fcom cleans up after a post only through its delete hooks.');
    }

    // The space's calendar is looked up before the event is made. A failure there left the post behind.
    public function test_a_post_whose_calendar_lookup_fails_is_deleted()
    {
        $spaceId = $this->createSpace();
        $request = $this->postRequest();
        $feed = $this->savePost($this->validate(['space_id' => $spaceId], $request));
        $eventsBefore = $this->rowCount($this->table('fevent_event_details'));

        // A space that no longer exists has no title to name its new calendar after.
        $feed->space_id = PHP_INT_MAX;

        try {
            do_action('fluent_community/feed/just_created_type_event', $feed, $request);
            $this->fail('A failed calendar lookup must not be swallowed.');
        } catch (\Throwable $e) {
            // Thrown, as fcom's own hook call expects.
        }

        $this->assertNull(FcomFeed::query()->find($feed->id), 'An event post without its event would render a dead card.');
        $this->assertSame($eventsBefore, $this->rowCount($this->table('fevent_event_details')));
    }

    // Without the link the post can't find its event, so the event is rolled back with the post.
    public function test_an_event_whose_post_link_fails_to_save_is_rolled_back_with_the_post()
    {
        $spaceId = $this->createSpace();
        $request = $this->postRequest();
        $feed = $this->savePost($this->validate(['space_id' => $spaceId], $request));
        $eventsBefore = $this->rowCount($this->table('fevent_event_details'));
        $metaTable = $this->table('fevent_meta');

        // The link is the only insert into fevent_meta; break that one query.
        $this->addTestFilter('query', function ($query) use ($metaTable) {
            return stripos($query, "INSERT INTO `{$metaTable}`") === 0 ? 'INSERT INTO fe_no_such_table VALUES (1)' : $query;
        });

        try {
            do_action('fluent_community/feed/just_created_type_event', $feed, $request);
            $this->fail('A failed link save must not be swallowed.');
        } catch (\Throwable $e) {
            // Thrown, as fcom's own hook call expects.
        }

        $this->assertNull(FcomFeed::query()->find($feed->id), 'An event post without its event would render a dead card.');
        $this->assertSame($eventsBefore, $this->rowCount($this->table('fevent_event_details')), 'The event outlived its post.');
    }

    // The post renders its card from meta.event_id; without it the event is lost to the post.
    public function test_an_event_whose_post_update_fails_is_rolled_back_with_the_post()
    {
        $spaceId = $this->createSpace();
        $request = $this->postRequest();
        $feed = $this->savePost($this->validate(['space_id' => $spaceId], $request));
        $eventsBefore = $this->rowCount($this->table('fevent_event_details'));
        $metaBefore = $this->rowCount($this->table('fevent_meta'));
        $postsTable = $this->table('fcom_posts');

        // The post's own event_id is saved with an UPDATE on fcom_posts; break that one query.
        $this->addTestFilter('query', function ($query) use ($postsTable) {
            return stripos($query, "UPDATE `{$postsTable}`") === 0 ? 'UPDATE fe_no_such_table SET x = 1' : $query;
        });

        try {
            do_action('fluent_community/feed/just_created_type_event', $feed, $request);
            $this->fail('A failed post update must not be swallowed.');
        } catch (\Throwable $e) {
            // Thrown, as fcom's own hook call expects.
        }

        $this->assertNull(FcomFeed::query()->find($feed->id), 'An event post without its event would render a dead card.');
        $this->assertSame($eventsBefore, $this->rowCount($this->table('fevent_event_details')), 'The event outlived its post.');
        $this->assertSame($metaBefore, $this->rowCount($this->table('fevent_meta')), 'The link outlived its post.');
    }

    public function test_deleting_the_post_parks_the_event_as_a_draft_with_its_guests()
    {
        Settings::update(Settings::EMAIL_NOTIFICATIONS, Settings::DEFAULTS[Settings::EMAIL_NOTIFICATIONS]);
        $request = $this->postRequest();
        $feed = $this->savePost($this->validate(['space_id' => $this->createSpace()], $request));
        do_action('fluent_community/feed/just_created_type_event', $feed, $request);

        $event = Event::query()->find((int) FcomFeed::query()->find($feed->id)->meta['event_id']);
        $this->createGuest($event);
        $reminder = [(int) $event->id, DAY_IN_SECONDS];
        $this->assertTrue($this->hasQueuedAction('fluent_event/send_event_reminders_to_guests', $reminder));

        do_action('fluent_community/feed/before_deleted', $feed);

        $event = Event::query()->find($event->id);
        $this->assertNotNull($event, 'Deleting the post must not delete the event.');
        $this->assertSame('draft', $event->status);
        $this->assertSame('draft', get_post($event->post_id)->post_status);
        $this->assertSame(1, $event->guests()->count());
        $this->assertSame(0, CommunityEvents::feedIdOf($event), 'The event still points at the deleted post.');
        $this->assertFalse($this->hasQueuedAction('fluent_event/send_event_reminders_to_guests', $reminder));
    }

    // After a reset or reinstall reuses ids, an old post can name an event that belongs to another post.
    public function test_a_stale_post_cannot_move_or_park_an_event_that_belongs_to_another_post()
    {
        $spaceId = $this->createSpace();
        $request = $this->postRequest();
        $feed = $this->savePost($this->validate(['space_id' => $spaceId], $request));
        do_action('fluent_community/feed/just_created_type_event', $feed, $request);
        $event = Event::query()->find(CommunityEvents::eventIdOf(FcomFeed::query()->find($feed->id)));
        $guest = $this->createGuest($event);

        $stale = $this->savePost([
            'space_id'     => $spaceId,
            'content_type' => CommunityEvents::CONTENT_TYPE,
            'meta'         => ['event_id' => (int) $event->id],
        ]);

        $otherSpaceId = $this->createSpace();
        $stale->space_id = $otherSpaceId;
        $stale->save();
        do_action('fluent_community/feed/updated', $stale, ['space_id' => $otherSpaceId]);

        $this->assertSame((int) $event->calendar_id, (int) Event::query()->find($event->id)->calendar_id, 'Moving the stale post moved the event.');
        $this->assertSame((int) $event->calendar_id, (int) $guest->fresh()->calendar_id, 'Moving the stale post moved the guests.');

        do_action('fluent_community/feed/before_deleted', $stale);

        $event = Event::query()->find($event->id);
        $this->assertSame('private', $event->status, 'Deleting the stale post parked the event.');
        $this->assertSame((int) $feed->id, CommunityEvents::feedIdOf($event), 'Deleting the stale post unlinked the event from its own post.');
    }

    public function test_editing_the_space_leaves_its_calendar_title_and_slug_alone()
    {
        $spaceId = $this->createSpace();
        $request = $this->postRequest();
        do_action('fluent_community/feed/just_created_type_event', $this->savePost($this->validate(['space_id' => $spaceId], $request)), $request);
        $calendar = CalendarService::findBySpace($spaceId);
        $firedBefore = did_action('fluent_community/space/updated');

        FcomSpace::query()->find($spaceId)->updateCustomData([
            'title' => 'Renamed space',
            'slug'  => 'fe-test-renamed-' . strtolower(wp_generate_password(6, false, false)),
        ]);

        $this->assertSame($firedBefore + 1, did_action('fluent_community/space/updated'), 'fcom no longer fires space/updated on an edit.');
        $stored = Calendar::query()->find($calendar->id);
        $this->assertSame($calendar->title, $stored->title);
        $this->assertSame($calendar->slug, $stored->slug);
        $this->assertSame($spaceId, (int) $stored->meta[CalendarService::SPACE_META_KEY]);
    }

    public function test_deleting_the_space_parks_its_calendar_and_every_event_as_drafts_with_their_guests()
    {
        Settings::update(Settings::EMAIL_NOTIFICATIONS, Settings::DEFAULTS[Settings::EMAIL_NOTIFICATIONS]);
        $spaceId = $this->createSpace();
        $request = $this->postRequest();
        $feed = $this->savePost($this->validate(['space_id' => $spaceId], $request));
        do_action('fluent_community/feed/just_created_type_event', $feed, $request);

        $event = Event::query()->find((int) FcomFeed::query()->find($feed->id)->meta['event_id']);
        $adminEvent = $this->createEvent(['calendar_id' => $event->calendar_id]);
        $this->createGuest($event);
        $reminder = [(int) $event->id, DAY_IN_SECONDS];
        $this->assertTrue($this->hasQueuedAction('fluent_event/send_event_reminders_to_guests', $reminder));

        // As SpaceController::deleteBySlug(): the hook, then a bulk post delete with no per-post hooks.
        do_action('fluent_community/space/before_delete', FcomSpace::query()->find($spaceId));
        FcomFeed::query()->where('space_id', $spaceId)->delete();

        foreach ([$event, $adminEvent] as $parked) {
            $parked = Event::query()->find($parked->id);
            $this->assertNotNull($parked, 'Deleting the space must not delete its events.');
            $this->assertSame('draft', $parked->status);
            $this->assertSame('draft', get_post($parked->post_id)->post_status);
        }

        $this->assertSame(1, Event::query()->find($event->id)->guests()->count());
        $this->assertSame(0, CommunityEvents::feedIdOf($event), 'The event still points at the deleted post.');
        $this->assertFalse($this->hasQueuedAction('fluent_event/send_event_reminders_to_guests', $reminder));

        $calendar = Calendar::query()->find($event->calendar_id);
        $this->assertNotNull($calendar, 'Deleting the space must not delete its calendar.');
        $this->assertSame('draft', $calendar->status);
        $this->assertNull(CalendarService::findBySpace($spaceId), 'The calendar still points at the deleted space.');
    }

    // Newer fcom deletes each post through the single-post hooks after space/before_delete; the event is parked once.
    public function test_deleting_the_space_parks_each_event_once_when_fcom_deletes_post_by_post()
    {
        $spaceId = $this->createSpace();
        $request = $this->postRequest();
        $feed = $this->savePost($this->validate(['space_id' => $spaceId], $request));
        do_action('fluent_community/feed/just_created_type_event', $feed, $request);
        $eventId = (int) FcomFeed::query()->find($feed->id)->meta['event_id'];

        $parks = 0;
        $this->addTestFilter('fluent_event/event/updated', function ($event) use ($eventId, &$parks) {
            if ((int) $event->id === $eventId) {
                $parks++;
            }
        });

        do_action('fluent_community/space/before_delete', FcomSpace::query()->find($spaceId));

        foreach (FcomFeed::query()->where('space_id', $spaceId)->get() as $post) {
            do_action('fluent_community/feed/before_deleted', $post);
            $post->delete();
            do_action('fluent_community/feed/deleted', $post->id);
        }

        $this->assertSame(1, $parks);
        $this->assertSame('draft', Event::query()->find($eventId)->status);
    }

    public function test_the_portal_script_loads_in_fcoms_portal_only()
    {
        $handler = new PortalHandler();

        $this->assertSame([], $handler->addModuleScript([], 'admin'));
        $this->assertArrayHasKey('fluent_event_fcom_portal', $handler->addModuleScript([], 'portal'));
        $this->assertSame(['module_runtime' => 'admin'], $handler->addStylesheet(['module_runtime' => 'admin']));
        $this->assertArrayHasKey('fluent_event_fcom_portal', $handler->addStylesheet(['module_runtime' => 'portal'])['css_files']);
    }

    public function test_a_space_calendar_links_to_its_space_only_while_the_space_exists()
    {
        $spaceId = $this->createSpace();
        $request = $this->postRequest();
        do_action('fluent_community/feed/just_created_type_event', $this->savePost($this->validate(['space_id' => $spaceId], $request)), $request);
        $calendarId = CalendarService::findBySpace($spaceId)->id;

        $response = $this->rest('GET', "calendars/{$calendarId}");
        $this->assertSame(200, $response['status']);
        $this->assertSame(FcomSpace::query()->find($spaceId)->getPermalink(), $response['data']['space_url']);

        $this->wpdb->delete($this->table('fcom_spaces'), ['id' => $spaceId]);
        $this->assertArrayNotHasKey('space_url', $this->rest('GET', "calendars/{$calendarId}")['data']);
    }

    public function test_the_calendars_list_links_a_space_calendar_to_its_space()
    {
        $spaceId = $this->createSpace();
        $request = $this->postRequest();
        do_action('fluent_community/feed/just_created_type_event', $this->savePost($this->validate(['space_id' => $spaceId], $request)), $request);
        $spaceCalendar = CalendarService::findBySpace($spaceId);
        $siteCalendar = $this->createCalendar();

        $response = $this->rest('GET', 'calendars');
        $this->assertSame(200, $response['status']);
        $calendars = array_column($response['data']['calendars'], null, 'id');

        $this->assertSame(FcomSpace::query()->find($spaceId)->getPermalink(), $calendars[$spaceCalendar->id]['space_url']);
        $this->assertArrayNotHasKey('space_url', $calendars[$siteCalendar->id]);
    }


    public function test_the_events_list_links_a_community_event_to_its_post()
    {
        $request = $this->postRequest(['title' => 'Feed link probe']);
        $feed = $this->savePost($this->validate(['space_id' => $this->createSpace()], $request));
        do_action('fluent_community/feed/just_created_type_event', $feed, $request);
        $feed = FcomFeed::query()->find($feed->id);
        $plainEvent = $this->createEvent(['title' => 'Feed link probe, no post']);

        $response = $this->rest('GET', 'events', ['search' => 'Feed link probe']);
        $this->assertSame(200, $response['status']);
        $events = array_column($response['data']['events']['data'], null, 'id');

        $this->assertSame($feed->getPermalink(), $events[CommunityEvents::eventIdOf($feed)]['feed_url']);
        $this->assertSame($feed->slug, $events[CommunityEvents::eventIdOf($feed)]['feed_slug']);
        $this->assertArrayNotHasKey('feed_url', $events[$plainEvent->id]);
    }

    public function test_fcom_still_fires_the_hook_space_deletion_hangs_on()
    {
        $delete = new \ReflectionMethod(FcomSpaceController::class, 'deleteBySlug');
        $lines = file($delete->getFileName());
        $body = implode('', array_slice($lines, $delete->getStartLine() - 1, $delete->getEndLine() - $delete->getStartLine() + 1));

        $this->assertStringContainsString("'fluent_community/space/before_delete'", $body);
    }

    public function test_an_event_post_is_refused_to_a_non_admin_outside_a_discussion_space_or_with_bad_dates()
    {
        $spaceId = $this->createSpace();

        // Creating events is for site administrators; an editor is a member like any other.
        foreach (['subscriber', 'editor'] as $role) {
            $this->actAs($this->createUser($role));
            $this->assertWPErrorCode('fluent_event_forbidden', $this->validate(['space_id' => $spaceId], $this->postRequest()));
        }

        $this->actAs($this->host);
        $courseSpaceId = $this->createSpace('course');
        $this->assertWPErrorCode('fluent_event_space', $this->validate(['space_id' => $courseSpaceId], $this->postRequest()));

        $endsBeforeItStarts = $this->postRequest([
            'start_at' => gmdate('Y-m-d H:i:s', strtotime('+3 days')),
            'end_at'   => gmdate('Y-m-d H:i:s', strtotime('+2 days')),
        ]);
        $this->assertInstanceOf(\WP_Error::class, $this->validate(['space_id' => $spaceId], $endsBeforeItStarts));
    }

    public function test_a_community_wide_post_files_its_event_in_the_one_private_community_calendar()
    {
        $this->setGlobalPosts(true);
        $this->forgetSiteGlobalCalendar();

        $first = $this->postCommunityWide('Town hall');
        $second = $this->postCommunityWide('Town hall, part two');

        $calendar = Calendar::query()->find($first->calendar_id);
        $this->assertSame('Community', $calendar->title);
        $this->assertSame('private', $calendar->status);
        $this->assertTrue($calendar->meta[CalendarService::GLOBAL_META_KEY]);
        $this->assertArrayNotHasKey(CalendarService::SPACE_META_KEY, $calendar->meta);
        $this->assertSame((int) $first->calendar_id, (int) $second->calendar_id, 'A second community-wide event made another calendar.');
        $this->assertSame('private', $first->status);
    }

    public function test_community_wide_events_are_refused_while_fcom_global_posts_are_off()
    {
        $this->setGlobalPosts(false);

        $this->assertWPErrorCode('fluent_event_space', $this->validate(['space_id' => null], $this->postRequest()));

        $feed = $this->savePost($this->validate(['space_id' => $this->createSpace()], $this->postRequest()));
        $moved = apply_filters('fluent_community/feed/update_feed_data_type_event', [], ['move_to_profile' => 'yes'], $feed);
        $this->assertWPErrorCode('fluent_event_space', $moved);
    }

    public function test_moving_an_event_post_between_a_space_and_community_wide_moves_its_event_and_guests()
    {
        $this->setGlobalPosts(true);
        $spaceId = $this->createSpace();
        $request = $this->postRequest();
        $feed = $this->savePost($this->validate(['space_id' => $spaceId], $request));
        do_action('fluent_community/feed/just_created_type_event', $feed, $request);
        $feed = FcomFeed::query()->find($feed->id);
        $event = Event::query()->find(CommunityEvents::eventIdOf($feed));
        $guest = $this->createGuest($event);

        $this->assertNotWPError(apply_filters('fluent_community/feed/update_feed_data_type_event', [], ['move_to_profile' => 'yes'], $feed));
        $feed->space_id = null;
        $feed->save();
        do_action('fluent_community/feed/updated', $feed, ['space_id' => null]);

        $globalId = (int) CalendarService::findGlobal()->id;
        $this->assertSame($globalId, (int) Event::query()->find($event->id)->calendar_id);
        $this->assertSame($globalId, (int) $guest->fresh()->calendar_id);

        $feed->space_id = $spaceId;
        $feed->save();
        do_action('fluent_community/feed/updated', $feed, ['space_id' => $spaceId]);

        $this->assertSame((int) CalendarService::findBySpace($spaceId)->id, (int) Event::query()->find($event->id)->calendar_id);
    }

    public function test_moving_an_event_into_the_community_calendar_in_the_admin_makes_its_post_community_wide()
    {
        $request = $this->postRequest();
        $feed = $this->savePost($this->validate(['space_id' => $this->createSpace()], $request));
        do_action('fluent_community/feed/just_created_type_event', $feed, $request);
        $event = Event::query()->find(CommunityEvents::eventIdOf(FcomFeed::query()->find($feed->id)));

        $event->calendar_id = CalendarService::createGlobal()->id;
        $event->save();
        do_action('fluent_event/event/calendar_changed', $event);

        $feed = FcomFeed::query()->find($feed->id);
        $this->assertNull($feed->space_id);
        $this->assertSame((int) $event->id, CommunityEvents::eventIdOf($feed), 'The post let go of its event.');
    }

    public function test_the_space_calendar_title_is_sanitized_like_every_other_calendar_write()
    {
        $spaceId = $this->createSpace();
        $this->wpdb->update($this->table('fcom_spaces'), ['title' => '<b>Book</b> club<script>x()</script>'], ['id' => $spaceId]);
        $request = $this->postRequest();

        $feed = $this->savePost($this->validate(['space_id' => $spaceId], $request));
        do_action('fluent_community/feed/just_created_type_event', $feed, $request);

        $this->assertSame('Book club', CalendarService::findBySpace($spaceId)->title);
    }

    public function test_moving_an_event_into_a_private_space_calendar_moves_its_post_like_fcom_does()
    {
        $request = $this->postRequest();
        $feed = $this->savePost($this->validate(['space_id' => $this->createSpace()], $request));
        do_action('fluent_community/feed/just_created_type_event', $feed, $request);
        $event = Event::query()->find(CommunityEvents::eventIdOf(FcomFeed::query()->find($feed->id)));

        $activities = $this->table('fcom_user_activities');
        $this->wpdb->insert($activities, ['user_id' => $this->host, 'feed_id' => $feed->id, 'space_id' => $feed->space_id, 'action_name' => 'feed_published', 'is_public' => 1]);
        $published = (int) $this->wpdb->insert_id;
        // A course whose space id matches the post id: its completion row shares feed_id.
        $this->wpdb->insert($activities, ['user_id' => $this->host, 'feed_id' => $feed->id, 'space_id' => null, 'action_name' => 'course_completed', 'is_public' => 1]);
        $completed = (int) $this->wpdb->insert_id;

        $fired = [];
        $this->addTestFilter('fluent_community/feed/updated', function ($feed, $dirty) use (&$fired) {
            $fired[] = $dirty;
        }, 10, 2);

        $privateSpaceId = $this->createSpace('community', 'private');
        $event->calendar_id = CalendarService::createForSpace($privateSpaceId, 'Private space', 'fe-test-private-' . $privateSpaceId)->id;
        $event->save();
        do_action('fluent_event/event/calendar_changed', $event);

        $this->assertSame($privateSpaceId, (int) FcomFeed::query()->find($feed->id)->space_id);
        $row = $this->wpdb->get_row($this->wpdb->prepare("SELECT space_id, is_public FROM {$activities} WHERE id = %d", $published));
        $this->assertSame([$privateSpaceId, 0], [(int) $row->space_id, (int) $row->is_public]);
        $row = $this->wpdb->get_row($this->wpdb->prepare("SELECT space_id, is_public FROM {$activities} WHERE id = %d", $completed));
        $this->assertSame([null, 1], [$row->space_id, (int) $row->is_public], 'A course completion was moved with the post.');
        $this->assertSame([['space_id' => $privateSpaceId]], $fired);
    }

    public function test_a_post_without_a_caption_keeps_the_event_title_when_it_lets_go_of_its_event()
    {
        $request = $this->postRequest(['title' => 'Friday Q&A']);
        $feed = $this->savePost($this->validate(['space_id' => $this->createSpace()], $request), '');
        do_action('fluent_community/feed/just_created_type_event', $feed, $request);
        $event = Event::query()->find(CommunityEvents::eventIdOf(FcomFeed::query()->find($feed->id)));

        // A site calendar has no space to hold the post, so the post becomes a plain one.
        $event->calendar_id = $this->createCalendar()->id;
        $event->save();
        do_action('fluent_event/event/calendar_changed', $event);

        $feed = FcomFeed::query()->find($feed->id);
        $this->assertSame('text', $feed->content_type);
        $this->assertSame(0, CommunityEvents::eventIdOf($feed));
        $this->assertSame('Friday Q&A', $feed->message, 'The post was left blank.');
        $this->assertStringContainsString('Friday Q&amp;A', $feed->message_rendered);
    }

    public function test_a_post_with_a_caption_keeps_it_when_it_lets_go_of_its_event()
    {
        $request = $this->postRequest(['title' => 'Friday Q&A']);
        $feed = $this->savePost($this->validate(['space_id' => $this->createSpace()], $request), 'Bring a laptop.');
        do_action('fluent_community/feed/just_created_type_event', $feed, $request);
        $event = Event::query()->find(CommunityEvents::eventIdOf(FcomFeed::query()->find($feed->id)));

        $event->calendar_id = $this->createCalendar()->id;
        $event->save();
        do_action('fluent_event/event/calendar_changed', $event);

        $feed = FcomFeed::query()->find($feed->id);
        $this->assertSame('text', $feed->content_type);
        $this->assertSame('Bring a laptop.', $feed->message);
        $this->assertSame('<p>Bring a laptop.</p>', $feed->message_rendered);
    }

    public function test_the_global_calendar_lookup_reads_the_decoded_meta()
    {
        $this->forgetSiteGlobalCalendar();

        // A calendar whose meta only mentions the key, with any value but true, is not the global one.
        $this->wpdb->insert($this->table('fevent_calendars'), [
            'title'  => 'Lookalike',
            'slug'   => 'fe-test-' . strtolower(wp_generate_password(10, false, false)),
            'status' => 'private',
            'meta'   => wp_json_encode([CalendarService::GLOBAL_META_KEY => false]),
        ]);

        $this->assertNull(CalendarService::findGlobal());

        $global = CalendarService::createGlobal();
        $this->assertSame((int) $global->id, (int) CalendarService::findGlobal()->id);
    }

    public function test_an_event_post_needs_no_caption_while_other_posts_still_do()
    {
        $required = function ($requestData, $existingFeed = null) {
            return apply_filters('fluent_community/feed/message_required', true, $requestData, $existingFeed);
        };

        $this->assertFalse($required(['content_type' => CommunityEvents::CONTENT_TYPE, 'message' => '']));
        $this->assertTrue($required(['message' => '']));

        // Editing: the request may not repeat the content type, so the existing post decides.
        $this->assertFalse($required(['message' => ''], (object) ['content_type' => CommunityEvents::CONTENT_TYPE]));
        $this->assertTrue($required(['message' => ''], (object) ['content_type' => 'text']));

        // fcom then accepts the empty message.
        $this->assertSame('', FcomFeedsHelper::sanitizeAndValidateData(['message' => ''], false)['message']);
    }

    public function test_fcom_still_asks_whether_a_post_needs_its_message()
    {
        $sanitize = new \ReflectionMethod(FcomFeedsController::class, 'sanitizeAndValidateData');
        $lines = file($sanitize->getFileName());
        $body = implode('', array_slice($lines, $sanitize->getStartLine() - 1, $sanitize->getEndLine() - $sanitize->getStartLine() + 1));

        $this->assertStringContainsString("'fluent_community/feed/message_required'", $body);
    }

    public function test_a_posted_event_can_take_a_saved_venue()
    {
        $spaceId = $this->createSpace();
        $venue = VenueService::create(['name' => 'Portal Test Hall ' . wp_generate_password(6, false, false), 'address' => '5 Station Road', 'city' => 'York']);
        $request = $this->postRequest(['venue_id' => $venue->term_id, 'venue' => 'Typed', 'address' => 'Typed']);

        $feed = $this->savePost($this->validate(['space_id' => $spaceId], $request));
        do_action('fluent_community/feed/just_created_type_event', $feed, $request);

        $event = Event::query()->find((int) FcomFeed::query()->find($feed->id)->meta['event_id']);
        $this->assertSame('', $event->meta['address']);
        $this->assertSame('5 Station Road', VenueService::eventLocation($event)['address']);
        $this->assertSame('York', VenueService::eventLocation($event)['city']);
        $this->assertSame($venue->term_id, VenueService::eventVenueId($event->post_id));

        $gone = $this->postRequest(['venue_id' => 999999]);
        $this->assertInstanceOf(\WP_Error::class, $this->validate(['space_id' => $spaceId], $gone));
    }

    public function test_a_new_venue_from_the_portal_is_saved_and_linked()
    {
        $spaceId = $this->createSpace();
        $name = 'Portal Saved Hall ' . wp_generate_password(6, false, false);
        $request = $this->postRequest(['venue_source' => 'new', 'venue' => $name, 'address' => '3 Quay Street']);

        $feed = $this->savePost($this->validate(['space_id' => $spaceId], $request));
        do_action('fluent_community/feed/just_created_type_event', $feed, $request);

        $event = Event::query()->find((int) FcomFeed::query()->find($feed->id)->meta['event_id']);
        $venueId = VenueService::eventVenueId($event->post_id);
        $this->assertNotNull($venueId);
        $this->assertSame($name, VenueService::format(VenueService::find($venueId))['name']);
    }

    public function test_fcom_still_fires_the_hooks_event_creation_hangs_on()
    {
        $store = new \ReflectionMethod(FcomFeedsController::class, 'store');
        $lines = file($store->getFileName());
        $body = implode('', array_slice($lines, $store->getStartLine() - 1, $store->getEndLine() - $store->getStartLine() + 1));

        $this->assertStringContainsString("'fluent_community/feed/new_feed_data_type_'", $body);
        $this->assertStringContainsString("'fluent_community/feed/just_created_type_'", $body);
    }

    // fcom caches its settings statically, so its own filter is the switch a test can flip.
    private function setGlobalPosts($enabled)
    {
        $this->addTestFilter('fluent_community/has_global_post', $enabled ? '__return_true' : '__return_false');
    }

    // The dev site may already hold a real Community calendar; unflag it inside this test's rolled-back transaction.
    private function forgetSiteGlobalCalendar()
    {
        while ($calendar = CalendarService::findGlobal()) {
            $calendar->meta = array_merge((array) $calendar->meta, [CalendarService::GLOBAL_META_KEY => false]);
            $calendar->save();
        }
    }

    private function postCommunityWide($title)
    {
        $request = $this->postRequest(['title' => $title]);
        $data = $this->validate(['space_id' => null], $request);
        $this->assertNotWPError($data);

        $feed = $this->savePost($data);
        do_action('fluent_community/feed/just_created_type_event', $feed, $request);

        return Event::query()->find(CommunityEvents::eventIdOf(FcomFeed::query()->find($feed->id)));
    }

    private function createSpace($type = 'community', $privacy = 'public')
    {
        $this->wpdb->insert($this->table('fcom_spaces'), [
            'created_by' => $this->host,
            'title'      => 'Integration space',
            'slug'       => 'fe-test-' . strtolower(wp_generate_password(10, false, false)),
            'type'       => $type,
            'privacy'    => $privacy,
            'status'     => 'published',
        ]);

        return (int) $this->wpdb->insert_id;
    }

    /**
     * The composer's request: fcom passes it to both hooks as $requestData.
     */
    private function postRequest(array $event = [])
    {
        return [
            'content_type' => CommunityEvents::CONTENT_TYPE,
            'event'        => array_merge([
                'title'            => 'Integration event',
                'description'      => '<p>Written by the integration suite; rolled back.</p>',
                'start_at'         => gmdate('Y-m-d H:i:s', strtotime('+3 days')),
                'end_at'           => gmdate('Y-m-d H:i:s', strtotime('+3 days +2 hours')),
                'timezone'         => 'UTC',
                'venue_type'       => 'offline',
                'venue'            => 'Hall A',
                'address'          => '12 Road',
                'entry_type'       => 'rsvp',
                'show_guest_count' => 'yes',
            ], $event),
        ];
    }

    private function validate(array $data, array $request)
    {
        return apply_filters('fluent_community/feed/new_feed_data_type_event', array_merge(['meta' => []], $data), $request);
    }

    private function savePost(array $data, $message = 'Rolled back.')
    {
        return FcomFeed::create(array_merge($data, [
            'user_id'          => $this->host,
            'title'            => 'Integration event post',
            'slug'             => 'fe-test-' . strtolower(wp_generate_password(10, false, false)),
            'message'          => $message,
            'message_rendered' => $message === '' ? '' : '<p>' . esc_html($message) . '</p>',
            'type'             => 'text',
            'privacy'          => 'public',
            'status'           => 'published',
        ]));
    }

    private function assertNotWPError($value)
    {
        $this->assertFalse(is_wp_error($value), is_wp_error($value) ? $value->get_error_message() : '');
    }

    private function assertWPErrorCode($code, $value)
    {
        $this->assertInstanceOf(\WP_Error::class, $value);
        $this->assertSame($code, $value->get_error_code());
    }
}
