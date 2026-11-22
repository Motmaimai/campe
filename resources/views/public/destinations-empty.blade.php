<x-layouts.app :title="__('Điểm đến')" header-variant="forest" :canonical="route('destinations.index')" :noindex="true">
    <section class="container-campe pt-(--site-header-h) pb-16" aria-labelledby="destinations-title">
        <h1 id="destinations-title" class="py-8 text-display-lg">{{ __('Điểm đến') }}</h1>
        <x-empty-state :title="__('Chưa có điểm đến được giới thiệu')">
            {{ __('Vui lòng quay lại để xem các điểm đến Campe.') }}
        </x-empty-state>
    </section>
</x-layouts.app>
