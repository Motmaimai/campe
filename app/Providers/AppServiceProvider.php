<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Middleware\EnsureStaffPortalAccess;
use App\Models\AccommodationType;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Branch;
use App\Models\BranchMenuItem;
use App\Models\BranchScene;
use App\Models\Commission;
use App\Models\DestinationSetting;
use App\Models\HeroBanner;
use App\Models\HomepageSetting;
use App\Models\InventoryTemplate;
use App\Models\Invoice;
use App\Models\KpiScorecard;
use App\Models\MenuCategory;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentSetting;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\PromotionRedemption;
use App\Models\ReferralLink;
use App\Models\Reservation;
use App\Models\Review;
use App\Models\RoomHandover;
use App\Models\RoomInspectionIncident;
use App\Models\StaffIncentivePolicy;
use App\Models\StayCharge;
use App\Models\TelegramChannel;
use App\Models\User;
use App\Services\Content\HomepageService;
use App\Services\Content\HomepageSettingsService;
use App\Services\Payment\PaymentSettingsService;
use App\Services\Pos\PosMenuService;
use App\View\Composers\FooterComposer;
use App\View\Composers\StaffLayoutComposer;
use Filament\Forms\Components\Field;
use Filament\Infolists\Components\Entry;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\BaseFilter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One read of payment settings per request (or queued job); reset between Octane requests.
        $this->app->scoped(PaymentSettingsService::class);
    }

    public function boot(): void
    {
        Gate::define('access-customer-area', fn (User $user): bool => $user->canAccessCustomerArea());
        Livewire::addPersistentMiddleware([EnsureStaffPortalAccess::class]);

        // Admin labels Filament derives from field names ("Check in", "Code"…) go through the
        // Vietnamese JSON translations; explicit Vietnamese labels pass through unchanged.
        Column::configureUsing(fn ($column) => $column->translateLabel());
        Field::configureUsing(fn ($field) => $field->translateLabel());
        BaseFilter::configureUsing(fn ($filter) => $filter->translateLabel());
        Entry::configureUsing(fn ($entry) => $entry->translateLabel());

        // The POS menu is cached per branch; any menu, price or availability change invalidates it.
        foreach ([Product::class, ProductVariant::class, ModifierGroup::class, ModifierOption::class, MenuCategory::class, BranchMenuItem::class] as $model) {
            $model::saved(fn () => PosMenuService::flush());
            $model::deleted(fn () => PosMenuService::flush());
        }

        // Homepage mode depends on which branches are public; settings are flushed by their service.
        Branch::saved(fn () => HomepageService::flushBranches());
        Branch::deleted(fn () => HomepageService::flushBranches());
        HomepageSetting::saved(fn () => HomepageSettingsService::flush());

        // Stable morph aliases so class renames never corrupt payments.payable_type.
        Relation::enforceMorphMap([
            'reservation' => Reservation::class,
            'order' => Order::class,
            'branch' => Branch::class,
            'user' => User::class,
            'payment' => Payment::class,
            'review' => Review::class,
            'product' => Product::class,
            'accommodation_type' => AccommodationType::class,
            'branch_menu_item' => BranchMenuItem::class,
            'branch_scene' => BranchScene::class,
            'hero_banner' => HeroBanner::class,
            'homepage_setting' => HomepageSetting::class,
            'destination_setting' => DestinationSetting::class,
            'inventory_template' => InventoryTemplate::class,
            'room_handover' => RoomHandover::class,
            'room_inspection_incident' => RoomInspectionIncident::class,
            'payment_setting' => PaymentSetting::class,
            'invoice' => Invoice::class,
            'stay_charge' => StayCharge::class,
            'telegram_channel' => TelegramChannel::class,
            'referral_link' => ReferralLink::class,
            'commission' => Commission::class,
            'kpi_scorecard' => KpiScorecard::class,
            'staff_incentive_policy' => StaffIncentivePolicy::class,
            'promotion' => Promotion::class,
            'promotion_redemption' => PromotionRedemption::class,
            'article' => Article::class,
            'article_category' => ArticleCategory::class,
        ]);

        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        $this->configureRateLimiting();

        View::composer('components.site.footer', FooterComposer::class);
        View::composer(['components.layouts.staff', 'components.layouts.staff-pos'], StaffLayoutComposer::class);
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(20)->by($request->ip()),
        ]);

        RateLimiter::for('bookings', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('orders', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
    }
}
