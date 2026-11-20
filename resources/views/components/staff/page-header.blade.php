@props(['title', 'subtitle' => null])
<div {{ $attributes->class('flex flex-wrap items-end justify-between gap-3 px-4 pt-6 pb-4 lg:px-6') }}>
    <div class="min-w-0">
        <h1 class="text-xl font-bold tracking-tight sm:text-2xl">{{ $title }}</h1>
        @if ($subtitle)<p class="mt-1 text-sm text-forest-900/60">{{ $subtitle }}</p>@endif
    </div>
    @isset($actions)<div class="flex flex-wrap gap-2">{{ $actions }}</div>@endisset
</div>
