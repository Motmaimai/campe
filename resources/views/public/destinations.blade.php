@php
    $title = $province ? __('Cắm trại & cà phê tại :name', ['name' => $province->name]) : __('Điểm đến');
    $description = $province
        ? __('Các điểm đến cắm trại và cà phê Campe tại :name: lều, nhà gỗ, glamping và quầy cà phê đặc sản.', ['name' => $province->name])
        : __('Tìm điểm đến cắm trại và cà phê Campe trên khắp Việt Nam. Lọc theo tỉnh, loại chỗ ở và tiện ích.');
@endphp
<x-layouts.app :title="$title" :description="$description" :canonical="$province ? route('destinations.province', $province) : route('destinations.index')">
    <section class="container-campe pt-32 pb-6">
        <nav aria-label="{{ __('Đường dẫn') }}" class="text-sm text-forest-900/60">
            <ol class="flex gap-2">
                <li><a href="{{ route('home') }}" class="hover:underline">{{ __('Trang chủ') }}</a></li>
                <li aria-hidden="true">/</li>
                <li @if (! $province) aria-current="page" @endif><a href="{{ route('destinations.index') }}" class="hover:underline">{{ __('Điểm đến') }}</a></li>
                @if ($province)
                    <li aria-hidden="true">/</li>
                    <li aria-current="page">{{ $province->name }}</li>
                @endif
            </ol>
        </nav>
        <h1 class="mt-4 text-display-lg">{{ $province ? __('Điểm đến tại :name', ['name' => $province->name]) : __('Tìm điểm cắm trại của bạn') }}</h1>
        <p class="mt-3 max-w-2xl text-forest-900/70">{{ __('Chọn tỉnh thành, lọc theo loại chỗ ở hoặc tiện ích. Chọn ngày để xem ngay phòng trống.') }}</p>
    </section>
    <section class="container-campe">
        <livewire:discovery.destination-explorer :province="$province" />
    </section>
</x-layouts.app>
