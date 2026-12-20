<x-layouts.app :title="__('Hồ sơ cá nhân')" :noindex="true" header-variant="forest">
    <x-checkout.header :title="__('Hồ sơ cá nhân')" :crumbs="[__('Tài khoản') => route('account')]">
        <x-slot:lead>{{ __('Cập nhật thông tin liên hệ và mật khẩu đăng nhập Campe.') }}</x-slot:lead>
    </x-checkout.header>

    <div class="container-campe mt-1 mb-10 lg:mt-5">
        <a href="{{ route('account') }}" class="btn btn-secondary btn-sm mb-5 hidden lg:inline-flex">
            <x-heroicon-m-arrow-left class="h-4 w-4" /> {{ __('Về tài khoản') }}
        </a>
        <div class="grid gap-5 lg:grid-cols-2">
            <section class="card min-w-0 p-5 sm:p-7" aria-labelledby="profile-details">
                <h2 id="profile-details" class="flex items-center gap-2 text-lg font-bold">
                    <x-heroicon-o-user-circle class="h-6 w-6 text-forest-700" /> {{ __('Thông tin liên hệ') }}
                </h2>
                <form method="POST" action="{{ route('account.profile.update') }}" class="mt-5 grid gap-5">
                    @csrf
                    @method('PATCH')
                    <x-field name="name" :label="__('Họ và tên')" :value="$user->name" autocomplete="name" maxlength="120" required />
                    <x-field name="phone" :label="__('Số điện thoại')" :value="$user->phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="20" :hint="__('Có thể để trống. Campe dùng số này để liên hệ về chuyến đi hoặc đơn hàng của bạn.')" />
                    <dl class="rounded-xl bg-forest-50 px-4 py-3">
                        <dt class="text-xs text-forest-900/65">{{ __('Email đăng nhập') }}</dt>
                        <dd class="break-all font-semibold">{{ $user->email }}</dd>
                    </dl>
                    <button type="submit" class="btn btn-primary w-full sm:w-auto sm:justify-self-start">{{ __('Lưu thông tin') }}</button>
                </form>
            </section>

            <section id="doi-mat-khau" class="card min-w-0 scroll-mt-20 p-5 sm:p-7" aria-labelledby="profile-security">
                <h2 id="profile-security" class="flex items-center gap-2 text-lg font-bold">
                    <x-heroicon-o-lock-closed class="h-6 w-6 text-forest-700" /> {{ __('Đổi mật khẩu') }}
                </h2>
                <form method="POST" action="{{ route('account.password.update') }}" class="mt-5 grid gap-5">
                    @csrf
                    @method('PUT')
                    <x-field name="current_password" :label="__('Mật khẩu hiện tại')" type="password" autocomplete="current-password" required />
                    <x-field name="password" :label="__('Mật khẩu mới')" type="password" autocomplete="new-password" required />
                    <x-field name="password_confirmation" :label="__('Nhập lại mật khẩu mới')" type="password" autocomplete="new-password" required />
                    <button type="submit" class="btn btn-primary w-full sm:w-auto sm:justify-self-start">{{ __('Cập nhật mật khẩu') }}</button>
                </form>
            </section>
        </div>
    </div>
</x-layouts.app>
