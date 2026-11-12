<x-layouts.app :title="__('Đặt mật khẩu mới')" :noindex="true">
    <x-auth-card :title="__('Đặt mật khẩu mới')">
        <form method="POST" action="{{ route('password.store') }}" class="grid gap-5">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <x-field name="email" :label="__('Email')" type="email" :value="$email" autocomplete="email" required />
            <x-field name="password" :label="__('Mật khẩu mới')" type="password" autocomplete="new-password" required />
            <x-field name="password_confirmation" :label="__('Nhập lại mật khẩu')" type="password" autocomplete="new-password" required />
            <button type="submit" class="btn btn-primary btn-lg w-full">{{ __('Cập nhật mật khẩu') }}</button>
        </form>
    </x-auth-card>
</x-layouts.app>
