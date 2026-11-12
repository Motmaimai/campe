{{-- Camping icons (24px, stroke). name: tent_pitch | glamping_tent | cabin | bungalow | dome | campfire | coffee --}}
@props(['name'])
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" {{ $attributes->class(['h-6 w-6']) }}>
    @switch($name)
        @case('glamping_tent')
            <path d="M12 3v2M4 20 12 5l8 15M2.5 20h19M12 5l-2.5 15M12 5l2.5 15"/>@break
        @case('tent_pitch')
            <path d="M3 20h18M5 20l5-9 5 9M10 11v9M15 14l2-3 4 9"/><path d="M8 7l2 4" stroke-dasharray="1 2"/>@break
        @case('cabin')
            <path d="M3 11 12 4l9 7M5 9.5V20h14V9.5M10 20v-5h4v5M7 13h1.5M15.5 13H17"/>@break
        @case('bungalow')
            <path d="M2 12 12 6l10 6M4 11v8h16v-8M9 19v-4h6v4M3 19h18"/>@break
        @case('dome')
            <path d="M3 19a9 9 0 0 1 18 0M3 19h18M7.5 11.5 12 19l4.5-7.5M5 15h14M12 10v9"/>@break
        @case('campfire')
            <path d="M12 3c2 3 4 4.5 4 7.5a4 4 0 0 1-8 0C8 8.5 10 7 12 3ZM12 9c1 1.5 1.8 2.3 1.8 3.4a1.8 1.8 0 0 1-3.6 0c0-1.1.8-1.9 1.8-3.4ZM4 20l16-4M4 16l16 4"/>@break
        @case('coffee')
            <path d="M4 9h12v5a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5V9ZM16 10h1.5a2.5 2.5 0 0 1 0 5H16M8 3c-.8 1 .8 2 0 3M12 3c-.8 1 .8 2 0 3"/>@break
        @default
            <path d="M4 20 12 5l8 15H4Z"/>
    @endswitch
</svg>
