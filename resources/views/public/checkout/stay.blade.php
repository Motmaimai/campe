<x-layouts.app title="Review your stay" :noindex="true">
    <x-page-header eyebrow="Reservation" title="Review & confirm" :back="route('branches.rooms', $branch)" back-label="Availability" />
    <section class="container-campe">
        <livewire:booking.stay-checkout :branch="$branch" :params="$params" />
    </section>
</x-layouts.app>
