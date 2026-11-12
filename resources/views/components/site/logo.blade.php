@props(['light' => false])
<span {{ $attributes->class(['inline-flex items-center gap-2.5']) }}>
    <svg viewBox="0 0 40 40" class="h-9 w-9 shrink-0" aria-hidden="true">
        <rect width="40" height="40" rx="11" class="{{ $light ? 'fill-ivory-50' : 'fill-forest-800' }}"/>
        <path d="M20 8 7.5 31h25L20 8Z" class="{{ $light ? 'fill-forest-800' : 'fill-ivory-100' }}"/>
        <path d="M20 17.5 15 31h10l-5-13.5Z" class="fill-ember-500"/>
        <path d="M27 9.5c1.2 1.4 1.2 2.6 0 4M30.5 9.5c1.2 1.4 1.2 2.6 0 4" class="{{ $light ? 'stroke-forest-800' : 'stroke-ivory-100' }}" stroke-width="1.4" stroke-linecap="round" fill="none"/>
    </svg>
    <span class="leading-none">
        <span class="block font-display text-xl font-bold tracking-tight">Campe</span>
        <span class="block text-[0.62rem] font-semibold tracking-[0.12em] uppercase opacity-75">{{ __('Cắm trại & Cà phê') }}</span>
    </span>
</span>
