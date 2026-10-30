<x-layouts.app title="Checkout" :noindex="true">
    <x-page-header eyebrow="Drink order" title="Checkout" :back="route('branches.menu', $branch)" back-label="Menu" />
    <section class="container-campe">
        <livewire:ordering.order-checkout :branch="$branch" />
    </section>
</x-layouts.app>
