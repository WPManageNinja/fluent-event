<?php
/**
 * UX-audit dummy data for FluentEvent — local development only.
 *
 *   wp eval-file wp-content/plugins/fluent-event/dev/test/seeders/ux-audit/seed.php          seed
 *   wp eval-file wp-content/plugins/fluent-event/dev/test/seeders/ux-audit/seed.php reset    remove it all
 *
 * Events go through EventService::createEvent(), the admin's own write. No fluent_event/* hook is fired,
 * so nothing is emailed and no reminder is scheduled. Every address is on example.com / .org / .net
 * (RFC 2606), which cannot receive mail. Everything created is listed in the `fluent_event_ux_seed`
 * option, which `reset` reads to remove it.
 *
 * Dates are relative to the moment it runs: "upcoming" stays upcoming, "ongoing" is running now.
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
use FluentEvent\App\Utils\DateTimeHelper;

const FE_UX_SEED_OPTION = 'fluent_event_ux_seed';

$feUxArgs = isset($args) ? (array) $args : [];

if (in_array('reset', $feUxArgs, true)) {
    fe_ux_reset();
    return;
}

if (get_option(FE_UX_SEED_OPTION)) {
    WP_CLI::error('The UX-audit data is already seeded. Run with `reset` first.');
}

fe_ux_seed();

// ─────────────────────────────────────────────────────────────────────────────

function fe_ux_reset()
{
    $manifest = (array) get_option(FE_UX_SEED_OPTION, []);
    if (!$manifest) {
        WP_CLI::success('Nothing to remove.');
        return;
    }

    $eventIds = array_map('intval', (array) ($manifest['events'] ?? []));
    $postIds = array_map('intval', (array) ($manifest['posts'] ?? []));

    if ($eventIds) {
        Guest::query()->whereIn('event_id', $eventIds)->delete();
        Event::query()->whereIn('id', $eventIds)->delete();
    }
    foreach ($postIds as $postId) {
        wp_delete_post($postId, true);
    }
    $calendarIds = array_map('intval', (array) ($manifest['calendars'] ?? []));
    if ($calendarIds) {
        Calendar::query()->whereIn('id', $calendarIds)->delete();
    }

    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach ((array) ($manifest['users'] ?? []) as $userId) {
        wp_delete_user((int) $userId);
    }

    delete_option(FE_UX_SEED_OPTION);
    WP_CLI::success(sprintf('Removed %d events, %d calendars and %d users.', count($eventIds), count($calendarIds), count((array) ($manifest['users'] ?? []))));
}

function fe_ux_seed()
{
    mt_srand(20261130);

    $manifest = ['calendars' => [], 'events' => [], 'posts' => [], 'users' => []];
    $admins = get_users(['role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'fields' => 'ID']);
    wp_set_current_user((int) ($admins[0] ?? 1));

    // Hosts, who author the events.
    $hosts = [];
    foreach ([['Nusrat', 'Jahan'], ['Daniel', 'Okafor'], ['Priya', 'Raman'], ['Marcus', 'Lindqvist']] as [$first, $last]) {
        $userId = fe_ux_user($first, $last, 'author', 'host');
        $hosts[] = $userId;
        $manifest['users'][] = $userId;
    }

    // Members, who answer RSVP events with their account.
    $members = [];
    foreach (fe_ux_member_names() as [$first, $last]) {
        $userId = fe_ux_user($first, $last, 'subscriber', 'member');
        $members[] = $userId;
        $manifest['users'][] = $userId;
    }

    $calendars = [];
    foreach (fe_ux_calendars() as $key => $calendar) {
        $model = Calendar::create([
            'title'  => $calendar['title'],
            'slug'   => sanitize_title($calendar['slug']),
            'status' => $calendar['status'],
            'meta'   => ['theme_color' => $calendar['color']],
        ]);
        $calendars[$key] = $model;
        $manifest['calendars'][] = (int) $model->id;
    }

    $siteTz = wp_timezone_string();
    $now = time();
    $guestTotal = 0;

    foreach (fe_ux_events() as $index => $spec) {
        $tz = $spec['tz'] ?? $siteTz;
        [$startLocal, $endLocal] = fe_ux_window($spec, $tz, $now);
        $calendar = $calendars[$spec['calendar']];

        $data = array_merge([
            'title'              => $spec['title'],
            'calendar_id'        => (int) $calendar->id,
            'status'             => $spec['status'] ?? 'public',
            'start_at'           => $startLocal,
            'end_at'             => $endLocal,
            'timezone'           => $tz,
            'venue_type'         => $spec['venue_type'] ?? 'offline',
            // Site-relative: WP-CLI builds plugin URLs as http, which an https admin blocks as mixed content.
            'cover_url'          => !empty($spec['cover']) ? set_url_scheme(FLUENT_EVENT_PLUGIN_URL . 'dev/test/seeders/ux-audit/covers/' . $spec['cover'] . '.svg', 'relative') : '',
            'online_meeting_url' => $spec['meeting_url'] ?? '',
            'venue'              => $spec['venue'] ?? '',
            'address'            => $spec['address'] ?? '',
            'entry_type'         => $spec['entry'] ?? 'open',
            'show_guest_count'   => $spec['show_guest_count'] ?? 'yes',
            'capacity'           => (int) ($spec['capacity'] ?? 0),
            'show_spots_left'    => $spec['spots_left'] ?? 'no',
            'waitlist'           => $spec['waitlist'] ?? 'no',
            'start_display'      => $spec['start_display'] ?? 'relative',
            'description_md'     => $spec['description'] ?? '',
        ]);

        $event = EventService::createEvent(EventRequest::format($data), $hosts[$index % count($hosts)]);
        $manifest['events'][] = (int) $event->id;
        $manifest['posts'][] = (int) $event->post_id;

        // Created some weeks before it starts, never in the future.
        $startTs = strtotime($event->start_at . ' UTC');
        $createdTs = min($now - HOUR_IN_SECONDS, $startTs - ($spec['lead_days'] ?? 30) * DAY_IN_SECONDS);
        $createdSite = wp_date(DateTimeHelper::FORMAT, $createdTs);
        wp_update_post([
            'ID'            => $event->post_id,
            'post_date'     => $createdSite,
            'post_date_gmt' => gmdate(DateTimeHelper::FORMAT, $createdTs),
            'edit_date'     => true,
        ]);
        // Most events are edited at some point after they're created: a later updated_at, never in the future.
        $updatedSite = $createdSite;
        if ($index % 5 !== 0) {
            $editTs = min($now - 10 * MINUTE_IN_SECONDS, $createdTs + mt_rand(1, max(1, (int) (($now - $createdTs) / HOUR_IN_SECONDS))) * HOUR_IN_SECONDS);
            if ($editTs > $createdTs + MINUTE_IN_SECONDS) {
                $updatedSite = wp_date(DateTimeHelper::FORMAT, $editTs);
            }
        }
        Event::query()->where('id', $event->id)->update(['created_at' => $createdSite, 'updated_at' => $updatedSite]);

        $guestTotal += fe_ux_guests($event, $spec, $members, $createdTs, $startTs, $now);
    }

    update_option(FE_UX_SEED_OPTION, $manifest, false);

    WP_CLI::success(sprintf(
        'Seeded %d calendars, %d events, %d guests, %d hosts and %d members.',
        count($manifest['calendars']),
        count($manifest['events']),
        $guestTotal,
        count($hosts),
        count($members)
    ));
}

function fe_ux_user($first, $last, $role, $kind)
{
    $login = 'feux_' . strtolower($first . '_' . $last);
    $existing = get_user_by('login', $login);
    if ($existing) {
        return (int) $existing->ID;
    }

    $userId = wp_insert_user([
        'user_login'   => $login,
        'user_email'   => strtolower($first . '.' . $last) . ($kind === 'host' ? '@example.org' : '@example.com'),
        'user_pass'    => wp_generate_password(24),
        'first_name'   => $first,
        'last_name'    => $last,
        'display_name' => $first . ' ' . $last,
        'role'         => $role,
    ]);

    if (is_wp_error($userId)) {
        WP_CLI::error($userId->get_error_message());
    }

    return (int) $userId;
}

/**
 * Start and end on the event's own clock. `day` is days from today (site date), `at` the local time;
 * `starts_ago` / `ends_in` (minutes) pin an ongoing event to the moment the seed runs.
 */
function fe_ux_window($spec, $tz, $now)
{
    $zone = new DateTimeZone($tz);

    if (isset($spec['starts_ago'])) {
        $start = (new DateTime('@' . ($now - $spec['starts_ago'] * MINUTE_IN_SECONDS)))->setTimezone($zone);
        $start->setTime((int) $start->format('H'), ((int) $start->format('i')) - ((int) $start->format('i') % 15));
    } else {
        $siteToday = new DateTime('today', wp_timezone());
        $day = (clone $siteToday)->modify(($spec['day'] >= 0 ? '+' : '') . $spec['day'] . ' days')->format('Y-m-d');
        $start = new DateTime($day . ' ' . ($spec['at'] ?? '10:00') . ':00', $zone);
    }

    $end = clone $start;
    if (isset($spec['ends_in'])) {
        $end = (new DateTime('@' . ($now + $spec['ends_in'] * MINUTE_IN_SECONDS)))->setTimezone($zone);
        $end->setTime((int) $end->format('H'), ((int) $end->format('i')) - ((int) $end->format('i') % 15));
    } else {
        $end->modify('+' . (int) ($spec['minutes'] ?? 90) . ' minutes');
    }

    return [$start->format(DateTimeHelper::FORMAT), $end->format(DateTimeHelper::FORMAT)];
}

/**
 * Guest rows by status. Signed-in members answer RSVP events (and some open ones); the rest are visitors.
 * Sign-ups spread from the event's creation to its start, more of them near the date.
 */
function fe_ux_guests($event, $spec, $members, $createdTs, $startTs, $now)
{
    $counts = (array) ($spec['guests'] ?? []);
    if (!$counts) {
        return 0;
    }

    $siteTz = wp_timezone_string();
    $startSite = DateTimeHelper::convertFromUtc($event->start_at, $siteTz);
    $windowEnd = min($now - 5 * MINUTE_IN_SECONDS, $startTs);
    $windowStart = min($createdTs + HOUR_IN_SECONDS, $windowEnd - HOUR_IN_SECONDS);

    $isRsvp = ($spec['entry'] ?? 'open') === 'rsvp';
    $memberShare = $isRsvp ? 1.0 : 0.15;
    $memberPool = $members;
    shuffle($memberPool);

    // Visitors never take a member's address: one email is one guest per event.
    $usedEmails = [];
    foreach ($members as $memberId) {
        $usedEmails[get_userdata($memberId)->user_email] = true;
    }
    $rows = [];

    foreach ($counts as $status => $count) {
        for ($i = 0; $i < $count; $i++) {
            $userId = null;
            if ($memberPool && (mt_rand() / mt_getrandmax()) < $memberShare) {
                $userId = array_pop($memberPool);
                $user = get_userdata($userId);
                $name = $user->display_name;
                $email = $user->user_email;
            } else {
                [$name, $email] = fe_ux_visitor($usedEmails);
            }
            $usedEmails[$email] = true;

            // Later sign-ups are likelier, as an event's date nears.
            $share = sqrt(mt_rand() / mt_getrandmax());
            $createdTs = (int) ($windowStart + ($windowEnd - $windowStart) * $share);
            $created = wp_date(DateTimeHelper::FORMAT, $createdTs);

            $checkedIn = null;
            if ($status === 'checked_in') {
                $checkedIn = gmdate(DateTimeHelper::FORMAT, strtotime($startSite) + mt_rand(-15, 45) * MINUTE_IN_SECONDS);
            }

            // A cancellation comes after the sign-up, before the event or now.
            $updated = $created;
            if ($status === 'cancelled') {
                $cancelTs = $createdTs + (int) ((min($windowEnd, $now) - $createdTs) * (mt_rand(10, 90) / 100));
                $updated = wp_date(DateTimeHelper::FORMAT, max($createdTs + MINUTE_IN_SECONDS, $cancelTs));
            }

            $rows[] = [
                'event_id'      => (int) $event->id,
                'calendar_id'   => (int) $event->calendar_id,
                'group_id'      => wp_generate_password(32, false, false),
                'is_buyer'      => 1,
                'name'          => $name,
                'email'         => $email,
                'user_id'       => $userId,
                'status'        => $status,
                'checked_in_at' => $checkedIn,
                'source'        => $userId || mt_rand(1, 10) > 2 ? 'wordpress_pages' : 'manual',
                'created_at'    => $created,
                'updated_at'    => $updated,
            ];
        }
    }

    // Ids follow sign-up order, as real registrations do; the lists show the newest first.
    usort($rows, function ($a, $b) {
        return strcmp($a['created_at'], $b['created_at']);
    });

    foreach (array_chunk($rows, 300) as $chunk) {
        Guest::query()->insert($chunk);
    }

    return count($rows);
}

function fe_ux_visitor(array $used)
{
    static $first = null, $last = null;
    if ($first === null) {
        $first = ['Aisha', 'Rafael', 'Mei', 'Tomás', 'Farhan', 'Olivia', 'Kwame', 'Sofia', 'Arjun', 'Hannah', 'Yusuf', 'Chloe', 'Mateo', 'Ananya', 'Liam', 'Fatima', 'Noah', 'Zara', 'Ethan', 'Ingrid', 'Rahim', 'Lucía', 'Kenji', 'Amara', 'Oscar', 'Leila', 'Tariq', 'Emma', 'Diego', 'Sakura', 'Ibrahim', 'Grace', 'Nikolai', 'Ayesha', 'Lucas', 'Nadia', 'Samuel', 'Elif', 'Mohammed', 'Isabella', 'Arif', 'Freya', 'Jun', 'Tanvir', 'Camille', 'Femi', 'Saanvi', 'Henrik', 'Laila', 'Gabriel', 'Mariam', 'Benjamin', 'Shirin', 'Kofi', 'Ava', 'Hassan', 'Elena', 'Rohan', 'Maya', 'Omar', 'Nora', 'Siddharth', 'Julia', 'Adebayo', 'Ines', 'Wei', 'Sadia', 'Patrick', 'Yara', 'Mehedi', 'Charlotte', 'Andrés', 'Tasnim', 'Jonas', 'Priyanka', 'Felix', 'Sumaiya', 'Leon'];
        $last = ['Rahman', 'Silva', 'Chen', 'García', 'Hossain', 'Bennett', 'Mensah', 'Rossi', 'Patel', 'Müller', 'Khan', 'Dubois', 'Fernández', 'Iyer', "O'Connor", 'Ahmed', 'Kim', 'Malik', 'Walker', 'Johansson', 'Chowdhury', 'Martínez', 'Tanaka', 'Okonkwo', 'Larsen', 'Haddad', 'Siddiqui', 'Thompson', 'Morales', 'Watanabe', 'Islam', 'Murphy', 'Petrov', 'Begum', 'Costa', 'Karimi', 'Adeyemi', 'Yılmaz', 'Hassan', 'Novak', 'Sarkar', 'Schmidt', 'Nakamura', 'Alam', 'Laurent', 'Owusu', 'Reddy', 'Berg', 'Mahmud', 'Santos', 'Sultana', 'Clarke', 'Farahani', 'Boateng', 'Harris', 'Aziz', 'Popescu', 'Nair', 'Levi', 'Uddin', 'van Dijk', 'Gupta', 'Wagner', 'Afolabi', 'Moreau', 'Zhang', 'Akter', 'Kelly', 'Nasser', 'Kabir', 'Evans', 'Herrera', 'Mridha', 'Fischer', 'Menon', 'Weber', 'Parvin', 'Bauer'];
    }

    $domains = ['example.com', 'example.org', 'example.net'];
    do {
        $f = $first[mt_rand(0, count($first) - 1)];
        $l = $last[mt_rand(0, count($last) - 1)];
        $local = remove_accents(strtolower(str_replace([' ', "'"], '', $f)));
        $surname = remove_accents(strtolower(str_replace([' ', "'"], '', $l)));
        switch (mt_rand(0, 3)) {
            case 0:
                $handle = $local . '.' . $surname;
                break;
            case 1:
                $handle = $local[0] . $surname;
                break;
            case 2:
                $handle = $local . '_' . $surname . mt_rand(1, 99);
                break;
            default:
                $handle = $local . $surname . mt_rand(1960, 2004);
        }
        $email = $handle . '@' . $domains[mt_rand(0, 2)];
    } while (isset($used[$email]));

    return [$f . ' ' . $l, $email];
}

function fe_ux_member_names()
{
    return [
        ['Tahmina', 'Akter'], ['Rashed', 'Karim'], ['Emily', 'Carter'], ['Kenta', 'Mori'], ['Shafiq', 'Islam'],
        ['Laura', 'Becker'], ['Abdullah', 'Al Mamun'], ['Sneha', 'Kulkarni'], ['James', 'Whitfield'], ['Nabila', 'Haque'],
        ['Carlos', 'Mendoza'], ['Rumana', 'Ferdous'], ['Tobias', 'Krüger'], ['Anika', 'Tabassum'], ['Michael', 'Osei'],
        ['Sabrina', 'Yasmin'], ['Hiroshi', 'Sato'], ['Mahmudul', 'Hasan'], ['Charlotte', 'Moreau'], ['Imran', 'Hossain'],
        ['Nadia', 'Sharmin'], ['Peter', 'Novak'], ['Farzana', 'Rahman'], ['Ali', 'Raza'], ['Grace', 'Adeyemi'],
        ['Shuvo', 'Das'], ['Elena', 'Popescu'], ['Rifat', 'Chowdhury'], ['Sara', 'Lindgren'], ['Jahid', 'Hasan'],
        ['Meera', 'Pillai'], ['Ryan', 'Mitchell'], ['Tasnia', 'Noor'], ['Victor', 'Almeida'], ['Moumita', 'Saha'],
        ['Daniel', 'Weiss'], ['Shirin', 'Sultana'], ['Kabir', 'Ahmed'], ['Hana', 'Yoshida'], ['Arman', 'Siddique'],
    ];
}

function fe_ux_calendars()
{
    return [
        'workshops'  => ['title' => 'Product Workshops', 'slug' => 'product-workshops', 'status' => 'public', 'color' => '#0099ff'],
        'community'  => ['title' => 'Community Meetups', 'slug' => 'community-meetups', 'status' => 'public', 'color' => '#ff9800'],
        'webinars'   => ['title' => 'Webinars & Live Demos', 'slug' => 'webinars', 'status' => 'public', 'color' => '#8e44ef'],
        'summit'     => ['title' => 'Customer Success Summit', 'slug' => 'customer-success-summit', 'status' => 'public', 'color' => '#00c4a7'],
        'mentorship' => ['title' => 'Dhaka Chapter — Women in Tech Mentorship Circles & Career Clinics', 'slug' => 'women-in-tech-dhaka', 'status' => 'public', 'color' => '#e83e8c'],
        'partners'   => ['title' => 'Partner Program', 'slug' => 'partner-program', 'status' => 'private', 'color' => '#ff5722'],
        'team'       => ['title' => 'Team & Internal', 'slug' => 'team-internal', 'status' => 'private', 'color' => '#2ecc71'],
        'planning'   => ['title' => 'Spring 2027 Roadshow', 'slug' => 'spring-2027-roadshow', 'status' => 'draft', 'color' => '#9ca3af'],
    ];
}

/**
 * The event list. `day` is days from today; `guests` is status => rows.
 */
function fe_ux_events()
{
    $dhaka = 'House 42, Road 11, Banani, Dhaka 1213, Bangladesh';
    $zoom = 'https://zoom.us/j/84213307715?pwd=Q2dRVk5uSGZBc1pqTnB';
    $meet = 'https://meet.google.com/xqd-kwbn-tpe';

    return [
        // ── Upcoming ────────────────────────────────────────────────────────
        [
            'title' => 'Hands-On: Building Your First Automation Workflow', 'calendar' => 'workshops',
            'day' => 3, 'at' => '15:00', 'minutes' => 120, 'venue' => 'FluentHQ Training Room 2', 'address' => $dhaka,
            'entry' => 'open', 'capacity' => 30, 'spots_left' => 'yes', 'cover' => 'workshop', 'lead_days' => 24,
            'description' => "Bring a laptop and leave with a working automation.\n\n## What we'll build\n\n- A welcome sequence that branches on the signup source\n- A re-engagement flow for contacts who went quiet\n- Tagging rules your sales team will actually use\n\n**Who it's for:** marketers and site owners who have imported contacts but haven't automated anything yet.\n\nTea and snacks are on us. The room is on the 4th floor; take the lift by the reception desk.",
            'guests' => ['going' => 22, 'not_going' => 3, 'cancelled' => 2],
        ],
        [
            'title' => 'Monthly WordPress Meetup — Dhaka', 'calendar' => 'community',
            'day' => 6, 'at' => '18:30', 'minutes' => 150, 'venue' => 'The Hub Coworking, Level 5', 'address' => 'Plot 9, Gulshan Avenue, Dhaka 1212, Bangladesh',
            'entry' => 'rsvp', 'cover' => 'meetup', 'lead_days' => 21,
            'description' => "Our December meetup: two short talks, then open floor.\n\n1. **Block themes in production**: what broke and what we'd do again\n2. **Speeding up WooCommerce checkout** on shared hosting\n\nNew to the group? Say hi at the door, we'll introduce you around.",
            'guests' => ['going' => 31, 'not_going' => 6],
        ],
        [
            'title' => "Live Demo: What's New in the Spring Release", 'calendar' => 'webinars',
            'day' => 1, 'at' => '10:00', 'minutes' => 60, 'tz' => 'America/New_York', 'venue_type' => 'online', 'meeting_url' => $zoom,
            'entry' => 'open', 'capacity' => 500, 'cover' => 'webinar', 'start_display' => 'countdown', 'lead_days' => 18,
            'description' => "A 45-minute tour of the release, followed by 15 minutes of live Q&A.\n\nThe recording goes out to everyone who registers, so sign up even if you can't make the time.",
            'guests' => ['going' => 186, 'not_going' => 9, 'cancelled' => 4],
        ],
        [
            'title' => 'Customer Success Summit 2026 — Day 1: Keynotes & Roadmap', 'calendar' => 'summit',
            'day' => 14, 'at' => '09:00', 'minutes' => 480, 'tz' => 'Europe/London', 'venue' => 'The Brewery, Chiswell Street', 'address' => '52 Chiswell St, London EC1Y 4SD, United Kingdom',
            'entry' => 'open', 'capacity' => 350, 'waitlist' => 'yes', 'spots_left' => 'yes', 'cover' => 'summit', 'lead_days' => 75,
            'description' => "## Agenda\n\n| Time | Session |\n|---|---|\n| 09:00 | Registration & breakfast |\n| 10:00 | Opening keynote |\n| 11:30 | Product roadmap 2027 |\n| 13:00 | Lunch |\n| 14:00 | Customer panel: scaling support without scaling headcount |\n| 16:30 | Drinks reception |\n\nThis day is **sold out**. Join the waitlist and we'll email you if a seat opens.",
            'guests' => ['going' => 350, 'waitlisted' => 27, 'not_going' => 12, 'cancelled' => 8],
        ],
        [
            'title' => 'Customer Success Summit 2026 — Day 2: Hands-On Workshops', 'calendar' => 'summit',
            'day' => 15, 'at' => '09:30', 'minutes' => 420, 'tz' => 'Europe/London', 'venue' => 'The Brewery, Chiswell Street', 'address' => '52 Chiswell St, London EC1Y 4SD, United Kingdom',
            'entry' => 'open', 'capacity' => 200, 'waitlist' => 'yes', 'spots_left' => 'yes', 'cover' => 'summit', 'lead_days' => 75,
            'description' => "Small-group workshops, three tracks. Pick a track at the door.",
            'guests' => ['going' => 141, 'not_going' => 7, 'cancelled' => 3],
        ],
        [
            'title' => 'Intro to Email Deliverability — Small Group Clinic', 'calendar' => 'workshops',
            'day' => 9, 'at' => '16:00', 'minutes' => 90, 'venue' => 'FluentHQ Training Room 1', 'address' => $dhaka,
            'entry' => 'open', 'capacity' => 12, 'spots_left' => 'yes', 'cover' => 'workshop', 'lead_days' => 20,
            'description' => "We look at your own sending domain together: SPF, DKIM, DMARC and the reputation signals mailbox providers actually weigh.\n\nKept to 12 people so everyone gets time on their own setup.",
            'guests' => ['going' => 12, 'not_going' => 2],
        ],
        [
            'title' => 'Advanced Segmentation Masterclass', 'calendar' => 'webinars',
            'day' => 21, 'at' => '20:00', 'minutes' => 75, 'venue_type' => 'online', 'meeting_url' => $zoom,
            'entry' => 'open', 'capacity' => 150, 'spots_left' => 'yes', 'cover' => 'webinar', 'lead_days' => 6,
            'description' => "Dynamic segments, nested conditions and the five segments every store should have.",
            'guests' => ['going' => 3],
        ],
        [
            'title' => 'Accessibility Office Hours', 'calendar' => 'webinars',
            'day' => 10, 'at' => '17:00', 'minutes' => 60, 'venue_type' => 'online', 'meeting_url' => $meet,
            'entry' => 'open', 'lead_days' => 4,
            'description' => "Drop in with your forms, emails or landing pages and we'll review them for accessibility together.",
        ],
        [
            'title' => 'A Practical, No-Nonsense Guide to Migrating Ten Years of Customer Data From Legacy Spreadsheets Into a Modern CRM Without Losing Your Mind (or Your Weekend)', 'calendar' => 'workshops',
            'day' => 18, 'at' => '14:00', 'minutes' => 180, 'venue_type' => 'online', 'meeting_url' => $zoom,
            'entry' => 'open', 'capacity' => 80, 'cover' => 'workshop', 'lead_days' => 30,
            'description' => "Deduplication, field mapping, consent history and the import order that avoids triggering every automation at once.",
            'guests' => ['going' => 47, 'not_going' => 5, 'cancelled' => 1],
        ],
        [
            'title' => 'Beta Tester Feedback Session (Invite Only)', 'calendar' => 'partners', 'status' => 'unlisted',
            'day' => 5, 'at' => '19:00', 'minutes' => 60, 'venue_type' => 'online', 'meeting_url' => $meet,
            'entry' => 'rsvp', 'cover' => 'partner', 'lead_days' => 10,
            'description' => "Thank you for testing the beta. We'll walk through the feedback so far and what we're changing before launch.",
            'guests' => ['going' => 9, 'not_going' => 2],
        ],
        [
            'title' => 'Q1 2027 Sales Kickoff', 'calendar' => 'team', 'status' => 'private',
            'day' => 35, 'at' => '09:00', 'minutes' => 480, 'venue' => 'Six Seasons Hotel, Ballroom B', 'address' => 'House 19, Road 96, Gulshan 2, Dhaka 1212, Bangladesh',
            'entry' => 'rsvp', 'cover' => 'team', 'lead_days' => 40,
            'description' => "Targets, territories and the new partner tiers. Lunch is provided; dinner is at 19:30 at the hotel.",
            'guests' => ['going' => 28, 'not_going' => 4],
        ],
        [
            'title' => 'Company Town Hall (Livestream)', 'calendar' => 'team', 'status' => 'private',
            'day' => 2, 'at' => '16:00', 'minutes' => 60, 'venue_type' => 'online', 'meeting_url' => $meet,
            'entry' => 'none', 'cover' => 'team', 'lead_days' => 14,
            'description' => "Quarterly update from the leadership team. No registration needed: the link is open to everyone.",
        ],
        [
            'title' => 'Coffee & Code', 'calendar' => 'community',
            'day' => 4, 'at' => '08:00', 'minutes' => 120,
            'entry' => 'open', 'lead_days' => 3,
            'guests' => ['going' => 5],
        ],
        [
            'title' => 'Annual Partner Conference 2027', 'calendar' => 'partners',
            'day' => 240, 'at' => '09:00', 'minutes' => 3 * 24 * 60 - 15 * 60, 'tz' => 'Asia/Singapore', 'venue' => 'Marina Bay Sands Expo, Halls D–E', 'address' => '10 Bayfront Ave, Singapore 018956',
            'entry' => 'open', 'capacity' => 800, 'spots_left' => 'yes', 'cover' => 'partner', 'start_display' => 'countdown', 'lead_days' => 90,
            'description' => "Three days, 40 sessions, one partner expo. Early registration is open now.",
            'guests' => ['going' => 64, 'not_going' => 2],
        ],
        [
            'title' => 'APAC Office Hours: Sydney', 'calendar' => 'webinars',
            'day' => 8, 'at' => '09:00', 'minutes' => 60, 'tz' => 'Australia/Sydney', 'venue_type' => 'online', 'meeting_url' => $zoom,
            'entry' => 'open', 'cover' => 'webinar', 'lead_days' => 12,
            'description' => "Office hours at a friendly time for Australia and New Zealand.",
            'guests' => ['going' => 17, 'not_going' => 1],
        ],
        [
            'title' => 'Lunch & Learn: Writing Onboarding Emails People Actually Read', 'calendar' => 'workshops',
            'day' => 0, 'at' => '18:00', 'minutes' => 45, 'venue_type' => 'online', 'meeting_url' => $meet,
            'entry' => 'open', 'cover' => 'workshop', 'start_display' => 'countdown', 'lead_days' => 9,
            'description' => "Subject lines, the first sentence and the one link that matters.",
            'guests' => ['going' => 41, 'cancelled' => 3, 'not_going' => 2],
        ],
        [
            'title' => 'Mentorship Circle — Cohort 4 Kickoff', 'calendar' => 'mentorship',
            'day' => 12, 'at' => '17:30', 'minutes' => 120, 'venue' => 'BRAC Centre Inn, Seminar Hall', 'address' => '75 Mohakhali C/A, Dhaka 1212, Bangladesh',
            'entry' => 'rsvp', 'cover' => 'mentorship', 'lead_days' => 25,
            'description' => "Meet your mentor and your circle. Each circle is four mentees and one mentor, meeting every two weeks until March.",
            'guests' => ['going' => 18, 'not_going' => 3],
        ],
        [
            'title' => 'Photography Walk: Old Dhaka at Golden Hour', 'calendar' => 'community',
            'day' => 7, 'at' => '15:30', 'minutes' => 150, 'venue' => 'Ahsan Manzil, main gate', 'address' => 'Kumartoli, Islampur Rd, Dhaka 1100, Bangladesh',
            'entry' => 'open', 'capacity' => 25, 'waitlist' => 'yes', 'spots_left' => 'yes', 'cover' => 'photo', 'lead_days' => 16,
            'description' => "A slow walk from Ahsan Manzil through Shankhari Bazar, finishing by the river at sunset. Any camera welcome, phones included.",
            'guests' => ['going' => 23, 'not_going' => 2],
        ],

        // ── Ongoing ─────────────────────────────────────────────────────────
        [
            'title' => 'Summit Hackathon: Build It in 48 Hours', 'calendar' => 'summit',
            'starts_ago' => 26 * 60, 'ends_in' => 22 * 60, 'tz' => 'Europe/London', 'venue' => 'Second Home Spitalfields', 'address' => '68 Hanbury St, London E1 5JL, United Kingdom',
            'entry' => 'open', 'capacity' => 120, 'spots_left' => 'yes', 'cover' => 'summit', 'lead_days' => 40,
            'description' => "Teams of up to four. Demos on Sunday at 12:00.",
            'guests' => ['checked_in' => 39, 'going' => 35, 'cancelled' => 5],
        ],
        [
            'title' => 'Live Support Marathon: Ask Us Anything', 'calendar' => 'webinars',
            'starts_ago' => 40, 'ends_in' => 140, 'venue_type' => 'online', 'meeting_url' => $zoom,
            'entry' => 'open', 'cover' => 'webinar', 'lead_days' => 7,
            'description' => "Three hours, five support engineers, no question too small.",
            'guests' => ['checked_in' => 22, 'going' => 36, 'not_going' => 3],
        ],
        [
            'title' => 'Design Systems Bootcamp (3 Weeks)', 'calendar' => 'workshops',
            'day' => -9, 'at' => '10:00', 'minutes' => 21 * 24 * 60, 'venue' => 'FluentHQ Training Room 2', 'address' => $dhaka,
            'entry' => 'open', 'capacity' => 40, 'spots_left' => 'yes', 'cover' => 'workshop', 'lead_days' => 30,
            'description' => "Tokens, components and documentation, one week each.",
            'guests' => ['checked_in' => 31, 'going' => 5, 'cancelled' => 2],
        ],

        // ── Completed ───────────────────────────────────────────────────────
        [
            'title' => 'October WordPress Meetup — Dhaka', 'calendar' => 'community',
            'day' => -33, 'at' => '18:30', 'minutes' => 150, 'venue' => 'The Hub Coworking, Level 5', 'address' => 'Plot 9, Gulshan Avenue, Dhaka 1212, Bangladesh',
            'entry' => 'rsvp', 'cover' => 'meetup', 'lead_days' => 21,
            'description' => "Talks on headless WordPress and on running a plugin business from Bangladesh.",
            'guests' => ['checked_in' => 27, 'going' => 6, 'not_going' => 5],
        ],
        [
            'title' => 'Live Demo: Fall Release Walkthrough', 'calendar' => 'webinars',
            'day' => -20, 'at' => '10:00', 'minutes' => 60, 'tz' => 'America/New_York', 'venue_type' => 'online', 'meeting_url' => $zoom,
            'entry' => 'open', 'capacity' => 500, 'cover' => 'webinar', 'lead_days' => 21,
            'description' => "The recording is on our YouTube channel.",
            'guests' => ['checked_in' => 212, 'going' => 140, 'cancelled' => 11, 'not_going' => 8],
        ],
        [
            'title' => 'Building Automations That Scale', 'calendar' => 'workshops',
            'day' => -12, 'at' => '15:00', 'minutes' => 120, 'venue' => 'FluentHQ Training Room 2', 'address' => $dhaka,
            'entry' => 'open', 'capacity' => 30, 'cover' => 'workshop', 'lead_days' => 25,
            'guests' => ['checked_in' => 26, 'going' => 2, 'cancelled' => 2],
        ],
        [
            'title' => 'Customer Success Summit 2025', 'calendar' => 'summit',
            'day' => -385, 'at' => '09:00', 'minutes' => 2 * 24 * 60 - 14 * 60, 'tz' => 'Europe/London', 'venue' => 'Barbican Centre', 'address' => 'Silk St, London EC2Y 8DS, United Kingdom',
            'entry' => 'open', 'capacity' => 1200, 'cover' => 'summit', 'lead_days' => 90,
            'description' => "Two days, 1,200 attendees, 38 sessions. Thank you for coming.",
            'guests' => ['checked_in' => 948, 'going' => 201, 'cancelled' => 51],
        ],
        [
            'title' => 'Year-End Team Retreat 2025', 'calendar' => 'team', 'status' => 'private',
            'day' => -340, 'at' => '10:00', 'minutes' => 2 * 24 * 60, 'venue' => 'Grand Sultan Tea Resort', 'address' => 'Srimangal, Moulvibazar 3210, Bangladesh',
            'entry' => 'rsvp', 'cover' => 'team', 'lead_days' => 45,
            'guests' => ['checked_in' => 34, 'not_going' => 3],
        ],
        [
            'title' => 'Intro to Email Deliverability — Clinic #3', 'calendar' => 'workshops',
            'day' => -45, 'at' => '16:00', 'minutes' => 90, 'venue' => 'FluentHQ Training Room 1', 'address' => $dhaka,
            'entry' => 'open', 'capacity' => 12, 'spots_left' => 'yes', 'cover' => 'workshop', 'lead_days' => 20,
            'guests' => ['checked_in' => 11, 'going' => 1],
        ],
        [
            'title' => 'Webinar: Holiday Campaign Prep', 'calendar' => 'webinars',
            'day' => -5, 'at' => '20:00', 'minutes' => 60, 'venue_type' => 'online', 'meeting_url' => $zoom,
            'entry' => 'open', 'cover' => 'webinar', 'lead_days' => 14,
            'description' => "Planning your November–December sends, with a ready-made calendar template.",
            'guests' => ['going' => 23, 'not_going' => 4],
        ],
        [
            'title' => 'Partner Onboarding: Cohort 11', 'calendar' => 'partners',
            'day' => -1, 'at' => '14:00', 'minutes' => 120, 'venue_type' => 'online', 'meeting_url' => $meet,
            'entry' => 'rsvp', 'cover' => 'partner', 'lead_days' => 14,
            'guests' => ['checked_in' => 12, 'going' => 2, 'not_going' => 1],
        ],
        [
            'title' => 'Mentorship Circle — Cohort 3 Graduation', 'calendar' => 'mentorship',
            'day' => -60, 'at' => '17:30', 'minutes' => 150, 'venue' => 'BRAC Centre Inn, Seminar Hall', 'address' => '75 Mohakhali C/A, Dhaka 1212, Bangladesh',
            'entry' => 'rsvp', 'cover' => 'mentorship', 'lead_days' => 20,
            'guests' => ['checked_in' => 19, 'going' => 2],
        ],

        // ── Called off: no event status for it, so hosts rename it and cancel every guest ──
        [
            'title' => 'Cancelled — Riverside Night Market Volunteer Briefing', 'calendar' => 'community', 'status' => 'private',
            'day' => 4, 'at' => '17:00', 'minutes' => 60, 'venue' => 'Hatirjheel Amphitheatre', 'address' => 'Hatirjheel, Dhaka 1219, Bangladesh',
            'entry' => 'open', 'capacity' => 40, 'cover' => 'meetup', 'lead_days' => 20,
            'description' => "**This briefing is cancelled.** The night market has been postponed because of the weather forecast. We'll email every volunteer the new date.",
            'guests' => ['cancelled' => 18],
        ],
        [
            'title' => 'Rooftop Networking Mixer (Postponed)', 'calendar' => 'community', 'status' => 'draft',
            'day' => 11, 'at' => '19:00', 'minutes' => 180, 'venue' => 'Roof garden, Level 14', 'address' => 'Gulshan 1, Dhaka 1212, Bangladesh',
            'entry' => 'open', 'capacity' => 60, 'cover' => 'meetup', 'lead_days' => 25,
            'description' => "Postponed. A new date is coming once the venue confirms.",
            'guests' => ['cancelled' => 12, 'not_going' => 2],
        ],

        // ── Drafts ──────────────────────────────────────────────────────────
        [
            'title' => 'Spring Product Roadshow — Chattogram', 'calendar' => 'planning', 'status' => 'draft',
            'day' => 60, 'at' => '10:00', 'minutes' => 360,
            'entry' => 'open', 'capacity' => 150, 'lead_days' => 2,
            'description' => "Venue still to be confirmed.",
        ],
        [
            'title' => 'Hiring Fair: Customer Support Roles', 'calendar' => 'community', 'status' => 'draft',
            'day' => 28, 'at' => '11:00', 'minutes' => 300, 'venue' => 'FluentHQ, Ground Floor', 'address' => $dhaka,
            'entry' => 'open', 'capacity' => 200, 'cover' => 'meetup', 'lead_days' => 3,
            'description' => "We're hiring eight support engineers. Bring a CV; interviews happen on the day.",
        ],
        [
            'title' => 'Team offsite (TBD)', 'calendar' => 'team', 'status' => 'draft',
            'day' => 90, 'at' => '09:00', 'minutes' => 480,
            'entry' => 'none', 'lead_days' => 1,
        ],
    ];
}
