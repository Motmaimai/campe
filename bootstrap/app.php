<?php

declare(strict_types=1);

use App\Exceptions\Domain\DomainException;
use App\Http\Middleware\EnsureStaffPortalAccess;
use App\Http\Middleware\PreventPrivateIndexing;
use App\Http\Middleware\UsePublicLocale;
use App\Models\Branch;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Provider callbacks authenticate with signatures, not CSRF tokens.
        $middleware->preventRequestForgery(except: ['payments/webhooks/*']);
        $middleware->web(append: [UsePublicLocale::class, PreventPrivateIndexing::class]);
        $middleware->alias(['staff' => EnsureStaffPortalAccess::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()?->areaHomeUrl() ?? route('home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['token', 'latitude', 'longitude', 'accuracy', 'swap_code']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Business-rule violations are user-safe; never 500 for them.
        $exceptions->render(function (DomainException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], $e->status());
            }

            return back()->withInput()->withErrors(['domain' => $e->getMessage()]);
        });

        // Staff browsing the public site see the same "Đặt ngay" buttons as
        // guests; instead of a bare 403, send them back with an explanation.
        $exceptions->render(function (AccessDeniedHttpException $e, Request $request) {
            if ($request->expectsJson() || ! $request->routeIs('checkout.stay', 'checkout.order')
                || $request->user()?->canAccessStaffPortal() !== true) {
                return null;
            }

            $branch = $request->route('branch');
            $fallback = $branch instanceof Branch ? route('branches.show', $branch) : route('home');

            return redirect()->back(fallback: $fallback)->withErrors(['domain' => __(
                'Tài khoản nhân viên không đặt chỗ hay gọi món như khách được. Hãy đăng nhập bằng tài khoản khách, hoặc tạo đơn trong khu vực vận hành.'
            )]);
        });

        $exceptions->dontReport([DomainException::class]);
    })->create();
