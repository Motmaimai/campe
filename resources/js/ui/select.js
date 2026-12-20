/**
 * Accessible custom dropdown (ARIA combobox + listbox).
 * Options: [{ value, label, group?, hint?, icon? }]. Works with plain forms
 * (hidden input) and Livewire (x-modelable="value" + wire:model on the root).
 *
 * Keyboard: Enter/Space/↓ opens · ↑/↓ move · Home/End · Enter selects ·
 * Esc closes · typing filters (searchable) or jumps to a match (type-ahead).
 */
export function registerSelect(Alpine) {
    Alpine.data('campeSelect', (config) => ({
        options: config.options || [],
        value: config.value ?? '',
        placeholder: config.placeholder || '',
        searchable: !!config.searchable,
        open: false,
        query: '',
        active: -1,
        typed: '',
        typedTimer: null,

        get selected() {
            return this.options.find((o) => this.isSelected(o.value)) || null;
        },

        /** null/undefined (e.g. an empty nullable Livewire property) matches the '' option. */
        isSelected(value) {
            return String(value ?? '') === String(this.value ?? '');
        },

        get filtered() {
            const q = this.normalize(this.query);
            return q ? this.options.filter((o) => this.normalize(`${o.label} ${o.group || ''} ${o.hint || ''}`).includes(q)) : this.options;
        },

        /** Groups in display order: [{ name, items: [{ option, index }] }] with a flat index for keyboard nav. */
        get groups() {
            const groups = [];
            this.filtered.forEach((option, index) => {
                const name = option.group || '';
                let group = groups[groups.length - 1];
                if (!group || group.name !== name) groups.push((group = { name, items: [] }));
                group.items.push({ option, index });
            });
            return groups;
        },

        /** Vietnamese-friendly matching: "da lat" finds "Đà Lạt". */
        normalize(text) {
            return String(text).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd').trim();
        },

        toggle() {
            this.open ? this.close() : this.show();
        },

        show() {
            this.open = true;
            this.query = '';
            const current = this.filtered.findIndex((o) => this.isSelected(o.value));
            this.active = current >= 0 ? current : 0;
            this.$nextTick(() => {
                (this.searchable ? this.$refs.search : this.$refs.listbox)?.focus();
                this.scrollToActive();
            });
        },

        close(refocus = false) {
            this.open = false;
            if (refocus) this.$nextTick(() => this.$refs.button?.focus());
        },

        move(step) {
            const count = this.filtered.length;
            if (!count) return;
            this.active = (this.active + step + count) % count;
            this.scrollToActive();
        },

        edge(last) {
            this.active = last ? this.filtered.length - 1 : 0;
            this.scrollToActive();
        },

        choose(option) {
            if (!option || option.disabled) return;
            this.value = option.value;
            this.$dispatch('change', { value: option.value });
            this.$dispatch('picked', { value: option.value });
            this.close(true);
        },

        chooseActive() {
            this.choose(this.filtered[this.active]);
        },

        typeahead(event) {
            if (event.key.length !== 1 || event.ctrlKey || event.metaKey || event.altKey) return;

            // Searchable: the keystroke that opens the list becomes the first character of the query.
            if (this.searchable) {
                if (event.target === this.$refs.search) return;
                event.preventDefault();
                if (!this.open) this.show();
                this.$nextTick(() => {
                    this.query += event.key;
                    this.active = 0;
                    this.$refs.search?.focus();
                });
                return;
            }

            clearTimeout(this.typedTimer);
            this.typed += event.key;
            this.typedTimer = setTimeout(() => (this.typed = ''), 600);
            const match = this.filtered.findIndex((o) => this.normalize(o.label).startsWith(this.normalize(this.typed)));
            if (match >= 0) {
                if (!this.open) this.show();
                this.active = match;
                this.scrollToActive();
            }
        },

        optionId(index) {
            return `${this.$id('opt')}-${index}`;
        },

        scrollToActive() {
            this.$nextTick(() => document.getElementById(this.optionId(this.active))?.scrollIntoView({ block: 'nearest' }));
        },
    }));
}

/** Guest count picker with steppers, bound to a number input or Livewire property. */
export function registerGuestPicker(Alpine) {
    Alpine.data('guestPicker', (config) => ({
        value: Number(config.value) || 2,
        min: config.min ?? 1,
        max: config.max ?? 20,
        open: false,
        inc() { this.value = Math.min(this.max, Number(this.value) + 1); },
        dec() { this.value = Math.max(this.min, Number(this.value) - 1); },
    }));
}

/** Hero banner carousel: autoplay paused on hover/focus and for reduced motion. */
export function registerCarousel(Alpine) {
    Alpine.data('heroCarousel', (count, interval = 7000) => ({
        index: 0,
        count,
        timer: null,
        paused: false,
        init() {
            if (this.count < 2 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            this.timer = setInterval(() => !this.paused && this.next(), interval);
        },
        next() { this.index = (this.index + 1) % this.count; },
        prev() { this.index = (this.index - 1 + this.count) % this.count; },
        go(i) { this.index = i; },
        destroy() { clearInterval(this.timer); },
    }));
}
