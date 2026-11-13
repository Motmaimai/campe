{{-- Illustrated destination artwork (decorative). Used until real photography is uploaded. --}}
@props(['seed' => 7, 'mood' => 'dawn', 'tent' => true])
@php
    [$skyTop, $skyBottom, $far, $mid, $near, $accent] = \App\Support\Artwork::PALETTES[$mood] ?? \App\Support\Artwork::PALETTES['dawn'];
    $id = 'art'.$seed.$mood;
@endphp
<svg viewBox="0 0 1200 600" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false" {{ $attributes->class(['block h-full w-full overflow-hidden']) }}>
    <defs>
        <linearGradient id="{{ $id }}-sky" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="{{ $skyTop }}"/>
            <stop offset="1" stop-color="{{ $skyBottom }}"/>
        </linearGradient>
        <radialGradient id="{{ $id }}-glow" cx="0.5" cy="0.5" r="0.5">
            <stop offset="0" stop-color="{{ $accent }}" stop-opacity=".55"/>
            <stop offset="1" stop-color="{{ $accent }}" stop-opacity="0"/>
        </radialGradient>
    </defs>
    <rect width="1200" height="600" fill="url(#{{ $id }}-sky)"/>
    <circle cx="{{ 760 + ($seed % 5) * 60 }}" cy="190" r="70" fill="{{ $accent }}" opacity=".18"/>
    <circle cx="{{ 760 + ($seed % 5) * 60 }}" cy="190" r="38" fill="#fff7ea" opacity=".75"/>
    <path d="{{ \App\Support\Artwork::ridge($seed, 330, 120, 5) }}" fill="{{ $far }}" opacity=".85"/>
    <g class="mist-drift"><rect x="-60" y="330" width="1320" height="60" fill="{{ $skyBottom }}" opacity=".55"/></g>
    <path d="{{ \App\Support\Artwork::ridge($seed + 11, 410, 110, 4) }}" fill="{{ $mid }}"/>
    <path d="{{ \App\Support\Artwork::ridge($seed + 23, 500, 60, 7) }}" fill="{{ $near }}"/>
    @for ($i = 0; $i < 14; $i++)
        @php $x = ($i * 97 + $seed * 31) % 1200; $h = 60 + (($i * 37 + $seed) % 50); $y = 520 - (($i * 13) % 30); @endphp
        <path d="M{{ $x }} {{ $y - $h }} L{{ $x - $h * 0.28 }} {{ $y }} L{{ $x + $h * 0.28 }} {{ $y }} Z" fill="{{ $near }}" opacity=".95"/>
    @endfor
    @if ($tent)
        <circle cx="610" cy="520" r="110" fill="url(#{{ $id }}-glow)"/>
        <path d="M560 545 L610 455 L660 545 Z" fill="#f4ecdc"/>
        <path d="M600 545 L610 500 L620 545 Z" fill="{{ $accent }}"/>
        <path d="M610 455 L610 440" stroke="#f4ecdc" stroke-width="3"/>
    @endif
    <rect y="545" width="1200" height="55" fill="{{ $near }}"/>
</svg>
