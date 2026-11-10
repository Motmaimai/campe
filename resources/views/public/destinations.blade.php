@php
    $title = $province ? "Cắm trại & cà phê tại {$province->name}" : 'Điểm đến';
    $description = $province
        ? "Các điểm đến cắm trại và cà phê của Campe tại {$province->name}, Việt Nam: lều, nhà gỗ, glamping và quầy cà phê đặc sản."
        : 'Tìm điểm đến cắm trại và cà phê Campe ở bất kỳ đâu tại Việt Nam. Lọc theo tỉnh thành, loại hình lưu trú và tiện ích.';
@endphp
<x-layouts.app :title="$title" :description="$description" :canonical="$province ? route('destinations.province', $province) : route('destinations.index')">
    <section class="container-campe pt-32 pb-6">
        <nav aria-label="Breadcrumb" class="text-sm text-forest-900/60">
            <ol class="flex gap-2">
                <li><a href="{{ route('home') }}" class="hover:underline">Trang chủ</a></li>
                <li aria-hidden="true">/</li>
                <li @if (! $province) aria-current="page" @endif><a href="{{ route('destinations.index') }}" class="hover:underline">Điểm đến</a></li>
                @if ($province)
                    <li aria-hidden="true">/</li>
                    <li aria-current="page">{{ $province->name }}</li>
                @endif
            </ol>
        </nav>
        <h1 class="mt-4 text-display-lg">{{ $province ? $province->name : 'Tìm điểm đến Campe của bạn' }}</h1>
        <p class="mt-4 max-w-2xl text-lg text-forest-900/70">Chọn một tỉnh thành, sau đó lọc theo loại hình lưu trú hoặc tiện ích. Trang của mỗi điểm đến đều có hình ảnh, giờ mở cửa, thông tin chỗ ở và tour 3D (nếu có).</p>
    </section>
    <section class="container-campe">
        <livewire:discovery.destination-explorer :province="$province" />
    </section>
</x-layouts.app>
