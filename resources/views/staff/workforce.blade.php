<x-layouts.staff :title="$manage ? 'Ca làm & bảng công' : 'Ca làm & chấm công'">
    <x-staff.page-header :title="$manage ? 'Ca làm & bảng công' : 'Ca làm & chấm công'" :subtitle="$branch->name" />
    <div class="mx-auto max-w-7xl space-y-5 px-4 pb-10 lg:px-6"
         x-data="{
             busy: false, error: '', qr: null, qrTimer: null, scannedToken: '',
             init() {
                 const match = location.hash.match(/^#workforce-qr=([a-zA-Z0-9]{64})$/);
                 if (match) {
                     this.scannedToken = match[1];
                     history.replaceState(history.state, '', location.pathname + location.search);
                 }
             },
             async generate(form) {
                 this.busy = true; this.error = '';
                 try {
                     const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });
                     if (!response.ok) throw new Error();
                     this.qr = await response.json();
                     clearTimeout(this.qrTimer);
                     this.qrTimer = setTimeout(() => this.qr = null, 59000);
                 } catch { this.error = 'Không thể tạo mã QR. Hãy thử lại.'; }
                 finally { this.busy = false; }
             },
             punch(form) {
                 this.error = '';
                 if (!navigator.geolocation) {
                     this.error = 'Trình duyệt cần kết nối HTTPS và quyền truy cập vị trí.'; return;
                 }
                 this.busy = true;
                 navigator.geolocation.getCurrentPosition(({ coords }) => {
                     for (const field of ['latitude', 'longitude', 'accuracy']) form.elements.namedItem(field).value = coords[field];
                     form.submit();
                 }, () => {
                     this.busy = false;
                     this.error = 'Không lấy được vị trí. Kiểm tra quyền GPS hoặc gửi yêu cầu điều chỉnh.';
                 }, { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 });
             }
         }">
        @if (session('workforce_status'))
            <p class="rounded-lg bg-forest-100 p-3 text-sm" role="status">{{ session('workforce_status') }}</p>
        @endif
        @if ($errors->any())
            <ul class="rounded-lg border bg-white p-4 text-sm" role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif
        <p x-show="error" x-text="error" x-cloak role="alert" class="rounded-lg border bg-white p-3 text-sm"></p>
        <section class="rounded-xl border border-forest-900/10 bg-white p-4">
            <form class="flex flex-wrap items-end gap-3" action="{{ route('staff.attendance') }}">
                <input type="hidden" name="branch" value="{{ $branch->id }}">
                <label class="grid gap-1 text-sm">Tháng bảng công
                    <input class="rounded-lg border px-3 py-2" name="month" type="month" value="{{ $month }}" required>
                </label>
                <button class="btn btn-secondary btn-sm">Xem bảng công</button>
            </form>
            <form class="mt-2 flex flex-wrap items-end gap-3" action="{{ route('staff.attendance') }}">
                <input type="hidden" name="branch" value="{{ $branch->id }}">
                <label class="grid gap-1 text-sm">Ngày bảng công
                    <input class="rounded-lg border px-3 py-2" name="day" type="date" value="{{ $day }}" required>
                </label>
                <button class="btn btn-secondary btn-sm">Xem theo ngày</button>
                <a class="btn btn-secondary btn-sm" href="{{ route('staff.attendance', ['branch' => $branch->id, 'month' => $month, 'day' => $day, 'export' => 'csv']) }}">Tải CSV</a>
            </form>
            <dl class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach (['Số ca' => $shifts->count(), 'Phút làm việc' => $shifts->sum('worked'), 'Phút đi muộn' => $shifts->sum('late'), 'Phút tăng ca đã duyệt' => $shifts->sum('approvedOvertime')] as $label => $value)
                    <div class="rounded-lg bg-forest-50 p-3"><dt class="text-sm">{{ $label }}</dt><dd class="text-xl font-semibold">{{ number_format($value, 0, ',', '.') }}</dd></div>
                @endforeach
            </dl>
        </section>

        @if ($manage)
            <div class="grid gap-4 lg:grid-cols-3">
                <details class="min-w-0 rounded-xl border border-forest-900/10 bg-white p-4">
                    <summary class="cursor-pointer font-semibold">Tạo mẫu ca</summary>
                    <form method="POST" action="{{ route('staff.attendance.change', ['action' => 'template', 'branch' => $branch->id, 'month' => $month]) }}" class="mt-3 grid gap-3 text-sm">
                        @csrf
                        <label class="grid gap-1">Tên mẫu<input class="rounded border p-2" name="name" maxlength="100" required></label>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="grid min-w-0 gap-1">Bắt đầu<input class="rounded border p-2" type="time" name="starts_at" required></label>
                            <label class="grid min-w-0 gap-1">Kết thúc<input class="rounded border p-2" type="time" name="ends_at" required></label>
                        </div>
                        <label class="grid gap-1">Phút nghỉ<input class="rounded border p-2" type="number" name="break_minutes" min="0" max="720" value="0" required></label>
                        <label class="grid gap-1">Cho nhận ca sớm (phút)<input class="rounded border p-2" type="number" name="early_minutes" min="0" max="120" value="15" required></label>
                        <label class="grid gap-1">Dung sai đi muộn (phút)<input class="rounded border p-2" type="number" name="grace_minutes" min="0" max="60" value="5" required></label>
                        <input type="hidden" name="paid_break" value="0">
                        <label><input type="checkbox" name="paid_break" value="1"> Tính giờ nghỉ vào giờ công</label>
                        @if (auth()->user()->isSuperAdmin())
                            <label><input type="checkbox" name="global" value="1"> Dùng cho mọi chi nhánh</label>
                        @endif
                        <button class="btn btn-primary btn-sm">Lưu mẫu ca</button>
                    </form>
                </details>
                <details class="min-w-0 rounded-xl border border-forest-900/10 bg-white p-4">
                    <summary class="cursor-pointer font-semibold">Phân ca</summary>
                    <form method="POST" action="{{ route('staff.attendance.change', ['action' => 'assign', 'branch' => $branch->id, 'month' => $month]) }}" class="mt-3 grid gap-3 text-sm">
                        @csrf
                        <label class="grid gap-1">Nhân viên
                            <select class="rounded border p-2" name="user_id" required>
                                <option value="">Chọn nhân viên</option>
                                @foreach ($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach
                            </select>
                        </label>
                        <label class="grid gap-1">Mẫu ca
                            <select class="rounded border p-2" name="template_id" required>
                                <option value="">Chọn mẫu ca</option>
                                @foreach ($templates as $template)
                                    <option value="{{ $template->id }}">{{ $template->name }} · {{ substr($template->starts_at, 0, 5) }}–{{ substr($template->ends_at, 0, 5) }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="grid gap-1">Ngày bắt đầu<input class="rounded border p-2" type="date" name="date" required></label>
                        <button class="btn btn-primary btn-sm" @disabled($employees->isEmpty() || $templates->isEmpty())>Lưu ca nháp</button>
                    </form>
                </details>
                <details class="min-w-0 rounded-xl border border-forest-900/10 bg-white p-4">
                    <summary class="cursor-pointer font-semibold">Xác minh tại chi nhánh</summary>
                    <form method="POST" action="{{ route('staff.attendance.change', ['action' => 'settings', 'branch' => $branch->id, 'month' => $month]) }}" class="mt-3 grid gap-3 text-sm">
                        @csrf
                        <label class="grid gap-1">Bán kính GPS (m)<input class="rounded border p-2" name="radius" type="number" min="20" max="500" value="{{ $policy->radius ?? 100 }}" required></label>
                        <label class="grid gap-1">Sai số GPS tối đa (m)<input class="rounded border p-2" name="accuracy" type="number" min="5" max="100" value="{{ $policy->accuracy ?? 50 }}" required></label>
                        <button class="btn btn-secondary btn-sm">Lưu vùng chấm công</button>
                    </form>
                    <form method="POST" @submit.prevent="generate($el)" action="{{ route('staff.attendance.change', ['action' => 'qr', 'branch' => $branch->id]) }}" class="mt-4 grid gap-2 text-sm">
                        @csrf
                        <label class="grid gap-1">Mã dùng để
                            <select class="rounded border p-2" name="purpose"><option value="in">Nhận ca</option><option value="out">Trả ca</option></select>
                        </label>
                        <button class="btn btn-primary btn-sm" :disabled="busy">Tạo mã QR trong 60 giây</button>
                    </form>
                    <template x-if="qr">
                        <div class="mt-3 grid gap-2">
                            <img :src="qr.image" width="192" height="192" alt="Mã QR chấm công">
                            <label class="grid gap-1 text-sm">Mã để nhập thủ công<input class="min-w-0 rounded border p-2" readonly :value="qr.token" @focus="$el.select()"></label>
                        </div>
                    </template>
                </details>
            </div>
        @endif

        @if ($manage && $verificationFailures->isNotEmpty())
            <details class="rounded-xl border border-forest-900/10 bg-white p-4">
                <summary class="cursor-pointer font-semibold">Lần xác minh chưa đạt gần đây</summary>
                <ul class="mt-3 space-y-2 text-sm">
                    @foreach ($verificationFailures as $failure)
                        <li>{{ $failure->created_at->copy()->setTimezone($branch->timezone)->format('d/m H:i') }}
                            · Ca #{{ $failure->properties['shift_id'] }} · {{ $failure->properties['reason'] }}</li>
                    @endforeach
                </ul>
            </details>
        @endif

        @if ($swaps->isNotEmpty())
            <section class="space-y-2 rounded-xl border border-forest-900/10 bg-white p-4">
                <h2 class="font-semibold">Đề nghị đổi ca</h2>
                @foreach ($swaps as $swap)
                    <article class="rounded-lg border border-forest-900/10 p-3 text-sm">
                        <p class="font-semibold">{{ $swap->from_name }} ↔ {{ $swap->to_name }}</p>
                        <p>{{ \Carbon\CarbonImmutable::parse($swap->from_start, 'UTC')->setTimezone($branch->timezone)->format('d/m H:i') }}
                            ↔ {{ \Carbon\CarbonImmutable::parse($swap->to_start, 'UTC')->setTimezone($branch->timezone)->format('d/m H:i') }}</p>
                        <p class="break-words">{{ $swap->reason }}</p>
                        <p>{{ match (true) {
                            $swap->reviewer_id !== null => $swap->approved ? 'Đã đổi ca' : 'Quản lý từ chối',
                            $swap->accepted === null => 'Chờ đồng nghiệp phản hồi',
                            (bool) $swap->accepted => 'Chờ quản lý duyệt',
                            default => 'Đồng nghiệp từ chối',
                        } }}</p>
                        @if ($swap->reviewer_id === null && ($manage || ($swap->accepted === null && (int) $swap->recipient_id === auth()->id())))
                            <form method="POST" action="{{ route('staff.attendance.change', ['action' => $manage ? 'swap-review' : 'swap-reply', 'branch' => $branch->id, 'month' => $month]) }}" class="mt-2 flex gap-2">
                                @csrf
                                <input type="hidden" name="swap_id" value="{{ $swap->id }}">
                                <button class="btn btn-primary btn-sm" name="approved" value="1" @disabled($manage && ! $swap->accepted)>{{ $manage ? 'Duyệt đổi ca' : 'Đồng ý đổi' }}</button>
                                <button class="btn btn-secondary btn-sm" name="approved" value="0">Từ chối</button>
                            </form>
                        @endif
                    </article>
                @endforeach
            </section>
        @endif

        <section class="space-y-3" aria-label="Danh sách ca">
            <h2 class="text-lg font-semibold">{{ $day ? 'Lịch ca ngày '.$dayLabel : 'Lịch ca tháng '.$month }}</h2>
            @forelse ($shifts as $shift)
                <article class="rounded-xl border border-forest-900/10 bg-white p-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 class="font-semibold">{{ $shift->template }} @if ($manage) · {{ $shift->employee }} @endif</h3>
                            <p class="text-sm">{{ $shift->start->format('d/m H:i') }} → {{ $shift->end->format('d/m H:i') }}</p>
                        </div>
                        <span class="rounded-full bg-forest-50 px-3 py-1 text-sm">
                            {{ match (true) {
                                ! $shift->published_at => 'Nháp',
                                $shift->leave => 'Nghỉ đã duyệt',
                                $shift->adjusted => 'Điều chỉnh đã duyệt',
                                $shift->out !== null => 'Đã trả ca',
                                now()->gt($shift->end->addHours(4)) => 'Cần xác minh',
                                $shift->in !== null => 'Đang làm',
                                default => 'Chưa nhận ca',
                            } }}
                        </span>
                    </div>
                    @if ($shift->in)
                        <p class="mt-2 text-sm">Nhận {{ $shift->in->format('d/m H:i') }} · Trả {{ $shift->out?->format('d/m H:i') ?? 'Chưa ghi nhận' }} · {{ $shift->worked }} phút công · {{ $shift->late }} phút muộn · {{ $shift->earlyLeave }} phút về sớm · {{ $shift->overtime }} phút sau ca</p>
                    @endif
                    @if ($manage && ! $shift->published_at)
                        <form method="POST" action="{{ route('staff.attendance.change', ['action' => 'publish', 'branch' => $branch->id, 'month' => $month]) }}" class="mt-3">
                            @csrf
                            <input type="hidden" name="shift_id" value="{{ $shift->id }}">
                            <button class="btn btn-primary btn-sm">Công bố ca</button>
                        </form>
                    @endif
                    @if (! $manage && ($shift->canIn || $shift->canOut))
                        <form method="POST" @submit.prevent="punch($el)" action="{{ route('staff.attendance.change', ['action' => 'punch', 'branch' => $branch->id, 'month' => $month]) }}" class="mt-3 flex flex-wrap items-end gap-2">
                            @csrf
                            <input type="hidden" name="shift_id" value="{{ $shift->id }}">
                            <input type="hidden" name="purpose" value="{{ $shift->canOut ? 'out' : 'in' }}">
                            @foreach (['latitude', 'longitude', 'accuracy'] as $field)<input type="hidden" name="{{ $field }}">@endforeach
                            <label class="grid gap-1 text-sm">Nội dung quét từ mã QR
                                <input class="rounded border p-2" name="token" :value="scannedToken" minlength="64" maxlength="64" required autocomplete="off">
                            </label>
                            <button class="btn btn-primary btn-sm" :disabled="busy">{{ $shift->canOut ? 'Xác minh & trả ca' : 'Xác minh & nhận ca' }}</button>
                            <span x-show="busy" x-cloak role="status" class="text-sm">Đang lấy vị trí…</span>
                        </form>
                    @endif
                    @foreach ($shift->requests as $item)
                        <div class="mt-3 rounded-lg border border-forest-900/10 p-3 text-sm">
                            <p class="font-semibold">{{ match ($item->kind) {
                                'leave' => 'Xin nghỉ',
                                'overtime' => 'Duyệt '.$item->overtime_minutes.' phút tăng ca',
                                default => 'Điều chỉnh chấm công',
                            } }} · {{ $item->reviewer_id === null ? 'Chờ duyệt' : ($item->approved ? 'Đã duyệt' : 'Đã từ chối') }}</p>
                            <p class="break-words">{{ $item->reason }}</p>
                            @if ($item->proposed_in)
                                <p>{{ Carbon\CarbonImmutable::parse($item->proposed_in, 'UTC')->setTimezone($branch->timezone)->format('d/m H:i') }}
                                    → {{ Carbon\CarbonImmutable::parse($item->proposed_out, 'UTC')->setTimezone($branch->timezone)->format('d/m H:i') }}</p>
                            @endif
                            @if ($manage && $item->reviewer_id === null)
                                <form method="POST" action="{{ route('staff.attendance.change', ['action' => 'review', 'branch' => $branch->id, 'month' => $month]) }}" class="mt-2 flex gap-2">
                                    @csrf
                                    <input type="hidden" name="request_id" value="{{ $item->id }}">
                                    <button class="btn btn-primary btn-sm" name="approved" value="1">Duyệt</button>
                                    <button class="btn btn-secondary btn-sm" name="approved" value="0">Từ chối</button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                    @if (! $manage && ! $shift->leave && ! $shift->requests->contains(fn ($item) => $item->reviewer_id === null))
                        <details class="mt-3 text-sm" x-data="{ kind: 'correction' }">
                            <summary class="cursor-pointer font-medium">Gửi yêu cầu cho quản lý</summary>
                            <form method="POST" action="{{ route('staff.attendance.change', ['action' => 'request', 'branch' => $branch->id, 'month' => $month]) }}" class="mt-2 grid max-w-xl gap-2">
                                @csrf
                                <input type="hidden" name="shift_id" value="{{ $shift->id }}">
                                <label class="grid gap-1">Loại yêu cầu
                                    <select class="rounded border p-2" name="kind" x-model="kind">
                                        <option value="correction">Điều chỉnh chấm công</option><option value="leave">Xin nghỉ ca</option>
                                        @if ($shift->overtime > 0)<option value="overtime">Duyệt tăng ca</option>@endif
                                    </select>
                                </label>
                                <label x-show="kind === 'overtime'" class="grid gap-1">Phút tăng ca
                                    <input class="rounded border p-2" type="number" name="overtime_minutes" min="1" max="{{ max(1, $shift->overtime) }}" :required="kind === 'overtime'">
                                </label>
                                <div x-show="kind === 'correction'" class="grid gap-2 sm:grid-cols-2">
                                    <label class="grid gap-1">Giờ nhận thực tế<input type="datetime-local" class="rounded border p-2" name="proposed_in" :required="kind === 'correction'"></label>
                                    <label class="grid gap-1">Giờ trả thực tế<input type="datetime-local" class="rounded border p-2" name="proposed_out" :required="kind === 'correction'"></label>
                                </div>
                                <label class="grid gap-1">Lý do<textarea class="rounded border p-2" name="reason" maxlength="1000" required></textarea></label>
                                <button class="btn btn-secondary btn-sm">Gửi yêu cầu</button>
                            </form>
                        </details>
                    @endif
                    @if (! $manage && $shift->start->isFuture() && $shift->requests->isEmpty() && ! $shift->in)
                        <details class="mt-3 text-sm">
                            <summary class="cursor-pointer font-medium">Đổi ca với đồng nghiệp</summary>
                            <p class="mt-2">Mã ca của bạn để chia sẻ <code>{{ $shift->swap_code }}</code></p>
                            <form method="POST" action="{{ route('staff.attendance.change', ['action' => 'swap', 'branch' => $branch->id, 'month' => $month]) }}" class="mt-2 grid max-w-xl gap-2">
                                @csrf
                                <input type="hidden" name="shift_id" value="{{ $shift->id }}">
                                <label class="grid gap-1">Mã ca đồng nghiệp chia sẻ<input name="swap_code" class="rounded border p-2" minlength="20" maxlength="20" required autocomplete="off"></label>
                                <label class="grid gap-1">Lý do<textarea name="reason" class="rounded border p-2" maxlength="1000" required></textarea></label>
                                <button class="btn btn-secondary btn-sm">Gửi đề nghị đổi ca</button>
                            </form>
                        </details>
                    @endif
                </article>
            @empty
                <p class="rounded-xl border border-dashed p-6 text-sm">Chưa có ca làm trong khoảng thời gian đã chọn.</p>
            @endforelse
        </section>
    </div>
</x-layouts.staff>

