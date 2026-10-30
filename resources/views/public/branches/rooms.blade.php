<x-layouts.app :title="'Stays & availability · '.$branch->name" :description="'Check availability and book tents, cabins and glamping at '.$branch->name.'.'">
    <x-page-header :eyebrow="$branch->province->name" :title="'Stay at '.$branch->name" lead="Choose your dates to see live availability and the full price before you book." :back="route('branches.show', $branch)" :back-label="$branch->name" />
    <section class="container-campe">
        @unless ($branch->isBookable())
            <p class="mb-6 rounded-xl border border-earth-400/40 bg-ivory-100 px-4 py-3 text-sm" role="status">Online booking is paused at this destination. You can still check availability; please contact the branch to book.</p>
        @endunless
        <livewire:booking.stay-search :branch="$branch" />
    </section>
</x-layouts.app>
