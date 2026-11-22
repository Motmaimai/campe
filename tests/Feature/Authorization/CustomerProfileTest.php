<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

final class CustomerProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_edits_only_their_name_and_phone(): void
    {
        $customer = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($customer)->get(route('account'))->assertOk()->assertSeeText('Chỉnh sửa hồ sơ');
        $this->get(route('account.profile'))->assertOk()->assertSeeText('Đổi mật khẩu')->assertSee($customer->email);

        $this->patch(route('account.profile.update'), [
            'name' => 'Nguyễn Văn An',
            'phone' => '+84 912 345 678',
            'email' => $other->email,
            'id' => $other->id,
        ])->assertRedirect(route('account.profile'));

        $this->assertDatabaseHas('users', [
            'id' => $customer->id, 'name' => 'Nguyễn Văn An', 'phone' => '+84 912 345 678', 'email' => $customer->email,
        ]);
        $this->assertSame($other->name, $other->fresh()->name);

        $this->patch(route('account.profile.update'), ['name' => 'Tên khác', 'phone' => '--------'])
            ->assertSessionHasErrors('phone');
        $this->assertSame('Nguyễn Văn An', $customer->fresh()->name);

        $this->patch(route('account.profile.update'), ['name' => 'Nguyễn Văn An', 'phone' => ''])
            ->assertSessionHasNoErrors();
        $this->assertNull($customer->fresh()->phone);
    }

    public function test_password_change_rejects_the_wrong_password_then_rotates_credentials(): void
    {
        $customer = User::factory()->create(['password' => 'old-secret-123', 'remember_token' => 'old-token']);
        $token = Password::broker()->createToken($customer);
        $url = route('account.password.update');

        $this->actingAs($customer)->from(route('account.profile'))->put($url, [
            'current_password' => 'incorrect', 'password' => 'new-secret-456', 'password_confirmation' => 'new-secret-456',
        ])->assertSessionHasErrors('current_password')->assertSessionMissing('_old_input.current_password');
        $this->assertTrue(Hash::check('old-secret-123', $customer->fresh()->password));

        $this->put($url, [
            'current_password' => 'old-secret-123', 'password' => 'new-secret-456', 'password_confirmation' => 'wrong-confirmation',
        ])->assertSessionHasErrors('password');

        $this->put($url, [
            'current_password' => 'old-secret-123', 'password' => 'new-secret-456', 'password_confirmation' => 'new-secret-456',
        ])->assertRedirect(route('account.profile'))->assertSessionHasNoErrors();

        $customer->refresh();
        $this->assertTrue(Hash::check('new-secret-456', $customer->password));
        $this->assertNotSame('old-token', $customer->remember_token);
        $this->assertFalse(Password::broker()->tokenExists($customer, $token));
        $this->get(route('account.profile'))->assertOk();
    }

    public function test_profile_is_restricted_to_signed_in_customers(): void
    {
        $this->get(route('account.profile'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->staff(Branch::factory()->create())->create());
        $this->get(route('account.profile'))->assertForbidden();
        $this->patch(route('account.profile.update'), ['name' => 'Không hợp lệ'])->assertForbidden();
        $this->put(route('account.password.update'), [])->assertForbidden();
    }
}
