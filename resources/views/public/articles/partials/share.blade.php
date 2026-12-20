{{-- Share row: native share sheet where supported, Facebook, copy link. Nothing loads from third parties until clicked. --}}
<div class="flex items-center gap-2" x-data="{ copied: false, canShare: typeof navigator !== 'undefined' && !! navigator.share }">
    <span class="mr-1 text-xs font-semibold tracking-[0.06em] text-forest-900/50 uppercase">{{ __('Chia sẻ') }}</span>
    <a href="https://www.facebook.com/sharer/sharer.php?u={{ urlencode($url) }}" target="_blank" rel="noopener noreferrer"
        class="inline-flex h-9 w-9 items-center justify-center rounded-full border border-forest-900/12 bg-white text-forest-900/70 transition hover:border-forest-900/25 hover:text-forest-950"
        aria-label="{{ __('Chia sẻ lên Facebook') }}">
        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor" aria-hidden="true"><path d="M13.5 21v-7.5h2.53l.38-2.94H13.5V8.69c0-.85.24-1.43 1.46-1.43h1.56V4.63a20.9 20.9 0 0 0-2.27-.12c-2.25 0-3.79 1.37-3.79 3.89v2.18H7.92v2.94h2.54V21h3.04Z"/></svg>
    </a>
    <button type="button" x-show="canShare" x-cloak @click="navigator.share({ title: @js($title), url: @js($url) }).catch(() => {})"
        class="inline-flex h-9 w-9 items-center justify-center rounded-full border border-forest-900/12 bg-white text-forest-900/70 transition hover:border-forest-900/25 hover:text-forest-950"
        aria-label="{{ __('Chia sẻ') }}">
        <x-heroicon-m-share class="h-4 w-4" />
    </button>
    <button type="button" @click="navigator.clipboard?.writeText(@js($url)).then(() => { copied = true; setTimeout(() => copied = false, 2000) })"
        class="inline-flex h-9 items-center gap-1.5 rounded-full border border-forest-900/12 bg-white px-3 text-xs font-semibold text-forest-900/75 transition hover:border-forest-900/25 hover:text-forest-950">
        <x-heroicon-m-link class="h-4 w-4" x-show="! copied" />
        <x-heroicon-m-check class="h-4 w-4 text-forest-700" x-show="copied" x-cloak />
        <span x-text="copied ? @js(__('Đã sao chép')) : @js(__('Sao chép liên kết'))">{{ __('Sao chép liên kết') }}</span>
    </button>
</div>
