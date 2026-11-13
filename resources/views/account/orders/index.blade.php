<x-layouts.app :title="__('Đơn hàng của tôi')" :noindex="true" header-variant="forest">
    <x-checkout.header :title="__('Đơn hàng của tôi')" :crumbs="[__('Tài khoản') => route('account')]" />
    <section class="container-campe mt-4 max-w-3xl">
        <livewire:account.order-list />
    </section>
</x-layouts.app>
