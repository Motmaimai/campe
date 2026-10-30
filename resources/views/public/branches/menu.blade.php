<x-layouts.app :title="'Menu & ordering · '.$branch->name" :description="'Coffee, tea and campfire snacks at '.$branch->name.'. Order ahead online.'">
    <x-page-header :eyebrow="$branch->province->name" :title="'The coffee bar at '.$branch->name" lead="Order ahead and pick up at the counter — prices are confirmed on our side at checkout." :back="route('branches.show', $branch)" :back-label="$branch->name" />
    <section class="container-campe">
        <livewire:ordering.menu-board :branch="$branch" />
    </section>
</x-layouts.app>
