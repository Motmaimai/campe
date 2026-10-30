<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Province;
use Illuminate\View\View;

final class DestinationController extends Controller
{
    public function index(): View
    {
        return view('public.destinations', ['province' => null]);
    }

    public function province(Province $province): View
    {
        return view('public.destinations', ['province' => $province]);
    }
}
