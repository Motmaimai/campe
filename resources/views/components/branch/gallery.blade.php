{{-- Photo grid with an accessible lightbox (Alpine `gallery`). --}}
@props(['images', 'limit' => 8])
@php $images = $images->take($limit)->values(); @endphp
@if ($images->isNotEmpty())
            <div x-data="gallery({{ $images->count() }})" {{ $attributes }}>
                <h2 class="sr-only">Thư viện ảnh</h2>
                <ul class="grid grid-cols-2 gap-2 sm:gap-3 md:grid-cols-4">
                    @foreach ($images as $i => $image)
                        <li @class(['col-span-2 md:row-span-2' => $i === 0, 'max-md:col-span-2' => $i > 0 && $i === $images->count() - 1 && $images->count() % 2 === 0])>
                            <button type="button" @click="show({{ $i }})" class="block h-full w-full overflow-hidden rounded-xl">
                                <img src="{{ $image->url() }}" alt="{{ $image->alt_text }}" loading="lazy" decoding="async" class="aspect-[4/3] h-full w-full object-cover transition hover:scale-[1.02]">
                            </button>
                        </li>
                    @endforeach
                </ul>
                <div x-show="open" x-cloak x-transition.opacity @keydown.escape.window="open = false" @keydown.arrow-right.window="open && next()" @keydown.arrow-left.window="open && prev()"
                     class="fixed inset-0 z-[90] flex items-center justify-center bg-forest-950/95 p-4" role="dialog" aria-modal="true" aria-label="Trình xem ảnh">
                    @foreach ($images as $i => $image)
                        <figure x-show="index === {{ $i }}" class="max-h-full max-w-5xl">
                            <img src="{{ $image->url() }}" alt="{{ $image->alt_text }}" class="max-h-[80vh] w-auto rounded-lg">
                            @if ($image->caption)<figcaption class="mt-3 text-center text-sm text-ivory-100/80">{{ $image->caption }}</figcaption>@endif
                        </figure>
                    @endforeach
                    <button type="button" x-ref="close" @click="open = false" class="btn btn-light btn-sm absolute top-4 right-4">Đóng</button>
                    <button type="button" @click="prev()" class="btn btn-light btn-sm absolute left-4" aria-label="Ảnh trước"><x-heroicon-m-chevron-left class="h-5 w-5" /></button>
                    <button type="button" @click="next()" class="btn btn-light btn-sm absolute right-4" aria-label="Ảnh tiếp theo"><x-heroicon-m-chevron-right class="h-5 w-5" /></button>
                </div>
            </div>
@endif
