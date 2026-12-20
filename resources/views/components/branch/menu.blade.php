@props(['branch', 'menu'])
<section id="menu" class="container-campe scroll-mt-32 py-12 lg:py-16">
    <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
        <x-section-heading :eyebrow="__('Quầy cà phê')" :title="__('Thực đơn')" :lead="__('Gọi món trên điện thoại, nhận tại quầy:delivery.', ['delivery' => $branch->offers_site_delivery ? __(' hoặc được mang tới tận lều') : ''])" />
        @if ($branch->isOrderable() && $menu->isNotEmpty())
            <a href="{{ route('branches.menu', $branch) }}" class="btn btn-accent max-sm:w-full"><x-icon.camp name="coffee" class="h-5 w-5" /> {{ __('Gọi món ngay') }}</a>
        @endif
    </div>
    @if ($menu->isEmpty())
        <x-empty-state class="mt-8" :title="__('Thực đơn sắp ra mắt')" icon="heroicon-o-beaker">{{ __('Thực đơn trực tuyến của điểm đến này chưa được công bố.') }}</x-empty-state>
    @else
        <div class="relative mt-8 rounded-(--radius-card) border border-forest-900/10 bg-ivory-100 p-1.5 shadow-(--shadow-soft) sm:p-2">
            <div class="rounded-[calc(var(--radius-card)-0.4rem)] border border-dashed border-forest-900/20 bg-ivory-50 px-4 py-5 sm:px-8 sm:py-8 lg:px-10">
                <div class="hidden text-center sm:block">
                    <p class="text-xs font-semibold tracking-[0.06em] text-ember-600 uppercase">{{ $branch->name }}</p>
                    <p class="mt-1 text-3xl font-bold text-forest-950">{{ __('Thực đơn') }}</p>
                    <p class="mx-auto mt-2 flex max-w-xs items-center gap-3 text-forest-900/30" aria-hidden="true"><span class="h-px flex-1 bg-current"></span><x-icon.camp name="coffee" class="h-5 w-5 text-ember-500" /><span class="h-px flex-1 bg-current"></span></p>
                </div>
                <div class="gap-x-12 sm:mt-6 md:columns-2">
                    @foreach ($menu as $group)
                        <x-menu.category :group="$group" :limit="6" :more-url="route('branches.menu', $branch)" class="mb-7 last:mb-0 sm:mb-8" />
                    @endforeach
                </div>
                <p class="mt-6 border-t border-forest-900/10 pt-4 text-center text-xs text-forest-900/55">{{ __('Giá tính theo nghìn đồng (k = 1.000 ₫). Món “Đặc biệt” chỉ có tại điểm đến này.') }}</p>
            </div>
        </div>
    @endif
</section>
