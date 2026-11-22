<x-layouts.app :title="__('Chỗ nghỉ').' · '.$branch->name" :description="__('Xem các hạng chỗ nghỉ, ảnh phòng và giá lưu trú tại :name.', ['name' => $branch->name])"
    :noindex="(bool) $branch->seo_noindex" :robots="request()->hasAny(['check_in', 'check_out', 'guests', 'stay']) ? 'noindex, follow' : null" :og-image="$branch->seoImageUrl()" header-variant="forest">
    <x-checkout.header :title="__('Lưu trú tại :name', ['name' => $branch->name])"
                       :crumbs="[$branch->name => route('branches.show', $branch)]"
                       :steps="[__('Chọn chỗ'), __('Thông tin & thanh toán'), __('Hoàn tất')]" :current="1" :cover="$cover" :plain-edge="true">
        <x-slot:lead>
            <span class="inline-flex items-center gap-1.5"><x-heroicon-o-map-pin class="h-4 w-4" /> {{ $branch->province->name }}</span>
        </x-slot:lead>
    </x-checkout.header>
    <section class="container-campe py-7 sm:py-10" aria-labelledby="room-search-heading">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
            <h2 id="room-search-heading" class="text-xl sm:text-2xl">{{ __('Tìm chỗ nghỉ') }}</h2>
            <p class="text-sm text-forest-900/70">
                {{ __('Nhận phòng từ :in · Trả phòng trước :out', ['in' => $rules['check_in_time'], 'out' => $rules['check_out_time']]) }}
            </p>
        </div>
        @unless ($branch->isBookable())
            <p class="mb-6 rounded-xl border border-earth-400/40 bg-ivory-100 px-4 py-3 text-sm" role="status">{{ __('Điểm đến này đang tạm dừng đặt chỗ trực tuyến. Bạn vẫn có thể xem chỗ trống; vui lòng liên hệ điểm đến để đặt.') }}</p>
        @endunless
        <livewire:booking.stay-search :branch="$branch" :show-catalog="true" />
    </section>
</x-layouts.app>
