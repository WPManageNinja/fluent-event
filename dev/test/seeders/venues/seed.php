<?php
/**
 * Venues QA dummy data for FluentEvent — local development only.
 *
 *   wp eval-file wp-content/plugins/fluent-event/dev/test/seeders/venues/seed.php          seed
 *   wp eval-file wp-content/plugins/fluent-event/dev/test/seeders/venues/seed.php reset    remove it all
 *
 * A venue is a `fevent_venue` term: its name, plus the address, city, ZIP code, country and map link as term
 * meta. Those are the only fields the Venues page has, so they are the only ones seeded. Venues go through
 * VenueService::create(), the admin's own write; the demo events through EventService::createEvent(), linked
 * to their venue the way the event form links one. No fluent_event/* hook fires, so nothing is emailed and no
 * reminder is scheduled.
 *
 * Every seeded venue carries the `_fe_qa_seed` term meta, and everything created is listed in the
 * `fluent_event_venue_seed` option, which `reset` reads to remove exactly that and nothing else. Existing
 * venues and events are never touched; a name already taken is skipped.
 */

defined('ABSPATH') || exit;

if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

use FluentEvent\App\Http\Requests\EventRequest;
use FluentEvent\App\Models\Calendar;
use FluentEvent\App\Models\Event;
use FluentEvent\App\Models\Guest;
use FluentEvent\App\Services\EventService;
use FluentEvent\App\Services\VenueService;

const FE_VENUE_SEED_OPTION = 'fluent_event_venue_seed';
const FE_VENUE_SEED_MARK = '_fe_qa_seed';

$feVenueArgs = isset($args) ? (array) $args : [];

if (in_array('reset', $feVenueArgs, true)) {
    fe_venue_seed_reset();
    return;
}

if (get_option(FE_VENUE_SEED_OPTION)) {
    WP_CLI::error('The venues QA data is already seeded. Run with `reset` first.');
}

fe_venue_seed();

// ─────────────────────────────────────────────────────────────────────────────

function fe_venue_seed_reset()
{
    $manifest = (array) get_option(FE_VENUE_SEED_OPTION, []);
    if (!$manifest) {
        WP_CLI::success('Nothing to remove.');
        return;
    }

    // The events first, so deleting a venue has no event left to copy its details onto.
    $eventIds = array_map('intval', (array) ($manifest['events'] ?? []));
    if ($eventIds) {
        Guest::query()->whereIn('event_id', $eventIds)->delete();
        Event::query()->whereIn('id', $eventIds)->delete();
    }
    foreach ((array) ($manifest['posts'] ?? []) as $postId) {
        wp_delete_post((int) $postId, true);
    }

    $venueCount = 0;
    foreach ((array) ($manifest['venues'] ?? []) as $termId) {
        // Only a term this seeder marked: a real venue that somehow took the same id stays.
        if (get_term_meta((int) $termId, FE_VENUE_SEED_MARK, true)) {
            wp_delete_term((int) $termId, 'fevent_venue');
            $venueCount++;
        }
    }

    $calendarIds = array_map('intval', (array) ($manifest['calendars'] ?? []));
    if ($calendarIds) {
        Calendar::query()->whereIn('id', $calendarIds)->delete();
    }

    delete_option(FE_VENUE_SEED_OPTION);
    WP_CLI::success(sprintf('Removed %d venues, %d events and %d calendar.', $venueCount, count($eventIds), count($calendarIds)));
}

function fe_venue_seed()
{
    $manifest = ['venues' => [], 'events' => [], 'posts' => [], 'calendars' => []];
    $admins = get_users(['role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'fields' => 'ID']);
    wp_set_current_user((int) ($admins[0] ?? 1));

    $venues = [];
    $skipped = [];
    // Oldest first: the Venues page lists the newest on top, so the list reads in this order reversed.
    foreach (array_reverse(fe_venue_seed_venues(), true) as $key => $venue) {
        if (term_exists($venue['name'], 'fevent_venue')) {
            $skipped[] = $venue['name'];
            continue;
        }

        $term = VenueService::create($venue);
        update_term_meta($term->term_id, FE_VENUE_SEED_MARK, '1');
        $venues[$key] = $term;
        $manifest['venues'][] = (int) $term->term_id;
    }

    // A calendar of its own, so no real calendar gains demo events.
    $calendar = Calendar::create([
        'title'  => 'Venue QA (demo)',
        'slug'   => sanitize_title('venue-qa-demo-' . wp_generate_password(6, false, false)),
        'status' => 'private',
        'meta'   => ['theme_color' => '#0E7490'],
    ]);
    $manifest['calendars'][] = (int) $calendar->id;

    $tz = wp_timezone_string();
    foreach (fe_venue_seed_events() as $spec) {
        if (empty($venues[$spec['venue']])) {
            continue;
        }

        $start = wp_date('Y-m-d', strtotime($spec['day'] . ' days')) . ' ' . $spec['from'] . ':00';
        $end = wp_date('Y-m-d', strtotime(($spec['day'] + ($spec['days'] ?? 0)) . ' days')) . ' ' . $spec['to'] . ':00';

        $data = [
            'title'            => $spec['title'],
            'calendar_id'      => (int) $calendar->id,
            'status'           => 'private',
            'start_at'         => $start,
            'end_at'           => $end,
            'timezone'         => $tz,
            'venue_type'       => $spec['venue_type'] ?? 'offline',
            'venue_source'     => 'saved',
            'venue_id'         => (int) $venues[$spec['venue']]->term_id,
            'online_meeting_url' => $spec['meeting_url'] ?? '',
            'entry_type'       => 'open',
            'show_guest_count' => 'yes',
            'capacity'         => 0,
            'show_spots_left'  => 'no',
            'waitlist'         => 'no',
            'start_display'    => 'relative',
            'description_md'   => 'Demo event from the venues QA seeder.',
        ];

        $event = EventService::createEvent(EventRequest::format($data));
        $manifest['events'][] = (int) $event->id;
        $manifest['posts'][] = (int) $event->post_id;
    }

    update_option(FE_VENUE_SEED_OPTION, $manifest, false);

    foreach ($skipped as $name) {
        WP_CLI::warning(sprintf('Skipped "%s": a venue with that name already exists.', $name));
    }
    WP_CLI::success(sprintf('Seeded %d venues and %d demo events (calendar "Venue QA (demo)").', count($manifest['venues']), count($manifest['events'])));
}

/**
 * Thirty venues of every kind the page should hold. The page has no type, capacity, image or contact fields,
 * so a venue's kind shows only in its name. Mixed on purpose: complete and sparse, short and very long, with and
 * without a map link, many countries and scripts. Map links use example.com, which never resolves to a real map.
 */
function fe_venue_seed_venues()
{
    return [
        // Complete: every field filled.
        'moscone'     => ['name' => 'Moscone Center West', 'address' => '800 Howard Street', 'city' => 'San Francisco', 'zip_code' => 'CA 94103', 'country' => 'United States', 'map_url' => 'https://maps.example.com/moscone-west'],
        'excel'       => ['name' => 'ExCeL London Convention Hall S10', 'address' => 'Royal Victoria Dock, 1 Western Gateway', 'city' => 'London', 'zip_code' => 'E16 1XL', 'country' => 'United Kingdom', 'map_url' => 'https://maps.example.com/excel-london'],
        'icc'         => ['name' => 'International Convention City Bashundhara', 'address' => 'Purbachal Express Highway, Kuril Bishwa Road', 'city' => 'Dhaka', 'zip_code' => '1229', 'country' => 'Bangladesh', 'map_url' => 'https://maps.example.com/iccb'],
        'messe'       => ['name' => 'Messe Berlin Hall 7.1c', 'address' => 'Messedamm 22', 'city' => 'Berlin', 'zip_code' => '14055', 'country' => 'Germany', 'map_url' => 'https://maps.example.com/messe-berlin'],
        'marina'      => ['name' => 'Marina Bay Sands Expo & Convention Centre', 'address' => '10 Bayfront Avenue, Level 4', 'city' => 'Singapore', 'zip_code' => '018956', 'country' => 'Singapore', 'map_url' => 'https://maps.example.com/mbs-expo'],
        'hilton'      => ['name' => 'Hilton Toronto — Grand Ballroom', 'address' => '145 Richmond Street West', 'city' => 'Toronto', 'zip_code' => 'M5H 2L2', 'country' => 'Canada', 'map_url' => 'https://maps.example.com/hilton-toronto'],
        'radisson'    => ['name' => 'Radisson Blu Water Garden Hotel', 'address' => 'Airport Road', 'city' => 'Dhaka', 'zip_code' => '1206', 'country' => 'Bangladesh', 'map_url' => 'https://maps.example.com/radisson-dhaka'],
        'sydney'      => ['name' => 'Sydney Opera House — Utzon Room', 'address' => 'Bennelong Point', 'city' => 'Sydney', 'zip_code' => 'NSW 2000', 'country' => 'Australia', 'map_url' => 'https://maps.example.com/utzon-room'],

        // Restaurants, banquet halls, coworking, training.
        'lantern'     => ['name' => 'The Lantern Room', 'address' => '4517 Washington Avenue', 'city' => 'Manchester', 'zip_code' => 'M1 2HF', 'country' => 'United Kingdom'],
        'juniper'     => ['name' => 'Juniper & Stone Restaurant', 'address' => '22 Rue du Faubourg Saint-Antoine', 'city' => 'Paris', 'zip_code' => '75012', 'country' => 'France', 'map_url' => 'https://maps.example.com/juniper-stone'],
        'senso'       => ['name' => 'Senso Banquet Hall', 'address' => 'Gulshan Avenue, Plot 54', 'city' => 'Dhaka', 'zip_code' => '1212', 'country' => 'Bangladesh'],
        'grandeur'    => ['name' => 'Grandeur Banquets & Conventions', 'address' => 'Sector 29, Near Leisure Valley', 'city' => 'Gurugram', 'zip_code' => '122001', 'country' => 'India'],
        'wework'      => ['name' => 'WeWork Kemp House', 'address' => '152–160 City Road', 'city' => 'London', 'zip_code' => 'EC1V 2NX', 'country' => 'United Kingdom', 'map_url' => 'https://maps.example.com/wework-kemp'],
        'factory'     => ['name' => 'Factory Görlitzer Park', 'address' => 'Lohmühlenstraße 65', 'city' => 'Berlin', 'zip_code' => '12435', 'country' => 'Germany'],
        'fluenthq'    => ['name' => 'FluentHQ Training Centre, Room 2', 'address' => 'House 42, Road 11, Banani', 'city' => 'Dhaka', 'zip_code' => '1213', 'country' => 'Bangladesh', 'map_url' => 'https://maps.example.com/fluenthq'],
        'academy'     => ['name' => 'Northwind Leadership Academy', 'address' => '9 Harbour Street, Suite 400', 'city' => 'Auckland', 'zip_code' => '1010', 'country' => 'New Zealand'],

        // Auditoriums, outdoor and community spaces.
        'auditorium'  => ['name' => 'Kresge Auditorium, MIT', 'address' => '48 Massachusetts Avenue', 'city' => 'Cambridge', 'zip_code' => 'MA 02139', 'country' => 'United States', 'map_url' => 'https://maps.example.com/kresge'],
        'tokyo'       => ['name' => '東京国際フォーラム ホールC', 'address' => '丸の内3丁目5−1', 'city' => '東京都千代田区', 'zip_code' => '100-0005', 'country' => '日本', 'map_url' => 'https://maps.example.com/tokyo-forum'],
        'parque'      => ['name' => 'Parque del Retiro — Open-Air Stage', 'address' => 'Plaza de la Independencia, 7', 'city' => 'Madrid', 'zip_code' => '28001', 'country' => 'Spain'],
        'rooftop'     => ['name' => 'Harborlight Pavilion Rooftop Garden', 'address' => '1901 Thornridge Circle', 'city' => 'Honolulu', 'zip_code' => 'HI 96813', 'country' => 'United States', 'map_url' => 'https://maps.example.com/harborlight'],
        'community'   => ['name' => 'Cedar Grove Community Centre', 'address' => '3891 Ranchview Drive', 'city' => 'Richardson', 'zip_code' => 'TX 75080', 'country' => 'United States'],
        'cairo'       => ['name' => 'مركز القاهرة الدولي للمؤتمرات', 'address' => 'طريق النصر، مدينة نصر', 'city' => 'القاهرة', 'country' => 'مصر'],

        // Sparse: only what the form requires, or nearly.
        'willow'      => ['name' => 'Willow Creek Hall', 'address' => '2715 Ash Drive'],
        'glasshouse'  => ['name' => 'The Glasshouse', 'address' => '4140 Parker Road', 'city' => 'Allentown'],
        'barn'        => ['name' => 'Old Mill Barn', 'address' => 'Lane 4, past the river bridge', 'country' => 'Ireland'],
        'loft'        => ['name' => 'Loft 9', 'address' => '9 Kalverstraat', 'zip_code' => '1012 NX'],

        // Long text: names near the 100-character limit, addresses that run for lines.
        'longname'    => ['name' => 'The Royal Horticultural Society Lindley Hall & Lawrence Hall Exhibition and Conference Centre', 'address' => '80 Vincent Square, Westminster', 'city' => 'London', 'zip_code' => 'SW1P 2PE', 'country' => 'United Kingdom', 'map_url' => 'https://maps.example.com/rhs-halls'],
        'longname2'   => ['name' => 'Bangabandhu Sheikh Mujibur Rahman Novo Theatre and Multipurpose Auditorium Complex, Main Hall', 'address' => 'Bijoy Sarani, Tejgaon', 'city' => 'Dhaka', 'zip_code' => '1215', 'country' => 'Bangladesh'],
        'longaddress' => ['name' => 'Riverside Innovation Campus', 'address' => 'Building C, Third Floor, East Wing (use the loading-bay entrance on Mill Lane after 6 pm; the main gate on Riverside Drive closes early on weekends), Unit 3.14–3.18, Riverside Innovation Campus, 1200 Riverside Drive', 'city' => 'Llanfairpwllgwyngyllgogerychwyrndrobwllllantysiliogogogoch', 'zip_code' => 'LL61 5UJ', 'country' => 'United Kingdom of Great Britain and Northern Ireland', 'map_url' => 'https://maps.example.com/riverside-campus'],
        'longaddress2' => ['name' => 'Pavilion 3, Expo Grounds', 'address' => 'Gate 5 (trucks), Gate 2 (visitors) — follow the green signs past Halls A to F; Pavilion 3 is the glass building beside the lake, opposite the food court and the shuttle stop', 'city' => 'São Paulo', 'zip_code' => '04571-010', 'country' => 'Brazil'],
    ];
}

/**
 * Demo events, linked to venues so the page has venues used by several events, by one, and by none.
 * Days are relative to today; private, in their own private calendar.
 */
function fe_venue_seed_events()
{
    return [
        ['venue' => 'moscone', 'title' => 'DevSummit 2027 — Day 1', 'day' => 20, 'from' => '09:00', 'to' => '18:00'],
        ['venue' => 'moscone', 'title' => 'DevSummit 2027 — Day 2', 'day' => 21, 'from' => '09:00', 'to' => '17:00'],
        ['venue' => 'moscone', 'title' => 'Partner Breakfast', 'day' => -12, 'from' => '08:00', 'to' => '10:00'],
        ['venue' => 'fluenthq', 'title' => 'Onboarding Bootcamp', 'day' => 5, 'days' => 2, 'from' => '10:00', 'to' => '16:00'],
        ['venue' => 'fluenthq', 'title' => 'Support Team Workshop', 'day' => 14, 'from' => '14:00', 'to' => '17:00'],
        ['venue' => 'excel', 'title' => 'Product Launch Keynote', 'day' => 33, 'from' => '11:00', 'to' => '13:00', 'venue_type' => 'hybrid', 'meeting_url' => 'https://meet.example.com/launch'],
        ['venue' => 'lantern', 'title' => 'Community Supper Club', 'day' => 3, 'from' => '19:00', 'to' => '22:00'],
        ['venue' => 'longname', 'title' => 'Spring Flower Show Preview', 'day' => 45, 'from' => '10:00', 'to' => '16:00'],
    ];
}
