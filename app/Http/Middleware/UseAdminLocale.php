<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The admin panel's labels are written in English; keep it in one language regardless of the public locale. */
final class UseAdminLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale((string) config('campe.admin_locale', 'en'));

        return $next($request);
    }
}
