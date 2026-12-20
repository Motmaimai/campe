<x-layouts.app :title="__('Tạo tài khoản')" :noindex="true">
    <x-auth-card :title="__('Tham gia Campe')" :lead="__('Một tài khoản cho đặt chỗ, gọi đồ uống, nhận/trả phòng và lịch sử chuyến đi.')">
        <x-auth.google-button />
        <form method="POST" action="{{ url('/register') }}" class="mt-5 grid gap-5">
            @csrf
            <x-field name="name" :label="__('Họ và tên')" autocomplete="name" required />
            <x-field name="email" :label="__('Email')" type="email" inputmode="email" autocomplete="email" required />
            <x-field name="phone" :label="__('Số điện thoại')" type="tel" inputmode="tel" autocomplete="tel" :hint="__('Điểm đến dùng số này để liên hệ về chuyến đi của bạn.')" />
            <x-field name="password" :label="__('Mật khẩu')" type="password" autocomplete="new-password" required />
            <x-field name="password_confirmation" :label="__('Nhập lại mật khẩu')" type="password" autocomplete="new-password" required />
            <button type="submit" class="btn btn-primary btn-lg w-full">{{ __('Tạo tài khoản') }}</button>
        </form>
        <p class="mt-6 text-center text-sm text-forest-900/70">{{ __('Đã có tài khoản?') }} <a href="{{ route('login') }}" class="font-semibold text-forest-700 hover:underline">{{ __('Đăng nhập') }}</a></p>
    </x-auth-card>
</x-layouts.app>
