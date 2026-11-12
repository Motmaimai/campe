<x-layouts.app :title="__('Quên mật khẩu')" :noindex="true">
    <x-auth-card :title="__('Đặt lại mật khẩu')" :lead="__('Nhập email đã đăng ký, chúng tôi sẽ gửi đường dẫn để bạn đặt mật khẩu mới.')">
        <form method="POST" action="{{ route('password.email') }}" class="grid gap-5">
            @csrf
            <x-field name="email" :label="__('Email')" type="email" inputmode="email" autocomplete="email" required />
            <button type="submit" class="btn btn-primary btn-lg w-full">{{ __('Gửi đường dẫn đặt lại') }}</button>
        </form>
        <p class="mt-6 text-center text-sm"><a href="{{ route('login') }}" class="font-semibold text-forest-700 hover:underline">{{ __('Quay lại đăng nhập') }}</a></p>
    </x-auth-card>
</x-layouts.app>
