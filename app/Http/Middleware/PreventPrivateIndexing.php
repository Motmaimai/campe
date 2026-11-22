<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PreventPrivateIndexing
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! app()->isProduction() || config('campe.demo_mode') || $request->is(
            'admin', 'admin/*', 'staff', 'staff/*', 'account', 'account/*', 'checkout/*',
            'reservations', 'reservations/*', 'orders', 'orders/*', 'payments/*', 'invoices/*',
            'handover/*', 'service-qr/*', 'quet-ma/*', 'login', 'register', 'forgot-password', 'reset-password/*',
        )) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
