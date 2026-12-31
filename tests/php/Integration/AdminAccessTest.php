<?php

namespace FluentEvent\Tests\Integration;

use FluentEvent\Tests\IntegrationTestCase;

/**
 * The free plugin has no team permissions: every admin route is for site administrators
 * (manage_options) only. Per-module access is a Pro feature.
 */
class AdminAccessTest extends IntegrationTestCase
{
    public function adminRoutes()
    {
        return [
            'dashboard'      => ['GET', 'dashboard'],
            'reports'        => ['GET', 'reports'],
            'user search'    => ['GET', 'users'],
            'settings'       => ['GET', 'settings/general'],
            'save settings'  => ['POST', 'settings/email', ['from_name' => 'Events', 'from_email' => 'events@example.test']],
            'calendars'      => ['GET', 'calendars'],
            'calendar names' => ['GET', 'calendars/options'],
            'events'         => ['GET', 'events'],
            'new event'      => ['POST', 'events', ['title' => 'Nope']],
            'venues'         => ['GET', 'venues'],
            'venue names'    => ['GET', 'venues/options'],
            'new venue'      => ['POST', 'venues', ['name' => 'Nope', 'address' => '1 Road']],
        ];
    }

    /**
     * @dataProvider adminRoutes
     */
    public function test_an_admin_route_is_refused_to_everyone_but_a_site_administrator($method, $route, $params = [])
    {
        $this->actAs(0);
        $this->assertContains($this->rest($method, $route, $params)['status'], [401, 403], 'logged out');

        foreach (['editor', 'author', 'subscriber'] as $role) {
            $this->actAs($this->createUser($role));
            $this->assertSame(403, $this->rest($method, $route, $params)['status'], $role);
        }
    }

    public function test_a_site_administrator_reaches_the_admin_routes()
    {
        $event = $this->createEvent();
        $this->actAs($this->createAdmin());

        foreach (['dashboard', 'reports', 'settings/general', 'calendars', 'events', "events/{$event->id}/guests"] as $route) {
            $this->assertSame(200, $this->rest('GET', $route)['status'], $route);
        }
    }

    public function test_a_non_admin_cannot_delete_an_event_or_its_guests()
    {
        $event = $this->createEvent();
        $guest = $this->createGuest($event);
        $this->actAs($this->createUser('editor'));

        $this->assertSame(403, $this->rest('DELETE', "events/{$event->id}/guests/{$guest->id}")['status']);
        $this->assertSame(403, $this->rest('DELETE', "events/{$event->id}")['status']);
        $this->assertNotNull(get_post($event->post_id));
    }

    public function test_only_a_site_administrator_can_manage_venue_terms()
    {
        $venueId = wp_insert_term('Caps Test Hall ' . wp_generate_password(6, false, false), 'fevent_venue')['term_id'];
        $editor  = $this->createUser('editor');
        $admin   = $this->createAdmin();

        foreach (['edit_term', 'delete_term', 'assign_term'] as $cap) {
            $this->assertFalse(user_can($editor, $cap, $venueId), $cap);
            $this->assertTrue(user_can($admin, $cap, $venueId), $cap);
        }
        $this->assertFalse(user_can($editor, get_taxonomy('fevent_venue')->cap->manage_terms));
    }
}
