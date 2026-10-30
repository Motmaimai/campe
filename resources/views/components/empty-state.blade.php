@props(['title', 'icon' => 'heroicon-o-map'])
<div {{ $attributes->class(['flex flex-col items-center rounded-(--radius-card) border border-dashed border-forest-900/20 bg-white/60 px-6 py-14 text-center']) }}>
    <span class="flex h-12 w-12 items-center justify-center rounded-full bg-forest-50 text-forest-700">
        <x-dynamic-component :component="$icon" class="h-6 w-6" />
    </span>
    <h3 class="mt-4 font-display text-xl">{{ $title }}</h3>
    <div class="mt-2 max-w-md text-sm text-forest-900/70">{{ $slot }}</div>
</div>
