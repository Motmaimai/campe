/*
 * Public site bootstrap. Livewire is imported as an ES module so Alpine
 * components below are registered before Alpine starts. Heavy libraries
 * (MapLibre, Three.js) are dynamically imported by the components that need
 * them, so ordinary pages never download them.
 */
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import { registerMapComponent } from './map/component.js';
import { registerExperienceComponent } from './experience/component.js';
import { registerCarousel, registerGuestPicker, registerSelect } from './ui/select.js';
import { registerDateRange } from './ui/date-range.js';
import { registerPaymentHelpers } from './ui/payment.js';
import { registerPos } from './pos/terminal.js';
import { registerSignaturePad } from './ui/signature.js';
import { registerAttendance } from './ui/attendance.js';

if (document.querySelector('[data-campe-analytics]')) {
    import('./analytics/website.js').catch(() => {});
}

registerMapComponent(Alpine);
registerExperienceComponent(Alpine);
registerSelect(Alpine);
registerGuestPicker(Alpine);
registerCarousel(Alpine);
registerDateRange(Alpine);
registerPaymentHelpers(Alpine);
registerPos(Alpine);
registerSignaturePad(Alpine);
registerAttendance(Alpine);

/* Header that becomes solid after scrolling past the hero. */
Alpine.data('siteHeader', () => ({
    solid: false,
    menuOpen: false,
    init() {
        const update = () => (this.solid = window.scrollY > 24);
        update();
        window.addEventListener('scroll', update, { passive: true });
    },
}));

/* Generates one idempotency key per form render; resubmits reuse it. */
Alpine.data('idempotencyKey', () => ({
    key: (crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random().toString(16).slice(2)),
}));

/* Simple accessible gallery lightbox. */
Alpine.data('gallery', (count) => ({
    open: false,
    index: 0,
    count,
    show(i) {
        this.index = i;
        this.open = true;
        this.$nextTick(() => this.$refs.close?.focus());
    },
    next() { this.index = (this.index + 1) % this.count; },
    prev() { this.index = (this.index - 1 + this.count) % this.count; },
}));

Livewire.start();

/* App bar back button: return to the previous page of this site when there is one
   (keeps filters and scroll position), otherwise follow the link to the parent page. */
document.addEventListener('click', (event) => {
    const link = event.target.closest('[data-app-back]');
    if (!link || event.metaKey || event.ctrlKey || event.shiftKey) return;
    try {
        const previous = document.referrer ? new URL(document.referrer) : null;
        const skip = previous && /^\/(login|register|forgot-password|reset-password|payments)\b/.test(previous.pathname);
        if (previous && !skip && previous.origin === window.location.origin && previous.href !== window.location.href && window.history.length > 1) {
            event.preventDefault();
            window.history.back();
        }
    } catch {
        // Fall back to the link.
    }
});
