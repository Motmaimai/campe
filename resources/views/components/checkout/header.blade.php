@props(['title', 'back' => null, 'backLabel' => null, 'steps' => [], 'current' => 1, 'crumbs' => [], 'cover' => null, 'plainEdge' => false])
{{--
    Top of the account, checkout and ordering pages.
    Phones: an app bar (back, title, progress) that replaces the marketing header and footer.
    Large screens: the forest band with breadcrumbs and a step indicator.
--}}
@php
    // Tells the layout this page has its own app bar, so it hides the site header and footer on phones.
    request()->attributes->set('campe.app_shell', true);
    $backUrl = $back ?? (array_key_last($crumbs) !== null ? $crumbs[array_key_last($crumbs)] : route('home'));
    $stepCount = count($steps);
@endphp

{{-- Phone app bar --}}
<div class="sticky top-0 z-50 bg-forest-900 pt-[env(safe-area-inset-top)] text-ivory-50 lg:hidden">
    @if (config('campe.demo_mode'))
        <x-site.demo-ribbon />
    @endif
    <div class="flex h-14 items-center gap-1 px-1.5">
        <a href="{{ $backUrl }}" data-app-back
           class="grid size-11 shrink-0 place-items-center rounded-full transition active:bg-white/15"
           aria-label="{{ $backLabel ?? __('Quay lại') }}">
            <x-heroicon-o-chevron-left class="size-6" />
        </a>
        <p class="min-w-0 flex-1 truncate text-[1.0625rem] font-semibold" aria-hidden="true">{{ $title }}</p>
        @isset($actions)<div class="flex shrink-0 items-center gap-1 pr-1">{{ $actions }}</div>@else<span class="size-11 shrink-0" aria-hidden="true"></span>@endisset
    </div>
</div>
<div class="bg-forest-900 text-ivory-50 lg:hidden">
    <h1 class="sr-only">{{ $title }}</h1>
    @if ($stepCount)
        <div class="px-4 pb-3" aria-label="{{ __('Bước :n trên :total', ['n' => $current, 'total' => $stepCount]) }}">
            <ol class="flex gap-1.5">
                @foreach ($steps as $i => $label)
                    <li @class(['h-1 flex-1 rounded-full', 'bg-ember-400' => $i + 1 <= $current, 'bg-white/15' => $i + 1 > $current])
                        @if ($i + 1 === $current) aria-current="step" @endif><span class="sr-only">{{ $label }}</span></li>
                @endforeach
            </ol>
            <p class="mt-2 text-xs text-ivory-100/70">{{ __('Bước :n/:total', ['n' => $current, 'total' => $stepCount]) }} · <span class="font-semibold text-ivory-50">{{ $steps[$current - 1] ?? '' }}</span></p>
        </div>
    @endif
    @isset($lead)<div class="px-4 pb-4 text-sm text-ivory-100/80">{{ $lead }}</div>@endisset
    <div class="h-4 rounded-t-[1.25rem] bg-ivory-50" aria-hidden="true"></div>
</div>

{{-- Large screens: forest band --}}
<section @class(['relative isolate hidden bg-topo-dark pt-(--site-header-h) text-ivory-50 lg:block', 'overflow-hidden' => $cover])>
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
                <h1 class="text-3xl text-white">{{ $title }}</h1>
                @isset($lead)<div class="mt-2 text-sm text-ivory-100/75">{{ $lead }}</div>@endisset
            </div>

            @if ($steps)
                <ol class="flex items-center gap-3 text-sm" aria-label="{{ __('Các bước đặt chỗ') }}">
                    @foreach ($steps as $i => $label)
                        @php $n = $i + 1; $done = $n < $current; $active = $n === $current; @endphp
                        @if ($i > 0)<li aria-hidden="true" @class(['h-px w-8', 'bg-ember-300' => $n <= $current, 'bg-ivory-50/25' => $n > $current])></li>@endif
                        <li class="flex items-center gap-2" @if ($active) aria-current="step" @endif>
                            <span @class([
                                'flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-bold',
                                'bg-ember-400 text-forest-950' => $done || $active,
                                'ring-4 ring-ember-400/25' => $active,
                                'border border-ivory-50/30 text-ivory-100/70' => ! $done && ! $active,
                            ])>
                                @if ($done)<x-heroicon-m-check class="h-4 w-4" /><span class="sr-only">{{ __('Đã xong:') }}</span>@else{{ $n }}@endif
                            </span>
                            <span @class(['font-semibold text-white' => $active, 'text-ivory-100/70' => ! $active])>{{ $label }}</span>
                        </li>
                    @endforeach
                </ol>
            @endif
        </div>
    </div>
</section>
@unless ($plainEdge)
    <div class="hidden lg:block"><x-site.pine-ridge class="rotate-180 bg-ivory-50 text-forest-900" /></div>
@endunless
