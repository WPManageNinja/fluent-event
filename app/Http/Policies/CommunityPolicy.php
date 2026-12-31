<?php

namespace FluentEvent\App\Http\Policies;

use FluentCommunity\App\Models\XProfile;
use FluentCommunity\App\Services\Helper as FcomHelper;
use FluentEvent\Framework\Http\Request\Request;

/**
 * Community members are not FluentEvent staff, so these routes are open to the
 * portal; each action checks the event's post visibility itself.
 */
class CommunityPolicy extends Policy
{
    // Deny any route without its own method, so a new action can't inherit portal-wide access.
    public function verifyRequest(Request $request, ...$args)
    {
        return false;
    }

    public function getEvents(Request $request, ...$args)
    {
        return $this->portalAllows(get_current_user_id());
    }

    public function getEventBySlug(Request $request, ...$args)
    {
        return $this->portalAllows(get_current_user_id());
    }

    // Member registration (RSVP or open) is for logged-in members only; their REST cookie nonce is already checked.
    public function register(Request $request, ...$args)
    {
        $userId = get_current_user_id();

        return $userId > 0 && $this->portalAllows($userId);
    }

    // A logged-out visitor on a portal open to visitors; the handler checks the event's nonce.
    public function registerGuest(Request $request, ...$args)
    {
        return !get_current_user_id() && $this->portalAllows(0);
    }

    private function portalAllows($userId)
    {
        // Covers fcom being inactive too: it fires this only while FluentEvent is enabled there.
        if (!did_action('fluent_community/fluent_event/init')) {
            return false;
        }

        $profile = $userId ? XProfile::query()->where('user_id', $userId)->first() : null;

        if ($profile && $profile->status !== 'active') {
            return false;
        }

        return (bool) FcomHelper::canAccessPortal($userId);
    }
}
