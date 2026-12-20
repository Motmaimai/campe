<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization;

use App\Enums\User\SocialProvider;
use App\Enums\User\UserRole;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Contracts\Factory;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Tests\TestCase;

final class GoogleLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'test-client-id.apps.googleusercontent.com',
            'services.google.client_secret' => 'test-secret',
            'services.google.redirect' => '/auth/google/callback',
        ]);
    }

    public function test_login_and_register_pages_offer_google(): void
    {
        $this->get(route('login'))->assertOk()->assertSeeText('Tiếp tục với Google')->assertSee(route('auth.google.redirect'));
        $this->get(route('register'))->assertOk()->assertSeeText('Tiếp tục với Google');
    }

    public function test_redirect_sends_a_state_bound_to_the_session(): void
    {
        $response = $this->get(route('auth.google.redirect'));

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/auth', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame(session('state'), $query['state']);
        $this->assertSame(url('/auth/google/callback'), $query['redirect_uri']);
    }

    public function test_new_google_user_gets_a_verified_customer_account(): void
    {
        $this->fakeGoogle('google-sub-1', 'An.Nguyen@Gmail.com', true, 'Nguyễn An');

        $this->get(route('auth.google.callback', ['state' => 'x', 'code' => 'y']))
            ->assertRedirect(route('account'));

        $user = User::query()->where('email', 'an.nguyen@gmail.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(UserRole::Customer, $user->role);
        $this->assertSame('Nguyễn An', $user->name);
        $this->assertNotNull($user->email_verified_at);
        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $user->id, 'provider' => SocialProvider::Google->value, 'provider_user_id' => 'google-sub-1',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.social_registered', 'user_id' => $user->id]);
    }

    public function test_verified_email_links_to_the_existing_customer(): void
    {
        $customer = User::factory()->unverified()->create(['email' => 'binh@example.com']);
        $this->fakeGoogle('google-sub-2', 'BINH@example.com', true);

        $this->get(route('auth.google.callback'))->assertRedirect(route('account'));

        $this->assertAuthenticatedAs($customer);
        $this->assertSame(1, User::query()->count());
        $this->assertNotNull($customer->fresh()->email_verified_at);
        $this->assertDatabaseHas('social_accounts', ['user_id' => $customer->id, 'provider_user_id' => 'google-sub-2']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.social_linked', 'user_id' => $customer->id]);

        // Next time the link itself signs in, even after the Google address changed.
        auth()->logout();
        $this->fakeGoogle('google-sub-2', 'binh.new@example.com', false);
        $this->get(route('auth.google.callback'))->assertRedirect(route('account'));
        $this->assertAuthenticatedAs($customer);
        $this->assertSame(1, $customer->socialAccounts()->count());
    }

    public function test_unverified_google_email_is_refused(): void
    {
        $customer = User::factory()->create(['email' => 'chi@example.com']);
        $this->fakeGoogle('google-sub-3', 'chi@example.com', false);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['domain' => 'Google chưa xác minh địa chỉ email này, nên Campe không thể dùng nó để đăng nhập. Vui lòng xác minh email với Google hoặc đăng nhập bằng mật khẩu.']);

        $this->assertGuest();
        $this->assertSame(0, $customer->socialAccounts()->count());

        $this->fakeGoogle('google-sub-4', 'new@example.com', false);
        $this->get(route('auth.google.callback'))->assertSessionHasErrors('domain');
        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
    }

    public function test_staff_and_admin_accounts_cannot_use_google(): void
    {
        $branch = Branch::factory()->create();
        $accounts = [
            User::factory()->staff($branch)->create(['email' => 'staff@campe.test']),
            User::factory()->branchAdmin($branch)->create(['email' => 'admin@campe.test']),
            User::factory()->superAdmin()->create(['email' => 'super@campe.test']),
        ];

        foreach ($accounts as $i => $account) {
            $this->fakeGoogle("google-staff-{$i}", $account->email, true);

            $this->get(route('auth.google.callback'))
                ->assertRedirect(route('login'))
                ->assertSessionHasErrors(['domain' => 'Tài khoản nhân viên và quản trị không thể đăng nhập bằng Google. Vui lòng đăng nhập bằng email và mật khẩu.']);

            $this->assertGuest();
            $this->assertSame(0, $account->socialAccounts()->count());
            $this->assertDatabaseHas('audit_logs', ['action' => 'auth.social_login_refused', 'user_id' => $account->id]);
        }

        $this->get('/admin')->assertRedirect();
        $this->assertGuest();
    }

    public function test_customer_promoted_to_staff_can_no_longer_use_an_existing_link(): void
    {
        $user = User::factory()->create(['email' => 'promoted@example.com']);
        $user->socialAccounts()->create(['provider' => SocialProvider::Google, 'provider_user_id' => 'google-sub-5']);
        $user->forceFill(['role' => UserRole::BranchStaff])->save();

        $this->fakeGoogle('google-sub-5', 'promoted@example.com', true);

        $this->get(route('auth.google.callback'))->assertSessionHasErrors('domain');
        $this->assertGuest();
    }

    public function test_inactive_customer_is_refused(): void
    {
        User::factory()->inactive()->create(['email' => 'locked@example.com']);
        $this->fakeGoogle('google-sub-6', 'locked@example.com', true);

        $this->get(route('auth.google.callback'))
            ->assertSessionHasErrors(['domain' => 'Tài khoản này đã bị khóa. Vui lòng liên hệ Campe để được hỗ trợ.']);
        $this->assertGuest();
    }

    public function test_cancelled_consent_shows_a_vietnamese_message(): void
    {
        Socialite::shouldReceive('driver')->never();

        $this->get(route('auth.google.callback', ['error' => 'access_denied', 'state' => 'x']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['domain' => 'Bạn đã hủy đăng nhập bằng Google.']);
        $this->assertGuest();
    }

    public function test_state_mismatch_is_rejected(): void
    {
        Socialite::shouldReceive('driver->user')->andThrow(new InvalidStateException);

        $this->get(route('auth.google.callback', ['state' => 'forged', 'code' => 'y']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['domain' => 'Phiên đăng nhập Google đã hết hạn hoặc không hợp lệ. Vui lòng thử lại.']);
        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }

    public function test_state_is_checked_by_the_real_driver(): void
    {
        $this->withSession(['state' => 'expected-state'])
            ->get(route('auth.google.callback', ['state' => 'forged', 'code' => 'y']))
            ->assertSessionHasErrors(['domain' => 'Phiên đăng nhập Google đã hết hạn hoặc không hợp lệ. Vui lòng thử lại.']);
        $this->assertGuest();
    }

    public function test_unconfigured_google_login_is_refused_politely(): void
    {
        config(['services.google.client_id' => null]);

        $this->get(route('auth.google.redirect'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['domain' => 'Đăng nhập bằng Google hiện chưa được bật. Vui lòng dùng email và mật khẩu.']);
    }

    public function test_signed_in_users_cannot_reach_the_google_routes(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('auth.google.redirect'))
            ->assertRedirect();
        $this->assertSame(0, User::query()->first()->socialAccounts()->count());
    }

    private function fakeGoogle(string $id, string $email, bool $verified, string $name = 'Khách Google'): void
    {
        $user = (new GoogleUser)
            ->setRaw(['sub' => $id, 'email' => $email, 'email_verified' => $verified, 'name' => $name])
            ->map(['id' => $id, 'email' => $email, 'name' => $name]);

        // A fresh fake per call, so one test can sign in several times with different identities.
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andReturn($user);
        $factory = Mockery::mock(Factory::class);
        $factory->shouldReceive('driver')->with('google')->andReturn($provider);
        Socialite::swap($factory);
    }
}
