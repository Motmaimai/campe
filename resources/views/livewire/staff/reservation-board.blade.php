@php use App\Enums\Reservation\ReservationStatus; @endphp
<div>
    <x-staff.page-header :title="$heading" :subtitle="$branch->name.' · hôm nay '.$branch->today()->format('d/m/Y')" />

    <div class="space-y-4 px-4 pb-10 lg:px-6">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <nav class="-mx-1 flex gap-1 overflow-x-auto [scrollbar-width:none]" aria-label="Nhóm đặt chỗ">
                @foreach ($tabs as $key => $label)
                    <button type="button" wire:click="$set('tab', '{{ $key }}')" @class([
                        'shrink-0 rounded-md px-3.5 py-2 text-sm font-medium transition',
                        'bg-forest-800 text-white' => $tab === $key, 'text-forest-900/70 hover:bg-white' => $tab !== $key,
                    ])>{{ $label }}@if (($counts[$key] ?? 0) > 0) <span @class(['ml-1 rounded-full px-1.5 text-xs', 'bg-white/20' => $tab === $key, 'bg-ember-500/15 text-ember-600' => $tab !== $key])>{{ $counts[$key] }}</span>@endif</button>
                @endforeach
            </nav>
            <label class="relative block lg:w-80">
                <span class="sr-only">Tìm đặt chỗ</span>
                <x-heroicon-o-magnifying-glass class="pointer-events-none absolute top-1/2 left-3 h-4.5 w-4.5 -translate-y-1/2 text-forest-900/40" />
                <input wire:model.live.debounce.300ms="search" type="search" placeholder="Mã, tên khách, số điện thoại"
                       class="h-10 w-full rounded-md border-0 bg-white pr-3 pl-10 text-[15px] ring-1 ring-forest-900/10 focus:ring-2 focus:ring-forest-700/40">
            </label>
        </div>

        <div class="overflow-hidden rounded-lg bg-white ring-1 ring-forest-900/6" wire:loading.class="opacity-60">
            <table class="hidden w-full text-sm md:table">
                <thead class="border-b border-forest-900/8 text-left text-xs text-forest-900/55 uppercase">
                    <tr><th class="px-4 py-3 font-medium">Đặt chỗ</th><th class="px-4 py-3 font-medium">Chỗ ở</th><th class="px-4 py-3 font-medium">Ngày ở</th><th class="px-4 py-3 font-medium">Trạng thái</th><th class="px-4 py-3 font-medium">Thanh toán</th><th class="px-4 py-3 font-medium">Việc tiếp theo</th><th></th></tr>
                </thead>
                <tbody class="divide-y divide-forest-900/6">
                    @forelse ($reservations as $r)
                        @php $paid = (float) ($r->paid_amount ?? 0); @endphp
                        <tr wire:key="r-{{ $r->id }}" class="hover:bg-ivory-50">
                            <td class="px-4 py-3"><p class="font-semibold">{{ $r->guest_name }}</p><p class="text-forest-900/55">{{ $r->code }} · {{ $r->guest_phone }}</p></td>
                            <td class="px-4 py-3">{{ $r->accommodationType->name }}<p class="text-forest-900/55">{{ $r->units->pluck('name')->join(', ') ?: 'Chưa gán chỗ' }}</p></td>
                            <td class="px-4 py-3 whitespace-nowrap">{{ $r->check_in->format('d/m') }} → {{ $r->check_out->format('d/m') }}</td>
                            <td class="px-4 py-3">
                                <x-staff.badge :tone="match ($r->status) { ReservationStatus::CheckedIn => 'dark', ReservationStatus::Confirmed => 'success', ReservationStatus::CheckedOut => 'neutral', default => 'danger' }">{{ $r->status->getLabel() }}</x-staff.badge>
                                @if ($r->checkin_requested_at && $r->status === ReservationStatus::Confirmed)<x-staff.badge tone="warn" class="mt-1">Đã gửi yêu cầu</x-staff.badge>@endif
                            </td>
                            <td class="px-4 py-3">
                                @if ($paid >= (float) $r->total)<x-staff.badge tone="success">Đã thanh toán phòng</x-staff.badge>
                                @elseif ($paid > 0)<x-staff.badge tone="warn">Đã thu một phần</x-staff.badge>
                                @else<x-staff.badge>Chưa thanh toán</x-staff.badge>@endif
                            </td>
                            <td class="px-4 py-3">@if ($next = \App\Services\Staff\StaffOperationsService::nextAction($r, $today))<span class="font-medium text-forest-800">{{ $next }}</span>@else<span class="text-forest-900/40">—</span>@endif</td>
                            <td class="px-4 py-3 text-right"><a href="{{ route('staff.reservations.show', $r) }}" class="btn btn-primary btn-sm">Xử lý</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-14 text-center text-forest-900/50">Không có đặt chỗ nào.</td></tr>
                    @endforelse
                </tbody>
            </table>
            {{-- Phone: cards --}}
            <ul class="divide-y divide-forest-900/6 md:hidden">
                @forelse ($reservations as $r)
                    <li wire:key="m-{{ $r->id }}">
                        <a href="{{ route('staff.reservations.show', $r) }}" class="flex items-center gap-3 px-4 py-3.5">
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-semibold">{{ $r->guest_name }}</p>
                                <p class="truncate text-sm text-forest-900/60">{{ $r->code }} · {{ $r->check_in->format('d/m') }} → {{ $r->check_out->format('d/m') }} · {{ $r->units->pluck('name')->join(', ') ?: $r->accommodationType->name }}</p>
                                @if ($next = \App\Services\Staff\StaffOperationsService::nextAction($r, $today))<p class="text-sm font-medium text-forest-800">→ {{ $next }}</p>@endif
                            </div>
                            <x-staff.badge>{{ $r->status->getLabel() }}</x-staff.badge>
                        </a>
                    </li>
                @empty
                    <li class="px-4 py-14 text-center text-forest-900/50">Không có đặt chỗ nào.</li>
                @endforelse
            </ul>
        </div>
        {{ $reservations->links() }}
    </div>
</div>
