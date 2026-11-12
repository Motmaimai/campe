<x-layouts.app :title="__('Phòng trống').' · '.$branch->name" :description="__('Xem phòng trống và đặt lều, nhà gỗ, glamping tại :name.', ['name' => $branch->name])">
    <x-page-header :eyebrow="$branch->province->name" :title="__('Lưu trú tại :name', ['name' => $branch->name])" :lead="__('Chọn ngày để xem chỗ còn trống và tổng giá trước khi đặt.')" :back="route('branches.show', $branch)" :back-label="$branch->name" />
    <section class="container-campe">
        @unless ($branch->isBookable())
            <p class="mb-6 rounded-xl border border-earth-400/40 bg-ivory-100 px-4 py-3 text-sm" role="status">{{ __('Điểm đến này đang tạm dừng đặt chỗ trực tuyến. Bạn vẫn có thể xem chỗ trống; vui lòng liên hệ điểm đến để đặt.') }}</p>
        @endunless
        <livewire:booking.stay-search :branch="$branch" />
    </section>
</x-layouts.app>
