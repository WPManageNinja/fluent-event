// Shared by the event card (which runs on FluentCommunity's Vue) and the lazy page app.
import { browserClock, buildIcs, downloadIcs, icsStamp, wpDateLocale } from '@/utils/date';

export const portalVars = () => window.fluentEventFcomPortal || {};

export function t(text, ...args) {
    let translated = (portalVars().i18n || {})[text] || text;
    let index = 0;

    return translated.replace(/%(\d+\$)?[sd]/g, (match, position) => {
        const value = position ? args[parseInt(position, 10) - 1] : args[index++];
        return value === undefined ? match : value;
    });
}

// Element Plus's built-in strings (date picker, calendar, pagination, select…) in the site's language: fcom
// translates them for its own app as el_i18n, and we lay the same set over our English locale. A string
// fcom leaves out keeps its English; the shared locale object is not changed.
export function elementLocale(locale, translations) {
    const el = { ...locale.el };

    Object.keys(translations || {}).forEach((group) => {
        el[group] = { ...el[group], ...translations[group] };
    });

    return { ...locale, el };
}

// One REST client for the portal: FluentEvent routes and FluentCommunity's own feed routes.
async function request(base, method, route, data) {
    const fcomRest = (window.fluentComAdmin && window.fluentComAdmin.rest) || {};
    const isForm = data instanceof FormData;
    const headers = {};

    // Read the nonce on every call; fcom swaps it in place when it renews.
    if (portalVars().is_logged_in && fcomRest.nonce) {
        headers['X-WP-Nonce'] = fcomRest.nonce;
    }

    let url = `${base.replace(/\/$/, '')}/${route}`;
    const options = { method, headers, credentials: 'same-origin' };

    if (method === 'GET') {
        const query = new URLSearchParams(data || {}).toString();
        url += query ? (url.includes('?') ? '&' : '?') + query : '';
    } else if (isForm) {
        options.body = data;
    } else {
        headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify(data || {});
    }

    const response = await fetch(url, options);
    const json = await response.json().catch(() => ({}));

    if (!response.ok) {
        throw json;
    }

    return json;
}

// Opened straight from a link (email, new tab, another site) there is no portal page behind it: history.back() would leave.
export const hasPortalHistory = () => !!window.history.state?.back;

export const eventsApi = {
    get: (route, data) => request(portalVars().rest_url, 'GET', route, data),
    post: (route, data) => request(portalVars().rest_url, 'POST', route, data),
    patch: (route, data) => request(portalVars().rest_url, 'PATCH', route, data),
};

// Event covers and description images are media library attachments: the event owns them, not its post.
export async function uploadMedia(file) {
    const data = new FormData();
    data.append('file', file);

    return (await request(portalVars().wp_rest_url, 'POST', 'media', data)).source_url;
}

export const communityApi = {
    get: (route, data) => request(window.fluentComAdmin.rest.url, 'GET', route, data),
    post: (route, data) => request(window.fluentComAdmin.rest.url, 'POST', route, data),
};

export function errorMessage(error) {
    if (error && typeof error.message === 'string') {
        return error.message;
    }

    // fcom's validation errors are keyed by field, and its post field is itself named "message".
    const errors = (error && (error.errors || error)) || {};

    for (const field of Object.keys(errors)) {
        const rules = errors[field];
        const first = rules && typeof rules === 'object' ? Object.values(rules)[0] : '';

        if (typeof first === 'string' && first) {
            return first;
        }
    }

    return t('Something went wrong. Please try again.');
}

// Event times in the site language, AM/PM included. The names go in a locale of our own, set on each date we write:
// fcom's "en" stays as it is, since its time pickers parse with it. It carries the site's week start itself: an
// event card can register it before the events page runs applyWeekStart().
const EVENT_LOCALE = 'fluent-event-site';

export const dayjs = (value) => {
    const names = portalVars().date_names;

    if (names && !window.dayjs.Ls[EVENT_LOCALE]) {
        const weekStart = parseInt(portalVars().start_of_week, 10) || 0;
        window.dayjs.locale({ ...wpDateLocale(window.dayjs.Ls.en, names), name: EVENT_LOCALE, weekStart }, null, true);
    }

    return names ? window.dayjs(value).locale(EVENT_LOCALE) : window.dayjs(value);
};
const utc = (value) => window.dayjs.utc(value);

export function eventPhase(event) {
    const now = Date.now();

    if (event.is_past || now >= utc(event.end_at).valueOf()) {
        return 'ended';
    }

    return now >= utc(event.start_at).valueOf() ? 'live' : 'upcoming';
}

// fcom's time format: the site's WordPress setting as a dayjs pattern, so 24-hour sites read 18:00.
export function timeFormat() {
    return (window.fluentComAdmin && window.fluentComAdmin.time_formatter) || 'h:mm A';
}

// fcom's date format: the site's WordPress setting as a dayjs pattern.
export function dateFormat() {
    return (window.fluentComAdmin && window.fluentComAdmin.date_formatter) || 'MMM D, YYYY';
}

export function eventStart(event) {
    const start = dayjs(browserClock(event.start_at));

    return `${start.format(dateFormat())} · ${start.format(timeFormat())}`;
}

export function eventMonth(event) {
    return dayjs(browserClock(event.start_at)).format('MMM');
}

export function eventDay(event) {
    return dayjs(browserClock(event.start_at)).format('D');
}

// Pass the event's date to label the offset it will have then, not today's (daylight saving).
export function timezoneOffset(zone, date = new Date()) {
    try {
        const parts = new Intl.DateTimeFormat('en-US', { timeZone: zone, timeZoneName: 'shortOffset' }).formatToParts(date);
        return (parts.find((part) => part.type === 'timeZoneName') || {}).value || '';
    } catch (e) {
        return '';
    }
}

// Plain text for calendar apps; block tags become line breaks so words don't run together.
export function calendarSummary(description) {
    const html = (description || '')
        .replace(/<li[^>]*>/gi, '• ')
        .replace(/<\/(p|h[1-6]|li|div)>|<br\s*\/?>/gi, '\n');
    const text = new DOMParser().parseFromString(html, 'text/html').body.textContent
        .replace(/\n{3,}/g, '\n\n')
        .trim();

    return `${text.slice(0, 600)}\n\n${window.location.href}`;
}

export function googleCalendarLink(event, details, location) {
    const params = new URLSearchParams({
        action: 'TEMPLATE',
        text: event.title,
        dates: `${icsStamp(event.start_at)}/${icsStamp(event.end_at)}`,
        details,
        location,
    });

    return `https://calendar.google.com/calendar/render?${params.toString()}`;
}

export function saveIcs(event, details, location) {
    const text = buildIcs({
        id: event.id,
        title: event.title,
        start_at: event.start_at,
        end_at: event.end_at,
        description: details,
        location,
        url: window.location.href,
    });

    downloadIcs(text, `${event.slug}.ics`);
}

export function isSeated(event) {
    return ['going', 'checked_in'].includes(event.my_status);
}

// RSVP and open events take registrations here; none takes nobody.
export function hasEventActions(event) {
    return event.is_past || ['rsvp', 'open'].includes(event.entry_type);
}

// The going count, out of the capacity when the spots left show too; with only the spots left on, those until the end.
export function guestCountLabel(event) {
    if (event.guest_count === null || event.guest_count === undefined) {
        return event.is_past ? '' : spotsLeftLabel(event);
    }

    if (hasSpotsLeft(event)) {
        return t('%1$s out of %2$s going', event.guest_count, event.capacity);
    }

    return t('%s going', event.guest_count);
}

// Whether the host shows the spots left on this capped event.
export function hasSpotsLeft(event) {
    return event.spots_left !== null && event.spots_left !== undefined;
}

export function spotsLeftLabel(event) {
    if (!event.spots_left) {
        return '';
    }

    return event.spots_left === 1 ? t('1 spot left') : t('%d spots left', event.spots_left);
}

// fcom titles its own pages "<title> - <site>"; ours would keep the previous page's tab title.
export function setPageTitle(title) {
    document.title = [title, (window.fluentComAdmin || {}).site_title].filter(Boolean).join(' - ');
}
