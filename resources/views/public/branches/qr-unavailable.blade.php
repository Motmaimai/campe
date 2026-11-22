<x-layouts.app :title="__('Gọi món qua QR')" :noindex="true" header-variant="forest">
    <section class="container-campe pt-(--site-header-h) pb-12">
        <div class="py-8">
            <h1 class="text-2xl">{{ $branch->name }}</h1>
            <x-empty-state class="mt-5" :title="__('Vị trí này hiện chưa nhận đơn')" icon="heroicon-o-qr-code">
                <p>{{ $reason }} {{ __('Bạn có thể xem thực đơn và hỏi nhân viên để được phục vụ.') }}</p>
                <a href="{{ route('branches.menu', $branch) }}" class="btn btn-primary mt-4">{{ __('Xem thực đơn') }}</a>
            </x-empty-state>
        </div>
    </section>
</x-layouts.app>
