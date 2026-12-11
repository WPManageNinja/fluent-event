<?php

namespace FluentEvent\Tests\Integration;

use FluentCommunity\App\Models\Feed as FcomFeed;
use FluentCommunity\App\Models\User as FcomUser;
use FluentCommunity\App\Services\Helper as FcomHelper;
use FluentEvent\App\Models\Event;
use FluentEvent\App\Models\Guest;
use FluentEvent\App\Models\Meta;
use FluentEvent\Modules\FluentCommunity\CommunityEvents;
use FluentEvent\Tests\IntegrationTestCase;

/**
 * Which community events a viewer can list and RSVP to: the space privacy boundary.
 * fcom decides access — members see public spaces plus the ones they joined; logged-out
 * visitors see public spaces only when the portal itself is public.
 */
class CommunityVisibilityTest extends IntegrationTestCase
{
    /** @var int */
    private $member;

    /** @var string Unique title prefix, so the list shows only this test's events. */
    private $token;

    /** @var array<string, int> privacy => space id */
    private $spaces = [];

    /** @var array<string, Event> privacy => event in that space */
    private $events = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (!defined('FLUENT_COMMUNITY_PLUGIN_VERSION')) {
            $this->markTestSkipped('FluentCommunity is not active.');
        }

        $this->token = 'fe-vis-' . strtolower(wp_generate_password(8, false, false));
        $this->setPortalAccess('logged_in');

        foreach (['public', 'private', 'secret', 'private_joined'] as $key) {
            $this->spaces[$key] = $this->createSpace($key === 'private_joined' ? 'private' : $key);
            $this->events[$key] = $this->spaceEvent($this->spaces[$key], $key);
        }

        $this->member = $this->createUser('subscriber');
        FcomHelper::addToSpace($this->spaces['private_joined'], $this->member, 'member', 'by_admin');
        $this->actAs($this->member);
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            // generalSettings() keeps a static copy; drop the one this test forced, even if teardown failed.
            if (defined('FLUENT_COMMUNITY_PLUGIN_VERSION')) {
                FcomHelper::generalSettings(false);
            }
        }
    }

    public function test_a_member_lists_events_from_public_spaces_and_spaces_they_joined_only()
    {
        $listed = $this->listedEventIds();

        $this->assertContains($this->events['public']->id, $listed);
        $this->assertContains($this->events['private_joined']->id, $listed);
        $this->assertNotContains($this->events['private']->id, $listed, 'An unjoined private space leaked into the list.');
        $this->assertNotContains($this->events['secret']->id, $listed, 'An unjoined secret space leaked into the list.');
    }

    public function test_a_member_cannot_rsvp_to_events_in_private_or_secret_spaces_they_have_not_joined()
    {
        foreach (['private', 'secret'] as $key) {
            $response = $this->rest('POST', "community/events/{$this->events[$key]->id}/register", ['status' => 'going']);

            $this->assertSame(404, $response['status'], "RSVP to an unjoined {$key} space must look like the event does not exist.");
            $this->assertSame(0, Guest::query()->where('event_id', $this->events[$key]->id)->count());
        }

        $joined = $this->rest('POST', "community/events/{$this->events['private_joined']->id}/register", ['status' => 'going']);
        $this->assertSame(200, $joined['status']);
    }

    public function test_a_draft_event_in_a_visible_space_is_not_listed()
    {
        $draft = $this->spaceEvent($this->spaces['public'], 'draft', ['status' => 'draft']);

        $this->assertNotContains($draft->id, $this->listedEventIds());
    }

    public function test_an_unlisted_event_stays_in_the_portal_list()
    {
        $unlisted = $this->spaceEvent($this->spaces['public'], 'unlisted', ['status' => 'unlisted']);

        $this->assertContains($unlisted->id, $this->listedEventIds());
    }

    public function test_an_event_whose_author_is_not_active_in_the_community_is_hidden_until_reactivated()
    {
        $hidden = $this->spaceEvent($this->spaces['public'], 'blocked-author', [], 'blocked');

        $this->assertNotContains($hidden->id, $this->listedEventIds());
        $this->assertSame(404, $this->rest('POST', "community/events/{$hidden->id}/register", ['status' => 'going'])['status']);

        $this->wpdb->update($this->table('fcom_xprofile'), ['status' => 'active'], ['user_id' => FcomFeed::query()->find(CommunityEvents::feedIdOf($hidden))->user_id]);

        $this->assertContains($hidden->id, $this->listedEventIds());
    }

    // After a reset fcom can hand an old event's post id to a new post; only a post naming the event back counts.
    public function test_an_event_whose_post_belongs_to_another_event_is_not_listed_or_searched()
    {
        $linked = $this->spaceEvent($this->spaces['public'], 'linked');
        $stale = $this->spaceEvent($this->spaces['public'], 'stale');
        Meta::query()
            ->where('object_type', Meta::OBJECT_TYPE_EVENT)
            ->where('object_id', $stale->id)
            ->where('meta_key', CommunityEvents::FEED_META_KEY)
            ->update(['value' => CommunityEvents::feedIdOf($linked)]);

        $listed = $this->listedEventIds();
        $searched = array_column(CommunityEvents::search((object) ['terms' => [$this->token]], null, ['limit' => 50])['items'] ?? [], 'id');

        $this->assertContains($linked->id, $listed);
        $this->assertNotContains($stale->id, $listed, 'An event whose post names another event leaked into the list.');
        $this->assertContains($linked->id, array_map('intval', $searched));
        $this->assertNotContains($stale->id, array_map('intval', $searched), 'An event whose post names another event leaked into search.');
    }

    public function test_a_logged_out_visitor_on_a_public_portal_lists_public_space_events_only()
    {
        $this->setPortalAccess('public');
        $this->actAs(0);

        $listed = $this->listedEventIds();

        $this->assertContains($this->events['public']->id, $listed);
        $this->assertNotContains($this->events['private_joined']->id, $listed);
        $this->assertNotContains($this->events['private']->id, $listed);
        $this->assertNotContains($this->events['secret']->id, $listed);
    }

    public function test_a_logged_out_visitor_gets_no_events_when_the_portal_is_members_only()
    {
        $this->actAs(0);

        $this->assertContains($this->rest('GET', 'community/events', ['search' => $this->token])['status'], [401, 403]);
    }

    public function test_a_community_wide_event_is_listed_without_a_space_and_left_out_of_a_space_filter()
    {
        $global = $this->spaceEvent(null, 'community-wide');

        $items = array_column($this->listed(), null, 'id');
        $this->assertArrayHasKey($global->id, $items);
        $this->assertSame('', $items[$global->id]['space_slug']);
        $this->assertNull($items[$global->id]['space'], 'A community-wide event must carry no space icon.');
        $this->assertSame('Integration public space', $items[$this->events['public']->id]['space']['title']);

        $publicSlug = $this->wpdb->get_var($this->wpdb->prepare("SELECT slug FROM {$this->table('fcom_spaces')} WHERE id = %d", $this->spaces['public']));
        $this->assertNotContains($global->id, $this->listedEventIds(['space' => $publicSlug]));
    }

    public function test_a_logged_out_visitor_on_a_public_portal_sees_community_wide_events()
    {
        $global = $this->spaceEvent(null, 'community-wide');
        $this->setPortalAccess('public');
        $this->actAs(0);

        $this->assertContains($global->id, $this->listedEventIds());
    }

    public function test_a_member_of_no_space_lists_and_searches_public_space_and_community_wide_events()
    {
        $global = $this->spaceEvent(null, 'community-wide');
        $this->actAs($this->createUser('subscriber'));

        foreach ([$this->listedEventIds(), $this->searchedEventIds()] as $ids) {
            $this->assertContains($this->events['public']->id, $ids);
            $this->assertContains($global->id, $ids);
            $this->assertNotContains($this->events['private']->id, $ids);
            $this->assertNotContains($this->events['secret']->id, $ids);
            $this->assertNotContains($this->events['private_joined']->id, $ids);
        }
    }

    // As in fcom's feed, an author keeps seeing their own post in a space they are not (or no longer) a member of.
    public function test_an_author_outside_a_private_space_still_lists_their_own_event_there_only()
    {
        $authorId = (int) FcomFeed::query()->find(CommunityEvents::feedIdOf($this->events['private']))->user_id;
        $this->actAs($authorId);

        $listed = $this->listedEventIds();

        $this->assertContains($this->events['private']->id, $listed);
        $this->assertNotContains($this->events['secret']->id, $listed);
        $this->assertNotContains($this->events['private_joined']->id, $listed);
    }

    public function test_a_member_lists_events_of_a_secret_space_they_joined()
    {
        FcomHelper::addToSpace($this->spaces['secret'], $this->member, 'member', 'by_admin');

        $this->assertContains($this->events['secret']->id, $this->listedEventIds());
    }

    public function test_a_pending_member_does_not_list_events_of_the_private_space_they_asked_to_join()
    {
        FcomHelper::addToSpace($this->spaces['private'], $this->member, 'member', 'by_admin');
        $this->wpdb->update($this->table('fcom_space_user'), ['status' => 'pending'], ['space_id' => $this->spaces['private'], 'user_id' => $this->member]);

        $this->assertNotContains($this->events['private']->id, $this->listedEventIds());
    }

    public function test_a_community_admin_or_moderator_lists_events_of_every_space()
    {
        foreach (['admin', 'moderator'] as $role) {
            $userId = $this->createUser('subscriber');
            FcomUser::query()->find($userId)->updateCustomMeta('_user_community_roles', [$role]);
            $this->actAs($userId);

            $listed = $this->listedEventIds();

            foreach (['public', 'private', 'secret', 'private_joined'] as $key) {
                $this->assertContains($this->events[$key]->id, $listed, "A community {$role} missed the {$key} space.");
            }
        }
    }

    public function test_an_author_no_longer_lists_their_own_event_once_its_space_is_deleted()
    {
        $authorId = (int) FcomFeed::query()->find(CommunityEvents::feedIdOf($this->events['private']))->user_id;
        $this->wpdb->delete($this->table('fcom_spaces'), ['id' => $this->spaces['private']]);
        $this->actAs($authorId);

        $this->assertNotContains($this->events['private']->id, $this->listedEventIds());
    }

    public function test_a_viewer_whose_community_profile_is_blocked_is_refused()
    {
        FcomHelper::addToSpace($this->spaces['public'], $this->member, 'member', 'by_admin');
        $this->wpdb->update($this->table('fcom_xprofile'), ['status' => 'blocked'], ['user_id' => $this->member]);

        $this->assertContains($this->rest('GET', 'community/events', ['search' => $this->token])['status'], [401, 403]);
    }

    public function test_a_portal_limited_to_roles_refuses_other_users_and_lists_for_allowed_ones()
    {
        $this->setPortalAccess('role_based', ['author']);

        $this->assertContains($this->rest('GET', 'community/events', ['search' => $this->token])['status'], [401, 403]);

        // fcom lets an allowed role in only with an active community profile.
        $authorId = $this->createUser('author');
        FcomUser::query()->find($authorId)->syncXProfile();
        $this->actAs($authorId);
        $listed = $this->listedEventIds();
        $this->assertContains($this->events['public']->id, $listed);
        $this->assertNotContains($this->events['private']->id, $listed);
    }

    public function test_search_follows_the_same_space_access_as_the_list()
    {
        $searched = $this->searchedEventIds();

        $this->assertContains($this->events['public']->id, $searched);
        $this->assertContains($this->events['private_joined']->id, $searched);
        $this->assertNotContains($this->events['private']->id, $searched);
        $this->assertNotContains($this->events['secret']->id, $searched);

        $this->setPortalAccess('public');
        $this->actAs(0);
        $this->assertSame([$this->events['public']->id], $this->searchedEventIds());
    }

    public function test_filtering_by_a_space_the_member_cannot_read_lists_nothing()
    {
        foreach (['private', 'secret'] as $key) {
            $slug = $this->wpdb->get_var($this->wpdb->prepare("SELECT slug FROM {$this->table('fcom_spaces')} WHERE id = %d", $this->spaces[$key]));

            $this->assertSame([], $this->listedEventIds(['space' => $slug]));
            $this->assertSame([], array_column(CommunityEvents::search((object) ['terms' => [$this->token]], null, ['limit' => 50, 'space' => $slug])['items'], 'id'));
        }
    }

    // The list (SQL scopes in whereVisible) and the event page + RSVP (canViewFeed) are two rules; this pins them together.
    public function test_every_event_the_list_or_search_shows_a_viewer_also_opens_for_them()
    {
        $this->spaceEvent(null, 'community-wide');
        $this->spaceEvent($this->spaces['public'], 'unlisted', ['status' => 'unlisted']);
        $this->spaceEvent($this->spaces['public'], 'blocked-author', [], 'blocked');

        $privateAuthor = (int) FcomFeed::query()->find(CommunityEvents::feedIdOf($this->events['private']))->user_id;
        $communityAdmin = $this->createUser('subscriber');
        FcomUser::query()->find($communityAdmin)->updateCustomMeta('_user_community_roles', ['admin']);

        $viewers = [
            'member'           => function () { $this->actAs($this->member); },
            'member of none'   => function () { $this->actAs($this->createUser('subscriber')); },
            'private author'   => function () use ($privateAuthor) { $this->actAs($privateAuthor); },
            'community admin'  => function () use ($communityAdmin) { $this->actAs($communityAdmin); },
            'logged-out guest' => function () {
                $this->setPortalAccess('public');
                $this->actAs(0);
            },
        ];

        foreach ($viewers as $viewer => $become) {
            $become();
            $shown = array_unique(array_merge($this->listedEventIds(), $this->searchedEventIds()));

            $this->assertNotEmpty($shown, "The {$viewer} should see some events.");

            foreach ($shown as $eventId) {
                list($event) = CommunityEvents::visibleEvent($eventId);
                $this->assertNotNull($event, "Event {$eventId} is listed for the {$viewer} but its page and RSVP refuse them.");
            }
        }
    }

    public function test_the_event_page_finds_a_community_wide_event_only_without_a_space_in_its_url()
    {
        $global = $this->spaceEvent(null, 'community-wide');
        $slug = get_post($global->post_id)->post_name;
        $spaceEventSlug = get_post($this->events['public']->post_id)->post_name;
        $publicSlug = $this->wpdb->get_var($this->wpdb->prepare("SELECT slug FROM {$this->table('fcom_spaces')} WHERE id = %d", $this->spaces['public']));

        $this->assertSame(200, $this->rest('GET', 'community/events/by-slug', ['slug' => $slug])['status']);
        $this->assertSame(404, $this->rest('GET', 'community/events/by-slug', ['slug' => $slug, 'space' => $publicSlug])['status']);
        $this->assertSame(404, $this->rest('GET', 'community/events/by-slug', ['slug' => $spaceEventSlug])['status'], 'A space event opened without its space must not be found.');
    }

    private function listed(array $params = [])
    {
        $response = $this->rest('GET', 'community/events', array_merge(['search' => $this->token, 'per_page' => 50], $params));
        $this->assertSame(200, $response['status']);

        return $response['data']['events'];
    }

    private function listedEventIds(array $params = [])
    {
        return array_map('intval', array_column($this->listed($params), 'id'));
    }

    private function searchedEventIds()
    {
        $items = CommunityEvents::search((object) ['terms' => [$this->token]], null, ['limit' => 50])['items'];

        return array_map('intval', array_column($items, 'id'));
    }

    private function setPortalAccess($level, array $roles = [])
    {
        $this->addTestFilter('pre_option_fluent_community_settings', function () use ($level, $roles) {
            return ['access' => ['acess_level' => $level, 'access_roles' => $roles]];
        });

        FcomHelper::generalSettings(false);
    }

    private function createSpace($privacy)
    {
        $this->wpdb->insert($this->table('fcom_spaces'), [
            'title'   => 'Integration ' . $privacy . ' space',
            'slug'    => 'fe-test-' . strtolower(wp_generate_password(10, false, false)),
            'type'    => 'community',
            'privacy' => $privacy,
            'status'  => 'published',
        ]);

        return (int) $this->wpdb->insert_id;
    }

    /**
     * An event posted in the space, linked both ways as FeedHandler::createEvent() leaves it.
     */
    private function spaceEvent($spaceId, $label, array $overrides = [], $authorStatus = 'active')
    {
        $event = $this->createEvent(array_merge(['title' => "{$this->token} {$label}"], $overrides));
        $authorId = $this->createUser('editor');

        $this->wpdb->insert($this->table('fcom_xprofile'), [
            'user_id'  => $authorId,
            'username' => 'fe-test-' . $authorId,
            'status'   => $authorStatus,
        ]);

        $feed = FcomFeed::create([
            'user_id'          => $authorId,
            'title'            => 'Integration event post',
            'slug'             => 'fe-test-' . strtolower(wp_generate_password(10, false, false)),
            'message'          => 'Rolled back.',
            'message_rendered' => '<p>Rolled back.</p>',
            'type'             => 'text',
            'content_type'     => CommunityEvents::CONTENT_TYPE,
            'space_id'         => $spaceId,
            'privacy'          => 'public',
            'status'           => 'published',
            'meta'             => ['event_id' => (int) $event->id],
        ]);

        Meta::query()->create([
            'object_type' => Meta::OBJECT_TYPE_EVENT,
            'object_id'   => $event->id,
            'meta_key'    => CommunityEvents::FEED_META_KEY,
            'value'       => (int) $feed->id,
        ]);

        return $event;
    }
}
