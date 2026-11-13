<x-layouts.app :title="__('Chuyến đi của tôi')" :noindex="true" header-variant="forest">
    <x-checkout.header :title="__('Chuyến đi của tôi')" :crumbs="[__('Tài khoản') => route('account')]" />
    <section class="container-campe mt-4">
        <livewire:account.trip-list />
    </section>
</x-layouts.app>
