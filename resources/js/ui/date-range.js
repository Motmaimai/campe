/**
 * Vietnamese date-range picker (check-in / check-out).
 *
 * Values are "YYYY-MM-DD" strings in the visitor's local calendar — never
 * derived through toISOString(), which shifts dates by the UTC offset
 * (e.g. +07:00 in Vietnam). Works with plain forms (hidden inputs) and with
 * Livewire: pass $wire.entangle('checkIn').live as the value.
 *
 * Keyboard: arrows move by day/week, Enter/Space picks, Esc closes.
 */
const WEEKDAYS = ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
const WEEKDAYS_LONG = ['Chủ nhật', 'Thứ hai', 'Thứ ba', 'Thứ tư', 'Thứ năm', 'Thứ sáu', 'Thứ bảy'];
const SHORT_DAY = ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'];

const pad = (n) => String(n).padStart(2, '0');
export const toKey = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
export const fromKey = (key) => {
    if (!key || !/^\d{4}-\d{2}-\d{2}$/.test(key)) return null;
    const [y, m, d] = key.split('-').map(Number);
    return new Date(y, m - 1, d);
};
export const addDays = (key, days) => {
    const d = fromKey(key);
    d.setDate(d.getDate() + days);
    return toKey(d);
};
const diffDays = (a, b) => Math.round((fromKey(b) - fromKey(a)) / 86400000);

export function registerDateRange(Alpine) {
    Alpine.data('dateRange', (config) => ({
        checkIn: config.checkIn ?? '',
        checkOut: config.checkOut ?? '',
        min: config.min,
        maxNights: config.maxNights ?? 14,
        open: false,
        picking: 'in',
        hover: null,
        viewYear: 0,
        viewMonth: 0,
        months: [0, 1],

        init() {
            this.resetView();
            const mq = window.matchMedia('(min-width: 768px)');
            const apply = () => (this.months = mq.matches ? [0, 1] : [0]);
            apply();
            mq.addEventListener?.('change', apply);
        },

        resetView() {
            const base = fromKey(this.checkIn) || fromKey(this.min) || new Date();
            this.viewYear = base.getFullYear();
            this.viewMonth = base.getMonth();
        },

        get nights() {
            return this.checkIn && this.checkOut ? diffDays(this.checkIn, this.checkOut) : 0;
        },

        label(key) {
            const d = fromKey(key);
            return d ? `${SHORT_DAY[d.getDay()]}, ${pad(d.getDate())}/${pad(d.getMonth() + 1)}` : '';
        },

        get summary() {
            if (!this.checkIn) return '';
            return this.checkOut ? `${this.label(this.checkIn)} → ${this.label(this.checkOut)}` : `${this.label(this.checkIn)} → …`;
        },

        toggle() {
            this.open ? this.close() : this.show();
        },

        show() {
            this.open = true;
            this.picking = this.checkIn && !this.checkOut ? 'out' : 'in';
            this.resetView();
            this.$nextTick(() => this.focusDate(this.checkIn || this.min));
        },

        close(refocus = false) {
            this.open = false;
            this.hover = null;
            if (refocus) this.$nextTick(() => this.$refs.trigger?.focus());
        },

        monthTitle(offset) {
            const d = new Date(this.viewYear, this.viewMonth + offset, 1);
            return `Tháng ${d.getMonth() + 1}, ${d.getFullYear()}`;
        },

        weekdays: WEEKDAYS,

        /** Calendar cells for the month at `offset`, Monday-first, with leading blanks. */
        cells(offset) {
            const first = new Date(this.viewYear, this.viewMonth + offset, 1);
            const lead = (first.getDay() + 6) % 7;
            const count = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate();
            const cells = Array.from({ length: lead }, (_, i) => ({ blank: true, key: `b${offset}-${i}` }));
            for (let day = 1; day <= count; day++) {
                const key = toKey(new Date(first.getFullYear(), first.getMonth(), day));
                cells.push({ blank: false, key, day });
            }
            return cells;
        },

        canGoBack() {
            const min = fromKey(this.min);
            return !min || new Date(this.viewYear, this.viewMonth, 1) > new Date(min.getFullYear(), min.getMonth(), 1);
        },

        shift(step) {
            const d = new Date(this.viewYear, this.viewMonth + step, 1);
            this.viewYear = d.getFullYear();
            this.viewMonth = d.getMonth();
        },

        isDisabled(key) {
            if (this.min && key < this.min) return true;
            // While choosing check-out, cap the stay length (the server enforces the same rule).
            if (this.picking === 'out' && this.checkIn && key > this.checkIn) {
                return diffDays(this.checkIn, key) > this.maxNights;
            }
            return false;
        },

        rangeEnd() {
            return this.checkOut || (this.picking === 'out' ? this.hover : null);
        },

        isStart(key) { return key === this.checkIn; },
        isEnd(key) { return key === this.rangeEnd(); },
        inRange(key) {
            const end = this.rangeEnd();
            return !!(this.checkIn && end && key > this.checkIn && key < end);
        },

        dayLabel(key) {
            const d = fromKey(key);
            return `${WEEKDAYS_LONG[d.getDay()]}, ${d.getDate()} tháng ${d.getMonth() + 1} năm ${d.getFullYear()}`;
        },

        pick(key) {
            if (this.isDisabled(key)) return;
            if (this.picking === 'in' || !this.checkIn || key <= this.checkIn) {
                this.checkIn = key;
                this.checkOut = '';
                this.picking = 'out';
                this.$nextTick(() => this.focusDate(addDays(key, 1)));
                return;
            }
            this.checkOut = key;
            this.picking = 'in';
            this.$dispatch('dates-changed', { checkIn: this.checkIn, checkOut: this.checkOut });
            this.close(true);
        },

        clear() {
            this.checkIn = '';
            this.checkOut = '';
            this.picking = 'in';
        },

        focusDate(key) {
            if (!key) return;
            const d = fromKey(key);
            const first = new Date(this.viewYear, this.viewMonth, 1);
            const last = new Date(this.viewYear, this.viewMonth + this.months.length, 0);
            if (d < first || d > last) {
                this.viewYear = d.getFullYear();
                this.viewMonth = d.getMonth();
            }
            this.$nextTick(() => this.$root.querySelector(`[data-date="${key}"]`)?.focus());
        },

        onKey(event, key) {
            const moves = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
            if (event.key in moves) {
                event.preventDefault();
                const target = addDays(key, moves[event.key]);
                if (!this.min || target >= this.min) this.focusDate(target);
            }
        },
    }));
}
