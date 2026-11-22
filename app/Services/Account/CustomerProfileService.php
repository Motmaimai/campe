<?php

declare(strict_types=1);

namespace App\Services\Account;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CustomerProfileService
{
    public function update(User $customer, string $name, ?string $phone): void
    {
        abort_unless($customer->canAccessCustomerArea(), 403);

        $customer->fill(['name' => $name, 'phone' => $phone])->save();
    }

    public function changePassword(User $customer, string $current, string $new): void
    {
        abort_unless($customer->canAccessCustomerArea(), 403);

        DB::transaction(function () use ($customer, $current, $new): void {
            $locked = User::query()->lockForUpdate()->findOrFail($customer->id);
            abort_unless($locked->canAccessCustomerArea(), 403);

            if (! Hash::check($current, $locked->getAuthPassword())) {
                throw ValidationException::withMessages([
                    'current_password' => __('Mật khẩu hiện tại không đúng.'),
                ]);
            }

            $locked->forceFill(['password' => $new, 'remember_token' => Str::random(60)])->save();
            Password::broker()->deleteToken($locked);
        });

        $customer->refresh();
    }
}
