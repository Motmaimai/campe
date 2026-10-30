@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'autocomplete' => null, 'required' => false])
<div>
    <label for="{{ $name }}" class="field-label">{{ $label }}@if ($required)<span class="text-ember-600" aria-hidden="true"> *</span>@endif</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ $type === 'password' ? '' : old($name, $value) }}"
           @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif @required($required)
           @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
           {{ $attributes->class('field-input') }}>
    @if ($hint)
        <p class="mt-1.5 text-xs text-forest-900/60">{{ $hint }}</p>
    @endif
    @error($name)
        <p id="{{ $name }}-error" class="field-error">{{ $message }}</p>
    @enderror
</div>
