import dayjs from 'dayjs';
import { browserClock, daySpan } from '@/utils/date';

// A UTC "Y-m-d H:i:s" from the API as a timestamp.
const utcTime = value => Date.parse(`${String(value).replace(' ', 'T')}Z`);

// What an event card says about its event, shared by the Cards view's tile and the Timeline's card.
// The component has an `event` prop.
export default {
    computed: {
        isOnline() {
            return this.event.venue_type === 'online';
        },
        // Under way right now: started, and not yet ended.
        isLive() {
            if (!this.event.start_at || !this.event.end_at) {
                return false;
            }

            const now = Date.now();

            return utcTime(this.event.start_at) <= now && now < utcTime(this.event.end_at);
        },
        // The saved venue's name when the event has one (develop's event.location), else its own; a hybrid event with
        // no name reads Hybrid.
        venueLabel() {
            if (this.isOnline) {
                return this.$t('Online');
            }

            const name = this.event.location?.venue || this.event.meta?.venue;

            if (name) {
                return name;
            }

            return this.event.venue_type === 'hybrid' ? this.$t('Hybrid') : this.$t('In Person');
        },
        // The start and end in the viewer's own time, as every admin list shows them.
        startLocal() {
            return browserClock(this.event.start_at);
        },
        endLocal() {
            return browserClock(this.event.end_at);
        },
        guestsLabel() {
            const count = Number(this.event.guests_count) || 0;

            return count ? this.$_n('%d guest', '%d guests', count) : this.$t('No guests');
        },
        // "3 December", with the year only when it isn't this year's.
        dateLabel() {
            const start = dayjs(this.startLocal);

            return start.format(start.year() === dayjs().year() ? 'D MMMM' : 'D MMMM YYYY');
        },
        // "3:00 - 5:00 PM", in the viewer's time.
        timeLabel() {
            return this.clockRange(this.startLocal, this.endLocal, ' - ');
        },
        dayCount() {
            if (!this.endLocal) {
                return 0;
            }

            const span = daySpan(this.startLocal, this.endLocal);

            return span > 1 ? span : 0;
        },
        calendarColor() {
            return this.$calendarColor(this.event.calendar);
        },
        coverUrl() {
            return this.$httpUrl(this.event.meta?.cover_url);
        },
        feedUrl() {
            return this.$httpUrl(this.event.feed_url);
        },
    },
    methods: {
        // A start and end time as one range: AM/PM once when both ends share it, the site's 24-hour
        // clock when it uses one, and a single time when there is no other end.
        clockRange(startAt, endAt, separator = ' – ') {
            const start = dayjs(startAt);
            const end = endAt ? dayjs(endAt) : null;
            const twelveHour = /a/i.test(this.appVars?.time_format || 'h:mm a');
            const clock = time => time.format(twelveHour ? 'h:mm' : 'HH:mm');
            const half = time => (twelveHour ? ` ${time.format('A')}` : '');

            if (!end || clock(end) + half(end) === clock(start) + half(start)) {
                return clock(start) + half(start);
            }

            return half(start) === half(end)
                ? `${clock(start)}${separator}${clock(end)}${half(end)}`
                : `${clock(start)}${half(start)}${separator}${clock(end)}${half(end)}`;
        },
    },
};
