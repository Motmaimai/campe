<?php

declare(strict_types=1);

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Services\Account\CustomerProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

final class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('account.profile', ['user' => $request->user()]);
    }

    public function update(Request $request, CustomerProfileService $profiles): RedirectResponse
    {
        $fields = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^(?=(?:\D*\d){8,})[0-9+ ().-]{8,20}$/D'],
        ], [
            'phone.regex' => __('Vui lòng nhập số điện thoại hợp lệ, có ít nhất 8 chữ số.'),
        ], ['name' => __('họ và tên'), 'phone' => __('số điện thoại')]);

        $profiles->update($request->user(), $fields['name'], $fields['phone'] ?? null);

        return redirect()->route('account.profile')->with('status', __('Đã lưu thông tin cá nhân.'));
    }

    public function password(Request $request, CustomerProfileService $profiles): RedirectResponse
    {
        $fields = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::defaults()],
        ], [
            'password.different' => __('Hãy chọn mật khẩu khác với mật khẩu hiện tại.'),
        ], [
            'current_password' => __('mật khẩu hiện tại'),
            'password' => __('mật khẩu mới'),
        ]);

        $profiles->changePassword($request->user(), $fields['current_password'], $fields['password']);
        $request->session()->regenerate(true);

        return redirect()->route('account.profile')->with('status', __('Đã đổi mật khẩu.'));
    }
}
