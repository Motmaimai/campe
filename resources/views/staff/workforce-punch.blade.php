{{-- Clock in / clock out button for one shift. Expects $shift (canIn or canOut true), $from ('focus'|'sheet'), $onDark. --}}
@php
    $isOut = (bool) $shift->canOut;
    $onDark ??= false;
@endphp
<form method="POST" @if ($gpsRequired) @submit.prevent="punch($el)" @else @submit.prevent="punch($el, false)" @endif
      action="{{ route('staff.attendance.change', ['action' => 'punch', 'branch' => $branch->id, 'month' => $month]) }}"
      data-early-until="{{ $isOut && $shift->end->isFuture() ? $shift->end->toIso8601String() : '' }}" class="grid gap-2">
    @csrf
    <input type="hidden" name="shift_id" value="{{ $shift->id }}">
    <input type="hidden" name="purpose" value="{{ $isOut ? 'out' : 'in' }}">
    <input type="hidden" name="from" value="{{ $from }}">
    @if ($gpsRequired)
        @foreach (['latitude', 'longitude', 'accuracy'] as $field)<input type="hidden" name="{{ $field }}">@endforeach
    @endif
    <button :disabled="busy" @class([
        'flex h-14 w-full items-center justify-center gap-2 rounded-xl text-base font-semibold shadow-sm transition active:scale-[0.99] disabled:opacity-70',
        'bg-ember-500 text-white hover:bg-ember-600' => ! $isOut,
        'bg-ivory-50 text-forest-900 hover:bg-white' => $isOut && $onDark,
        'bg-forest-800 text-ivory-50 hover:bg-forest-700' => $isOut && ! $onDark,
    ])>
        <svg x-show="busy" x-cloak class="size-5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
        <span x-show="!busy" class="inline-flex items-center gap-2">
            @if ($isOut)
                <x-heroicon-o-arrow-right-start-on-rectangle class="size-5" /> Trả ca
            @else
                <x-heroicon-o-finger-print class="size-5" /> Nhận ca
            @endif
        </span>
        <span x-show="busy" x-cloak x-text="stage" role="status"></span>
    </button>
    <p @class(['flex items-center justify-center gap-1.5 text-xs', 'text-ivory-100/70' => $onDark, 'text-forest-900/60' => ! $onDark])>
        @if ($gpsRequired)
            <x-heroicon-o-map-pin class="size-3.5 shrink-0" /> Cần ở trong bán kính {{ $policy->radius ?? 100 }} m quanh chi nhánh
        @else
            <x-heroicon-o-user-circle class="size-3.5 shrink-0" /> Chấm công bằng tài khoản · chi nhánh đang tắt GPS
        @endif
    </p>
</form>
