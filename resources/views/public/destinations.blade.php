@php
    $title = $province ? __('Cắm trại & cà phê tại :name', ['name' => $province->name]) : __('Điểm đến');
    $description = $province
        ? __('Các điểm đến cắm trại và cà phê Campe tại :name: lều, nhà gỗ, glamping và quầy cà phê đặc sản.', ['name' => $province->name])
        : __('Tìm điểm đến cắm trại và cà phê Campe trên khắp Việt Nam. Lọc theo tỉnh, loại chỗ ở, khoảng giá và tiện ích.');
@endphp
<x-layouts.app :title="$title" :description="$description" header-variant="forest" :canonical="$province ? route('destinations.province', $province) : route('destinations.index')"
    :noindex="$province && ! ($provinceIndexable ?? false)" :robots="request()->hasAny(['province','q','amenities','stay','price','sort','view','page','check_in','check_out','guests']) ? 'noindex, follow' : null">
    <livewire:discovery.destination-explorer :province="$province" />
</x-layouts.app>
