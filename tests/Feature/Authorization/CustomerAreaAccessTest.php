<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class CustomerAreaAccessTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    public function test_customer_sees_customer_navigation_and_cannot_enter_operational_routes(): void
    {
        $this->actingAs($this->customer());
        $this->get('/account')->assertOk();
        $this->get('/')->assertOk()->assertSee('Chuyến đi của tôi')
            ->assertDontSee('href="'.route('staff.dashboard').'"', false);
        $this->get('/staff')->assertForbidden();
        $this->get('/pos')->assertForbidden();
        $this->get('/admin')->assertForbidden();
    }

    public function test_staff_and_managers_receive_only_navigation_for_their_access_level(): void
    {
        $branch = $this->branch();

        foreach ([
            [User::factory()->staff($branch)->create(), false],
            [User::factory()->branchAdmin($branch)->create(), true],
            [User::factory()->superAdmin()->create(), true],
        ] as [$user, $admin]) {
            $this->actingAs($user);
            $page = $this->get('/')->assertOk()
                ->assertSee('href="'.route('staff.dashboard').'"', false)
                ->assertDontSee('href="'.route('account').'"', false)
                ->assertDontSee('href="'.route('orders.index').'"', false);
            $admin ? $page->assertSee('href="'.url('/admin').'"', false) : $page->assertDontSee('href="'.url('/admin').'"', false);

            $this->get('/account')->assertForbidden();
            $this->get('/reservations')->assertForbidden();
            $this->get('/orders')->assertForbidden();
            // Staff following a public "Đặt ngay" link are sent back with an explanation, not a bare 403.
            $this->from(route('branches.rooms', $branch))->get(route('checkout.stay', $branch))
                ->assertRedirect(route('branches.rooms', $branch))->assertSessionHasErrors('domain');
            $this->from(route('branches.menu', $branch))->get(route('checkout.order', $branch))
                ->assertRedirect(route('branches.menu', $branch))->assertSessionHasErrors('domain');
            $this->get(route('staff.dashboard'))->assertOk();
            $this->get('/admin')->assertStatus($admin ? 200 : 403);
        }
    }

    public function test_guests_are_sent_to_login_from_customer_checkout(): void
    {
        $this->get(route('checkout.stay', $this->branch()))->assertRedirect(route('login'));
    }
}
