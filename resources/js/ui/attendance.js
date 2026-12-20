/*
 * Staff attendance page (/staff/attendance): GPS-verified clock in/out,
 * the shift sheet (bottom sheet on phones, dialog on larger screens), the
 * "show colleagues" preference and a live clock. The server re-checks every
 * punch; this file only gathers the location and keeps the buttons honest.
 */
const GEO_ERRORS = {
    1: 'Bạn đã chặn quyền vị trí. Mở cài đặt trình duyệt, cho phép vị trí cho trang này rồi thử lại.',
    2: 'Chưa xác định được vị trí. Bật định vị (GPS) trên điện thoại, ra nơi thoáng rồi thử lại.',
    3: 'Lấy vị trí quá lâu. Hãy thử lại; nếu vẫn lỗi, gửi yêu cầu điều chỉnh cho quản lý.',
};

const readTeamPreference = () => {
    try {
        return localStorage.getItem('campe-attendance-team') !== '0';
    } catch {
        return true;
    }
};

export function registerAttendance(Alpine) {
    Alpine.data('attendance', () => ({
        busy: false,
        stage: '',
        error: '',
        copied: false,
        selectedDate: null,
        team: readTeamPreference(),

        init() {
            const date = this.$el.dataset.openDate;
            if (date) this.$nextTick(() => this.openDay(date));
            this.$watch('team', (value) => {
                try {
                    localStorage.setItem('campe-attendance-team', value ? '1' : '0');
                } catch {}
            });
            // Coming back with the browser's back button must not leave a button stuck on "Đang lưu…".
            window.addEventListener('pageshow', (event) => {
                if (event.persisted) this.busy = false;
            });
            // When clock-in opens within the next few hours, refresh then so the button becomes available by itself.
            const opensAt = Date.parse(this.$el.dataset.reloadAt || '');
            const wait = opensAt - Date.now();
            if (wait > 0 && wait < 4 * 3600 * 1000) setTimeout(() => window.location.reload(), wait + 1500);
        },

        openDay(date) {
            this.selectedDate = date;
            this.error = '';
            this.$nextTick(() => this.$refs.shiftDialog?.showModal());
        },

        closeDay() {
            this.$refs.shiftDialog?.close();
        },

        punch(form, gps = true) {
            if (this.busy) return;
            this.error = '';
            const endsAt = Date.parse(form.dataset.earlyUntil || '');
            if (endsAt > Date.now()) {
                const minutes = Math.ceil((endsAt - Date.now()) / 60000);
                if (!window.confirm(`Ca còn ${minutes} phút mới kết thúc. Bạn vẫn muốn trả ca sớm?`)) return;
            }
            if (!gps) {
                this.send(form);
                return;
            }
            if (!window.isSecureContext || !navigator.geolocation) {
                this.error = 'Trình duyệt này không cho lấy vị trí. Hãy mở trang bằng HTTPS trên điện thoại có GPS.';
                return;
            }
            this.busy = true;
            this.stage = 'Đang lấy vị trí GPS…';
            navigator.geolocation.getCurrentPosition(
                ({ coords }) => {
                    for (const field of ['latitude', 'longitude', 'accuracy']) {
                        form.elements.namedItem(field).value = coords[field];
                    }
                    this.send(form);
                },
                (failure) => {
                    this.busy = false;
                    this.error = GEO_ERRORS[failure.code] ?? GEO_ERRORS[2];
                },
                { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 },
            );
        },

        send(form) {
            this.busy = true;
            this.stage = 'Đang lưu chấm công…';
            form.submit();
        },

        copy(text) {
            navigator.clipboard?.writeText(text).then(() => {
                this.copied = true;
                setTimeout(() => (this.copied = false), 2000);
            });
        },
    }));

    Alpine.data('liveClock', (timeZone) => ({
        time: '',
        init() {
            const format = new Intl.DateTimeFormat('vi-VN', { timeZone, hour: '2-digit', minute: '2-digit', hour12: false });
            const tick = () => (this.time = format.format(new Date()));
            tick();
            this.timer = setInterval(tick, 15000);
        },
        destroy() {
            clearInterval(this.timer);
        },
    }));
}
