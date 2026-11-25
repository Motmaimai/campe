<article class="rounded-xl border border-forest-900/10 bg-white p-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h4 class="font-semibold">{{ $shift->template }} @if ($manage) · {{ $shift->employee }} @endif</h4>
            <p class="text-sm">{{ $shift->start->format('d/m H:i') }} → {{ $shift->end->format('d/m H:i') }}</p>
        </div>
        <span class="rounded-full bg-forest-50 px-3 py-1 text-sm">
            {{ $shift->status }}
        </span>
    </div>
    @if ($shift->in)
        <p class="mt-2 text-sm">Nhận {{ $shift->in->format('d/m H:i') }} · Trả {{ $shift->out?->format('d/m H:i') ?? 'Chưa ghi nhận' }} · {{ $shift->worked }} phút công · {{ $shift->late }} phút muộn · {{ $shift->earlyLeave }} phút về sớm · {{ $shift->overtime }} phút sau ca</p>
    @endif
    @if (! $manage && ($shift->canIn || $shift->canOut))
        <form method="POST" @if ($gpsRequired) @submit.prevent="punch($el)" @else @submit="busy = true" @endif
              action="{{ route('staff.attendance.change', ['action' => 'punch', 'branch' => $branch->id, 'month' => $month]) }}" class="mt-3 flex flex-wrap items-end gap-2">
            @csrf
            <input type="hidden" name="shift_id" value="{{ $shift->id }}">
            <input type="hidden" name="purpose" value="{{ $shift->canOut ? 'out' : 'in' }}">
            @if ($gpsRequired)
                @foreach (['latitude', 'longitude', 'accuracy'] as $field)<input type="hidden" name="{{ $field }}">@endforeach
            @endif
            <button class="btn btn-primary btn-sm" :disabled="busy">{{ $shift->canOut ? 'Trả ca' : 'Nhận ca' }}</button>
            @if ($gpsRequired)
                <span class="text-sm" x-show="!busy">Cần vị trí trong bán kính {{ $policy->radius ?? 100 }} m.</span>
            @endif
            <span x-show="busy" x-cloak role="status" class="text-sm">{{ $gpsRequired ? 'Đang lấy vị trí…' : 'Đang lưu chấm công…' }}</span>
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
