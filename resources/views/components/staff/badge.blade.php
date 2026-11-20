@props(['tone' => 'neutral'])
<span {{ $attributes->class(['inline-flex items-center rounded px-2 py-0.5 text-xs font-medium whitespace-nowrap', match ($tone) {
    'success' => 'bg-forest-50 text-forest-800',
    'warn' => 'bg-ember-500/12 text-ember-600',
    'danger' => 'bg-red-50 text-red-700',
    'dark' => 'bg-forest-800 text-white',
    default => 'bg-ivory-100 text-forest-900/70',
}]) }}>{{ $slot }}</span>
