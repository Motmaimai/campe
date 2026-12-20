<x-layouts.app :title="__('Xác nhận đặt chỗ')" :noindex="true" header-variant="forest" :bottom-nav="false">
    <x-checkout.header :title="__('Xác nhận & thanh toán')"
                       :crumbs="[$branch->name => route('branches.show', $branch), __('Chọn chỗ') => route('branches.rooms', $branch)]"
                       :steps="[__('Chọn chỗ'), __('Thông tin & thanh toán'), __('Hoàn tất')]" :current="2" />
    <section class="container-campe mt-4">
        <livewire:booking.stay-checkout :branch="$branch" :params="$params" />
    </section>
</x-layouts.app>
