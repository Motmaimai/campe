<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Data\CartLine;
use App\Data\CheckoutDetails;
use App\Data\PosSale;
use App\Enums\Inventory\MovementKind;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\OrderType;
use App\Enums\Payment\PaymentMethod;
use App\Exceptions\Domain\InvalidOrder;
use App\Exceptions\Domain\MenuItemUnavailable;
use App\Filament\Pages\FoodInventoryPage;
use App\Livewire\Pos\PosOrders;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Inventory\FoodInventory;
use App\Services\Inventory\InventoryHistory;
use App\Services\Inventory\UsageReconciliation;
use App\Services\Order\OrderService;
use App\Services\Order\QrOrderingService;
use App\Services\Pos\PosOrderService;
use App\Support\Money;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class FoodInventoryTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    public function test_pos_reserves_consumes_and_does_not_restock_a_prepared_order(): void
    {
        $branch = $this->branch();
        $menu = $this->menuProduct($branch);
        $admin = User::factory()->branchAdmin($branch)->create();
        $staff = User::factory()->staff($branch)->create();
        $inventory = app(FoodInventory::class);
        $inventory->createIngredient(User::factory()->superAdmin()->create(), 'COFFEE', 'Cà phê hạt', 'g', true);
        $id = (int) DB::table('food_ingredients')->value('id');
        $inventory->createIngredient(User::factory()->superAdmin()->create(), 'LID', 'Nắp ly', 'cái', true);
        $lid = (int) DB::table('food_ingredients')->where('code', 'LID')->value('id');
        $variant = ProductVariant::query()->findOrFail($menu['large']);
        $inventory->publish($admin, $branch, $variant, [
            ['ingredient_id' => $id, 'net' => '18', 'yield' => '0.9'],
            ['ingredient_id' => $id, 'net' => '5', 'yield' => '1', 'option_id' => $menu['shot']],
            ['ingredient_id' => $lid, 'net' => '1', 'yield' => '1'],
        ], notes: 'Khuấy đều trước khi thêm đá.');
        $inventory->post($admin, $branch, $id, MovementKind::Receipt, '75', '15000', 'Tồn đầu', 'opening-1');
        $inventory->post($admin, $branch, $lid, MovementKind::Receipt, '100', '0', 'Tồn đầu nắp', 'opening-lids');
        $inventory->post($admin, $branch, $id, MovementKind::Receipt, '75', '15000', 'Tồn đầu', 'opening-1');
        $inventory->setEnforced($admin, $branch, true);
        $this->assertSame('3', $inventory->capacity($admin, $branch, $variant, [$menu['shot']])['capacity']);

        $pos = app(PosOrderService::class);
        $lines = [new CartLine('a', $menu['product']->id, $menu['large'], [$menu['iced'], $menu['shot']], 2)];
        $sale = fn (string $key) => new PosSale(
            type: OrderType::Takeaway, method: PaymentMethod::Cash, idempotencyKey: $key,
            expectedSubtotal: 120000, tendered: Money::of(120000),
        );
        $order = $pos->checkout($staff, $branch, $lines, $sale('sale-1'));
        $this->assertSame($order->id, $pos->checkout($staff, $branch, $lines, $sale('sale-1'))->id);
        $this->assertDatabaseHas('food_balances', ['on_hand' => 75, 'reserved' => 50]);

        try {
            $pos->checkout($staff, $branch, $lines, $sale('sale-2'));
            $this->fail('Checkout unexpectedly exceeded available stock.');
        } catch (MenuItemUnavailable) {
            $this->assertDatabaseCount('orders', 1);
        }

        $inventory->publish($admin, $branch, $variant, [['ingredient_id' => $id, 'net' => '1', 'yield' => '1']]);
        $order = $pos->advance($staff, $order);
        $this->assertSame(OrderStatus::Preparing, $order->status);
        $this->assertDatabaseHas('food_movements', ['order_id' => $order->id, 'quantity' => -50, 'value' => -10000]);
        $history = app(InventoryHistory::class)->recent($admin, $branch);
        $entry = $history->first();
        $this->assertCount(3, $history);
        $this->assertCount(2, $entry['movements']);
        $this->assertSame($order->id, $entry['order']->id);
        $this->assertSame('120000.00', $entry['order']->total);
        $this->assertSame('Khuấy đều trước khi thêm đá.', $entry['items']->sole()['notes']);
        $this->actingAs($staff);
        Livewire::test(PosOrders::class)->call('select', $order->code)->set('showRecipe', true)
            ->assertSee('Khuấy đều trước khi thêm đá.')
            ->assertSee('18 g / món')
            ->assertSee('36 g cho dòng này');
        $pos->cancel($admin, $order, 'Khách đổi ý');
        $this->assertDatabaseHas('food_balances', ['on_hand' => 25, 'reserved' => 0]);
        $this->assertDatabaseCount('food_movements', 4);

        $held = $pos->checkout($staff, $branch, $lines, $sale('sale-3'));
        $this->assertDatabaseHas('food_balances', ['on_hand' => 25, 'reserved' => 2]);
        $pos->cancel($admin, $held, 'Khách đổi ý trước khi pha');
        $this->assertDatabaseHas('food_balances', ['on_hand' => 25, 'reserved' => 0]);
        $this->assertDatabaseCount('food_movements', 4);

        $day = $branch->today()->format('Y-m-d');
        $this->travel(1)->days();
        $usage = app(UsageReconciliation::class);
        $usage->record($admin, $branch, $id, $day, '55', 'Phiếu cân tại quầy');
        $row = $usage->report($admin, $branch, $day)->sole('name', 'Cà phê hạt');
        $this->assertSame('10.00', $row['percent']);
        $this->assertSame('5', $row['variance']);
        $this->assertDatabaseHas('food_balances', ['on_hand' => 25, 'reserved' => 0]);
    }

    public function test_qr_unpaid_expiration_releases_only_the_original_hold(): void
    {
        $branch = $this->branch();
        $menu = $this->menuProduct($branch);
        $admin = User::factory()->branchAdmin($branch)->create();
        $inventory = app(FoodInventory::class);
        $inventory->createIngredient(User::factory()->superAdmin()->create(), 'CUP', 'Ly mang đi', 'cái', true);
        $id = (int) DB::table('food_ingredients')->value('id');
        $inventory->publish($admin, $branch, ProductVariant::query()->findOrFail($menu['small']), [
            ['ingredient_id' => $id, 'net' => '1', 'yield' => '1'],
        ]);
        $inventory->post($admin, $branch, $id, MovementKind::Receipt, '1', '2000', 'Tồn đầu', 'qr-opening');
        $inventory->setEnforced($admin, $branch, true);
        $location = app(QrOrderingService::class)->save($admin, null, ['code' => 'A1', 'name' => 'Bàn A1', 'is_active' => true]);
        $customer = $this->customer();
        $lines = [new CartLine('qr', $menu['product']->id, $menu['small'], [$menu['iced']], 1)];
        $details = new CheckoutDetails('Khách QR', '0912345678', null, OrderType::DineIn, 'Bàn A1', qrToken: $location->token);
        $orders = app(OrderService::class);
        $order = $orders->place($customer, $branch, $lines, $details, PaymentMethod::VietQr, 'qr-hold');
        $this->assertSame($order->id, $orders->place($customer, $branch, $lines, $details, PaymentMethod::VietQr, 'qr-hold')->id);
        $this->assertDatabaseHas('food_balances', ['on_hand' => 1, 'reserved' => 1]);
        $this->assertSame(false, $inventory->availability($branch->id, [$menu['small']])[$menu['small']]);

        $this->travelTo($order->payment_due_by->addMinute());
        $this->assertSame(1, $orders->expireUnpaid());
        $this->assertSame(0, $orders->expireUnpaid());
        $this->assertDatabaseHas('food_balances', ['on_hand' => 1, 'reserved' => 0]);
        $this->assertDatabaseCount('food_movements', 1);
    }

    public function test_inventory_admin_page_is_scoped_to_the_branch(): void
    {
        $branch = $this->branch();
        $other = $this->branch();
        $admin = User::factory()->branchAdmin($branch)->create();
        $staff = User::factory()->staff($branch)->create();
        $url = FoodInventoryPage::getUrl(panel: 'admin');

        $this->actingAs($admin)->get($url)->assertOk()->assertSeeText('Kho nguyên liệu')->assertDontSeeText($other->name);
        $this->actingAs($staff)->get($url)->assertForbidden();

        $this->expectException(AuthorizationException::class);
        app(FoodInventory::class)->setEnforced($admin, $other, true);
    }

    public function test_stocktake_rejects_a_stale_count_and_applies_a_fresh_delta_once(): void
    {
        $branch = $this->branch();
        $admin = User::factory()->branchAdmin($branch)->create();
        $inventory = app(FoodInventory::class);
        $inventory->createIngredient(User::factory()->superAdmin()->create(), 'MILK', 'Sữa', 'ml', true);
        $id = (int) DB::table('food_ingredients')->value('id');
        $inventory->post($admin, $branch, $id, MovementKind::Receipt, '100', '2000', 'Tồn đầu', 'milk-1');
        $old = (int) DB::table('food_movements')->max('id');
        $inventory->post($admin, $branch, $id, MovementKind::Receipt, '10', '200', 'Nhập thêm', 'milk-2');
        $inventory->post($admin, $branch, $id, MovementKind::Waste, '10', '0', 'Hỏng', 'milk-3');

        try {
            $inventory->confirmCount($admin, $branch, $id, '100', $old, '95', 'Phiếu đếm', 'count-1');
            $this->fail('An unchanged balance must not hide intervening movements.');
        } catch (InvalidOrder) {
            $this->assertDatabaseCount('food_movements', 3);
        }

        $latest = (int) DB::table('food_movements')->max('id');
        $inventory->confirmCount($admin, $branch, $id, '100', $latest, '95', 'Phiếu đếm', 'count-1');
        $inventory->confirmCount($admin, $branch, $id, '100', $latest, '95', 'Phiếu đếm', 'count-1');
        $this->assertDatabaseHas('food_balances', ['on_hand' => 95, 'value' => 1900]);
        $this->assertDatabaseCount('food_movements', 4);
    }

    public function test_inventory_workflow_prefills_the_count_and_marks_the_row_checked(): void
    {
        $branch = $this->branch();
        $admin = User::factory()->branchAdmin($branch)->create();
        $inventory = app(FoodInventory::class);
        $inventory->createIngredient(User::factory()->superAdmin()->create(), 'COCOA', 'Bột ca cao', 'g', true);
        $id = (int) DB::table('food_ingredients')->value('id');
        $inventory->post($admin, $branch, $id, MovementKind::Receipt, '100', '5000', 'Tồn đầu', 'cocoa-1');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = Livewire::test(FoodInventoryPage::class)
            ->assertSee('Chờ kiểm')
            ->call('openWorkArea', 'recipe')
            ->assertSee('Công thức theo size')
            ->call('openWorkArea', 'stock')
            ->mountAction('count', arguments: ['ingredient' => $id])
            ->assertActionDataSet(['ingredient' => $id, 'expected' => '100', 'reserved' => '0', 'unit' => 'g']);
        $this->assertTrue($page->instance()->getMountedAction()->isWizard());
        $page->setActionData(['counted' => '95', 'reason' => 'Phiếu đếm ca sáng'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertSee('Đã kiểm');

        $this->assertDatabaseHas('food_balances', ['ingredient_id' => $id, 'on_hand' => 95]);

        $yesterday = $branch->today()->subDay()->toDateString();
        $page->call('openWorkArea', 'usage')
            ->assertSet('reportDate', $yesterday)
            ->assertSee('Chênh lệch = Thực đo − Định mức đã xuất.')
            ->mountAction('measure', arguments: ['ingredient' => $id])
            ->assertActionDataSet(['ingredient' => $id, 'date' => $yesterday]);
    }

    public function test_ingredient_sku_can_be_generated_then_edited_before_saving(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = Livewire::test(FoodInventoryPage::class)
            ->mountAction('ingredient')
            ->setActionData(['name' => 'Bột ca cao', 'unit' => 'g', 'tracked' => true])
            ->callAction(TestAction::make('generateSku')->schemaComponent('code', 'mountedActionSchema0'));

        $this->assertMatchesRegularExpression('/^BOT-CA-CAO-[0-9A-F]{10}$/', $page->get('mountedActions.0.data.code'));
        $page->setActionData(['code' => 'CA-CAO-01'])->callMountedAction()->assertHasNoActionErrors();
        $this->assertDatabaseHas('food_ingredients', ['code' => 'CA-CAO-01', 'name' => 'Bột ca cao']);
    }

    public function test_inventory_displays_whole_quantities_and_dong_without_changing_the_ledger(): void
    {
        $branch = $this->branch();
        $admin = User::factory()->branchAdmin($branch)->create();
        $inventory = app(FoodInventory::class);
        $inventory->createIngredient(User::factory()->superAdmin()->create(), 'MILK', 'Sữa', 'ml', true);
        $id = (int) DB::table('food_ingredients')->value('id');
        $inventory->post($admin, $branch, $id, MovementKind::Receipt, '1250.625', '17500.75', 'Nhập sữa', 'milk-format');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(FoodInventoryPage::class)
            ->assertSee('17.500 ₫')
            ->call('openWorkArea', 'history')
            ->assertSee('1.250 ml')
            ->assertSee('17.500 ₫')
            ->assertDontSee('1250.625')
            ->assertDontSee('17500.75');

        $this->assertDatabaseHas('food_movements', ['ingredient_id' => $id, 'quantity' => 1250.625, 'value' => 17500.75]);
    }

    public function test_recipe_catalog_can_apply_and_archive_versions_only_in_its_branch(): void
    {
        $branch = $this->branch();
        $menu = $this->menuProduct($branch);
        $admin = User::factory()->branchAdmin($branch)->create();
        $inventory = app(FoodInventory::class);
        $inventory->createIngredient(User::factory()->superAdmin()->create(), 'SUGAR', 'Đường', 'g', true);
        $ingredient = (int) DB::table('food_ingredients')->value('id');
        $variant = ProductVariant::query()->findOrFail($menu['large']);
        $lines = [['ingredient_id' => $ingredient, 'net' => '5.5', 'yield' => '1']];
        $first = $inventory->publish($admin, $branch, $variant, $lines, 'Bản đầu');
        $second = $inventory->publish($admin, $branch, $variant, $lines, 'Bản mới');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $page = Livewire::test(FoodInventoryPage::class)->call('openWorkArea', 'recipe')
            ->assertSee('Đang áp dụng')->assertSee('Chưa có công thức')->assertSee('Bản đầu');
        $page->callAction('applyVersion', arguments: ['variant' => $variant->id, 'version' => $first])
            ->mountAction('publish', arguments: ['variant' => $variant->id, 'version' => $second])
            ->assertActionDataSet(['notes' => 'Bản mới', 'apply' => false])
            ->setActionData(['notes' => 'Bản điều chỉnh'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertSee('Bản điều chỉnh')
            ->assertDontSee('Bản mới');
        $this->assertDatabaseHas('food_recipe_versions', ['id' => $first, 'enabled' => true, 'archived_at' => null]);
        $this->assertNotNull(DB::table('food_recipe_versions')->where('id', $second)->value('archived_at'));
        $revised = DB::table('food_recipe_versions')->where('notes', 'Bản điều chỉnh')->sole();
        $page->callAction('archiveVersion', arguments: ['variant' => $variant->id, 'version' => $revised->id])
            ->assertDontSee('Bản điều chỉnh');
    }
}
