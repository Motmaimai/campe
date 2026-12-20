<?php

declare(strict_types=1);

namespace App\Enums\User;

/**
 * Capabilities checked by policies. Role → permission mapping lives in
 * UserRole::permissions(). Branch scope is checked separately.
 *
 * @see docs/SECURITY_AND_PERMISSIONS.md
 */
enum Permission: string
{
    case BranchesManage = 'branches.manage';
    case BranchesUpdate = 'branches.update';
    case ScenesManage = 'scenes.manage';
    case UsersManage = 'users.manage';
    case StaffManage = 'staff.manage';
    /** Rate and finalize staff KPI, configure KPI weights and commission rules, approve and pay referral commissions. */
    case StaffPerformanceManage = 'staff_performance.manage';
    case MasterDataManage = 'master_data.manage';
    case CatalogManage = 'catalog.manage';
    case MenuManage = 'menu.manage';
    case AccommodationManage = 'accommodation.manage';
    case ReservationsView = 'reservations.view';
    case ReservationsManage = 'reservations.manage';
    case BookingPoliciesManage = 'booking_policies.manage';
    case ReservationsCheckIn = 'reservations.check_in';
    case OrdersView = 'orders.view';
    case OrdersProcess = 'orders.process';
    case QrLocationsManage = 'qr_locations.manage';
    case PaymentsView = 'payments.view';
    case SepayTransactionsView = 'sepay_transactions.view';
    case PaymentsRecordOffline = 'payments.record_offline';
    /** Ring up counter sales at the branch POS and take cash for them. */
    case PosOperate = 'pos.operate';
    /** Collect at the desk: a stay's payment (cash with change, or transfer + screenshot) and confirm a pending POS transfer with its screenshot. Audited; never above what is owed. */
    case PaymentsCollectDesk = 'payments.collect_desk';
    /** Give a discount on a POS sale (reason required, audited). */
    case PosDiscount = 'pos.discount';
    /** Create and run promotions / discount codes for one's branches (platform-wide ones: Super Admin) and see their usage report. */
    case PromotionsManage = 'promotions.manage';
    /** Write and publish news / journal articles (platform content). */
    case ArticlesManage = 'articles.manage';
    /** Manage room inventory templates (what is checked at handover) and their approved terms. */
    case InventoryManage = 'inventory.manage';
    case FoodInventoryManage = 'food_inventory.manage';
    /** Resolve handover incidents and disputes: approve a charge, close without charge, complete without the guest. */
    case HandoverResolve = 'handover.resolve';
    case RefundsCreate = 'refunds.create';
    case ReviewsModerate = 'reviews.moderate';
    case ReportsBranch = 'reports.branch';
    case AnalyticsView = 'website_analytics.view';
    case ReportsGlobal = 'reports.global';
    case AuditView = 'audit.view';
    case SettingsManage = 'settings.manage';
}
