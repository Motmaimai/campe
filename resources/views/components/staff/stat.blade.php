@props(['label', 'value', 'href' => null, 'tone' => 'default', 'hint' => null])
@php $tag = $href ? 'a' : 'div'; @endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->class([
    'block rounded-lg bg-white p-4 ring-1 ring-forest-900/6 transition',
    'hover:ring-forest-700/30' => $href,
]) }}>
    <p class="text-sm text-forest-900/60">{{ $label }}</p>
    <p @class(['mt-1 text-2xl font-bold tabular-nums', 'text-ember-600' => $tone === 'warn' && $value > 0, 'text-red-700' => $tone === 'danger' && $value > 0])>{{ $value }}</p>
    @if ($hint)<p class="mt-0.5 text-xs text-forest-900/50">{{ $hint }}</p>@endif
</{{ $tag }}>
