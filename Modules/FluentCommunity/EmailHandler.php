<?php

namespace FluentEvent\Modules\FluentCommunity;

use FluentCommunity\App\Services\Emails\EmailParts;
use FluentCommunity\App\Services\Emails\EmailTheme;
use FluentEvent\App\Models\Event;
use FluentEvent\App\Services\EventService;
use FluentEvent\Framework\Support\Arr;

/**
 * An event post has no title or text of its own: its event is the content. fcom's emails
 * (new post, announcement, comment, digest) ask for the title and the attachment block through
 * these filters, so the email shows the event instead of an empty post.
 */
class EmailHandler
{
    protected $events = [];

    public function register()
    {
        add_filter('fluent_community/emails/post_title', [$this, 'title'], 10, 2);
        add_filter('fluent_community/emails/post_attachment_html', [$this, 'card'], 10, 3);
        add_filter('fluent_community/emails/post_call_to_action', [$this, 'callToAction'], 10, 2);
        add_filter('fluent_community/emails/post_preheader', [$this, 'preheader'], 10, 2);
        add_filter('fluent_community/post_email_subject', [$this, 'subject'], 10, 4);
    }

    /**
     * The event leads the subject: "Event: Weekly Wins Live · Sarah Miller in Weekly Wins".
     * An announcement keeps its space tag first, as every announcement does.
     */
    public function subject($subject, $feed, $recipient = null, $role = '')
    {
        $event = $this->eventFor($feed);
        if (!$event || (string) $event['title'] === '') {
            return $subject;
        }

        $title = (string) $event['title'];
        if (mb_strlen($title) > 60) {
            $title = rtrim(mb_substr($title, 0, 60)) . '…';
        }

        $space = $feed->space ? (string) $feed->space->title : '';

        if ($role === 'announcement') {
            return $space !== ''
                /* translators: %1$s: space name, %2$s: event title */
                ? sprintf(__('[%1$s] Event: %2$s', 'fluent-event'), $space, $title)
                /* translators: %s: event title */
                : sprintf(__('Event: %s', 'fluent-event'), $title);
        }

        $author = $feed->user ? (string) $feed->user->getPublicDisplayName() : '';
        if ($author === '') {
            /* translators: %s: event title */
            return sprintf(__('Event: %s', 'fluent-event'), $title);
        }

        if ($role === 'mentioned') {
            /* translators: %1$s: event title, %2$s: author name */
            return sprintf(__('Event: %1$s · %2$s mentioned you', 'fluent-event'), $title, $author);
        }

        if ($role !== 'follower' && $space !== '') {
            /* translators: %1$s: event title, %2$s: author name, %3$s: space name */
            return sprintf(__('Event: %1$s · %2$s in %3$s', 'fluent-event'), $title, $author, $space);
        }

        /* translators: %1$s: event title, %2$s: author name */
        return sprintf(__('Event: %1$s · %2$s', 'fluent-event'), $title, $author);
    }

    // The inbox preview shows when it is; the subject already names the event.
    public function preheader($preheader, $feed)
    {
        $event = $this->eventFor($feed);
        if (!$event) {
            return $preheader;
        }

        $when = $this->when($event);

        return $when !== '' ? $when : $preheader;
    }

    public function title($title, $feed)
    {
        $event = $this->eventFor($feed);

        return $event && $title === '' ? (string) $event['title'] : $title;
    }

    public function callToAction($label, $feed)
    {
        $event = $this->eventFor($feed);
        if (!$event || $label !== '') {
            return $label;
        }

        if (!empty($event['is_past']) || empty($event['registration_open'])) {
            return __('See the event', 'fluent-event');
        }

        return $event['entry_type'] === 'open' ? __('Register', 'fluent-event') : __('RSVP', 'fluent-event');
    }

    public function card($html, $feed, $url)
    {
        $event = $this->eventFor($feed);
        if (!$event || !class_exists(EmailParts::class) || !class_exists(EmailTheme::class)) {
            return $html;
        }

        $theme = EmailTheme::get();
        $font = 'font-family:' . esc_attr($theme['font']) . ';';
        $card = '';

        if (!empty($event['cover_url']) && stripos((string) $event['cover_url'], 'http') === 0) {
            // Links open the post: readers come to the community first.
            $card .= '<a href="' . esc_url($url) . '" target="_blank"><img src="' . esc_url($event['cover_url']) . '" alt="" width="542" style="display:block;width:100%;max-width:100%;height:auto;border:0;border-radius:' . esc_attr($theme['radius_sm']) . ';"></a>'
                . '<div style="height:14px;line-height:14px;font-size:0;">&nbsp;</div>';
        }

        $rows = [ [ __('When', 'fluent-event'), $this->when($event), true ] ];

        $where = $this->where($event);
        if ($where !== '') {
            $rows[] = [ __('Where', 'fluent-event'), $where, false ];
        }

        if (!empty($event['is_past'])) {
            $rows[] = [ __('Status', 'fluent-event'), __('This event has ended', 'fluent-event'), false ];
        } elseif ($event['guest_count'] !== null && (int) $event['guest_count'] > 0) {
            /* translators: %s: number of guests going */
            $rows[] = [ __('Going', 'fluent-event'), sprintf(_n('%s person', '%s people', (int) $event['guest_count'], 'fluent-event'), number_format_i18n((int) $event['guest_count'])), false ];
        }

        $card .= EmailParts::render('details', [ 'rows' => $rows ]);

        $description = trim(wp_strip_all_tags((string) Arr::get($event, 'description', '')));
        if ($description !== '') {
            $card .= '<p style="margin:14px 0 0;' . $font . 'font-size:15px;line-height:23px;color:' . esc_attr($theme['ink']) . ';">' . esc_html(wp_trim_words($description, 40)) . '</p>';
        }

        return $html . $card;
    }

    /**
     * "Friday, December 4 · 4:00 pm – 4:45 pm (Asia/Dhaka)", in the event's own timezone.
     */
    protected function when($event)
    {
        $timezone = (string) ($event['timezone'] ?: wp_timezone_string());
        $start = strtotime((string) ($event['start_at_local'] ?: $event['start_at_site']));
        $end = strtotime((string) ($event['end_at_local'] ?: $event['end_at_site']));

        if (!$start) {
            return '';
        }

        $timeFormat = (string) get_option('time_format', 'g:i a');
        $dayFormat = __('l, F j', 'fluent-event');

        // The local strings are already in the event's timezone, so format them as they are.
        $text = date_i18n($dayFormat, $start) . ' · ' . date_i18n($timeFormat, $start);

        if ($end && $end > $start) {
            $text .= gmdate('Y-m-d', $end) === gmdate('Y-m-d', $start)
                ? ' – ' . date_i18n($timeFormat, $end)
                : ' – ' . date_i18n($dayFormat, $end) . ' · ' . date_i18n($timeFormat, $end);
        }

        return $text . ' (' . $timezone . ')';
    }

    protected function where($event)
    {
        $parts = [];

        if (in_array($event['venue_type'], [ 'online', 'hybrid' ], true) || !empty($event['has_meeting_url'])) {
            // The meeting link stays on the event: it is shown only to guests who are going.
            $parts[] = __('Online', 'fluent-event');
        }

        foreach ([ 'venue', 'address' ] as $key) {
            $value = trim((string) Arr::get($event, $key, ''));
            if ($value !== '') {
                $parts[] = $value;
            }
        }

        return implode(' · ', array_unique($parts));
    }

    /**
     * The event of an event post, formatted once per request; null for other posts.
     */
    protected function eventFor($feed)
    {
        if (!$feed || $feed->content_type !== CommunityEvents::CONTENT_TYPE) {
            return null;
        }

        $eventId = CommunityEvents::eventIdOf($feed);
        if (!$eventId) {
            return null;
        }

        if (!array_key_exists($eventId, $this->events)) {
            $event = Event::query()->with([ 'post' ])->find($eventId);
            $this->events[$eventId] = $event ? (EventService::formatEvents([ $event ], [ 'withDescription' => true ])[$eventId] ?? null) : null;
        }

        return $this->events[$eventId];
    }
}
