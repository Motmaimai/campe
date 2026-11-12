@props(['kind', 'code', 'compact' => false])
{{-- View / download / share the current invoice PDF (share uses the native share sheet on phones). --}}
@php $url = route('invoices.show', [$kind, $code]); @endphp
<div {{ $attributes->class(['flex flex-wrap gap-2']) }} x-data="{ canShare: !!navigator.share }">
    <a href="{{ $url }}" target="_blank" rel="noopener" @class(['btn btn-secondary', 'btn-sm' => $compact])><x-heroicon-m-document-text class="h-4 w-4" /> {{ __('Xem hóa đơn') }}</a>
    <a href="{{ $url }}?download=1" @class(['btn btn-secondary', 'btn-sm' => $compact])><x-heroicon-m-arrow-down-tray class="h-4 w-4" /> {{ __('Tải PDF') }}</a>
    <button type="button" x-show="canShare" x-cloak @click="navigator.share({ title: @js(__('Hóa đơn Campe')), url: @js($url) }).catch(() => {})" @class(['btn btn-secondary', 'btn-sm' => $compact])><x-heroicon-m-share class="h-4 w-4" /> {{ __('Chia sẻ') }}</button>
</div>
