@props(['title', 'lead' => null])
<section class="relative min-h-[calc(100vh-4.5rem)] pt-(--site-header-h)">
    <div class="absolute inset-0 -z-10 overflow-hidden">
        <x-art.landscape :seed="3" mood="mist" class="opacity-40" />
    </div>
    <div class="container-campe flex justify-center py-8 sm:py-16">
        <div class="card w-full max-w-md p-6 sm:p-10">
            <h1 class="font-display text-3xl">{{ $title }}</h1>
            @if ($lead)
                <p class="mt-2 text-sm text-forest-900/70">{{ $lead }}</p>
            @endif
            <div class="mt-8">{{ $slot }}</div>
        </div>
    </div>
</section>
