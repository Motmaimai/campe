<x-layouts.app :title="__('Đăng nhập')" :noindex="true">
    <x-auth-card :title="__('Chào mừng trở lại')" :lead="__('Đăng nhập để quản lý chuyến đi, đơn hàng và hóa đơn của bạn.')">
        <x-auth.google-button />
        <form method="POST" action="{{ url('/login') }}" class="mt-5 grid gap-5">
            @csrf
            <x-field name="email" :label="__('Email')" type="email" inputmode="email" autocomplete="email" required autofocus />
            <x-field name="password" :label="__('Mật khẩu')" type="password" autocomplete="current-password" required />
            <div class="flex items-center justify-between gap-3 text-sm">
                <label class="inline-flex items-center gap-2"><input type="checkbox" name="remember" value="1" class="h-5 w-5 rounded border-forest-900/30 text-forest-700"> {{ __('Ghi nhớ đăng nhập') }}</label>
                <a href="{{ route('password.request') }}" class="font-medium text-forest-700 hover:underline">{{ __('Quên mật khẩu?') }}</a>
            </div>
            <button type="submit" class="btn btn-primary btn-lg w-full">{{ __('Đăng nhập') }}</button>
        </form>
        <p class="mt-6 text-center text-sm text-forest-900/70">{{ __('Lần đầu đến với Campe?') }} <a href="{{ route('register') }}" class="font-semibold text-forest-700 hover:underline">{{ __('Tạo tài khoản') }}</a></p>
    </x-auth-card>
</x-layouts.app>
