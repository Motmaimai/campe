@php
    $branch = isset($data['branch_ids'][0]) ? $refs['branches']->get($data['branch_ids'][0]) : null;
    $href = $branch ? route('branches.rooms', $branch) : route('destinations.index');
@endphp
<aside class="w-full" aria-label="{{ __('Đặt chỗ') }}">
    <div class="bg-topo relative overflow-hidden rounded-(--radius-card) border border-forest-900/10 p-6 sm:flex sm:items-center sm:justify-between sm:gap-6 sm:p-8">
        <div class="min-w-0">
            <p class="eyebrow">{{ $branch?->name ?? __('Campe') }}</p>
            <h2 class="mt-1 text-xl leading-snug font-bold text-forest-950 sm:text-2xl">{{ $data['heading'] ?? __('Sẵn sàng cho chuyến đi?') }}</h2>
            @if ($data['text'])<p class="mt-2 text-sm text-forest-900/70 sm:text-base">{{ $data['text'] }}</p>@endif
        </div>
        <a href="{{ $href }}" class="btn btn-accent btn-lg mt-5 w-full shrink-0 sm:mt-0 sm:w-auto">{{ $data['button_label'] ?? __('Xem chỗ trống') }} <x-heroicon-m-arrow-right class="h-5 w-5" /></a>
    </div>
</aside>
