<span x-data="{ copied: false, failed: false }">
    <button type="button" class="detail-copy"
        x-on:click="try { await navigator.clipboard.writeText(@js($value)); copied = true; failed = false } catch { failed = true }"
        aria-label="{{ $label }}">
        <x-filament::icon icon="heroicon-o-clipboard-document" />
    </button>
    <span x-cloak x-show="copied" role="status" class="detail-muted">Đã sao chép</span>
    <span x-cloak x-show="failed" role="status" class="detail-muted">Hãy chọn và sao chép thủ công.</span>
</span>
