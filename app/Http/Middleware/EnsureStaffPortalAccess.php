<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate for /staff: active Super Admin, Branch Admin or Branch Staff with at
 * least one branch. Each screen still checks its own permission and branch.
 */
final class EnsureStaffPortalAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        abort_unless(
            $user !== null && $user->is_active && $user->role->canAccessStaff()
                && ($user->isSuperAdmin() || $user->accessibleBranchIds() !== []),
            403,
        );

        return $next($request);
    }
}
