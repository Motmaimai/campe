<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the public site's locale on every request. Explicit (rather than relying on
 * the boot-time default) so a locale changed by an earlier admin request can never
 * leak into a public page on long-lived workers.
 */
final class UsePublicLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale((string) config('campe.public_locale'));

        return $next($request);
    }
}
