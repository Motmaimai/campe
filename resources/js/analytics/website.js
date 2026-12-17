const controls = document.querySelector('[data-campe-analytics]');
const choices = controls.querySelector('#analytics-choices');
const settings = controls.querySelector('[data-analytics-settings]');
const status = controls.querySelector('[data-analytics-status]');
let allowed = controls.dataset.allowed === 'yes';
let queue = [];

function acquisition() {
    const params = new URLSearchParams(location.search);
    const medium = (params.get('utm_medium') || '').toLowerCase();
    const campaign = (params.get('utm_campaign') || '').toLowerCase();
    let referrer = '';
    try { referrer = new URL(document.referrer).hostname; } catch {}
    const search = /(^|\.)(google\.[a-z.]+|bing\.com|duckduckgo\.com)$/i.test(referrer);
    const social = /(^|\.)(facebook\.com|instagram\.com|tiktok\.com|youtube\.com)$/i.test(referrer);
    let source = 'direct';
    if (medium === 'email') source = 'email';
    else if (['paid_social', 'paidsocial'].includes(medium)) source = 'paid_social';
    else if (['cpc', 'ppc', 'paid_search'].includes(medium)) source = social ? 'paid_social' : 'paid_search';
    else if (medium === 'organic' || search) source = 'organic';
    else if (medium === 'social' || social) source = 'social';
    else if (referrer && referrer !== location.hostname) source = 'referral';
    else if (medium) source = 'other';

    return { source, campaign: /^(?!.*[0-9]{7})[a-z0-9_-]{1,60}$/.test(campaign) ? campaign : null };
}

function post(url, body) {
    return fetch(url, {
        method: 'POST', credentials: 'same-origin', keepalive: true,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
        body: JSON.stringify(body),
    });
}

function id() {
    return '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, char =>
        (Number(char) ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (Number(char) / 4)))).toString(16));
}

function flush() {
    if (!allowed || !queue.length) return;
    const events = queue.splice(0, 15);
    const device = matchMedia('(max-width: 639px)').matches ? 'mobile' : matchMedia('(max-width: 1023px)').matches ? 'tablet' : 'desktop';
    post(controls.dataset.events, { events, device, ...acquisition() }).catch(() => {});
}

function track(name) {
    if (!allowed || !window.crypto?.getRandomValues) return;
    queue.push({ id: id(), name, path: location.pathname });
    if (queue.length >= 10) flush();
}

function page() {
    track('page_view');
    if (location.pathname.startsWith('/checkout/stay/')) track('booking_started');
    flush();
}

// The footer link is the lasting way back to the choices; the floating button
// only exists while the panel is open, so it never covers page content.
const footerItem = document.querySelector('[data-analytics-open-item]');
const footerOpen = footerItem?.querySelector('[data-analytics-open]');
if (footerItem) footerItem.hidden = false;

function collapse(focusFooter) {
    choices.hidden = true;
    settings.setAttribute('aria-expanded', 'false');
    settings.hidden = true;
    if (focusFooter) footerOpen?.focus({ preventScroll: true });
}

settings.addEventListener('click', () => collapse(false));
footerOpen?.addEventListener('click', () => {
    choices.hidden = false;
    settings.hidden = false;
    settings.setAttribute('aria-expanded', 'true');
    choices.querySelector('[data-analytics-choice]')?.focus();
});
controls.addEventListener('click', async event => {
    const button = event.target.closest('[data-analytics-choice]');
    if (!button) return;
    const next = button.dataset.analyticsChoice === 'yes';
    const wasAllowed = allowed;
    if (!next) { allowed = false; queue = []; }
    const buttons = controls.querySelectorAll('[data-analytics-choice]');
    buttons.forEach(item => { item.disabled = true; });
    try {
        if (!(await post(controls.dataset.consent, { allowed: next })).ok) throw Error();
        allowed = next;
        if (next && !wasAllowed) page();
        collapse(true);
    } catch {
        status.textContent = 'Chưa lưu được lựa chọn. Vui lòng thử lại.';
    } finally {
        buttons.forEach(item => { item.disabled = false; });
    }
});
document.addEventListener('submit', event => {
    const name = event.target.dataset.analyticsEvent;
    if (name) { track(name); flush(); }
}, true);
document.addEventListener('visibilitychange', () => { if (document.hidden) flush(); });
setTimeout(() => { if (!document.hidden) { track('user_engagement'); flush(); } }, 10000);
page();
