<?php

declare(strict_types=1);

namespace App\Services\Promotion;

use App\Enums\Promotion\DiscountType;
use App\Enums\Promotion\PromotionChannel;
use App\Enums\Promotion\RedemptionStatus;
use App\Enums\User\Permission;
use App\Exceptions\Domain\InvalidAssignment;
use App\Models\AccommodationType;
use App\Models\MenuCategory;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Admin side of promotions: create / edit / pause / delete, with branch
 * authorization re-checked here (Filament forms are not trusted). Usage
 * counters are never editable; only PromotionService changes them.
 */
final class PromotionManager
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function create(User $actor, array $data): Promotion
    {
        $attributes = $this->validated($actor, $data, null);

        return DB::transaction(function () use ($actor, $attributes): Promotion {
            $promotion = new Promotion;
            $promotion->forceFill($attributes + ['created_by' => $actor->id, 'used_count' => 0])->save();
            $this->audit->log('promotion.created', $promotion, $this->auditSummary($promotion), $actor);

            return $promotion;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(User $actor, Promotion $promotion, array $data): Promotion
    {
        $this->authorizeRecord($actor, $promotion);
        $attributes = $this->validated($actor, $data, $promotion);

        return DB::transaction(function () use ($actor, $promotion, $attributes): Promotion {
            $promotion = Promotion::query()->lockForUpdate()->findOrFail($promotion->id);
            $promotion->forceFill($attributes);
            $changed = array_keys($promotion->getDirty());
            $promotion->save();

            if ($changed !== []) {
                $this->audit->log('promotion.updated', $promotion, ['fields' => $changed] + $this->auditSummary($promotion), $actor);
            }

            return $promotion;
        });
    }

    public function setActive(User $actor, Promotion $promotion, bool $active): Promotion
    {
        $this->authorizeRecord($actor, $promotion);
        $promotion->forceFill(['is_active' => $active])->save();
        $this->audit->log($active ? 'promotion.resumed' : 'promotion.paused', $promotion, ['name' => $promotion->name], $actor);

        return $promotion;
    }

    /** Only a promotion that was never used can be deleted; used ones are paused instead (the report keeps them). */
    public function delete(User $actor, Promotion $promotion): void
    {
        $this->authorizeRecord($actor, $promotion);

        if ($promotion->redemptions()->exists()) {
            throw new InvalidAssignment('Khuyến mãi đã có lượt dùng nên không thể xóa. Hãy tạm dừng để giữ báo cáo.');
        }

        $this->audit->log('promotion.deleted', $promotion, $this->auditSummary($promotion), $actor);
        $promotion->delete();
    }

    public function canManage(User $actor, Promotion $promotion): bool
    {
        if (! $actor->hasPermission(Permission::PromotionsManage)) {
            return false;
        }

        return $promotion->branch_id === null ? $actor->isSuperAdmin() : $actor->canAccessBranch($promotion->branch_id);
    }

    /** @return array{uses: int, released: int, discount: Money, sales: Money} */
    public function usageSummary(Promotion $promotion): array
    {
        $applied = $promotion->redemptions()->where('status', RedemptionStatus::Applied);

        return [
            'uses' => (clone $applied)->count(),
            'released' => $promotion->redemptions()->where('status', RedemptionStatus::Released)->count(),
            'discount' => Money::of((string) ((clone $applied)->sum('amount') ?: '0')),
            'sales' => Money::of((string) ((clone $applied)->sum('subtotal') ?: '0')),
        ];
    }

    /** @return array<string, mixed> */
    private function auditSummary(Promotion $promotion): array
    {
        return [
            'name' => $promotion->name,
            'code' => $promotion->code,
            'branch_id' => $promotion->branch_id,
            'benefit' => $promotion->benefitLabel(),
            'channels' => $promotion->channels,
            'usage_limit' => $promotion->usage_limit,
            'per_customer_limit' => $promotion->per_customer_limit,
            'active' => $promotion->is_active,
        ];
    }

    private function authorizeRecord(User $actor, Promotion $promotion): void
    {
        if (! $this->canManage($actor, $promotion)) {
            throw new AuthorizationException('Bạn không có quyền quản lý khuyến mãi này.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(User $actor, array $data, ?Promotion $existing): array
    {
        if (! $actor->hasPermission(Permission::PromotionsManage)) {
            throw new AuthorizationException('Bạn không có quyền quản lý khuyến mãi.');
        }

        $branchId = filled($data['branch_id'] ?? null) ? (int) $data['branch_id'] : null;
        if ($branchId === null && ! $actor->isSuperAdmin()) {
            throw new AuthorizationException('Chỉ Quản trị hệ thống tạo được khuyến mãi toàn hệ thống.');
        }
        if ($branchId !== null && ! $actor->canAccessBranch($branchId)) {
            throw new AuthorizationException('Bạn không quản lý chi nhánh này.');
        }

        $type = $data['discount_type'] instanceof DiscountType ? $data['discount_type'] : DiscountType::tryFrom((string) ($data['discount_type'] ?? ''));
        if ($type === null) {
            throw new InvalidAssignment('Chọn kiểu giảm giá.');
        }

        $value = $this->money($data['discount_value'] ?? null) ?? throw new InvalidAssignment('Nhập mức giảm.');
        if (! $value->greaterThan(Money::zero())) {
            throw new InvalidAssignment('Mức giảm phải lớn hơn 0.');
        }
        if ($type === DiscountType::Percent && $value->greaterThan(Money::of(100))) {
            throw new InvalidAssignment('Giảm theo % không vượt quá 100%.');
        }

        $channels = array_values(array_unique(array_map(
            fn ($c): string => ($c instanceof PromotionChannel ? $c : PromotionChannel::from((string) $c))->value,
            (array) ($data['channels'] ?? []),
        )));
        if ($channels === []) {
            throw new InvalidAssignment('Chọn ít nhất một loại đơn được áp dụng.');
        }

        $code = PromotionService::normalizeCode($data['code'] ?? null);
        if ($code !== null) {
            if (! preg_match('/^[A-Z0-9_-]{3,32}$/', $code)) {
                throw new InvalidAssignment('Mã chỉ gồm chữ, số, "-" hoặc "_", dài 3–32 ký tự.');
            }
            if (Promotion::query()->where('code', $code)->when($existing, fn ($q) => $q->whereKeyNot($existing->id))->exists()) {
                throw new InvalidAssignment("Mã {$code} đã được dùng cho khuyến mãi khác.");
            }
        }

        $startsAt = filled($data['starts_at'] ?? null) ? now()->parse($data['starts_at']) : null;
        $endsAt = filled($data['ends_at'] ?? null) ? now()->parse($data['ends_at']) : null;
        if ($startsAt !== null && $endsAt !== null && ! $endsAt->gt($startsAt)) {
            throw new InvalidAssignment('Thời điểm kết thúc phải sau thời điểm bắt đầu.');
        }

        $usageLimit = filled($data['usage_limit'] ?? null) ? max(1, (int) $data['usage_limit']) : null;
        if ($existing !== null && $usageLimit !== null && $usageLimit < $existing->used_count) {
            throw new InvalidAssignment("Đã có {$existing->used_count} lượt dùng; giới hạn không thể thấp hơn.");
        }

        return [
            'branch_id' => $branchId,
            'name' => mb_substr(trim((string) ($data['name'] ?? '')), 0, 120) ?: throw new InvalidAssignment('Nhập tên khuyến mãi.'),
            'description' => filled($data['description'] ?? null) ? mb_substr(trim((string) $data['description']), 0, 500) : null,
            'code' => $code,
            'discount_type' => $type,
            'discount_value' => $value->toDecimal(),
            'max_discount' => $type === DiscountType::Percent ? $this->money($data['max_discount'] ?? null)?->toDecimal() : null,
            'min_subtotal' => $this->money($data['min_subtotal'] ?? null)?->toDecimal(),
            'channels' => $channels,
            'accommodation_type_ids' => $this->ids($data['accommodation_type_ids'] ?? [], AccommodationType::class, $branchId, $actor),
            'menu_category_ids' => $this->ids($data['menu_category_ids'] ?? [], MenuCategory::class, null, $actor),
            'product_ids' => $this->ids($data['product_ids'] ?? [], Product::class, $branchId, $actor, nullableBranch: true),
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'usage_limit' => $usageLimit,
            'per_customer_limit' => filled($data['per_customer_limit'] ?? null) ? max(1, (int) $data['per_customer_limit']) : null,
            'is_stackable' => (bool) ($data['is_stackable'] ?? false),
            'priority' => max(-100, min(100, (int) ($data['priority'] ?? 0))),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }

    private function money(mixed $value): ?Money
    {
        if ($value === null || $value === '') {
            return null;
        }

        $clean = str_replace([',', ' '], '', (string) $value);

        return preg_match('/^\d+(\.\d{1,2})?$/', $clean) ? Money::of($clean) : throw new InvalidAssignment('Số tiền không hợp lệ.');
    }

    /**
     * Target ids must exist and, for a branch promotion, belong to that branch
     * (products may also be shared catalogue items with no branch).
     *
     * @param  class-string<Model>  $model
     * @return ?list<int>
     */
    private function ids(mixed $ids, string $model, ?int $branchId, User $actor, bool $nullableBranch = false): ?array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter((array) $ids, fn ($id) => is_numeric($id)))));
        if ($ids === []) {
            return null;
        }

        $query = $model::query()->whereKey($ids);
        if ($branchId !== null && $model !== MenuCategory::class) {
            $query->where(fn ($q) => $nullableBranch ? $q->whereNull('branch_id')->orWhere('branch_id', $branchId) : $q->where('branch_id', $branchId));
        }

        if ($query->count() !== count($ids)) {
            throw new InvalidAssignment('Có hạng phòng / danh mục / món không thuộc phạm vi của khuyến mãi.');
        }

        sort($ids);

        return $ids;
    }
}
