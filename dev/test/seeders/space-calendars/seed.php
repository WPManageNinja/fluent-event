<?php
/**
 * FluentCommunity space-calendar QA dummy data for FluentEvent — local development only, for visual design QA.
 *
 *   wp eval-file wp-content/plugins/fluent-event/dev/test/seeders/space-calendars/seed.php          seed
 *   wp eval-file wp-content/plugins/fluent-event/dev/test/seeders/space-calendars/seed.php reset    remove it all
 *
 * Adds three calendars carrying the `fcom_space_id` meta a FluentCommunity space calendar has, so the Calendars
 * page lists them under "FluentCommunity Spaces", and fills them with events for the existing cards, list and
 * month / week / day views. No code, page, component or table is added; the space ids point at no real space.
 * With FluentCommunity inactive its bridge never loads, so nothing reaches a community: no feed post, no
 * space lookup. Events go through EventService::createEvent() with no fluent_event/* hook, so nothing is
 * emailed and no reminder is scheduled. Existing calendars and events are never touched.
 *
 * Everything created is listed in the `fluent_event_space_seed` option, and each calendar carries
 * `qa_seed: true` in its meta; `reset` removes exactly that. Dates are relative to the day it runs.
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

const FE_SPACE_SEED_OPTION = 'fluent_event_space_seed';

$feSpaceArgs = isset($args) ? (array) $args : [];

if (in_array('reset', $feSpaceArgs, true)) {
    fe_space_seed_reset();
    return;
}

if (get_option(FE_SPACE_SEED_OPTION)) {
    WP_CLI::error('The space-calendar QA data is already seeded. Run with `reset` first.');
}

fe_space_seed();

// ─────────────────────────────────────────────────────────────────────────────

function fe_space_seed_reset()
{
    $manifest = (array) get_option(FE_SPACE_SEED_OPTION, []);
    if (!$manifest) {
        WP_CLI::success('Nothing to remove.');
        return;
    }

    $eventIds = array_map('intval', (array) ($manifest['events'] ?? []));
    if ($eventIds) {
        Guest::query()->whereIn('event_id', $eventIds)->delete();
        Event::query()->whereIn('id', $eventIds)->delete();
    }
    foreach ((array) ($manifest['posts'] ?? []) as $postId) {
        wp_delete_post((int) $postId, true);
    }

    $removed = 0;
    foreach ((array) ($manifest['calendars'] ?? []) as $calendarId) {
        $calendar = Calendar::query()->find((int) $calendarId);
        // Only a calendar this seeder marked.
        if ($calendar && !empty(((array) $calendar->meta)['qa_seed'])) {
            $calendar->delete();
            $removed++;
        }
    }

    delete_option(FE_SPACE_SEED_OPTION);
    WP_CLI::success(sprintf('Removed %d space calendars and %d events.', $removed, count($eventIds)));
}

function fe_space_seed()
{
    mt_srand(20261211);

    $manifest = ['calendars' => [], 'events' => [], 'posts' => []];
    $admins = get_users(['role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'fields' => 'ID']);
    wp_set_current_user((int) ($admins[0] ?? 1));

    $calendars = [];
    foreach (fe_space_seed_calendars() as $key => $spec) {
        $calendar = Calendar::create([
            'title'  => $spec['title'],
            'slug'   => sanitize_title($spec['title'] . '-' . wp_generate_password(4, false, false)),
            'status' => $spec['status'],
            'meta'   => [
                'theme_color'   => $spec['color'],
                // A space id no real space has; the bridge that would read it is not running.
                'fcom_space_id' => $spec['space_id'],
                'qa_seed'       => true,
            ],
        ]);
        $calendars[$key] = $calendar;
        $manifest['calendars'][] = (int) $calendar->id;
    }

    $tz = wp_timezone_string();
    $today = wp_date('Y-m-d');

    foreach (fe_space_seed_events() as $spec) {
        $startDay = wp_date('Y-m-d', strtotime($today . ' ' . sprintf('%+d', $spec['day']) . ' days'));
        $endDay = wp_date('Y-m-d', strtotime($startDay . ' +' . (int) ($spec['days'] ?? 0) . ' days'));
        $venueType = $spec['type'] ?? 'online';

        $data = [
            'title'              => $spec['title'],
            'calendar_id'        => (int) $calendars[$spec['cal']]->id,
            'status'             => $spec['status'] ?? 'public',
            'start_at'           => $startDay . ' ' . $spec['from'] . ':00',
            'end_at'             => $endDay . ' ' . $spec['to'] . ':00',
            'timezone'           => $spec['tz'] ?? $tz,
            'venue_type'         => $venueType,
            'venue_source'       => 'new',
            'venue'              => $venueType === 'online' ? '' : ($spec['venue'] ?? 'Community Hub'),
            'address'            => $venueType === 'online' ? '' : ($spec['address'] ?? 'House 42, Road 11, Banani, Dhaka'),
            'online_meeting_url' => $venueType === 'offline' ? '' : 'https://meet.example.com/' . sanitize_title($spec['title']),
            'cover_url'          => !empty($spec['cover']) ? set_url_scheme(FLUENT_EVENT_PLUGIN_URL . 'dev/test/seeders/ux-audit/covers/' . $spec['cover'] . '.svg', 'relative') : '',
            'entry_type'         => $spec['entry'] ?? 'rsvp',
            'show_guest_count'   => 'yes',
            'capacity'           => (int) ($spec['capacity'] ?? 0),
            'show_spots_left'    => 'no',
            'waitlist'           => 'no',
            'start_display'      => 'relative',
            'description_md'     => 'Dummy event for visual QA of the FluentCommunity space calendar.',
        ];

        $event = EventService::createEvent(EventRequest::format($data));
        $manifest['events'][] = (int) $event->id;
        $manifest['posts'][] = (int) $event->post_id;
    }

    update_option(FE_SPACE_SEED_OPTION, $manifest, false);

    WP_CLI::success(sprintf('Seeded %d space calendars and %d events.', count($manifest['calendars']), count($manifest['events'])));
}

/**
 * Three spaces, three colours: the colour an event shows is its calendar's.
 */
function fe_space_seed_calendars()
{
    return [
        'design'  => ['title' => 'Design Guild', 'status' => 'private', 'color' => '#7C3AED', 'space_id' => 990101],
        'builders' => ['title' => 'Product Builders Community — Founders, Makers & Indie Hackers Space', 'status' => 'public', 'color' => '#0EA5E9', 'space_id' => 990102],
        'support' => ['title' => 'Support Heroes', 'status' => 'public', 'color' => '#F97316', 'space_id' => 990103],
    ];
}

/**
 * Events from five weeks back to two months ahead. Day 0 is today: a busy, overlapping day with one event
 * running now. Day +2 is the densest. Titles run from two words to a long sentence; statuses, entry modes,
 * locations, multi-day spans and covers all vary.
 */
function fe_space_seed_events()
{
    $events = [
        // Today: overlapping, one under way across the current hour.
        ['cal' => 'design', 'day' => 0, 'from' => '08:00', 'to' => '23:00', 'title' => 'Design Systems Office Hours', 'cover' => 'workshop'],
        ['cal' => 'builders', 'day' => 0, 'from' => '10:00', 'to' => '11:00', 'title' => 'Standup'],
        ['cal' => 'support', 'day' => 0, 'from' => '10:30', 'to' => '12:00', 'title' => 'Ticket Triage Swarm: clearing the weekend backlog before Monday', 'type' => 'hybrid'],
        ['cal' => 'builders', 'day' => 0, 'from' => '16:00', 'to' => '17:30', 'title' => 'Founder AMA with the Product Team', 'cover' => 'webinar', 'entry' => 'open'],

        // Day +2: the densest day.
        ['cal' => 'design', 'day' => 2, 'from' => '09:00', 'to' => '10:00', 'title' => 'Figma Variables Deep Dive'],
        ['cal' => 'design', 'day' => 2, 'from' => '09:30', 'to' => '11:00', 'title' => 'Critique Circle'],
        ['cal' => 'builders', 'day' => 2, 'from' => '10:00', 'to' => '12:30', 'title' => 'Pitch Practice: Five Minutes, Three Slides, One Honest Room of Founders Who Have Been There', 'type' => 'offline', 'venue' => 'The Lantern Room'],
        ['cal' => 'support', 'day' => 2, 'from' => '11:00', 'to' => '11:45', 'title' => 'Macros 101'],
        ['cal' => 'builders', 'day' => 2, 'from' => '13:00', 'to' => '14:00', 'title' => 'Lunch & Learn: Pricing Pages', 'entry' => 'open'],
        ['cal' => 'design', 'day' => 2, 'from' => '14:00', 'to' => '15:30', 'title' => 'Accessibility Audit Live', 'cover' => 'mentorship'],
        ['cal' => 'support', 'day' => 2, 'from' => '15:00', 'to' => '16:00', 'title' => 'Escalation Review'],
        ['cal' => 'builders', 'day' => 2, 'from' => '18:00', 'to' => '20:00', 'title' => 'Makers Night', 'type' => 'offline', 'venue' => 'WeWork Kemp House', 'capacity' => 40],

        // Multi-day spans.
        ['cal' => 'builders', 'day' => 4, 'days' => 2, 'from' => '09:00', 'to' => '17:00', 'title' => 'Weekend Build Sprint', 'type' => 'hybrid', 'cover' => 'summit'],
        ['cal' => 'design', 'day' => 9, 'days' => 4, 'from' => '10:00', 'to' => '16:00', 'title' => 'Design Systems Bootcamp — Cohort 4 (five days, mornings live, afternoons self-paced)', 'cover' => 'workshop', 'entry' => 'open', 'capacity' => 25],
        ['cal' => 'support', 'day' => -9, 'days' => 1, 'from' => '09:00', 'to' => '18:00', 'title' => 'Support Summit Recap Days', 'type' => 'offline', 'venue' => 'ExCeL London'],

        // Visual states: unlisted, private, draft.
        ['cal' => 'builders', 'day' => 6, 'from' => '19:00', 'to' => '20:00', 'title' => 'Investor Office Hours (invite only)', 'status' => 'unlisted'],
        ['cal' => 'design', 'day' => 7, 'from' => '11:00', 'to' => '12:00', 'title' => 'Leads Sync', 'status' => 'private'],
        ['cal' => 'support', 'day' => 12, 'from' => '15:00', 'to' => '16:00', 'title' => 'Draft: Holiday Coverage Planning', 'status' => 'draft'],
        ['cal' => 'builders', 'day' => 26, 'from' => '10:00', 'to' => '11:00', 'title' => 'Roadmap Reveal Q2', 'status' => 'draft'],

        // Other time zones.
        ['cal' => 'builders', 'day' => 8, 'from' => '09:00', 'to' => '10:00', 'title' => 'APAC Founders Coffee', 'tz' => 'Asia/Singapore'],
        ['cal' => 'support', 'day' => 8, 'from' => '13:00', 'to' => '14:00', 'title' => 'Americas Support Huddle', 'tz' => 'America/New_York'],
    ];

    // Recurring rhythm across the range, so weeks and months look lived in.
    $weekly = [
        ['cal' => 'design', 'weekday' => 1, 'from' => '15:00', 'to' => '16:00', 'title' => 'Weekly Design Critique'],
        ['cal' => 'builders', 'weekday' => 3, 'from' => '17:00', 'to' => '18:00', 'title' => 'Build in Public Check-in'],
        ['cal' => 'support', 'weekday' => 4, 'from' => '09:30', 'to' => '10:00', 'title' => 'Queue Health Review'],
    ];
    $pool = [
        'Community Coffee Chat', 'Show & Tell', 'Portfolio Reviews', 'Onboarding for New Members',
        'Growth Experiments Roundtable', 'Writing Better Help Docs', 'Monthly Townhall: what shipped, what slipped, and what we learned along the way',
        'Prototype Jam', 'Customer Interview Clinic', 'Q&A with the Engineering Team', 'Motion Design Basics',
        'Remote Facilitation Tips', 'SaaS Metrics Explained', 'Empathy in Support Conversations',
    ];
    $cals = ['design', 'builders', 'support'];
    $today = strtotime(wp_date('Y-m-d'));

    for ($offset = -35; $offset <= 60; $offset++) {
        $weekday = (int) wp_date('N', $today + $offset * DAY_IN_SECONDS);

        foreach ($weekly as $item) {
            if ($item['weekday'] === $weekday && !in_array($offset, [0, 2], true)) {
                $events[] = ['cal' => $item['cal'], 'day' => $offset, 'from' => $item['from'], 'to' => $item['to'], 'title' => $item['title']];
            }
        }

        // Roughly every other day, one or two more, some sharing an hour.
        if ($offset % 2 === 0 && !in_array($offset, [0, 2], true) && mt_rand(0, 3) > 0) {
            $count = mt_rand(1, 2);
            for ($i = 0; $i < $count; $i++) {
                $hour = mt_rand(8, 19);
                $events[] = [
                    'cal'   => $cals[mt_rand(0, 2)],
                    'day'   => $offset,
                    'from'  => sprintf('%02d:%s', $hour, mt_rand(0, 1) ? '00' : '30'),
                    'to'    => sprintf('%02d:%s', min(23, $hour + mt_rand(1, 2)), '00'),
                    'title' => $pool[mt_rand(0, count($pool) - 1)],
                    'type'  => ['online', 'online', 'offline', 'hybrid'][mt_rand(0, 3)],
                    'entry' => mt_rand(0, 1) ? 'rsvp' : 'open',
                ];
            }
        }
    }

    return $events;
}
