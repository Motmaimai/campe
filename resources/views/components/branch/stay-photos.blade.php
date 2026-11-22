@props(['stay', 'mood', 'thumbnails' => false])
@php $photos = $stay->photoUrls(); @endphp
<div {{ $attributes->class(['min-w-0']) }} @if ($photos) x-data="gallery({{ count($photos) }})" @endif>
    <div @class(['relative bg-forest-100', 'aspect-[16/9]' => $thumbnails, 'h-full aspect-[16/10] md:aspect-auto md:min-h-56' => ! $thumbnails])>
        @if ($photos)
            <button type="button" @click="index = 0; $refs.viewer.showModal()" class="group absolute inset-0 w-full overflow-hidden text-left focus-visible:ring-2 focus-visible:ring-inset">
                <img src="{{ $photos[0] }}" alt="{{ $stay->name }}" loading="lazy" decoding="async" class="h-full w-full object-cover motion-safe:transition-transform motion-safe:group-hover:scale-105">
                <span class="absolute right-3 bottom-3 inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1.5 text-xs font-semibold text-forest-950">
                    <x-heroicon-o-photo class="h-4 w-4" /> {{ __('Xem ảnh (:count)', ['count' => count($photos)]) }}
                </span>
            </button>
            <dialog x-ref="viewer" aria-label="{{ __('Ảnh :name', ['name' => $stay->name]) }}"
                    @keydown.arrow-left.prevent="prev()" @keydown.arrow-right.prevent="next()"
                    class="m-auto max-h-[95dvh] w-[min(94vw,64rem)] max-w-none rounded-xl bg-forest-950 p-4 text-ivory-50 backdrop:bg-forest-950/85">
                <div class="flex items-center justify-between gap-3 pb-3">
                    <p class="font-semibold">{{ $stay->name }}</p>
                    <button type="button" autofocus @click="$refs.viewer.close()" class="btn btn-light btn-sm">{{ __('Đóng') }}</button>
                </div>
                <img :src="@js($photos)[index]" alt="{{ $stay->name }}" class="mx-auto max-h-[72dvh] w-full rounded-lg object-contain">
                @if (count($photos) > 1)
                    <div class="flex items-center justify-between gap-3 pt-3">
                        <button type="button" @click="prev()" class="btn btn-light btn-sm" aria-label="{{ __('Ảnh trước') }}"><x-heroicon-m-chevron-left class="h-5 w-5" /></button>
                        <span aria-live="polite" x-text="(index + 1) + ' / ' + count"></span>
                        <button type="button" @click="next()" class="btn btn-light btn-sm" aria-label="{{ __('Ảnh tiếp theo') }}"><x-heroicon-m-chevron-right class="h-5 w-5" /></button>
                    </div>
                @endif
            </dialog>
        @else
            <x-art.landscape :seed="$stay->id + 40" :mood="$mood" class="absolute inset-0" />
        @endif
        <span class="pointer-events-none absolute top-3 left-3 rounded-full bg-white/90 px-2.5 py-1 text-xs font-semibold text-forest-900">{{ __($stay->kind->getLabel()) }}</span>
    </div>
    @if ($thumbnails && count($photos) > 1)
        <ul class="flex gap-2 overflow-x-auto px-3 py-2" aria-label="{{ __('Ảnh chi tiết hạng phòng') }}">
            @foreach ($photos as $photoIndex => $photo)
                <li class="shrink-0">
                    <button type="button" @click="index = {{ $photoIndex }}; $refs.viewer.showModal()"
                            aria-label="{{ __('Xem ảnh :number', ['number' => $photoIndex + 1]) }}"
                            class="block overflow-hidden rounded-lg focus-visible:ring-2">
                        <img src="{{ $photo }}" alt="" loading="lazy" decoding="async" class="h-14 w-20 object-cover">
                    </button>
                </li>
            @endforeach
        </ul>
    @endif
</div>
