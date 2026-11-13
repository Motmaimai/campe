@props(['status'])
@php
    $tone = match ($status->getColor()) {
        'success' => 'bg-forest-50 text-forest-800 ring-forest-700/20',
        'warning' => 'bg-ember-500/10 text-ember-600 ring-ember-500/25',
        'info' => 'bg-sky-50 text-sky-800 ring-sky-700/20',
        'danger' => 'bg-red-50 text-red-800 ring-red-700/20',
        default => 'bg-forest-900/5 text-forest-900/70 ring-forest-900/10',
    };
@endphp
<span {{ $attributes->class(['inline-flex shrink-0 items-center rounded-full px-2.5 py-1 text-xs font-semibold ring-1', $tone]) }}>{{ __($status->getLabel()) }}</span>
