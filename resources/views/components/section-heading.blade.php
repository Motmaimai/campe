@props(['eyebrow' => null, 'title', 'lead' => null, 'align' => 'left', 'id' => null, 'dark' => false])
<div {{ $attributes->class(['max-w-2xl', 'mx-auto text-center' => $align === 'center']) }}>
    @if ($eyebrow)
        <p @class(['eyebrow', 'text-ember-300' => $dark])>{{ $eyebrow }}</p>
    @endif
    <h2 @if ($id) id="{{ $id }}" @endif class="mt-3 text-display-md">{{ $title }}</h2>
    @if ($lead)
        <p @class(['mt-4 text-lg leading-relaxed', 'text-ivory-100/75' => $dark, 'text-forest-900/70' => ! $dark])>{{ $lead }}</p>
    @endif
</div>
