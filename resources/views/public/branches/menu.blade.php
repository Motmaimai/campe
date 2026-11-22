<x-layouts.app :title="__('Thực đơn').' · '.$branch->name" :description="__('Cà phê, trà và đồ ăn nhẹ tại :name. Xem thực đơn và giá đồ uống.', ['name' => $branch->name])" :noindex="isset($qrLocation) || $branch->seo_noindex" :og-image="$branch->seoImageUrl()" header-variant="forest">
    <x-checkout.header :title="__('Thực đơn :name', ['name' => $branch->name])"
                       :crumbs="[$branch->name => route('branches.show', $branch)]"
                       :steps="[__('Chọn món'), __('Thông tin & thanh toán'), __('Theo dõi đơn')]" :current="1" />
    <section class="container-campe mt-4">
        @isset($qrLocation)
            <p class="mb-4 flex items-center gap-2 rounded-xl bg-forest-50 px-4 py-3 text-sm font-semibold text-forest-800"><x-heroicon-o-map-pin class="h-5 w-5" /> {{ $qrLocation->label() }}</p>
        @endisset
        <livewire:ordering.menu-board :branch="$branch" :qr-token="$qrLocation->token ?? null" />
    </section>
</x-layouts.app>
