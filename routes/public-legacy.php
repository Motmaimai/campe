<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

foreach ([
    '/search' => 'search',
    '/destinations' => 'destinations.index',
    '/destinations/{province}' => 'destinations.province',
    '/branches/{branch}' => 'branches.show',
    '/branches/{branch}/rooms' => 'branches.rooms',
    '/branches/{branch}/menu' => 'branches.menu',
    '/branches/{branch}/experience' => 'branches.experience',
    '/policies' => 'policies',
] as $path => $routeName) {
    Route::get($path, static fn (Request $request) => redirect()->to(
        url()->query(route($routeName, $request->route()->parameters()), $request->query()),
        301,
    ));
}
