{{-- Transfer screenshot / receipt photo (Livewire property deskProof). Camera on phones and tablets. --}}
<div>
    <label class="flex cursor-pointer items-center gap-3 rounded-md border border-dashed border-forest-900/25 bg-ivory-50 px-3 py-3 text-sm hover:border-forest-700/50">
        <x-heroicon-o-camera class="h-5 w-5 shrink-0 text-forest-900/50" />
        <span class="min-w-0 flex-1">
            <span class="font-medium">Ảnh chụp giao dịch</span> <span class="text-ember-600">*</span>
            <span class="block text-xs text-forest-900/55">Chụp màn hình app ngân hàng của khách hoặc biên lai. JPG/PNG, ≤ 8 MB.</span>
        </span>
        <input type="file" accept="image/*" capture="environment" wire:model="deskProof" class="sr-only">
    </label>
    <div wire:loading wire:target="deskProof" class="mt-1 text-xs text-forest-900/55">Đang tải ảnh…</div>
    @if ($this->deskProof && method_exists($this->deskProof, 'temporaryUrl'))
        <img src="{{ $this->deskProof->temporaryUrl() }}" alt="Ảnh giao dịch đã chọn" class="mt-2 max-h-40 rounded-md ring-1 ring-forest-900/10">
    @endif
    @error('deskProof')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
</div>
