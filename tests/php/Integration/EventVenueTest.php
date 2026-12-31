<?php

namespace FluentEvent\Tests\Integration;

use FluentEvent\App\Models\Event;
use FluentEvent\App\Services\VenueService;
use FluentEvent\Tests\IntegrationTestCase;

/**
 * An event picks a saved venue and keeps only the reference: its place is read from the venue, so
 * later edits reach it. A deleted venue leaves its details on the event; old events keep their own.
 */
class EventVenueTest extends IntegrationTestCase
{
    private $venue;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actAs($this->createAdmin());

        $this->venue = $this->rest('POST', 'venues', [
            'name'     => 'Linked Test Hall ' . wp_generate_password(6, false, false),
            'address'  => '12 Kingsway',
            'city'     => 'London',
            'zip_code' => 'WC2B 6XF',
            'country'  => 'United Kingdom',
            'map_url'  => 'https://maps.example.com/kingsway',
        ])['data']['venue'];
    }

    private function pick(Event $event, array $overrides = [])
    {
        return $this->rest('PATCH', "events/{$event->id}", $this->eventPayload($event, array_merge([
            'venue_id' => $this->venue['id'],
            'venue'    => 'Typed name that loses',
            'address'  => 'Typed address that loses',
        ], $overrides)));
    }

    private function meta(Event $event)
    {
        return Event::query()->find($event->id)->meta;
    }

    private function location(Event $event)
    {
        return VenueService::eventLocation(Event::query()->find($event->id));
    }

    private function newVenue($name, array $overrides = [])
    {
        return array_merge([
            'venue_source' => 'new',
            'venue_id'     => null,
            'venue'        => $name,
            'address'      => '7 Mill Lane',
            'city'         => 'Bristol',
            'zip_code'     => 'BS1 4ST',
            'country'      => 'United Kingdom',
            'map_url'      => 'https://maps.example.com/mill',
        ], $overrides);
    }

    public function test_a_landing_page_row_names_the_linked_venue()
    {
        $event = $this->createEvent();
        $this->pick($event);
        $event = Event::query()->with(['calendar'])->find($event->id);

        $row = new \ReflectionMethod(\FluentEvent\App\Hooks\Handlers\FrontEndHandler::class, 'eventRow');
        $row->setAccessible(true);

        $this->assertSame($this->venue['name'], $row->invoke(new \FluentEvent\App\Hooks\Handlers\FrontEndHandler(), $event, $event->calendar)['location']);
    }

    public function test_priming_a_list_costs_the_same_however_long_it_is()
    {
        $events = [];
        foreach (range(1, 3) as $i) {
            $event = $this->createEvent();
            $this->pick($event);
            $events[] = Event::query()->find($event->id);
        }

        global $wpdb;
        $count = function ($events) use ($wpdb) {
            wp_cache_flush();
            $before = $wpdb->num_queries;
            VenueService::primeEvents($events);
            foreach ($events as $event) {
                VenueService::eventLocation($event);
            }

            return $wpdb->num_queries - $before;
        };

        // The cost doesn't grow with the list.
        $this->assertSame($count(array_slice($events, 0, 1)), $count($events));
    }

    public function test_picking_a_saved_venue_stores_only_the_reference()
    {
        $event = $this->createEvent();

        $response = $this->pick($event);

        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));
        $this->assertSame('', $this->meta($event)['venue']);
        $this->assertSame('', $this->meta($event)['address']);

        $location = $this->location($event);
        $this->assertSame($this->venue['id'], $location['venue_id']);
        $this->assertSame($this->venue['name'], $location['venue']);
        $this->assertSame('12 Kingsway, London WC2B 6XF, United Kingdom', $location['full_address']);
        $this->assertSame($location, $this->rest('GET', "events/{$event->id}")['data']['event']['location']);
    }

    public function test_editing_the_venue_shows_on_every_event_linked_to_it()
    {
        $first = $this->createEvent();
        $second = $this->createEvent();
        $untouched = $this->createEvent([], ['venue' => 'Elsewhere', 'address' => '9 Other Road']);
        $this->pick($first);
        $this->pick($second);

        $this->rest('PATCH', "venues/{$this->venue['id']}", [
            'name'    => 'Renamed Test Hall ' . wp_generate_password(6, false, false),
            'address' => '14 Kingsway',
            'city'    => 'Leeds',
        ]);

        foreach ([$first, $second] as $event) {
            $this->assertSame('14 Kingsway', $this->location($event)['address']);
            $this->assertSame('Leeds', $this->location($event)['city']);
            $this->assertSame('', $this->location($event)['map_url']);
        }

        $this->assertSame('9 Other Road', $this->location($untouched)['address']);
    }

    public function test_an_old_event_without_a_venue_reads_its_own_details_and_keeps_them_on_save()
    {
        $event = $this->createEvent([], ['venue' => 'Old Hall', 'address' => '1 Old Road']);

        $this->assertNull($this->location($event)['venue_id']);
        $this->assertSame('Old Hall', $this->location($event)['venue']);

        // The form sends an old event's details back without a source; they stay its own.
        $response = $this->pick($event, ['venue_id' => null, 'venue' => 'Old Hall', 'address' => '1 Old Road']);

        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));
        $this->assertSame('1 Old Road', $this->meta($event)['address']);
        $this->assertFalse(get_term_by('name', 'Old Hall', 'fevent_venue'));
    }

    public function test_switching_to_a_saved_venue_clears_the_old_details()
    {
        $event = $this->createEvent([], ['venue' => 'Old Hall', 'address' => '1 Old Road']);

        $this->pick($event, ['venue_source' => 'saved']);

        $this->assertSame('', $this->meta($event)['address']);
        $this->assertSame('12 Kingsway', $this->location($event)['address']);
    }

    public function test_saved_venue_chosen_but_none_picked_asks_for_one()
    {
        $event = $this->createEvent();

        $response = $this->pick($event, ['venue_source' => 'saved', 'venue_id' => null]);

        $this->assertSame(422, $response['status']);
        $this->assertStringContainsString('Choose a saved venue.', wp_json_encode($response['data']));
    }

    public function test_new_venue_creates_a_saved_venue_and_links_it()
    {
        $event = $this->createEvent();
        $name = 'Mill Hall ' . wp_generate_password(6, false, false);

        $response = $this->pick($event, $this->newVenue($name));

        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));
        $venueId = VenueService::eventVenueId($event->post_id);
        $this->assertNotNull($venueId);

        $venue = VenueService::format(VenueService::find($venueId));
        $this->assertSame($name, $venue['name']);
        $this->assertSame('BS1 4ST', $venue['zip_code']);
        $this->assertSame('', $this->meta($event)['city']);
        $this->assertSame('Bristol', $this->location($event)['city']);
    }

    public function test_new_venue_needs_a_name_and_an_address_and_a_free_name()
    {
        $event = $this->createEvent();

        $nameless = $this->pick($event, $this->newVenue('', ['address' => '']));
        $this->assertSame(422, $nameless['status']);
        $this->assertStringContainsString('An in-person or hybrid event needs a venue name.', wp_json_encode($nameless['data']));
        $this->assertStringContainsString('Address is required.', wp_json_encode($nameless['data']));

        $taken = $this->pick($event, $this->newVenue($this->venue['name']));
        $this->assertSame(422, $taken['status']);
        $this->assertStringContainsString('A venue with this name already exists.', wp_json_encode($taken['data']));
    }

    public function test_new_venue_gets_the_map_link_check()
    {
        $event = $this->createEvent();

        $response = $this->pick($event, $this->newVenue('Map Hall ' . wp_generate_password(6, false, false), ['map_url' => 'http://testinglink']));

        $this->assertSame(422, $response['status']);
        $this->assertStringContainsString('Please provide a valid URL.', wp_json_encode($response['data']));
    }

    public function test_a_new_venue_keeps_the_encoded_characters_of_its_map_link()
    {
        $link = 'https://maps.google.com/?q=New%20York%2C+NY';
        $event = $this->createEvent();

        $this->assertSame(200, $this->pick($event, $this->newVenue('Encoded Hall ' . wp_generate_password(6, false, false), ['map_url' => $link]))['status']);
        $this->assertSame($link, $this->location($event)['map_url']);

        $script = $this->pick($event, $this->newVenue('Script Hall ' . wp_generate_password(6, false, false), ['map_url' => 'javascript:alert(1)']));
        $this->assertSame(422, $script['status']);
    }

    public function test_a_failed_event_save_leaves_no_new_venue_behind()
    {
        $name = 'Orphan Hall ' . wp_generate_password(6, false, false);
        $payload = $this->eventPayload($this->createEvent(), $this->newVenue($name));
        add_filter('wp_insert_post_empty_content', '__return_true');

        $response = $this->rest('POST', 'events', $payload);

        remove_filter('wp_insert_post_empty_content', '__return_true');
        $this->assertSame(422, $response['status'], wp_json_encode($response['data']));
        $this->assertFalse(get_term_by('name', $name, 'fevent_venue'));
    }

    public function test_a_venue_deleted_during_the_save_fails_it_and_keeps_the_old_details()
    {
        $event = $this->createEvent([], ['venue' => 'Old Hall', 'address' => '1 Old Road']);
        $venueId = $this->venue['id'];
        $deleteVenue = function () use ($venueId) {
            wp_delete_term($venueId, 'fevent_venue');
        };
        add_action('save_post_fevent_event', $deleteVenue);

        $response = $this->pick($event);

        remove_action('save_post_fevent_event', $deleteVenue);
        $this->assertSame(422, $response['status'], wp_json_encode($response['data']));
        $this->assertSame('Old Hall', $this->location($event)['venue']);
    }

    public function test_a_venue_deleted_right_after_validation_fails_the_save_and_keeps_the_old_details()
    {
        $event = $this->createEvent([], ['venue' => 'Old Hall', 'address' => '1 Old Road']);
        $venueId = (int) $this->venue['id'];
        $deleted = false;
        // Validation reads the venue first; deleting it during that read leaves it gone for the rest of the save.
        $deleteOnRead = function ($term) use ($venueId, &$deleted) {
            if (!$deleted && $term instanceof \WP_Term && (int) $term->term_id === $venueId) {
                $deleted = true;
                wp_delete_term($venueId, 'fevent_venue');
            }
            return $term;
        };
        add_filter('get_term', $deleteOnRead);

        $response = $this->pick($event);

        remove_filter('get_term', $deleteOnRead);
        $this->assertTrue($deleted);
        $this->assertSame(422, $response['status'], wp_json_encode($response['data']));
        $this->assertSame('Old Hall', $this->location($event)['venue']);
    }

    public function test_an_old_event_sent_back_untouched_as_new_venue_keeps_its_details()
    {
        $event = $this->createEvent([], ['venue' => 'Old Hall', 'address' => '']);

        $untouched = $this->pick($event, ['venue_source' => 'new', 'venue_id' => null, 'venue' => 'Old Hall', 'address' => '']);

        $this->assertSame(200, $untouched['status'], wp_json_encode($untouched['data']));
        $this->assertFalse(get_term_by('name', 'Old Hall', 'fevent_venue'));
        $this->assertSame('Old Hall', $this->location($event)['venue']);

        $changed = $this->pick($event, $this->newVenue('Old Hall', ['address' => '2 New Road']));

        $this->assertSame(200, $changed['status'], wp_json_encode($changed['data']));
        $this->assertNotFalse(get_term_by('name', 'Old Hall', 'fevent_venue'));
        $this->assertSame('2 New Road', $this->location($event)['address']);
    }

    public function test_a_hybrid_event_takes_a_saved_venue_and_keeps_its_online_url()
    {
        $event = $this->createEvent();

        $response = $this->pick($event, ['venue_type' => 'hybrid', 'online_meeting_url' => 'https://meet.example.com/hybrid']);

        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));
        $location = $this->location($event);
        $this->assertSame('hybrid', $location['type']);
        $this->assertSame('12 Kingsway', $location['address']);
        $this->assertSame('https://meet.example.com/hybrid', $location['online_url']);
    }

    public function test_an_online_event_drops_its_venue()
    {
        $event = $this->createEvent();
        $this->pick($event);

        $this->pick($event, ['venue_type' => 'online', 'online_meeting_url' => 'https://meet.example.com/x']);

        $location = $this->location($event);
        $this->assertSame('online', $location['type']);
        $this->assertSame('', $location['venue']);
        $this->assertSame('https://meet.example.com/x', $location['online_url']);
        $this->assertNull(VenueService::eventVenueId($event->post_id));
    }

    public function test_a_venue_that_no_longer_exists_is_refused()
    {
        $event = $this->createEvent();

        $response = $this->pick($event, ['venue_id' => 999999]);

        $this->assertSame(422, $response['status']);
        $this->assertStringContainsString('This venue no longer exists.', wp_json_encode($response['data']));
    }

    public function test_deleting_the_venue_leaves_its_events_its_details()
    {
        $event = $this->createEvent();
        $this->pick($event);

        $this->rest('DELETE', "venues/{$this->venue['id']}");

        $this->assertSame($this->venue['name'], $this->meta($event)['venue']);
        $this->assertSame('London', $this->meta($event)['city']);
        $this->assertNull($this->location($event)['venue_id']);
        $this->assertSame('London', $this->location($event)['city']);
    }

    public function test_an_event_linked_while_the_venue_is_deleted_keeps_its_details()
    {
        $late = $this->createEvent();
        $venueId = $this->venue['id'];
        // Links the event while delete() reads the venue's details, before its transaction opens.
        $linked = false;
        $linkLate = function ($value, $termId) use ($late, $venueId, &$linked) {
            if (!$linked && (int) $termId === (int) $venueId) {
                $linked = true;
                wp_set_object_terms($late->post_id, [(int) $venueId], 'fevent_venue');
            }
            return $value;
        };
        add_filter('get_term_metadata', $linkLate, 10, 2);

        $this->rest('DELETE', "venues/{$venueId}");

        remove_filter('get_term_metadata', $linkLate, 10);
        $this->assertSame($this->venue['name'], $this->meta($late)['venue'] ?? null);
        $this->assertSame('London', $this->location($late)['city']);
    }

    public function test_deleting_a_venue_reads_its_links_and_events_with_a_lock_so_a_concurrent_edit_survives()
    {
        $event = $this->createEvent();
        $this->pick($event);
        $eventReads = [];
        $linkReads = [];
        $venueReads = [];
        $capture = function ($sql) use (&$eventReads, &$linkReads, &$venueReads) {
            if (stripos(ltrim($sql), 'select') !== 0) {
                return $sql;
            }
            if (stripos($sql, 'fevent_event_details') !== false) {
                $eventReads[] = $sql;
            } elseif (stripos($sql, 'term_relationships') !== false) {
                $linkReads[] = $sql;
            } elseif (stripos($sql, 'from `' . $GLOBALS['wpdb']->term_taxonomy . '`') !== false) {
                $venueReads[] = $sql;
            }
            return $sql;
        };
        add_filter('query', $capture);

        $this->rest('DELETE', "venues/{$this->venue['id']}");

        remove_filter('query', $capture);
        // Two connections can't share the harness's open transaction, so the test pins the locking read itself.
        $this->assertNotEmpty($eventReads);
        $this->assertStringContainsStringIgnoringCase('for update', end($eventReads));
        $this->assertNotEmpty($linkReads);
        $this->assertStringContainsStringIgnoringCase('for update', $linkReads[0]);
        $this->assertNotEmpty($venueReads);
        $this->assertStringContainsStringIgnoringCase('for update', $venueReads[0]);
    }

    public function test_linking_a_venue_takes_a_shared_lock_on_it_so_a_delete_cannot_miss_the_link()
    {
        $event = $this->createEvent();
        $venueReads = [];
        $capture = function ($sql) use (&$venueReads) {
            if (stripos(ltrim($sql), 'select') === 0 && stripos($sql, 'from `' . $GLOBALS['wpdb']->term_taxonomy . '`') !== false) {
                $venueReads[] = $sql;
            }
            return $sql;
        };
        add_filter('query', $capture);

        $response = $this->pick($event);

        remove_filter('query', $capture);
        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));
        $this->assertNotEmpty($venueReads);
        $this->assertStringContainsStringIgnoringCase('lock in share mode', $venueReads[0]);
    }
}
