/*
 * Branch POS counter screen. The cart is kept here so adding items and
 * changing quantities is instant; amounts shown are for display only — the
 * server reprices every line at checkout and rejects a changed price.
 * Money is handled in integer VND (no floats).
 */
const fmt = (n) => new Intl.NumberFormat('vi-VN').format(Math.round(n)) + ' ₫';
const newKey = () => (crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random().toString(16).slice(2));
const store = {
    get(k, d) { try { return localStorage.getItem(k) ?? d; } catch { return d; } },
    set(k, v) { try { localStorage.setItem(k, v); } catch { /* private mode */ } },
};

export function printOrder(code, kind = 'receipt') {
    const paper = store.get('campe-pos-paper', '80');
    const frame = document.createElement('iframe');
    frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;';
    frame.src = `/staff/orders/${encodeURIComponent(code)}/print?kind=${kind}&paper=${paper}`;
    frame.onload = () => {
        try { frame.contentWindow.focus(); frame.contentWindow.print(); } catch { window.open(frame.src, '_blank'); }
        setTimeout(() => frame.remove(), 60000);
    };
    document.body.appendChild(frame);
}

/* Customer-facing receipt: opens (or reuses) a separate window that can sit on a second screen. */
export function showToCustomer(code) {
    const w = window.open(`/staff/orders/${encodeURIComponent(code)}/display`, 'campe-customer-display', 'popup,width=1024,height=768');
    if (!w) window.location.href = `/staff/orders/${encodeURIComponent(code)}/display`;
}

export function registerPos(Alpine) {
    Alpine.data('posTerminal', (config) => ({
        catalog: config.catalog,
        methods: config.methods,
        types: config.types,
        canDiscount: config.canDiscount,
        canConfirm: config.canConfirm,
        proofName: '',
        proofUploading: false,

        category: 'all',
        query: '',
        search: '',
        lines: [],
        type: config.types[0]?.value ?? 'takeaway',
        location: '',
        method: 'cash',
        tendered: '',
        discount: '',
        discountReason: '',
        promoInput: '',      // what the cashier typed
        promoCode: '',       // code sent to the server (applied)
        promo: { discount: 0, labels: [], error: '', busy: false, fresh: true },
        customerName: '',
        customerPhone: '',
        notes: '',
        stayId: null,
        stays: null,
        moreOpen: false,
        cartOpen: false,
        menuLoading: false,

        modal: null,          // product being customised
        pick: { variant: null, options: {}, quantity: 1, note: '' },

        key: newKey(),
        busy: false,
        error: '',
        result: null,         // last order summary (success or awaiting QR)
        poll: null,
        paper: store.get('campe-pos-paper', '80'),
        now: new Date(),

        init() {
            setInterval(() => (this.now = new Date()), 30000);
            let t;
            this.$watch('query', (q) => { clearTimeout(t); t = setTimeout(() => (this.search = q.trim().toLowerCase()), 150); });
            this.$watch('method', (m) => { if (m === 'charge_to_stay' && this.stays === null) this.loadStays(); });
            this.$watch('paper', (p) => store.set('campe-pos-paper', p));
            // Automatic promotions and the typed code follow the cart; the server re-checks at checkout.
            let pt;
            const stale = () => { this.promo.fresh = false; clearTimeout(pt); pt = setTimeout(() => this.refreshPromo(), 350); };
            this.$watch('lines', stale);
            this.$watch('customerPhone', stale);
            this.$watch('stayId', stale);
            window.addEventListener('keydown', (e) => {
                if (e.key === '/' && document.activeElement?.tagName !== 'INPUT' && document.activeElement?.tagName !== 'TEXTAREA') { e.preventDefault(); this.$refs.search?.focus(); }
                if (e.key === 'Escape') { this.modal = null; }
            });
        },

        // ---------- menu ----------
        get products() {
            return this.catalog.products.filter((p) =>
                (this.category === 'all' || p.category_id === this.category)
                && (this.search === '' || p.name.toLowerCase().includes(this.search)));
        },
        product(id) { return this.catalog.products.find((p) => p.id === id); },
        money(n) { return fmt(n); },
        clock() { return this.now.toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' }); },

        tap(p) {
            if (!p.available) return;
            if (p.quick_add) {
                this.addLine(p, p.default_variant_id, [], 1, '');
            } else {
                this.customise(p);
            }
        },
        customise(p) {
            if (!p.available) return;
            const options = {};
            p.groups.forEach((g) => (options[g.id] = []));
            this.pick = { variant: p.default_variant_id, options, quantity: 1, note: '' };
            this.modal = p;
        },
        toggleOption(g, optionId) {
            const chosen = this.pick.options[g.id];
            if (g.single) { this.pick.options[g.id] = chosen[0] === optionId && !g.required ? [] : [optionId]; return; }
            const i = chosen.indexOf(optionId);
            if (i >= 0) chosen.splice(i, 1);
            else if (!g.max || chosen.length < g.max) chosen.push(optionId);
        },
        get pickUnit() {
            if (!this.modal) return 0;
            const v = this.modal.variants.find((x) => x.id === this.pick.variant);
            let unit = v ? v.price : 0;
            this.modal.groups.forEach((g) => g.options.forEach((o) => { if (this.pick.options[g.id].includes(o.id)) unit += o.delta; }));
            return unit;
        },
        get pickMissing() {
            return this.modal ? this.modal.groups.filter((g) => g.required && this.pick.options[g.id].length === 0).map((g) => g.name) : [];
        },
        confirmPick() {
            if (this.pickMissing.length) return;
            const ids = Object.values(this.pick.options).flat();
            this.addLine(this.modal, this.pick.variant, ids, this.pick.quantity, this.pick.note.trim());
            this.modal = null;
        },

        // ---------- cart ----------
        describe(p, variantId, optionIds) {
            const v = p.variants.find((x) => x.id === variantId);
            const parts = p.variants.length > 1 && v ? [v.name] : [];
            let unit = v ? v.price : 0;
            p.groups.forEach((g) => g.options.forEach((o) => { if (optionIds.includes(o.id)) { parts.push(o.name); unit += o.delta; } }));
            return { label: parts.join(' · '), unit };
        },
        addLine(p, variantId, optionIds, quantity, note) {
            const sig = [p.id, variantId, [...optionIds].sort((a, b) => a - b).join('-'), note].join('|');
            const existing = this.lines.find((l) => l.sig === sig);
            if (existing) { existing.quantity = Math.min(99, existing.quantity + quantity); return; }
            const d = this.describe(p, variantId, optionIds);
            this.lines.push({ sig, product_id: p.id, variant_id: variantId, option_ids: optionIds, quantity, note, name: p.name, label: d.label, unit: d.unit, problem: '' });
            this.error = '';
        },
        inc(l) { l.quantity = Math.min(99, l.quantity + 1); },
        dec(l) { if (l.quantity > 1) l.quantity--; else this.remove(l); },
        remove(l) { this.lines = this.lines.filter((x) => x !== l); },
        clearCart() {
            this.lines = []; this.tendered = ''; this.discount = ''; this.discountReason = ''; this.location = '';
            this.promoInput = ''; this.promoCode = ''; this.promo = { discount: 0, labels: [], error: '', busy: false, fresh: true };
            this.customerName = ''; this.customerPhone = ''; this.notes = ''; this.stayId = null; this.error = '';
            this.method = 'cash'; this.key = newKey(); this.stopPoll(); this.result = null; this.proofName = '';
        },
        get count() { return this.lines.reduce((s, l) => s + l.quantity, 0); },
        get subtotal() { return this.lines.reduce((s, l) => s + l.unit * l.quantity, 0); },
        get discountValue() { const d = parseInt(String(this.discount).replace(/\D/g, ''), 10) || 0; return this.canDiscount ? Math.min(d, this.subtotal) : 0; },
        get total() { return Math.max(0, this.subtotal - this.promo.discount - this.discountValue); },
        get tenderedValue() { return parseInt(String(this.tendered).replace(/\D/g, ''), 10) || 0; },
        get change() { return this.tenderedValue - this.total; },
        get quickCash() {
            const t = this.total; const set = new Set([t]);
            [10000, 20000, 50000, 100000, 200000, 500000].forEach((step) => { const v = Math.ceil(t / step) * step; if (v > t) set.add(v); });
            return [...set].sort((a, b) => a - b).slice(0, 4);
        },
        get needsLocation() { return this.types.find((t) => t.value === this.type)?.location ?? false; },
        get blocker() {
            if (!this.lines.length) return 'Chưa có món trong giỏ';
            if (this.lines.some((l) => l.problem)) return 'Xóa món đã hết / ngừng bán';
            if (this.needsLocation && !this.location.trim()) return 'Nhập số bàn / khu vực';
            if (this.method === 'cash' && this.tenderedValue < this.total) return 'Nhập số tiền khách đưa';
            if (this.method === 'charge_to_stay' && !this.stayId) return 'Chọn khách đang lưu trú';
            if (this.discountValue > 0 && !this.discountReason.trim()) return 'Nhập lý do giảm giá';
            if (this.promo.busy || !this.promo.fresh) return 'Đang tính khuyến mãi…';
            return '';
        },

        // ---------- server ----------
        async loadStays() { this.stays = await this.$wire.stays(); },
        payloadLines() {
            return this.lines.filter((l) => !l.problem).map((l) => ({ product_id: l.product_id, variant_id: l.variant_id, option_ids: l.option_ids, quantity: l.quantity, note: l.note }));
        },
        async previewPromo(code) {
            return this.$wire.previewPromotion(this.payloadLines(), code || null, this.customerPhone || null, this.method === 'charge_to_stay' ? this.stayId : null);
        },
        async refreshPromo() {
            if (!this.lines.length) { this.promo = { discount: 0, labels: [], error: '', busy: false, fresh: true }; return; }
            this.promo.busy = true;
            try {
                let res = await this.previewPromo(this.promoCode);
                let error = res.ok ? '' : (res.error ?? '');
                if (!res.ok && this.promoCode) {
                    // The code doesn't apply (any more): drop it, keep the reason, still show automatic promotions.
                    this.promoCode = '';
                    res = await this.previewPromo(null);
                }
                this.promo = { discount: res.discount ?? 0, labels: res.labels ?? [], error, busy: false, fresh: true };
            } catch (e) {
                this.promo = { discount: 0, labels: [], error: 'Không kiểm tra được khuyến mãi. Thử lại.', busy: false, fresh: true };
            }
        },
        async applyPromo() {
            const code = this.promoInput.trim().toUpperCase();
            if (!code || !this.lines.length) return;
            this.promoCode = code;
            this.promo.fresh = false;
            await this.refreshPromo();
        },
        removePromo() { this.promoInput = ''; this.promoCode = ''; this.promo.fresh = false; this.refreshPromo(); },
        async refreshMenu() {
            this.menuLoading = true;
            try { this.applyCatalog(await this.$wire.refreshMenu()); } finally { this.menuLoading = false; }
        },
        applyCatalog(catalog) {
            this.catalog = catalog;
            this.lines.forEach((l) => {
                const p = this.product(l.product_id);
                if (!p || !p.available || !p.variants.some((v) => v.id === l.variant_id)) { l.problem = 'Đã hết / ngừng bán'; return; }
                const d = this.describe(p, l.variant_id, l.option_ids);
                l.problem = ''; l.unit = d.unit; l.label = d.label; l.name = p.name;
            });
        },
        async submit() {
            if (this.busy || this.blocker) return;
            this.busy = true; this.error = '';
            try {
                const res = await this.$wire.checkout(
                    this.lines.map((l) => ({ product_id: l.product_id, variant_id: l.variant_id, option_ids: l.option_ids, quantity: l.quantity, note: l.note })),
                    {
                        key: this.key, type: this.type, method: this.method, expected_subtotal: this.subtotal,
                        location: this.location, customer_name: this.customerName, customer_phone: this.customerPhone, notes: this.notes,
                        discount: this.discountValue, discount_reason: this.discountReason, tendered: this.tenderedValue, reservation_id: this.stayId,
                        promo_code: this.promoCode || null, promo_discount: this.promo.discount,
                    },
                );
                if (!res.ok) {
                    this.error = res.error;
                    if (res.catalog) this.applyCatalog(res.catalog);
                    this.refreshPromo();
                    return;
                }
                this.result = res.order;
                this.cartOpen = true;
                if (res.order.paid) printOrder(res.order.code, 'receipt');
                else this.startPoll();
            } catch (e) {
                this.error = 'Mất kết nối. Bấm lại để gửi — đơn sẽ không bị tạo trùng.';
            } finally {
                this.busy = false;
            }
        },
        startPoll() {
            this.stopPoll();
            if (!this.result?.qr) return;
            this.poll = setInterval(async () => {
                if (!this.result) return this.stopPoll();
                const s = await this.$wire.orderStatus(this.result.code);
                this.result = s;
                if (s.paid || s.status === 'cancelled') { this.stopPoll(); if (s.paid) printOrder(s.code, 'receipt'); }
            }, this.result.qr.auto ? 4000 : 10000);
        },
        stopPoll() { if (this.poll) clearInterval(this.poll); this.poll = null; },
        async confirmTransfer() {
            if (this.busy || !this.result) return;
            this.busy = true;
            const res = await this.$wire.confirmTransfer(this.result.code);
            this.busy = false;
            if (!res.ok) { this.error = res.error; return; }
            this.result = res.order; this.stopPoll(); this.proofName = '';
            if (res.order.paid) printOrder(res.order.code, 'receipt');
        },
        async cancelQr() {
            if (this.busy || !this.result) return;
            this.busy = true;
            const res = await this.$wire.cancelUnpaid(this.result.code);
            this.busy = false;
            if (!res.ok) { this.error = res.error; return; }
            this.stopPoll(); this.result = null; this.key = newKey();
        },
        print(kind) { if (this.result) printOrder(this.result.code, kind); },
        display() { if (this.result) showToCustomer(this.result.code); },
    }));

    Alpine.data('posPrint', () => ({ print: printOrder, display: showToCustomer }));
}
