{{-- Signature pad. `action` is the Livewire method receiving the PNG data URL. --}}
@props(['action', 'label' => 'Ký tên', 'button' => 'Xác nhận ký'])
<div x-data="signaturePad" {{ $attributes }}>
    <p class="mb-2 text-sm font-medium">{{ $label }}</p>
    <div class="relative overflow-hidden rounded-md bg-white ring-1 ring-forest-900/15">
        <canvas x-ref="canvas" class="block h-44 w-full touch-none sm:h-52" aria-label="{{ $label }} — vẽ chữ ký bằng ngón tay, bút hoặc chuột"></canvas>
        <p x-show="empty" class="pointer-events-none absolute inset-0 flex items-center justify-center text-sm text-forest-900/35">Ký vào đây</p>
        <span class="pointer-events-none absolute inset-x-6 bottom-8 border-b border-dashed border-forest-900/20"></span>
    </div>
    <div class="mt-3 flex flex-wrap gap-2">
        <button type="button" @click="clear()" class="btn btn-secondary btn-sm">Ký lại</button>
        <button type="button" :disabled="empty" @click="$wire.{{ $action }}(dataUrl())" wire:loading.attr="disabled" class="btn btn-primary btn-sm disabled:opacity-40">{{ $button }}</button>
    </div>
</div>
