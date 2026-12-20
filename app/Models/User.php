<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\User\Permission;
use App\Enums\User\UserRole;
use App\Services\Notification\EmailService;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * `role` and `is_active` are intentionally not fillable: they change only
 * through BranchStaffService / UserManagementService.
 */
#[Fillable(['name', 'email', 'phone', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasName
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Mirrors the column defaults so new instances are complete before a refresh. */
    protected $attributes = [
        'role' => 'customer',
        'is_active' => true,
    ];

    /** @var list<int>|null */
    private ?array $accessibleBranchIdsCache = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsToMany<Branch, $this> */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class)->withPivot('assigned_by')->withTimestamps();
    }

    /** @return HasMany<Reservation, $this> */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return HasMany<SocialAccount, $this> */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }

    public function hasPermission(Permission $permission): bool
    {
        return $this->is_active && $this->role->hasPermission($permission);
    }

    /**
     * Branch ids this user may operate on. Super Admins are unrestricted and
     * must be handled by callers via isSuperAdmin(); this returns [] for them
     * only when they have no explicit membership.
     *
     * @return list<int>
     */
    public function accessibleBranchIds(): array
    {
        if (! $this->role->isBranchScoped()) {
            return [];
        }

        return $this->accessibleBranchIdsCache ??= $this->branches()
            ->pluck('branches.id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public function canAccessBranch(Branch|int|null $branch): bool
    {
        if ($branch === null || ! $this->is_active) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        $id = $branch instanceof Branch ? $branch->getKey() : $branch;

        return in_array((int) $id, $this->accessibleBranchIds(), true);
    }

    /** The branch a single-branch admin/staff member works at, if any. */
    public function primaryBranch(): ?Branch
    {
        $ids = $this->accessibleBranchIds();

        return $ids === [] ? null : Branch::find($ids[0]);
    }

    public function flushBranchCache(): void
    {
        $this->accessibleBranchIdsCache = null;
        $this->unsetRelation('branches');
    }

    public function canAccessCustomerArea(): bool
    {
        return $this->is_active && $this->role === UserRole::Customer;
    }

    public function canAccessStaffPortal(): bool
    {
        return $this->is_active && $this->role->canAccessStaff()
            && ($this->isSuperAdmin() || $this->accessibleBranchIds() !== []);
    }

    public function areaHomeUrl(): string
    {
        return match (true) {
            $this->canAccessStaffPortal() && $this->role->canAccessAdmin() => url('/admin'),
            $this->canAccessStaffPortal() => route('staff.dashboard'),
            $this->canAccessCustomerArea() => route('account'),
            default => route('home'),
        };
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->is_active || ! $this->role->canAccessAdmin()) {
            return false;
        }

        return $this->isSuperAdmin() || $this->accessibleBranchIds() !== [];
    }

    public function getFilamentName(): string
    {
        return $this->name;
    }

    /** Password-reset link through the editable Vietnamese template (sent at once, link never stored). */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        app(EmailService::class)->sendNow('account.password_reset', $this, [
            'reset_url' => route('password.reset', ['token' => $token, 'email' => $this->email]),
            'reset_expires_minutes' => (string) config('auth.passwords.users.expire', 60),
        ]);
    }
}
