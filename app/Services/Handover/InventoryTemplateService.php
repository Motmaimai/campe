<?php

declare(strict_types=1);

namespace App\Services\Handover;

use App\Enums\Handover\ItemCondition;
use App\Enums\User\Permission;
use App\Exceptions\Domain\InvalidAssignment;
use App\Models\AccommodationType;
use App\Models\AccommodationUnit;
use App\Models\InventoryTemplate;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\BranchScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Inventory templates (what to inspect at handover). Editing a template never
 * changes handovers already made: those keep their own snapshot.
 */
final class InventoryTemplateService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function create(User $actor, array $data): InventoryTemplate
    {
        return $this->save($actor, new InventoryTemplate, $data);
    }

    /** @param array<string, mixed> $data */
    public function update(User $actor, InventoryTemplate $template, array $data): InventoryTemplate
    {
        $this->authorize($actor, $template->branch_id);

        return $this->save($actor, $template, $data);
    }

    public function delete(User $actor, InventoryTemplate $template): void
    {
        $this->authorize($actor, $template->branch_id);
        $this->audit->log('inventory_template.deleted', $template, ['name' => $template->name], $actor);
        $template->delete();
    }

    /** @param array<string, mixed> $data */
    private function save(User $actor, InventoryTemplate $template, array $data): InventoryTemplate
    {
        // Never trust a submitted branch: resolve against the actor's scope.
        $branch = BranchScope::resolve($actor, $data['branch_id'] ?? $template->branch_id);
        $this->authorize($actor, $branch->id);

        $typeId = isset($data['accommodation_type_id']) ? (int) $data['accommodation_type_id'] : null;
        $unitId = ! empty($data['accommodation_unit_id']) ? (int) $data['accommodation_unit_id'] : null;

        if ($typeId === null || ! AccommodationType::query()->whereKey($typeId)->where('branch_id', $branch->id)->exists()) {
            throw new InvalidAssignment('Chọn loại chỗ ở thuộc chi nhánh này.');
        }

        if ($unitId !== null && ! AccommodationUnit::query()->whereKey($unitId)->where('accommodation_type_id', $typeId)->exists()) {
            throw new InvalidAssignment('Chỗ cụ thể phải thuộc loại chỗ ở đã chọn.');
        }

        $items = array_values(array_filter((array) ($data['items'] ?? []), fn ($i) => filled($i['name'] ?? null)));
        if ($items === []) {
            throw new InvalidAssignment('Mẫu cần ít nhất một tài sản.');
        }

        return DB::transaction(function () use ($actor, $template, $data, $branch, $typeId, $unitId, $items): InventoryTemplate {
            $creating = ! $template->exists;
            $template->fill([
                'branch_id' => $branch->id,
                'accommodation_type_id' => $typeId,
                'accommodation_unit_id' => $unitId,
                'name' => mb_substr(trim((string) ($data['name'] ?? '')), 0, 120) ?: 'Mẫu kiểm kê',
                'terms' => filled($data['terms'] ?? null) ? trim((string) $data['terms']) : null,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
            $template->created_by ??= $actor->id;
            $template->save();

            $template->items()->delete();
            foreach ($items as $i => $item) {
                $template->items()->create([
                    'name' => mb_substr(trim((string) $item['name']), 0, 120),
                    'category' => filled($item['category'] ?? null) ? mb_substr(trim((string) $item['category']), 0, 60) : null,
                    'standard_quantity' => max(0, min(999, (int) ($item['standard_quantity'] ?? 1))),
                    'unit' => mb_substr(trim((string) ($item['unit'] ?? 'cái')), 0, 20) ?: 'cái',
                    'expected_condition' => self::condition($item['expected_condition'] ?? null),
                    'is_required' => (bool) ($item['is_required'] ?? true),
                    'notes' => filled($item['notes'] ?? null) ? mb_substr(trim((string) $item['notes']), 0, 255) : null,
                    'reference_image_path' => $item['reference_image_path'] ?? null,
                    'sort_order' => $i,
                ]);
            }

            $this->audit->log($creating ? 'inventory_template.created' : 'inventory_template.updated', $template, ['items' => count($items)], $actor);

            return $template;
        });
    }

    /** Filament enum selects hand over the enum itself; plain arrays/forms send its value. */
    private static function condition(mixed $value): ItemCondition
    {
        return $value instanceof ItemCondition ? $value : (ItemCondition::tryFrom(is_scalar($value) ? (string) $value : '') ?? ItemCondition::Good);
    }

    private function authorize(User $actor, int $branchId): void
    {
        if (! $actor->hasPermission(Permission::InventoryManage) || ! $actor->canAccessBranch($branchId)) {
            throw new AuthorizationException('Bạn không có quyền quản lý mẫu kiểm kê của chi nhánh này.');
        }
    }
}
