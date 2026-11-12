/*
 * Payment helpers: copy-to-clipboard buttons, a countdown to a payment
 * deadline, and saving the (server-rendered SVG) VietQR code as a PNG so the
 * customer can open it from their banking app's "scan from gallery".
 */
export function registerPaymentHelpers(Alpine) {
    Alpine.data('copyable', (text) => ({
        copied: false,
        async copy() {
            try {
                await navigator.clipboard.writeText(text);
            } catch {
                const area = document.createElement('textarea');
                area.value = text;
                area.setAttribute('readonly', '');
                area.style.position = 'fixed';
                area.style.opacity = '0';
                document.body.appendChild(area);
                area.select();
                document.execCommand('copy');
                area.remove();
            }
            this.copied = true;
            clearTimeout(this._t);
            this._t = setTimeout(() => (this.copied = false), 1800);
        },
    }));

    Alpine.data('countdown', (deadlineIso) => ({
        remaining: 0,
        get expired() { return this.remaining <= 0; },
        get label() {
            const s = Math.max(0, Math.floor(this.remaining / 1000));
            const h = Math.floor(s / 3600);
            const m = Math.floor((s % 3600) / 60);
            const sec = s % 60;
            const pad = (n) => String(n).padStart(2, '0');
            return h > 0 ? `${h}:${pad(m)}:${pad(sec)}` : `${pad(m)}:${pad(sec)}`;
        },
        init() {
            const deadline = Date.parse(deadlineIso);
            const tick = () => (this.remaining = deadline - Date.now());
            tick();
            this._i = setInterval(tick, 1000);
        },
        destroy() { clearInterval(this._i); },
    }));

    Alpine.data('qrDownload', (filename) => ({
        busy: false,
        save() {
            const svg = this.$root.querySelector('svg.vietqr-code');
            if (!svg || this.busy) return;
            this.busy = true;

            const size = 720;
            const clone = svg.cloneNode(true);
            clone.setAttribute('width', size);
            clone.setAttribute('height', size);
            const url = URL.createObjectURL(new Blob([new XMLSerializer().serializeToString(clone)], { type: 'image/svg+xml' }));
            const img = new Image();
            img.onload = () => {
                const canvas = document.createElement('canvas');
                canvas.width = canvas.height = size;
                const ctx = canvas.getContext('2d');
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, size, size);
                ctx.drawImage(img, 0, 0, size, size);
                URL.revokeObjectURL(url);
                const a = document.createElement('a');
                a.href = canvas.toDataURL('image/png');
                a.download = filename;
                a.click();
                this.busy = false;
            };
            img.onerror = () => { URL.revokeObjectURL(url); this.busy = false; };
            img.src = url;
        },
    }));
}
