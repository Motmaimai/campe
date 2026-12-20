<?php

declare(strict_types=1);

namespace Tests\Feature\Promotion;

use App\Data\CartLine;
use App\Data\PosSale;
use App\Enums\Order\OrderType;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Promotion\DiscountType;
use App\Enums\Promotion\PromotionChannel;
use App\Exceptions\Domain\InvalidAssignment;
use App\Exceptions\Domain\PromotionUnavailable;
use App\Filament\Resources\Promotions\Pages\CreatePromotion;
use App\Filament\Resources\Promotions\Pages\EditPromotion;
use App\Filament\Resources\Promotions\Pages\ListPromotions;
use App\Models\Branch;
use App\Models\Promotion;
use App\Models\User;
use App\Services\Pos\PosOrderService;
use App\Services\Promotion\PromotionManager;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\Concerns\BuildsPromotions;
use Tests\TestCase;

/** Branch A users can neither see, edit nor redeem branch B promotions; staff can't manage any. */
final class PromotionIsolationTest extends TestCase
{
    use BuildsCampeFixtures;
    use BuildsPromotions;
    use RefreshDatabase;

    private Branch $branchA;

    private Branch $branchB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branchA = $this->branch();
        $this->branchB = $this->branch();
    }

    /** @return array<string, mixed> */
    private function data(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Cuối tuần', 'code' => 'WEEKEND', 'branch_id' => $this->branchA->id,
            'discount_type' => DiscountType::Percent->value, 'discount_value' => '10',
            'channels' => [PromotionChannel::Stay->value], 'is_active' => true,
        ], $overrides);
    }

    public function test_branch_admin_creates_promotions_only_for_own_branch(): void
    {
        $admin = User::factory()->branchAdmin($this->branchA)->create();
        $manager = app(PromotionManager::class);

        $created = $manager->create($admin, $this->data());
        $this->assertSame($this->branchA->id, $created->branch_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'promotion.created']);

        foreach ([['branch_id' => $this->branchB->id, 'code' => 'B1'], ['branch_id' => null, 'code' => 'ALL1']] as $forged) {
            try {
                $manager->create($admin, $this->data($forged));
                $this->fail('Forged branch scope must be refused.');
            } catch (AuthorizationException) {
            }
        }

        $foreign = $this->promotion(['branch_id' => $this->branchB->id, 'code' => 'BONLY']);
        $this->expectException(AuthorizationException::class);
        $manager->update($admin, $foreign, $this->data(['branch_id' => $this->branchA->id, 'code' => 'BONLY']));
    }

    public function test_targets_from_another_branch_and_duplicate_codes_are_refused(): void
    {
        $admin = User::factory()->branchAdmin($this->branchA)->create();
        $foreignType = $this->accommodationType($this->branchB);
        $manager = app(PromotionManager::class);

        try {
            $manager->create($admin, $this->data(['accommodation_type_ids' => [$foreignType->id]]));
            $this->fail('A target of another branch must be refused.');
        } catch (InvalidAssignment) {
        }

        $this->promotion(['code' => 'WEEKEND']);
        $this->expectException(InvalidAssignment::class);
        $manager->create($admin, $this->data(['code' => 'weekend']));
    }

    public function test_used_promotion_cannot_be_deleted_and_limit_cannot_drop_below_uses(): void
    {
        $super = User::factory()->superAdmin()->create();
        $promotion = $this->promotion(['used_count' => 3, 'usage_limit' => 10]);
        $promotion->redemptions()->forceCreate([
            'branch_id' => $this->branchA->id, 'redeemable_type' => 'order', 'redeemable_id' => 1, 'channel' => 'pos',
            'subtotal' => '100000', 'amount' => '10000', 'status' => 'applied',
        ]);

        try {
            app(PromotionManager::class)->update($super, $promotion, $this->data(['branch_id' => null, 'code' => 'SAVE10', 'usage_limit' => 2]));
            $this->fail('The limit must not drop below the uses already made.');
        } catch (InvalidAssignment) {
        }

        $this->expectException(InvalidAssignment::class);
        app(PromotionManager::class)->delete($super, $promotion);
    }

    public function test_branch_b_code_does_not_apply_at_branch_a(): void
    {
        $this->promotion(['branch_id' => $this->branchB->id, 'code' => 'BONLY']);
        $m = $this->menuProduct($this->branchA);

        $this->expectException(PromotionUnavailable::class);
        $this->expectExceptionMessage('Mã này không áp dụng tại điểm đến này.');
        app(PosOrderService::class)->checkout(User::factory()->staff($this->branchA)->create(), $this->branchA,
            [new CartLine('a', $m['product']->id, $m['large'], [$m['iced']], 1)],
            new PosSale(type: OrderType::Takeaway, method: PaymentMethod::Cash, idempotencyKey: 'k', expectedSubtotal: 50000, tendered: Money::of('50000'), promotionCode: 'BONLY'));
    }

    public function test_filament_list_and_edit_are_scoped_to_own_branch(): void
    {
        $mine = $this->promotion(['branch_id' => $this->branchA->id, 'code' => 'AONLY', 'name' => 'Khuyến mãi A']);
        $foreign = $this->promotion(['branch_id' => $this->branchB->id, 'code' => 'BONLY', 'name' => 'Khuyến mãi B']);
        $global = $this->promotion(['branch_id' => null, 'code' => 'ALL', 'name' => 'Toàn hệ thống']);
        $admin = User::factory()->branchAdmin($this->branchA)->create();
        $this->actingAs($admin);

        $this->get('/admin/promotions')->assertOk();
        Livewire::test(ListPromotions::class)
            ->assertCanSeeTableRecords([$mine, $global])
            ->assertCanNotSeeTableRecords([$foreign]);

        $this->get("/admin/promotions/{$mine->id}/edit")->assertOk();
        $this->get("/admin/promotions/{$foreign->id}/edit")->assertNotFound();
        // Platform-wide promotions are visible but not editable by a Branch Admin.
        $this->get("/admin/promotions/{$global->id}/edit")->assertForbidden();
    }

    public function test_forged_branch_in_the_filament_form_is_refused(): void
    {
        $this->actingAs(User::factory()->branchAdmin($this->branchA)->create());

        Livewire::test(CreatePromotion::class)
            ->fillForm($this->data(['branch_id' => $this->branchB->id, 'code' => 'FORGED']))
            ->call('create');

        $this->assertDatabaseMissing('promotions', ['code' => 'FORGED']);
    }

    public function test_super_admin_creates_a_platform_wide_promotion_from_filament(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());

        Livewire::test(CreatePromotion::class)
            ->fillForm($this->data(['branch_id' => null, 'code' => 'tet2027', 'max_discount' => '300000', 'usage_limit' => 100]))
            ->call('create')
            ->assertHasNoFormErrors();

        $promotion = Promotion::query()->where('code', 'TET2027')->sole();
        $this->assertNull($promotion->branch_id);
        $this->assertSame('300000.00', $promotion->max_discount);

        Livewire::test(EditPromotion::class, ['record' => $promotion->getRouteKey()])->assertOk();
    }

    public function test_staff_and_customers_cannot_open_promotions_admin(): void
    {
        $this->actingAs(User::factory()->staff($this->branchA)->create())->get('/admin/promotions')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/admin/promotions')->assertForbidden();
    }
}
