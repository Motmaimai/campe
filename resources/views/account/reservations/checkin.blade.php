<x-layouts.app :title="__('Nhận phòng trực tuyến')" :noindex="true" header-variant="forest">
    <x-checkout.header :title="__('Nhận phòng trực tuyến')"
                       :crumbs="[__('Chuyến đi của tôi') => route('reservations.index'), $reservation->code => route('reservations.show', $reservation)]" />
    <section class="container-campe mt-4">
        <livewire:stay.check-in-wizard :reservation="$reservation" />
    </section>
</x-layouts.app>
