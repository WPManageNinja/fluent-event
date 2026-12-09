import { describe, it, expect } from 'vitest';
import EventGuests from '../../../resources/admin/modules/events/parts/EventGuests.vue';

const { onGuestSaved } = EventGuests.methods;
const list = () => ({
    guests: [{ id: 1, status: 'going' }, { id: 2, status: 'not_going' }],
    counts: { all: 2, going: 1, not_going: 1 },
});

describe('EventGuests tab counts', () => {
    it('moves one guest between status counts and keeps the row in place', () => {
        const page = list();

        onGuestSaved.call(page, { id: 1, status: 'checked_in' });

        expect(page.counts).toEqual({ all: 2, going: 0, not_going: 1, checked_in: 1 });
        expect(page.guests.map(guest => [guest.id, guest.status])).toEqual([[1, 'checked_in'], [2, 'not_going']]);
    });

    it('adds a new guest to the top and to the All and status counts', () => {
        const page = list();

        onGuestSaved.call(page, { id: 3, status: 'going' });

        expect(page.counts).toEqual({ all: 3, going: 2, not_going: 1 });
        expect(page.guests[0].id).toBe(3);
    });

    it('leaves the counts alone when an edit keeps the status', () => {
        const page = list();

        onGuestSaved.call(page, { id: 2, status: 'not_going', name: 'Renamed' });

        expect(page.counts).toEqual({ all: 2, going: 1, not_going: 1 });
        expect(page.guests[1].name).toBe('Renamed');
    });
});

describe('EventGuests empty list', () => {
    const message = query => EventGuests.computed.emptyMessage.call({ query, $t: text => text });

    it('says the event has no guests only when nothing narrows the list', () => {
        expect(message({ search: '', status: '' })).toBe('No guests yet.');
        expect(message({ search: 'jane', status: '' })).toBe('No guests match your search or filter.');
        expect(message({ search: '', status: 'cancelled' })).toBe('No guests match your search or filter.');
    });
});

describe('EventGuests after a bulk action', () => {
    // The server's reply for each page the list asks for: 20 guests left on page 1, none on page 2.
    const page = number => ({
        guests: { data: number === 1 ? [{ id: 1, status: 'going' }] : [], total: 20, per_page: 20 },
        counts: { all: 20, going: 20 },
    });

    it('steps back to the last page when a bulk delete empties the final page', () => {
        const requested = [];
        const list = {
            bulk: { action: 'delete' },
            selectedIds: [9],
            query: { search: '', status: 'going' },
            pagination: { total: 21, per_page: 20, current_page: 2 },
            $requestServer({ payload, onSuccess }) {
                requested.push(payload.page);
                onSuccess(page(payload.page));
            },
        };
        list.fetchGuests = EventGuests.methods.fetchGuests.bind(list);
        list.openFocused = EventGuests.methods.openFocused.bind(list);

        EventGuests.methods.onBulkDone.call(list, { message: '1 guest has been deleted.' });

        expect(requested).toEqual([2, 1]);
        expect(list.pagination.current_page).toBe(1);
        expect(list.selectedIds).toEqual([]);
    });

    it('updates changed rows and tab counts in place on a status change, without reloading', () => {
        const guestList = {
            ...list(),
            bulk: { action: 'change_status', status: 'cancelled' },
            selectedIds: [1, 2],
            fetchGuests: () => { throw new Error('should not reload'); },
        };
        guestList.onGuestSaved = EventGuests.methods.onGuestSaved.bind(guestList);

        EventGuests.methods.onBulkDone.call(guestList, { guests: [{ id: 1, status: 'cancelled' }, { id: 2, status: 'cancelled' }] });

        expect(guestList.guests.map(guest => [guest.id, guest.status])).toEqual([[1, 'cancelled'], [2, 'cancelled']]);
        expect(guestList.counts).toEqual({ all: 2, going: 0, not_going: 0, cancelled: 2 });
        expect(guestList.selectedIds).toEqual([]);
    });
});

describe('EventGuests inline status change', () => {
    // The guest list with $requestServer held: each call is kept, to answer (or fail) later.
    const guestList = () => {
        const calls = [];
        const page = {
            ...list(),
            eventId: 7,
            savingIds: [],
            $requestServer(request) {
                calls.push(request);
            },
        };
        ['onGuestSaved', 'isListed'].forEach(name => {
            page[name] = EventGuests.methods[name].bind(page);
        });
        page.changeStatus = EventGuests.methods.changeStatus.bind(page);

        return { page, calls, hide: () => {} };
    };

    it('shows the new status and counts at once, and marks the row as saving', () => {
        const { page, calls, hide } = guestList();

        page.changeStatus({ id: 1 }, 'cancelled', hide);

        expect(page.guests[0].status).toBe('cancelled');
        expect(page.counts).toEqual({ all: 2, going: 0, not_going: 1, cancelled: 1 });
        expect(page.savingIds).toEqual([1]);
        expect(calls[0]).toMatchObject({ method: 'patch', path: 'events/7/guests/1', payload: { status: 'cancelled' }, loadingState: null });
    });

    it('leaves the check-in time to the server, then shows the one it stamps', () => {
        const { page, calls, hide } = guestList();
        page.guests[0].checked_in_at = '2026-01-01 09:00:00';

        page.changeStatus({ id: 1 }, 'checked_in', hide);
        expect(page.guests[0].checked_in_at).toBeNull();

        calls[0].onSuccess({ guest: { id: 1, status: 'checked_in', checked_in_at: '2026-12-08 10:00:00' } });
        calls[0].onFinally();

        expect(page.guests[0].checked_in_at).toBe('2026-12-08 10:00:00');
        expect(page.counts).toEqual({ all: 2, going: 0, not_going: 1, checked_in: 1 });
        expect(page.savingIds).toEqual([]);
    });

    it('puts the old status and counts back when the change fails', () => {
        const { page, calls, hide } = guestList();

        page.changeStatus({ id: 1 }, 'cancelled', hide);
        calls[0].onError(new Error('nope'));
        calls[0].onFinally();

        expect(page.guests[0].status).toBe('going');
        expect(page.counts).toEqual({ all: 2, going: 1, not_going: 1, cancelled: 0 });
        expect(page.savingIds).toEqual([]);
    });

    it('takes no second change for a row that is still saving, nor a pick of its current status', () => {
        const { page, calls, hide } = guestList();

        page.changeStatus({ id: 1 }, 'cancelled', hide);
        page.changeStatus({ id: 1 }, 'not_going', hide);
        page.changeStatus({ id: 2 }, 'not_going', hide);

        expect(calls).toHaveLength(1);
        expect(page.guests[0].status).toBe('cancelled');
    });

    it('changes another guest while the first is still saving', () => {
        const { page, calls, hide } = guestList();

        page.changeStatus({ id: 1 }, 'cancelled', hide);
        page.changeStatus({ id: 2 }, 'going', hide);

        expect(calls).toHaveLength(2);
        expect(page.savingIds).toEqual([1, 2]);
    });

    it('adds no stray row when the answer lands after the list has moved on', () => {
        const { page, calls, hide } = guestList();

        page.changeStatus({ id: 1 }, 'cancelled', hide);
        page.guests = [{ id: 5, status: 'going' }];
        calls[0].onError(new Error('nope'));

        expect(page.guests.map(guest => guest.id)).toEqual([5]);
    });
});

describe('EventGuests filter bar', () => {
    const bar = status => {
        const page = { query: { status }, counts: { all: 4, going: 2, cancelled: 1 }, $t: text => text };
        page.statusLabels = EventGuests.computed.statusLabels.call(page);
        page.statuses = EventGuests.computed.statuses.call(page);
        page.stages = EventGuests.computed.stages.call(page);
        page.moreFilters = EventGuests.computed.moreFilters.call(page);

        return page;
    };

    it('keeps All, Going, Not Going and Checked In on the bar, Waitlisted and Cancelled under More', () => {
        const page = bar('');

        expect(EventGuests.computed.filters.call(page).map(stage => stage.value))
            .toEqual(['', 'going', 'not_going', 'checked_in']);
        expect(page.moreFilters.map(stage => [stage.value, stage.count])).toEqual([['waitlisted', undefined], ['cancelled', 1]]);
    });

    it('names the More chip after a stage picked from it', () => {
        expect(EventGuests.computed.moreStage.call(bar(''))).toBeNull();
        expect(EventGuests.computed.moreStage.call(bar('cancelled')).label).toBe('Cancelled');
        expect(EventGuests.computed.moreStage.call(bar('waitlisted')).label).toBe('Waitlisted');
    });
});

describe('EventGuests sorting', () => {
    const sortable = () => {
        const page = { query: { order_by: '', order_type: '' }, refetched: 0, refetch() { this.refetched += 1; } };
        ['sortBy', 'sortIcon', 'ariaSort'].forEach(name => {
            page[name] = EventGuests.methods[name].bind(page);
        });

        return page;
    };

    it('cycles a column A to Z, Z to A, then back to newest first', () => {
        const page = sortable();

        page.sortBy('name');
        expect(page.query).toEqual({ order_by: 'name', order_type: 'ASC' });
        expect([page.sortIcon('name'), page.ariaSort('name'), page.ariaSort('status')])
            .toEqual(['arrow-up-s-fill', 'ascending', 'none']);

        page.sortBy('name');
        expect(page.query).toEqual({ order_by: 'name', order_type: 'DESC' });
        expect(page.sortIcon('name')).toBe('arrow-down-s-fill');

        page.sortBy('name');
        expect(page.query).toEqual({ order_by: '', order_type: '' });
        expect(page.sortIcon('name')).toBe('expand-up-down-fill');
        expect(page.refetched).toBe(3);
    });

    it('starts another column at A to Z', () => {
        const page = sortable();

        page.sortBy('name');
        page.sortBy('name');
        page.sortBy('status');

        expect(page.query).toEqual({ order_by: 'status', order_type: 'ASC' });
    });
});

describe('EventGuests search toggle', () => {
    it('drops the search it held when closed, and reloads once', () => {
        let reloads = 0;
        const page = { searchOpen: true, query: { search: 'jane' }, refetch: () => { reloads += 1; } };

        EventGuests.methods.toggleSearch.call(page);

        expect(page.searchOpen).toBe(false);
        expect(page.query.search).toBe('');
        expect(reloads).toBe(1);
    });
});

describe('EventGuests row menu', () => {
    const menu = status => {
        const changed = [];
        const page = { $t: text => text, changeStatus: (row, to) => changed.push([row.id, to]) };
        const items = EventGuests.methods.actionsFor.call(page, { id: 4, status });

        return { items, changed };
    };

    it('moves a guest to the waitlist from the row menu', () => {
        const { items, changed } = menu('going');
        const item = items.find(entry => entry.label === 'Move to waitlist');

        item.action();

        expect(items.map(entry => entry.label)).toEqual(['View', 'Edit', 'Move to waitlist', 'Delete']);
        expect(changed).toEqual([[4, 'waitlisted']]);
    });

    it('offers no waitlist move to a guest already on it', () => {
        expect(menu('waitlisted').items.map(entry => entry.label)).toEqual(['View', 'Edit', 'Delete']);
    });
});

// FluentCRM's bulk bar: while guests are picked it takes the toolbar's place, with the count in two weights.
describe('EventGuests bulk bar', () => {
    const counted = n => {
        const page = { selectedIds: Array.from({ length: n }, (_, i) => i + 1), $_n: (one, many, count) => (count === 1 ? one : many).replace('%d', count) };
        page.bulkLabel = EventGuests.computed.bulkLabel.call(page);

        return EventGuests.computed.bulkCount.call(page);
    };

    it('splits the count sentence around its number, so the number can stand out', () => {
        expect(counted(1)).toEqual(['', ' guest selected']);
        expect(counted(20)).toEqual(['', ' guests selected']);
    });

    it('keeps the whole sentence when a translation spells the number out', () => {
        const page = { selectedIds: [1, 2], $_n: () => 'two guests picked' };
        page.bulkLabel = EventGuests.computed.bulkLabel.call(page);

        expect(EventGuests.computed.bulkCount.call(page)).toEqual(['', 'two guests picked']);
    });
});
