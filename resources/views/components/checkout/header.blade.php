@props(['title', 'back' => null, 'backLabel' => null, 'steps' => [], 'current' => 1, 'crumbs' => [], 'cover' => null, 'plainEdge' => false])
{{-- Forest band at the top of checkout/confirmation pages, with breadcrumbs and a step indicator. --}}
<section @class(['relative isolate bg-topo-dark pt-(--site-header-h) text-ivory-50', 'overflow-hidden' => $cover])>
    @if ($cover)
        <img src="{{ $cover }}" alt="" fetchpriority="high" class="absolute inset-0 -z-20 h-full w-full object-cover">
        <div class="absolute inset-0 -z-10 bg-linear-to-r from-forest-950/95 via-forest-950/80 to-forest-950/65"></div>
    @endif
    <div @class(['container-campe pt-7 pb-9', 'sm:pt-12 sm:pb-14' => $cover])>
        <nav aria-label="{{ __('Đường dẫn') }}" class="text-sm text-ivory-100/65">
            <ol class="flex flex-wrap items-center gap-x-2 gap-y-1">
                <li><a href="{{ route('home') }}" class="hover:text-ivory-50">{{ __('Trang chủ') }}</a></li>
                @foreach ($crumbs as $label => $url)
                    <li aria-hidden="true">/</li>
                    <li><a href="{{ $url }}" class="hover:text-ivory-50">{{ $label }}</a></li>
                @endforeach
                <li aria-hidden="true">/</li>
                <li aria-current="page" class="text-ivory-50">{{ $title }}</li>
            </ol>
        </nav>

        <div class="mt-4 flex flex-wrap items-end justify-between gap-x-8 gap-y-5">
            <div class="min-w-0">
                <h1 class="text-2xl text-white sm:text-3xl">{{ $title }}</h1>
                @isset($lead)<div class="mt-2 text-sm text-ivory-100/75">{{ $lead }}</div>@endisset
            </div>

            @if ($steps)
                <ol class="flex items-center gap-2 text-sm sm:gap-3" aria-label="{{ __('Các bước đặt chỗ') }}">
                    @foreach ($steps as $i => $label)
                        @php $n = $i + 1; $done = $n < $current; $active = $n === $current; @endphp
                        @if ($i > 0)<li aria-hidden="true" @class(['h-px w-5 sm:w-8', 'bg-ember-300' => $n <= $current, 'bg-ivory-50/25' => $n > $current])></li>@endif
                        <li class="flex items-center gap-2" @if ($active) aria-current="step" @endif>
                            <span @class([
                                'flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-bold',
                                'bg-ember-400 text-forest-950' => $done || $active,
                                'ring-4 ring-ember-400/25' => $active,
                                'border border-ivory-50/30 text-ivory-100/70' => ! $done && ! $active,
                            ])>
                                @if ($done)<x-heroicon-m-check class="h-4 w-4" /><span class="sr-only">{{ __('Đã xong:') }}</span>@else{{ $n }}@endif
                            </span>
                            <span @class(['hidden sm:inline', 'font-semibold text-white' => $active, 'text-ivory-100/70' => ! $active])>{{ $label }}</span>
                        </li>
                    @endforeach
                </ol>
            @endif
        </div>
    </div>
</section>
@unless ($plainEdge)
    <x-site.pine-ridge class="rotate-180 bg-ivory-50 text-forest-900" />
@endunless
