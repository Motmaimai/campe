/*
 * Signature pad for handover documents: touch, pen and mouse (Pointer Events),
 * crisp on high-DPI screens, clear & retry. Exposes `dataUrl()` (PNG) for the server.
 */
export function registerSignaturePad(Alpine) {
    Alpine.data('signaturePad', () => ({
        empty: true,
        drawing: false,
        init() {
            const canvas = this.$refs.canvas;
            const ctx = canvas.getContext('2d');
            const resize = () => {
                const ratio = Math.max(window.devicePixelRatio || 1, 1);
                const { width, height } = canvas.getBoundingClientRect();
                canvas.width = Math.round(width * ratio);
                canvas.height = Math.round(height * ratio);
                ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
                ctx.lineWidth = 2.4; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#0d1912';
                this.empty = true;
            };
            resize();
            const point = (e) => { const r = canvas.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; };
            canvas.addEventListener('pointerdown', (e) => {
                e.preventDefault(); canvas.setPointerCapture(e.pointerId); this.drawing = true;
                const [x, y] = point(e); ctx.beginPath(); ctx.moveTo(x, y); ctx.lineTo(x + 0.1, y + 0.1); ctx.stroke();
            });
            canvas.addEventListener('pointermove', (e) => {
                if (!this.drawing) return;
                const [x, y] = point(e); ctx.lineTo(x, y); ctx.stroke(); this.empty = false;
            });
            const end = () => { this.drawing = false; };
            canvas.addEventListener('pointerup', end); canvas.addEventListener('pointercancel', end);
            window.addEventListener('resize', () => { if (this.empty) resize(); });
        },
        clear() {
            const c = this.$refs.canvas; c.getContext('2d').clearRect(0, 0, c.width, c.height); this.empty = true;
        },
        dataUrl() {
            // White background so the PNG reads well in the PDF.
            const src = this.$refs.canvas; const out = document.createElement('canvas');
            out.width = src.width; out.height = src.height;
            const o = out.getContext('2d'); o.fillStyle = '#fff'; o.fillRect(0, 0, out.width, out.height); o.drawImage(src, 0, 0);
            return out.toDataURL('image/png');
        },
    }));
}
