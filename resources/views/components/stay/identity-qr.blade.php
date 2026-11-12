@props(['reservation'])
{{--
    Check-in identity QR — NOT a payment code. It opens this reservation in the
    staff admin (staff must be signed in and belong to the branch), so the desk
    finds the booking in one scan.
--}}
@php
    $url = \App\Filament\Resources\Reservations\ReservationResource::getUrl('view', ['record' => $reservation], panel: 'admin');
    $svg = \App\Support\VietQr::svg($url, 'checkin-qr');
@endphp
<div {{ $attributes->class(['text-center']) }}>
    <div class="mx-auto w-full max-w-56 rounded-2xl border-2 border-forest-800 bg-white p-3">
        <div class="aspect-square [&>svg]:h-full [&>svg]:w-full" role="img" aria-label="{{ __('Mã QR nhận diện đặt chỗ :code', ['code' => $reservation->code]) }}">{!! $svg !!}</div>
    </div>
    <p class="mt-2 font-mono text-xl font-bold tracking-widest">{{ $reservation->code }}</p>
    <p class="mt-1 text-xs text-forest-900/60">{{ __('Đưa mã này cho lễ tân để nhận phòng nhanh. Đây không phải mã thanh toán.') }}</p>
</div>
