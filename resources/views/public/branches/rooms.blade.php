<x-layouts.app :title="__('Phòng trống').' · '.$branch->name" :description="__('Xem phòng trống và đặt lều, nhà gỗ, glamping tại :name.', ['name' => $branch->name])" header-variant="forest">
    <x-checkout.header :title="__('Lưu trú tại :name', ['name' => $branch->name])"
                       :crumbs="[$branch->name => route('branches.show', $branch)]"
                       :steps="[__('Chọn chỗ'), __('Thông tin & thanh toán'), __('Hoàn tất')]" :current="1" />
    <section class="container-campe mt-4">
        @unless ($branch->isBookable())
            <p class="mb-6 rounded-xl border border-earth-400/40 bg-ivory-100 px-4 py-3 text-sm" role="status">{{ __('Điểm đến này đang tạm dừng đặt chỗ trực tuyến. Bạn vẫn có thể xem chỗ trống; vui lòng liên hệ điểm đến để đặt.') }}</p>
        @endunless
        <livewire:booking.stay-search :branch="$branch" />
    </section>
</x-layouts.app>
