@props(['eyebrow' => null, 'title', 'lead' => null, 'back' => null, 'backLabel' => 'Back'])
<header {{ $attributes->class(['container-campe pt-32 pb-10']) }}>
    @if ($back)
        <a href="{{ $back }}" class="inline-flex items-center gap-1 text-sm font-medium text-forest-700 hover:underline"><x-heroicon-m-arrow-left class="h-4 w-4" /> {{ $backLabel }}</a>
    @endif
    @if ($eyebrow)<p class="eyebrow mt-4">{{ $eyebrow }}</p>@endif
    <h1 class="mt-2 text-display-lg">{{ $title }}</h1>
    @if ($lead)<p class="mt-3 max-w-2xl text-lg text-forest-900/70">{{ $lead }}</p>@endif
</header>
