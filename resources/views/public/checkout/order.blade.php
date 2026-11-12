<x-layouts.app :title="__('Thanh toán đơn đồ uống')" :noindex="true" header-variant="forest">
    <x-checkout.header :title="__('Thanh toán đơn đồ uống')"
                       :crumbs="[$branch->name => route('branches.show', $branch), __('Thực đơn') => route('branches.menu', $branch)]"
                       :steps="[__('Chọn món'), __('Thông tin & thanh toán'), __('Theo dõi đơn')]" :current="2" />
    <section class="container-campe mt-4">
        <livewire:ordering.order-checkout :branch="$branch" />
    </section>
</x-layouts.app>
