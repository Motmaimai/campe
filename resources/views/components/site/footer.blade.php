<footer class="mt-16 bg-topo-dark text-ivory-100">
    <x-site.pine-ridge class="-mb-px bg-ivory-50 text-forest-900" />
    <div class="container-campe grid gap-12 py-16 md:grid-cols-12">
        <div class="md:col-span-4">
            <x-site.logo light class="text-ivory-50" />
            <p class="mt-5 max-w-sm text-sm leading-relaxed text-ivory-100/70">
                {{ __('Buổi sáng thong thả, mùi khói củi và một ly cà phê Việt đúng điệu. Campe mang trải nghiệm nghỉ dưỡng ngoài trời đến những góc đẹp nhất Việt Nam.') }}
            </p>
            @if ($social = config('campe.brand.social'))
                <ul class="mt-6 flex flex-wrap gap-2">
                    @foreach ($social as $network => $url)
                        <li><a href="{{ $url }}" class="chip border-ivory-50/15 bg-transparent text-ivory-100 hover:border-ivory-50/40" rel="noopener" target="_blank">{{ $network }}</a></li>
                    @endforeach
                </ul>
            @endif
        </div>

        <nav class="md:col-span-5" aria-label="{{ __('Điểm đến') }}">
            <h2 class="eyebrow text-ember-300">{{ __('Điểm đến') }}</h2>
            @if ($provinces->isEmpty())
                <p class="mt-4 text-sm text-ivory-100/60">{{ __('Các điểm đến mới đang được cập nhật.') }}</p>
            @else
                <ul class="mt-4 grid grid-cols-2 gap-x-6 gap-y-2 text-sm">
                    @foreach ($provinces as $province)
                        <li><a href="{{ route('destinations.province', $province) }}" class="text-ivory-100/80 hover:text-ivory-50">{{ $province->name }} <span class="text-ivory-100/40">({{ $province->public_branches_count }})</span></a></li>
                    @endforeach
                </ul>
            @endif
        </nav>

        <div class="md:col-span-3">
            <h2 class="eyebrow text-ember-300">{{ __('Hỗ trợ') }}</h2>
            <ul class="mt-4 grid gap-2 text-sm text-ivory-100/80">
                <li><a href="{{ route('destinations.index') }}" class="hover:text-ivory-50">{{ __('Tất cả điểm đến') }}</a></li>
                <li><a href="{{ route('articles.index') }}" class="hover:text-ivory-50">{{ __('Tin tức & cẩm nang') }}</a></li>
                <li><a href="{{ route('policies') }}" class="hover:text-ivory-50">{{ __('Đặt chỗ & hủy') }}</a></li>
                <li><a href="{{ route('policies') }}#privacy" class="hover:text-ivory-50">{{ __('Quyền riêng tư') }}</a></li>
                {{-- Revealed by the analytics script on pages that measure. --}}
                <li data-analytics-open-item hidden><button type="button" class="hover:text-ivory-50" data-analytics-open aria-controls="analytics-choices">{{ __('Cài đặt đo lường') }}</button></li>
                @if ($email = config('campe.brand.contact_email'))
                    <li><a href="mailto:{{ $email }}" class="hover:text-ivory-50">{{ $email }}</a></li>
                @endif
                @if ($hotline = config('campe.brand.hotline'))
                    <li><a href="tel:{{ preg_replace('/\s+/', '', $hotline) }}" class="hover:text-ivory-50">{{ $hotline }}</a></li>
                @endif
            </ul>
        </div>
    </div>
    <div class="border-t border-ivory-50/10">
        <p class="container-campe py-6 text-xs text-ivory-100/50">© {{ now()->year }} Campe — {{ __('Cắm trại & Cà phê') }}. {{ __('Bảo lưu mọi quyền.') }}</p>
    </div>
</footer>
