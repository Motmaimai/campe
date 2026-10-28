<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Records sensitive administrative and financial actions. */
final class AuditLogger
{
    public function __construct(private readonly ?Request $request = null) {}

    /** @param array<string, mixed> $properties */
    public function log(
        string $action,
        ?Model $subject = null,
        array $properties = [],
        ?User $actor = null,
        ?int $branchId = null,
    ): AuditLog {
        $actor ??= auth()->user();

        $branchId ??= $subject?->getAttribute('branch_id') ?? ($subject instanceof Branch ? $subject->getKey() : null);

        return AuditLog::create([
            'user_id' => $actor?->getKey(),
            'branch_id' => $branchId,
            'action' => $action,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'properties' => $properties === [] ? null : $properties,
            'ip_address' => $this->request?->ip(),
            'user_agent' => $this->request ? mb_substr((string) $this->request->userAgent(), 0, 255) : null,
        ]);
    }
}
