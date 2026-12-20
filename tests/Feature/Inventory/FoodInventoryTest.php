<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Data\CartLine;
use App\Data\CheckoutDetails;
use App\Data\PosSale;
use App\Enums\Inventory\AllocationStatus;
use App\Enums\Inventory\MovementKind;
use App\Enums\Inventory\StockControlMode;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\OrderType;
use App\Enums\Payment\PaymentMethod;
use App\Exceptions\Domain\InvalidOrder;
use App\Exceptions\Domain\MenuItemUnavailable;
use App\Filament\Pages\FoodInventoryPage;
use App\Livewire\Inventory\RecipeEditor;
use App\Livewire\Pos\PosOrders;
use App\Models\Branch;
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

    public function test_pos_enforce_holds_consumes_and_records_waste_when_cancelled_after_preparing(): void
    {
        $branch = $this->branch();
        $menu = $this->menuProduct($branch);
        $admin = User::factory()->branchAdmin($branch)->create();
        $staff = User::factory()->staff($branch)->create();
        $inventory = app(FoodInventory::class);
        $id = $this->ingredient('COFFEE', 'Cà phê hạt', 'g');
        $lid = $this->ingredient('LID', 'Nắp ly', 'cái');
        $variant = ProductVariant::query()->findOrFail($menu['large']);
        $inventory->publish($admin, $branch, $variant, [
            ['ingredient_id' => $id, 'net' => '18', 'yield' => '0.9'],
            ['ingredient_id' => $id, 'net' => '5', 'yield' => '1', 'option_id' => $menu['shot']],
            ['ingredient_id' => $lid, 'net' => '1', 'yield' => '1'],
        ], notes: 'Khuấy đều trước khi thêm đá.');
        $inventory->post($admin, $branch, $id, MovementKind::Receipt, '75', '15000', 'Tồn đầu', 'opening-1');
        $inventory->post($admin, $branch, $lid, MovementKind::Receipt, '100', '0', 'Tồn đầu nắp', 'opening-lids');
        $inventory->post($admin, $branch, $id, MovementKind::Receipt, '75', '15000', 'Tồn đầu', 'opening-1');
        $inventory->setMode($admin, $branch, StockControlMode::Enforce);
        $this->assertSame('3', $inventory->capacity($admin, $branch, $variant, [$menu['shot']])['capacity']);

        $pos = app(PosOrderService::class);
        $lines = [new CartLine('a', $menu['product']->id, $menu['large'], [$menu['iced'], $menu['shot']], 2)];
        $order = $pos->checkout($staff, $branch, $lines, $this->cashSale('sale-1'));
        $this->assertSame($order->id, $pos->checkout($staff, $branch, $lines, $this->cashSale('sale-1'))->id);
        $this->assertDatabaseHas('food_balances', ['ingredient_id' => $id, 'on_hand' => 75, 'reserved' => 50]);

        try {
            $pos->checkout($staff, $branch, $lines, $this->cashSale('sale-2'));
            $this->fail('Checkout unexpectedly exceeded available stock.');
        } catch (MenuItemUnavailable) {
            $this->assertDatabaseCount('orders', 1);
        }

        $inventory->publish($admin, $branch, $variant, [['ingredient_id' => $id, 'net' => '1', 'yield' => '1']]);
        $order = $pos->advance($staff, $order);
        $this->assertSame(OrderStatus::Preparing, $order->status);
        $this->assertDatabaseHas('food_movements', ['order_id' => $order->id, 'kind' => 'sale', 'quantity' => -50, 'value' => -10000]);
        $ledger = app(InventoryHistory::class)->ledger($admin, $branch);
        $this->assertSame(3, $ledger->total());
        $entry = $ledger->first();
        $this->assertSame($order->id, $entry['order']->id);
        $this->assertCount(2, $entry['movements']);
        $this->assertSame(['120000.00', '10000.00', '110000.00', '91.7'], [$entry['revenue'], $entry['cost'], $entry['profit'], $entry['margin']]);
        $this->assertSame('110000.00', app(InventoryHistory::class)->totals($admin, $branch)['profit']);
        $this->assertTrue(app(FoodInventory::class)->wasIssued($order));

        $this->actingAs($staff);
        Livewire::test(PosOrders::class)->call('select', $order->code)->set('showRecipe', true)
            ->assertSee('Khuấy đều trước khi thêm đá.')
            ->assertSee('Công thức pha chế')
            ->assertSee('Tổng cần dùng')
            ->assertSeeHtml('18 g</td>')
            ->set('showRecipe', false);

        $pos->cancel($admin, $order, 'Khách đổi ý');
        $this->assertDatabaseHas('food_balances', ['ingredient_id' => $id, 'on_hand' => 25, 'reserved' => 0]);
        $this->assertDatabaseHas('food_movements', ['order_id' => $order->id, 'kind' => 'sale_reversal', 'quantity' => 50]);
        $this->assertDatabaseHas('food_movements', ['order_id' => $order->id, 'kind' => 'waste', 'quantity' => -50, 'value' => -10000]);
        $this->assertDatabaseHas('food_order_allocations', ['order_id' => $order->id, 'ingredient_id' => $id, 'status' => AllocationStatus::Wasted->value]);
        $this->assertDatabaseCount('food_movements', 8);

        $held = $pos->checkout($staff, $branch, $lines, $this->cashSale('sale-3'));
        $this->assertDatabaseHas('food_balances', ['ingredient_id' => $id, 'on_hand' => 25, 'reserved' => 2]);
        $pos->cancel($admin, $held, 'Khách đổi ý trước khi pha');
        $this->assertDatabaseHas('food_balances', ['ingredient_id' => $id, 'on_hand' => 25, 'reserved' => 0]);
        $this->assertDatabaseCount('food_movements', 8);
    }

    public function test_cancelled_prepared_order_returns_stock_once_with_its_original_cost(): void
    {
        [$branch, $menu, $admin, $staff, $cup] = $this->cupShop(StockControlMode::Track, stock: '10');
        $pos = app(PosOrderService::class);
        $order = $pos->advance($staff, $pos->checkout($staff, $branch, [$this->smallLine($menu, 3)], $this->cashSale('return-2', 120000)));

        app(OrderService::class)->transition($admin, $order, OrderStatus::Cancelled, 'Nhầm đơn', prepared: false);

        $this->assertDatabaseHas('food_balances', ['ingredient_id' => $cup, 'on_hand' => 10, 'value' => 20000]);
        $this->assertDatabaseHas('food_order_allocations', ['order_id' => $order->id, 'status' => AllocationStatus::Returned->value]);
        $this->assertDatabaseMissing('food_movements', ['order_id' => $order->id, 'kind' => 'waste']);
        $this->assertSame(1, DB::table('food_movements')->where('order_id', $order->id)->where('kind', 'sale_reversal')->count());
    }

    public function test_track_mode_deducts_without_blocking_and_allows_negative_stock(): void
    {
        [$branch, $menu, $admin, $staff, $cup] = $this->cupShop(StockControlMode::Track, stock: '1');
        $inventory = app(FoodInventory::class);
        $pos = app(PosOrderService::class);
        $this->assertSame([], $inventory->availability($branch->id, [$menu['small'], $menu['large']]));

        $order = $pos->checkout($staff, $branch, [$this->smallLine($menu, 3)], $this->cashSale('track-1', 120000));
        $this->assertDatabaseHas('food_balances', ['ingredient_id' => $cup, 'on_hand' => 1, 'reserved' => 3]);
        $large = $pos->checkout($staff, $branch, [new CartLine('l', $menu['product']->id, $menu['large'], [$menu['iced']], 1)], $this->cashSale('track-2', 50000));
        $this->assertDatabaseMissing('food_order_allocations', ['order_id' => $large->id]);

        $pos->advance($staff, $order);
        $this->assertDatabaseHas('food_balances', ['ingredient_id' => $cup, 'on_hand' => -2, 'reserved' => 0]);
        $this->assertDatabaseHas('food_movements', ['order_id' => $order->id, 'kind' => 'sale', 'quantity' => -3, 'value' => -6000]);

        $inventory->post($admin, $branch, $cup, MovementKind::Receipt, '10', '25000', 'Nhập ly', 'cups-2');
        $this->assertDatabaseHas('food_balances', ['ingredient_id' => $cup, 'on_hand' => 8, 'value' => 21000]);
    }

    public function test_off_mode_moves_nothing_and_switching_on_backfills_open_orders(): void
    {
        [$branch, $menu, $admin, $staff, $cup] = $this->cupShop(StockControlMode::Off, stock: '10');
        $pos = app(PosOrderService::class);
        $confirmed = $pos->checkout($staff, $branch, [$this->smallLine($menu, 2)], $this->cashSale('off-1', 80000));
        $preparing = $pos->advance($staff, $pos->checkout($staff, $branch, [$this->smallLine($menu, 1)], $this->cashSale('off-2', 40000)));
        $this->assertDatabaseCount('food_order_allocations', 0);
        $this->assertDatabaseHas('food_balances', ['ingredient_id' => $cup, 'on_hand' => 10, 'reserved' => 0]);
        $this->assertNotNull($confirmed->items()->first()->food_recipe_snapshot);

        app(FoodInventory::class)->setMode($admin, $branch, StockControlMode::Track);

        $this->assertDatabaseHas('food_balances', ['ingredient_id' => $cup, 'on_hand' => 9, 'reserved' => 2]);
        $this->assertDatabaseHas('food_order_allocations', ['order_id' => $confirmed->id, 'status' => AllocationStatus::Held->value]);
        $this->assertDatabaseHas('food_order_allocations', ['order_id' => $preparing->id, 'status' => AllocationStatus::Consumed->value]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'food_inventory.mode_changed']);

        $pos->advance($staff, $confirmed);
        $this->assertDatabaseHas('food_balances', ['ingredient_id' => $cup, 'on_hand' => 7, 'reserved' => 0]);
    }

    public function test_option_marked_as_replacement_swaps_the_default_ingredient(): void
    {
        $branch = $this->branch();
        $menu = $this->menuProduct($branch);
        $admin = User::factory()->branchAdmin($branch)->create();
        $staff = User::factory()->staff($branch)->create();
        $inventory = app(FoodInventory::class);
        $milk = $this->ingredient('MILK', 'Sữa tươi', 'ml');
        $oat = $this->ingredient('OAT', 'Sữa yến mạch', 'ml');
        $inventory->publish($admin, $branch, ProductVariant::query()->findOrFail($menu['small']), [
            ['ingredient_id' => $milk, 'net' => '100', 'yield' => '1'],
            ['ingredient_id' => $oat, 'net' => '110', 'yield' => '1', 'option_id' => $menu['oat'], 'replaces' => $milk],
        ]);
        foreach ([$milk, $oat] as $ingredient) {
            $inventory->post($admin, $branch, $ingredient, MovementKind::Receipt, '1000', '50000', 'Tồn đầu', 'milk-'.$ingredient);
        }
        $inventory->setMode($admin, $branch, StockControlMode::Track);

        $line = new CartLine('o', $menu['product']->id, $menu['small'], [$menu['iced'], $menu['oat']], 2);
        app(PosOrderService::class)->checkout($staff, $branch, [$line], $this->cashSale('oat-1', 104000));

        $this->assertDatabaseHas('food_balances', ['ingredient_id' => $oat, 'reserved' => 220]);
        $this->assertDatabaseHas('food_balances', ['ingredient_id' => $milk, 'reserved' => 0]);

        $this->expectException(InvalidOrder::class);
        $inventory->publish($admin, $branch, ProductVariant::query()->findOrFail($menu['small']), [
            ['ingredient_id' => $milk, 'net' => '100', 'yield' => '1', 'replaces' => $oat],
        ]);
    }

    public function test_qr_unpaid_expiration_releases_only_the_original_hold(): void
    {
        $branch = $this->branch();
        $menu = $this->menuProduct($branch);
        $admin = User::factory()->branchAdmin($branch)->create();
        $inventory = app(FoodInventory::class);
        $id = $this->ingredient('CUP', 'Ly mang đi', 'cái');
        $inventory->publish($admin, $branch, ProductVariant::query()->findOrFail($menu['small']), [
            ['ingredient_id' => $id, 'net' => '1', 'yield' => '1'],
        ]);
        $inventory->post($admin, $branch, $id, MovementKind::Receipt, '1', '2000', 'Tồn đầu', 'qr-opening');
        $inventory->setMode($admin, $branch, StockControlMode::Enforce);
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

    public function test_reconciliation_reports_stocktake_shortage_against_recipe_usage(): void
    {
        [$branch, $menu, $admin, $staff, $cup] = $this->cupShop(StockControlMode::Track, stock: '100');
        $inventory = app(FoodInventory::class);
        $pos = app(PosOrderService::class);
        $pos->advance($staff, $pos->checkout($staff, $branch, [$this->smallLine($menu, 10)], $this->cashSale('rec-1', 400000)));
        $inventory->post($admin, $branch, $cup, MovementKind::Waste, '5', '0', 'Ly vỡ', 'rec-waste');
        $watermark = (int) DB::table('food_movements')->max('id');
        $inventory->confirmCount($admin, $branch, $cup, '85', $watermark, '78.5', 'Đếm cuối ngày', 'rec-count');

        $today = $branch->today()->toDateString();
        $row = app(UsageReconciliation::class)->report($admin, $branch, $today, $today)->sole();
        $this->assertSame('10', $row['recipe']);
        $this->assertSame('5', $row['waste']);
        $this->assertSame('6.5', $row['shortage']);
        $this->assertSame('21.5', $row['actual']);
        $this->assertSame('43.3', $row['percent']);
        $this->assertSame('13000.00', $row['loss']);
        $this->assertSame(UsageReconciliation::ALERT, $row['status']);

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(FoodInventoryPage::class)->call('openWorkArea', 'usage')
            ->assertSee('Thất thoát được tính thế nào?')->assertSee('Bất thường')->assertSee('13.000 ₫')
            ->call('toggleUsageDetail', $cup)->assertSee('Ly vỡ')
            ->call('openWorkArea', 'history')->assertSee('Lãi gộp')->assertSee('Chi tiết xuất kho')->assertSee('Ly mang đi')->assertSee('400.000 ₫');

        $this->expectException(AuthorizationException::class);
        app(UsageReconciliation::class)->report($admin, $this->branch(), $today, $today);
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
        app(FoodInventory::class)->setMode($admin, $other, StockControlMode::Enforce);
    }

    public function test_stocktake_rejects_a_stale_count_and_applies_a_fresh_delta_once(): void
    {
        $branch = $this->branch();
        $admin = User::factory()->branchAdmin($branch)->create();
        $inventory = app(FoodInventory::class);
        $id = $this->ingredient('MILK', 'Sữa', 'ml');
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

    public function test_stock_tab_counts_receives_and_flags_low_stock(): void
    {
        $branch = $this->branch();
        $admin = User::factory()->branchAdmin($branch)->create();
        $inventory = app(FoodInventory::class);
        $id = $this->ingredient('COCOA', 'Bột ca cao', 'g');
        $sugar = $this->ingredient('SUGAR', 'Đường', 'g');
        $inventory->post($admin, $branch, $id, MovementKind::Receipt, '100', '5000', 'Tồn đầu', 'cocoa-1');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = Livewire::test(FoodInventoryPage::class)
            ->assertSee('Chờ kiểm')->assertSee('Đường')->assertSee('Hết hàng')
            ->call('openWorkArea', 'recipe')
            ->assertSee('Chọn một món bên trái')
            ->call('openWorkArea', 'stock')
            ->mountAction('count', arguments: ['ingredient' => $id])
            ->assertActionDataSet(['ingredient' => $id, 'expected' => '100', 'reserved' => '0', 'unit' => 'g']);
        $this->assertTrue($page->instance()->getMountedAction()->isWizard());
        $page->setActionData(['counted' => '95,5', 'reason' => 'Phiếu đếm ca sáng'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertSee('Đã kiểm');
        $this->assertDatabaseHas('food_balances', ['ingredient_id' => $id, 'on_hand' => 95.5]);

        $page->callAction('receive', ['quantity' => '1000', 'value' => '30000', 'reason' => 'Phiếu nhập 12'], ['ingredient' => $sugar])
            ->assertHasNoActionErrors()
            ->callAction('minLevel', ['level' => '1200'], ['ingredient' => $sugar])
            ->call('filterStock', 'low')
            ->assertSee('Sắp hết')->assertSee('Đường')->assertDontSee('Bột ca cao');
        $this->assertDatabaseHas('food_balances', ['ingredient_id' => $sugar, 'on_hand' => 1000, 'min_level' => 1200]);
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

    public function test_inventory_displays_readable_quantities_and_dong_without_changing_the_ledger(): void
    {
        $branch = $this->branch();
        $admin = User::factory()->branchAdmin($branch)->create();
        $inventory = app(FoodInventory::class);
        $id = $this->ingredient('MILK', 'Sữa', 'ml');
        $inventory->post($admin, $branch, $id, MovementKind::Receipt, '1250.625', '17500.75', 'Nhập sữa', 'milk-format');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(FoodInventoryPage::class)
            ->assertSee('17.500 ₫')
            ->assertSee('1.250,63')
            ->call('openWorkArea', 'history')
            ->assertSee('Nhập kho')
            ->assertSee('+1.250,63 ml')
            ->assertDontSee('1250.625')
            ->assertDontSee('17500.75');

        $this->assertDatabaseHas('food_movements', ['ingredient_id' => $id, 'quantity' => 1250.625, 'value' => 17500.75]);
    }

    public function test_recipe_editor_saves_all_sizes_at_once_only_for_its_branch(): void
    {
        $branch = $this->branch();
        $menu = $this->menuProduct($branch);
        $admin = User::factory()->branchAdmin($branch)->create();
        $sugar = $this->ingredient('SUGAR', 'Đường', 'g');
        $cup = $this->ingredient('CUP', 'Ly', 'cái');
        app(FoodInventory::class)->post($admin, $branch, $sugar, MovementKind::Receipt, '1000', '20000', 'Tồn đầu', 'sugar-1');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $editor = Livewire::test(RecipeEditor::class, ['branchId' => $branch->id])
            ->assertSee($menu['product']->name)->assertSee('0/2 size')
            ->call('open', $menu['product']->id)
            ->set('rows.0.ingredient_id', (string) $sugar)
            ->set('rows.0.qty.'.$menu['small'], '10')
            ->call('copySize')
            ->assertSet('rows.0.qty.'.$menu['large'], '10')
            ->set('copyFactor', '1,5')->call('copySize')
            ->assertSet('rows.0.qty.'.$menu['large'], '15')
            ->assertSee('200 ₫')
            ->call('addRow')
            ->set('rows.1.ingredient_id', (string) $cup)
            ->set('rows.1.qty.'.$menu['small'], '1')
            ->set('rows.1.qty.'.$menu['large'], '1')
            ->set('notes', 'Khuấy đều')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('2 size')
            ->assertSee('2/2 size');

        $large = DB::table('food_recipe_versions')->where('variant_id', $menu['large'])->sole();
        $this->assertTrue((bool) $large->enabled);
        $this->assertSame('Khuấy đều', $large->notes);
        $this->assertSame('15', json_decode($large->lines, true)[0]['net']);

        $editor->call('save')->assertSee('Không có thay đổi nào cần lưu.');
        $this->assertDatabaseCount('food_recipe_versions', 2);

        $editor->set('rows.0.waste', '20')->set('rows.0.qty.'.$menu['small'], '12')->call('save');
        $first = DB::table('food_recipe_versions')->where('variant_id', $menu['small'])->where('version', 1)->value('id');
        $this->assertSame('0.8', json_decode(DB::table('food_recipe_versions')->where('variant_id', $menu['small'])->where('version', 2)->value('lines'), true)[0]['yield']);
        $editor->call('applyVersion', $menu['small'], $first);
        $this->assertDatabaseHas('food_recipe_versions', ['id' => $first, 'enabled' => true]);

        $other = $this->branch();
        $foreign = $this->menuProduct($other);
        Livewire::test(RecipeEditor::class, ['branchId' => $branch->id])
            ->call('open', $foreign['product']->id)
            ->assertSet('productId', null)
            ->assertSee('chưa có trong thực đơn');

        Livewire::test(RecipeEditor::class, ['branchId' => $other->id])->assertForbidden();
    }

    private function ingredient(string $code, string $name, string $unit): int
    {
        app(FoodInventory::class)->createIngredient(User::factory()->superAdmin()->create(), $code, $name, $unit, true);

        return (int) DB::table('food_ingredients')->where('code', $code)->value('id');
    }

    /** A branch whose small size uses one cup (2.000 ₫ each). @return array{0: Branch, 1: array, 2: User, 3: User, 4: int} */
    private function cupShop(StockControlMode $mode, string $stock): array
    {
        $branch = $this->branch();
        $menu = $this->menuProduct($branch);
        $admin = User::factory()->branchAdmin($branch)->create();
        $staff = User::factory()->staff($branch)->create();
        $inventory = app(FoodInventory::class);
        $cup = $this->ingredient('CUP', 'Ly mang đi', 'cái');
        $inventory->publish($admin, $branch, ProductVariant::query()->findOrFail($menu['small']), [['ingredient_id' => $cup, 'net' => '1', 'yield' => '1']]);
        $inventory->post($admin, $branch, $cup, MovementKind::Receipt, $stock, (string) ((int) $stock * 2000), 'Tồn đầu', 'cups-1');
        $inventory->setMode($admin, $branch, $mode);

        return [$branch, $menu, $admin, $staff, $cup];
    }

    private function smallLine(array $menu, int $quantity): CartLine
    {
        return new CartLine('s', $menu['product']->id, $menu['small'], [$menu['iced']], $quantity);
    }

    private function cashSale(string $key, int $subtotal = 120000): PosSale
    {
        return new PosSale(
            type: OrderType::Takeaway, method: PaymentMethod::Cash, idempotencyKey: $key,
            expectedSubtotal: $subtotal, tendered: Money::of($subtotal),
        );
    }
}
