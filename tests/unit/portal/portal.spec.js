import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { errorMessage, submitForm, chooseStatus, showEvents, fitChips, startCountdowns, localizeTimes, trapFocus } from '../../../resources/portal/portal';

// showEvents() names the viewer's timezone in every URL it fetches.
const withZone = (url) => `${url}&fevent_tz=${encodeURIComponent(Intl.DateTimeFormat().resolvedOptions().timeZone)}`;

const respond = (body, status = 200) => new Response(JSON.stringify(body), { status });

const card = (inner, attrs = '') => `
    <aside data-fe-card data-error="Something went wrong." data-event-nonce="event-nonce" ${attrs}>
        ${inner}
        <p class="fe-event-page__error"></p>
    </aside>`;

describe('errorMessage', () => {
    it("prefers the endpoint's message", () => {
        expect(errorMessage({ message: 'This event has already ended.' }, 'fallback')).toBe('This event has already ended.');
    });

    it('reads the first validation error, sent keyed by field at the top level', () => {
        expect(errorMessage({ email: { unique: 'A guest with this email is already on this event.' } }, 'fallback'))
            .toBe('A guest with this email is already on this event.');
    });

    it('falls back when the answer says nothing usable', () => {
        expect(errorMessage({}, 'fallback')).toBe('fallback');
        expect(errorMessage(null, 'fallback')).toBe('fallback');
    });
});

describe('registration', () => {
    beforeEach(() => {
        vi.stubGlobal('fetch', vi.fn());
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        document.body.innerHTML = '';
    });

    it("posts a visitor form with the event's nonce, no REST nonce, and swaps in the card it gets back", async () => {
        document.body.innerHTML = card(`
            <form data-fe-register action="https://site.test/register-guest">
                <input name="name" value="Ada">
                <input name="email" value="ada@example.test">
                <p class="fe-register__error"></p>
                <button type="submit">Register</button>
            </form>`);
        fetch.mockResolvedValue(respond({ html: card('<span class="fe-event-page__badge" tabindex="-1" data-fe-focus>Going</span>') }));

        await submitForm(document.querySelector('form'));

        const [url, options] = fetch.mock.calls[0];
        expect(url).toBe('https://site.test/register-guest');
        expect(options.headers['X-WP-Nonce']).toBeUndefined();
        expect(JSON.parse(options.body)).toEqual({ name: 'Ada', email: 'ada@example.test', nonce: 'event-nonce' });
        expect(document.querySelector('.fe-event-page__badge').textContent).toBe('Going');
        expect(document.activeElement).toBe(document.querySelector('.fe-event-page__badge'));
    });

    it('opens the confirmation the new card carries', async () => {
        const showPopover = vi.fn();
        HTMLElement.prototype.showPopover = showPopover;
        document.body.innerHTML = card(`
            <form data-fe-register action="https://site.test/register-guest">
                <input name="name" value="Ada">
                <input name="email" value="ada@example.test">
                <p class="fe-register__error"></p>
                <button type="submit">Register</button>
            </form>`);
        fetch.mockResolvedValue(respond({ html: card('<div popover data-fe-answer>You\'re registered</div>') }));

        await submitForm(document.querySelector('form'));

        expect(showPopover).toHaveBeenCalledTimes(1);
        expect(showPopover.mock.instances[0]).toBe(document.querySelector('[data-fe-answer]'));
        delete HTMLElement.prototype.showPopover;
    });

    it('posts a logged-in viewer the same form, with the REST nonce their event nonce needs', async () => {
        document.body.innerHTML = card(`
            <form data-fe-register action="https://site.test/register-guest">
                <input name="name" value="Zane">
                <input name="email" value="zane@example.test">
                <p class="fe-register__error"></p>
                <button type="submit">Register</button>
            </form>`, 'data-nonce="rest-nonce"');
        fetch.mockResolvedValue(respond({ html: card('') }));

        await submitForm(document.querySelector('form'));

        const [url, options] = fetch.mock.calls[0];
        expect(url).toBe('https://site.test/register-guest');
        expect(options.headers['X-WP-Nonce']).toBe('rest-nonce');
        expect(JSON.parse(options.body)).toEqual({ name: 'Zane', email: 'zane@example.test', nonce: 'event-nonce' });
    });

    const memberMenu = (checked = '') => card(`
        <div popover>
            <button data-fe-status="going" aria-checked="${checked === 'going'}">Going</button>
            <button data-fe-status="not_going" aria-checked="${checked === 'not_going'}">Not going</button>
        </div>`, 'data-nonce="rest-nonce" data-url="https://site.test/register"');

    it("posts a member's answer by account, with no form, and swaps in the card", async () => {
        HTMLElement.prototype.hidePopover = vi.fn();
        document.body.innerHTML = memberMenu();
        fetch.mockResolvedValue(respond({ html: card('<span class="fe-rsvp__label" tabindex="-1" data-fe-focus>Going</span>') }));

        await chooseStatus(document.querySelector('[data-fe-status="going"]'));

        const [url, options] = fetch.mock.calls[0];
        expect(url).toBe('https://site.test/register');
        expect(options.headers['X-WP-Nonce']).toBe('rest-nonce');
        expect(JSON.parse(options.body)).toEqual({ status: 'going', nonce: 'event-nonce' });
        expect(document.querySelector('.fe-rsvp__label').textContent).toBe('Going');
        delete HTMLElement.prototype.hidePopover;
    });

    it("sends nothing for the member's current answer", async () => {
        HTMLElement.prototype.hidePopover = vi.fn();
        document.body.innerHTML = memberMenu('going');

        await chooseStatus(document.querySelector('[data-fe-status="going"]'));

        expect(fetch).not.toHaveBeenCalled();
        delete HTMLElement.prototype.hidePopover;
    });

    it("shows a failed answer under the card and lets the member try again", async () => {
        HTMLElement.prototype.hidePopover = vi.fn();
        document.body.innerHTML = memberMenu();
        fetch.mockResolvedValue(respond({ message: 'This event is full.' }, 422));

        await chooseStatus(document.querySelector('[data-fe-status="going"]'));

        expect(document.querySelector('.fe-event-page__error').textContent).toBe('This event is full.');
        expect(document.querySelector('[data-fe-status="going"]').disabled).toBe(false);
        delete HTMLElement.prototype.hidePopover;
    });

    it('shows a refusal in the form and lets the visitor try again', async () => {
        document.body.innerHTML = card(`
            <form data-fe-register action="https://site.test/register-guest">
                <input name="email" value="ada@example.test">
                <p class="fe-register__error"></p>
                <button type="submit">Register</button>
            </form>`);
        fetch.mockResolvedValue(respond({ email: { unique: 'A guest with this email is already on this event.' } }, 422));

        await submitForm(document.querySelector('form'));

        expect(document.querySelector('.fe-register__error').textContent).toBe('A guest with this email is already on this event.');
        expect(document.querySelector('[type="submit"]').disabled).toBe(false);
    });
});

describe('Tab in an open form or answer', () => {
    let open;

    // happy-dom has no :popover-open or layout, so the open dialog and visible boxes are stubbed.
    beforeEach(() => {
        open = true;
        document.body.innerHTML = `
            <button type="button" id="page">Register</button>
            <form popover role="dialog" aria-modal="true">
                <button type="button" id="close">×</button>
                <input id="name">
                <input id="trap" tabindex="-1">
                <button type="submit" id="submit">Register</button>
            </form>`;
        const querySelector = document.querySelector.bind(document);
        vi.spyOn(document, 'querySelector').mockImplementation((selector) => (
            selector.includes(':popover-open') ? (open ? querySelector('form') : null) : querySelector(selector)
        ));
        vi.spyOn(HTMLElement.prototype, 'getClientRects').mockReturnValue([{}]);
    });

    afterEach(() => {
        vi.restoreAllMocks();
        document.body.innerHTML = '';
    });

    const tab = (from, shiftKey = false) => {
        document.getElementById(from).focus();
        const event = new KeyboardEvent('keydown', { key: 'Tab', shiftKey, cancelable: true });
        trapFocus(event);
        return event;
    };

    it('wraps from the last stop to the first, and back with Shift', () => {
        expect(tab('submit').defaultPrevented).toBe(true);
        expect(document.activeElement.id).toBe('close');

        expect(tab('close', true).defaultPrevented).toBe(true);
        expect(document.activeElement.id).toBe('submit');
    });

    it('pulls focus left on the page back into the dialog', () => {
        expect(tab('page').defaultPrevented).toBe(true);
        expect(document.activeElement.id).toBe('close');
    });

    it('moves every Tab itself, so a browser skipping buttons cannot leave from the last field', () => {
        expect(tab('name').defaultPrevented).toBe(true);
        expect(document.activeElement.id).toBe('submit');

        expect(tab('submit', true).defaultPrevented).toBe(true);
        expect(document.activeElement.id).toBe('name');
    });

    it('leaves Tab alone when nothing is open', () => {
        open = false;
        expect(tab('submit').defaultPrevented).toBe(false);
    });
});

describe("closing a visitor's RSVP form", () => {
    const close = () => {
        const event = new Event('toggle');
        event.newState = 'closed';
        document.querySelector('form').dispatchEvent(event);
    };

    afterEach(() => {
        vi.restoreAllMocks();
        document.body.innerHTML = '';
    });

    // happy-dom has no :popover-open, so the menu's open state is stubbed.
    const render = (menuOpen) => {
        document.body.innerHTML = card(`
            <button type="button" popovertarget="fe-rsvp-1" data-fe-focus>RSVP</button>
            <div id="fe-rsvp-1" popover role="menu"><button type="button" popovertarget="fe-register-1">Going</button></div>
            <form id="fe-register-1" popover data-fe-register></form>`);
        const menu = document.querySelector('[role="menu"]');
        menu.hidePopover = vi.fn();
        const querySelector = Element.prototype.querySelector;
        vi.spyOn(Element.prototype, 'querySelector').mockImplementation(function (selector) {
            return selector.includes(':popover-open') ? (menuOpen ? menu : null) : querySelector.call(this, selector);
        });

        return menu;
    };

    it('closes the RSVP menu it opened from and returns focus to the RSVP button', () => {
        const menu = render(true);

        close();

        expect(menu.hidePopover).toHaveBeenCalled();
        expect(document.activeElement).toBe(document.querySelector('[popovertarget="fe-rsvp-1"]'));
    });

    it('leaves focus alone when no menu is open', () => {
        const menu = render(false);

        close();

        expect(menu.hidePopover).not.toHaveBeenCalled();
        expect(document.activeElement).toBe(document.body);
    });
});

describe('calendar chips', () => {
    const list = (active, events) => `
        <div data-fe-events>
            <div data-fe-chips>
                <nav data-fe-chips-row>
                    <a data-fe-chip href="https://site.test/calendars/" ${active === 'all' ? 'aria-current="page"' : ''}>All</a>
                    <a data-fe-chip href="https://site.test/calendars/?calendar=meetups" ${active === 'meetups' ? 'aria-current="page"' : ''}>Meetups</a>
                    <button data-fe-chips-more data-label="More (%d)" hidden></button>
                </nav>
                <div data-fe-chips-panel popover></div>
            </div>
            <template data-fe-skeleton><span class="fe-skeleton"></span></template>
            <div data-fe-results><p class="events">${events}</p></div>
        </div>`;

    beforeEach(() => {
        vi.stubGlobal('fetch', vi.fn());
        Element.prototype.scrollIntoView = vi.fn();
        // A phone: the row scrolls, nothing is fitted.
        window.matchMedia = vi.fn(() => ({ matches: false }));
        document.body.innerHTML = list('all', 'Every event');
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        document.body.innerHTML = '';
    });

    it('swaps in the list the server renders for the chip, moves the address bar there and keeps focus on the chip', async () => {
        fetch.mockResolvedValue(new Response(`<html><head><title>Meetups – Site</title></head><body>${list('meetups', 'Meetup events')}</body></html>`));
        const push = vi.spyOn(history, 'pushState').mockImplementation(() => {});

        await showEvents('https://site.test/calendars/?calendar=meetups');

        expect(fetch.mock.calls[0][0]).toBe(withZone('https://site.test/calendars/?calendar=meetups'));
        expect(document.querySelector('.events').textContent).toBe('Meetup events');
        expect(document.title).toBe('Meetups – Site');
        expect(push).toHaveBeenCalledWith(null, '', 'https://site.test/calendars/?calendar=meetups');
        expect(document.activeElement.textContent).toBe('Meetups');
    });

    // A page cache keyed by URL would otherwise hand back the list drawn in whoever's zone filled it.
    it('names the viewer\'s timezone in the URL it fetches, but not in the address bar', async () => {
        vi.spyOn(Intl, 'DateTimeFormat').mockReturnValue({ resolvedOptions: () => ({ timeZone: 'Asia/Dhaka' }) });
        fetch.mockResolvedValue(new Response(`<html><body>${list('meetups', 'Meetup events')}</body></html>`));
        const push = vi.spyOn(history, 'pushState').mockImplementation(() => {});

        await showEvents('https://site.test/calendars/?view=calendar&date=2026-12-10');

        expect(new URL(fetch.mock.calls[0][0]).searchParams.get('fevent_tz')).toBe('Asia/Dhaka');
        expect(push).toHaveBeenCalledWith(null, '', 'https://site.test/calendars/?view=calendar&date=2026-12-10');
        Intl.DateTimeFormat.mockRestore();
    });

    it('falls back to a normal load when the answer has no list, so a 404 still shows', async () => {
        const assign = vi.fn();
        vi.stubGlobal('location', { assign });
        fetch.mockResolvedValue(new Response('<html><body><p>Page not found</p></body></html>', { status: 404 }));

        await showEvents('https://site.test/calendars/?calendar=gone');

        expect(assign).toHaveBeenCalledWith('https://site.test/calendars/?calendar=gone');
    });

    it('selects the chip and greys the results at once, before the list arrives', () => {
        fetch.mockReturnValue(new Promise(() => {}));
        const chip = document.querySelectorAll('[data-fe-chip]')[1];

        chip.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));

        expect(chip.getAttribute('aria-current')).toBe('page');
        expect(document.querySelector('[data-fe-chip]').hasAttribute('aria-current')).toBe(false);
        expect(document.querySelector('[data-fe-results] .fe-skeleton')).not.toBeNull();
        expect(document.querySelector('.events')).toBeNull();
        expect(document.querySelector('[data-fe-results]').getAttribute('aria-busy')).toBe('true');
    });

    it('drops an earlier pick still loading, so only the latest list lands', async () => {
        fetch.mockImplementation((url, { signal }) => new Promise((resolve, reject) => {
            signal.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')));
            if (url.includes('meetups')) {
                setTimeout(() => resolve(new Response(`<html><body>${list('all', 'All events')}</body></html>`)), 10);
            }
        }));
        vi.spyOn(history, 'pushState').mockImplementation(() => {});
        const assign = vi.fn();
        vi.stubGlobal('location', { assign });

        const first = showEvents('https://site.test/calendars/?calendar=slow');
        const latest = showEvents('https://site.test/calendars/?calendar=meetups');
        await Promise.all([first, latest]);

        expect(assign).not.toHaveBeenCalled();
        expect(document.querySelector('.events').textContent).toBe('All events');
    });

    it('leaves a modified click to the browser', () => {
        const chip = document.querySelectorAll('[data-fe-chip]')[1];

        chip.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, metaKey: true }));
        expect(fetch).not.toHaveBeenCalled();

        fetch.mockReturnValue(new Promise(() => {}));
        const plain = new MouseEvent('click', { bubbles: true, cancelable: true });
        chip.dispatchEvent(plain);
        expect(plain.defaultPrevented).toBe(true);
        expect(fetch.mock.calls[0][0]).toBe(withZone('https://site.test/calendars/?calendar=meetups'));
    });
});

describe('calendar navigation', () => {
    const calendar = (title) => `
        <div data-fe-events>
            <div data-fe-chips>
                <nav data-fe-chips-row>
                    <a data-fe-chip href="https://site.test/events/" aria-current="page">All</a>
                    <button data-fe-chips-more data-label="More (%d)" hidden></button>
                </nav>
                <div data-fe-chips-panel popover></div>
            </div>
            <div class="fe-calendar-head">
                <h2>${title}</h2>
                <a data-fe-nav="span-week" href="https://site.test/events/?view=calendar&span=week">Week</a>
                <a data-fe-nav="prev" href="https://site.test/events/?view=calendar&date=2027-02-01">Previous</a>
                <a data-fe-nav="today" href="https://site.test/events/?view=calendar">Today</a>
                <a data-fe-nav="next" href="https://site.test/events/?view=calendar&date=2027-04-01">Next</a>
            </div>
            <template data-fe-skeleton><span class="fe-skeleton"></span></template>
            <div data-fe-results><p class="events">${title}</p></div>
        </div>`;

    beforeEach(() => {
        vi.stubGlobal('fetch', vi.fn());
        Element.prototype.scrollIntoView = vi.fn();
        window.matchMedia = vi.fn(() => ({ matches: false }));
        vi.spyOn(history, 'pushState').mockImplementation(() => {});
        document.body.innerHTML = calendar('March 2027');
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
        document.body.innerHTML = '';
    });

    it('swaps in the next month in place, keeps the chip selection and focus on the arrow', async () => {
        fetch.mockResolvedValue(new Response(`<html><body>${calendar('April 2027')}</body></html>`));
        const next = document.querySelector('[data-fe-nav="next"]');
        const click = new MouseEvent('click', { bubbles: true, cancelable: true });

        next.dispatchEvent(click);
        await vi.waitFor(() => expect(document.querySelector('h2').textContent).toBe('April 2027'));

        expect(click.defaultPrevented).toBe(true);
        expect(fetch.mock.calls[0][0]).toBe(withZone('https://site.test/events/?view=calendar&date=2027-04-01'));
        expect(history.pushState).toHaveBeenCalledWith(null, '', 'https://site.test/events/?view=calendar&date=2027-04-01');
        expect(document.querySelector('[data-fe-chip]').getAttribute('aria-current')).toBe('page');
        expect(document.activeElement.dataset.feNav).toBe('next');
    });

    it('keeps the header up while the skeleton stands in for the grid', () => {
        fetch.mockReturnValue(new Promise(() => {}));

        document.querySelector('[data-fe-nav="today"]').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));

        expect(document.querySelector('h2').textContent).toBe('March 2027');
        expect(document.querySelector('[data-fe-results] .fe-skeleton')).not.toBeNull();
        expect(fetch.mock.calls[0][0]).toBe(withZone('https://site.test/events/?view=calendar'));
    });
});

describe('picking a day in the month grid on a phone', () => {
    beforeEach(() => {
        Element.prototype.scrollIntoView = vi.fn();
        window.matchMedia = vi.fn(() => ({ matches: false }));
        document.body.innerHTML = `
            <section class="fe-month">
                <button data-fe-day="2026-11-24" aria-pressed="false"></button>
                <button data-fe-day="2026-11-25" aria-pressed="false"></button>
                <div data-fe-day-events="2026-11-24" hidden>Single Workshop</div>
                <div data-fe-day-events="2026-11-25" hidden>No events on this day.</div>
            </section>`;
    });

    afterEach(() => {
        document.body.innerHTML = '';
    });

    const pick = (date) => document.querySelector(`[data-fe-day="${date}"]`).dispatchEvent(new MouseEvent('click', { bubbles: true }));
    const shown = () => [...document.querySelectorAll('[data-fe-day-events]')].filter((panel) => !panel.hidden).map((panel) => panel.textContent);
    const pressed = () => [...document.querySelectorAll('[aria-pressed="true"]')].map((day) => day.dataset.feDay);

    it('shows nothing until a day is picked', () => {
        expect(shown()).toEqual([]);
    });

    it("marks the picked day and shows only its events, or that it has none", () => {
        pick('2026-11-24');
        expect(pressed()).toEqual(['2026-11-24']);
        expect(shown()).toEqual(['Single Workshop']);

        pick('2026-11-25');
        expect(pressed()).toEqual(['2026-11-25']);
        expect(shown()).toEqual(['No events on this day.']);
    });

    // The list sits under the grid, often below the screen on a phone.
    it('scrolls the picked day\'s list into view, only as far as it takes', () => {
        pick('2026-11-24');

        const panel = document.querySelector('[data-fe-day-events="2026-11-24"]');
        expect(Element.prototype.scrollIntoView).toHaveBeenCalledWith({ block: 'nearest', behavior: 'smooth' });
        expect(Element.prototype.scrollIntoView.mock.instances[0]).toBe(panel);
    });
});

describe('fitting the chips into one row', () => {
    const row = (selected) => {
        document.body.innerHTML = `
            <div data-fe-chips>
                <nav data-fe-chips-row>
                    ${['All', 'A', 'B', 'C', 'D', 'E'].map((name) => `<a data-fe-chip ${name === selected ? 'aria-current="page"' : ''}>${name}</a>`).join('')}
                    <button data-fe-chips-more data-label="More (%d)" hidden></button>
                </nav>
                <div data-fe-chips-panel popover></div>
            </div>`;

        // No layout here: every chip and the "More" chip is 100px, and the row holds 400px.
        const nav = document.querySelector('[data-fe-chips-row]');
        Object.defineProperty(nav, 'clientWidth', { get: () => 400 });
        Object.defineProperty(nav, 'scrollWidth', { get: () => [...nav.children].filter((child) => !child.hidden).length * 100 });
    };

    const names = (selector) => [...document.querySelectorAll(`${selector} [data-fe-chip]`)].map((chip) => chip.textContent);

    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('moves the chips that don\'t fit into the "More" panel, from the end, and counts them', () => {
        window.matchMedia = vi.fn(() => ({ matches: true }));
        row('All');

        fitChips();

        expect(names('[data-fe-chips-row]')).toEqual(['All', 'A', 'B']);
        expect(names('[data-fe-chips-panel]')).toEqual(['C', 'D', 'E']);
        expect(document.querySelector('[data-fe-chips-more]').hidden).toBe(false);
        expect(document.querySelector('[data-fe-chips-more]').textContent).toBe('More (3)');
    });

    it('keeps the selected calendar in the row, and refits from the rendered order', () => {
        window.matchMedia = vi.fn(() => ({ matches: true }));
        row('E');

        fitChips();
        fitChips();

        expect(names('[data-fe-chips-row]')).toEqual(['All', 'A', 'E']);
        expect(names('[data-fe-chips-panel]')).toEqual(['B', 'C', 'D']);
    });

    it('leaves every chip in the row on a phone, where it scrolls instead', () => {
        window.matchMedia = vi.fn(() => ({ matches: false }));
        row('All');

        fitChips();

        expect(names('[data-fe-chips-row]')).toEqual(['All', 'A', 'B', 'C', 'D', 'E']);
        expect(document.querySelector('[data-fe-chips-more]').hidden).toBe(true);
    });
});

// The shortcodes and blocks can put several events and lists on one page; each acts on its own.
describe('several events and lists on one page', () => {
    const eventCard = (name, inner) => `
        <aside data-fe-card data-error="Something went wrong." data-event-nonce="nonce-${name}">${inner}</aside>`;

    const form = (name) => `
        <form data-fe-register action="https://site.test/${name}/register-guest">
            <input name="email" value="ada@example.test">
            <p class="fe-register__error"></p>
            <button type="submit">Register</button>
        </form>`;

    const events = (label) => `
        <div data-fe-events>
            <div data-fe-chips>
                <nav data-fe-chips-row>
                    <a data-fe-chip href="https://site.test/page/?calendar=meetups">Meetups</a>
                    <button data-fe-chips-more data-label="More (%d)" hidden></button>
                </nav>
                <div data-fe-chips-panel popover></div>
            </div>
            <template data-fe-skeleton><span class="fe-skeleton"></span></template>
            <div data-fe-results><p class="events">${label}</p></div>
        </div>`;

    beforeEach(() => {
        vi.stubGlobal('fetch', vi.fn());
        Element.prototype.scrollIntoView = vi.fn();
        window.matchMedia = vi.fn(() => ({ matches: false }));
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        document.body.innerHTML = '';
    });

    it("registers on the second event with that event's own nonce and swaps only its card", async () => {
        document.body.innerHTML = eventCard('a', form('a')) + eventCard('b', form('b'));
        fetch.mockResolvedValue(respond({ html: eventCard('b', '<span class="fe-event-page__badge" tabindex="-1" data-fe-focus>Going</span>') }));

        await submitForm(document.querySelectorAll('form')[1]);

        expect(fetch.mock.calls[0][0]).toBe('https://site.test/b/register-guest');
        expect(JSON.parse(fetch.mock.calls[0][1].body).nonce).toBe('nonce-b');
        const cards = document.querySelectorAll('[data-fe-card]');
        expect(cards[0].querySelector('form')).not.toBeNull();
        expect(cards[1].textContent).toContain('Going');
    });

    it('swaps only the list whose chip was picked', async () => {
        document.body.innerHTML = events('First list') + events('Second list');
        fetch.mockResolvedValue(new Response(`<html><head><title>Meetups</title></head><body>${events('First, filtered')}${events('Second, filtered')}</body></html>`));
        vi.spyOn(history, 'pushState').mockImplementation(() => {});

        document.querySelectorAll('[data-fe-chip]')[1].dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));

        await vi.waitFor(() => expect(document.querySelectorAll('.events')[1].textContent).toBe('Second, filtered'));
        expect(document.querySelectorAll('.events')[0].textContent).toBe('First list');
    });
});

describe('countdown to the start', () => {
    afterEach(() => {
        vi.useRealTimers();
        document.body.innerHTML = '';
    });

    it('ticks down each second and gives way to the "Happening now" badge at 0', () => {
        vi.useFakeTimers();
        vi.setSystemTime(0);
        document.body.innerHTML = `
            <div data-fe-countdown="2" data-live-label="Happening now">
                <span data-unit="days"></span><span data-unit="hours"></span><span data-unit="minutes"></span><span data-unit="seconds"></span>
            </div>`;
        const values = () => [...document.querySelectorAll('[data-unit]')].map((value) => value.textContent);

        startCountdowns();
        expect(values()).toEqual(['00', '00', '00', '02']);

        vi.advanceTimersByTime(1000);
        expect(values()).toEqual(['00', '00', '00', '01']);

        vi.advanceTimersByTime(1000);
        expect(document.querySelector('[data-fe-countdown]')).toBeNull();
        expect(document.querySelector('.fe-live-badge').textContent).toBe('Happening now');
    });

    // A suspended tab can miss the whole event between two ticks; reaching 0 then must not mean live.
    it('lands on Ended, not live, when the countdown finishes after the event is over', () => {
        vi.useFakeTimers();
        vi.setSystemTime(0);
        document.body.innerHTML = `
            <div data-fe-countdown="2" data-fe-countdown-end="10" data-live-label="Happening now" data-ended-label="Ended">
                <span data-unit="days"></span><span data-unit="hours"></span><span data-unit="minutes"></span><span data-unit="seconds"></span>
            </div>`;

        startCountdowns();
        vi.setSystemTime(15000);
        vi.advanceTimersByTime(1000);

        expect(document.querySelector('.fe-live-badge')).toBeNull();
        expect(document.querySelector('.fe-event-page__status--ended').textContent).toBe('Ended');
    });
});

// The tests' browser runs on UTC; the server printed the site's clock.
describe('localizeTimes', () => {
    beforeEach(() => {
        window.fluentEventTimes = { date_format: 'MMM D, YYYY', time_format: 'h:mm A' };
    });

    const render = (html) => {
        document.body.innerHTML = html;
        localizeTimes();
        return document.body.firstElementChild;
    };

    it("rewrites a list's labels in the viewer's clock, dating an end on another day", () => {
        expect(render('<span data-fe-time="time-range" data-start="2026-10-20 21:00:00" data-end="2026-10-20 22:00:00">3:00 AM</span>').textContent)
            .toBe('9:00 PM – 10:00 PM');
        expect(render('<span data-fe-time="time-range" data-start="2026-10-20 21:00:00" data-end="2026-10-21 01:00:00"></span>').textContent)
            .toBe('9:00 PM – Oct 21, 2026 1:00 AM');
        expect(render('<span data-fe-time="date-range" data-start="2026-10-20 21:00:00" data-end="2026-10-23 00:00:00"></span>').textContent)
            .toBe('Oct 20 – Oct 22, 2026');
    });

    it('splits the confirmation into its clock and its zone, dating each end of a multi-day span', () => {
        const attrs = 'data-start="2026-10-20 21:00:00" data-end="2026-10-21 01:00:00"';
        expect(render(`<span data-fe-time="clock-range" ${attrs}></span>`).textContent).toBe('Oct 20, 9:00 PM – Oct 21, 1:00 AM');
        expect(render(`<span data-fe-time="zone" ${attrs}></span>`).textContent).toBe(`(${Intl.DateTimeFormat().resolvedOptions().timeZone})`);
    });

    it("leads the side card with the viewer's clock and shows the event's own line only when it differs", () => {
        const chip = render('<span data-fe-time="day" data-start="2026-10-19 21:00:00" data-end="2026-10-19 22:00:00">20</span>');
        expect(chip.textContent).toBe('19');

        const own = 'data-local-start="2026-10-20 03:00:00" data-local-end="2026-10-20 04:00:00" hidden>Oct 20, 3:00 AM – 4:00 AM (Asia/Dhaka)</span>';
        const differs = render(`<span data-fe-time="own" data-start="2026-10-19 21:00:00" data-end="2026-10-19 22:00:00" ${own}`);
        expect(differs.hidden).toBe(false);
        expect(differs.textContent).toBe('Oct 20, 3:00 AM – 4:00 AM (Asia/Dhaka)');

        const same = render('<span data-fe-time="own" data-start="2026-10-19 21:00:00" data-end="2026-10-19 22:00:00" data-local-start="2026-10-19 21:00:00" data-local-end="2026-10-19 22:00:00" hidden>x</span>');
        expect(same.hidden).toBe(true);
    });

    it("writes the site language's month names and AM/PM, as the server printed them", () => {
        window.fluentEventTimes.date_names = {
            months: ['يناير', 'فبراير', 'مارس', 'أبريل', 'ماي', 'يونيو', 'يوليوز', 'غشت', 'شتنبر', 'أكتوبر', 'نونبر', 'دجنبر'],
            monthsShort: ['ينا', 'فبر', 'مار', 'أبر', 'ماي', 'يون', 'يول', 'غشت', 'شتن', 'أكت', 'نون', 'دجن'],
            weekdays: ['الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'],
            weekdaysShort: ['أحد', 'إثنين', 'ثلاثاء', 'أربعاء', 'خميس', 'جمعة', 'سبت'],
            meridiem: { am: 'ص', pm: 'م', AM: 'صباحًا', PM: 'مساءً' },
        };

        expect(render('<span data-fe-time="time-range" data-start="2026-10-20 09:00:00" data-end="2026-10-20 21:00:00"></span>').textContent)
            .toBe('9:00 صباحًا – 9:00 مساءً');
        expect(render('<span data-fe-time="month" data-start="2026-10-20 09:00:00"></span>').textContent).toBe('أكت');

        window.fluentEventTimes.date_format = 'MMMM Do, YYYY';
        expect(render('<span data-fe-time="date" data-start="2026-10-20 09:00:00"></span>').textContent).toBe('أكتوبر 20th, 2026');
    });

    it('declines a month written after its day where the site language does, as wp_date() does', () => {
        const months = ['styczeń', 'luty', 'marzec', 'kwiecień', 'maj', 'czerwiec', 'lipiec', 'sierpień', 'wrzesień', 'październik', 'listopad', 'grudzień'];
        const monthsGenitive = ['stycznia', 'lutego', 'marca', 'kwietnia', 'maja', 'czerwca', 'lipca', 'sierpnia', 'września', 'października', 'listopada', 'grudnia'];
        window.fluentEventTimes = { date_format: 'D MMMM YYYY', time_format: 'H:mm', date_names: { months, monthsGenitive, meridiem: {} } };

        expect(render('<span data-fe-time="date" data-start="2026-10-20 09:00:00"></span>').textContent).toBe('20 października 2026');

        window.fluentEventTimes.date_format = 'MMMM YYYY';
        expect(render('<span data-fe-time="date" data-start="2026-10-20 09:00:00"></span>').textContent).toBe('październik 2026');
    });
});
