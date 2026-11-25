<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\Analytics\WebsiteTracking;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class AnalyticsController extends Controller
{
    public function consent(Request $request, WebsiteTracking $tracking): Response
    {
        abort_unless(config('campe.analytics.enabled'), 404);
        $data = $request->validate(['allowed' => 'required|boolean']);
        if ($data['allowed']) {
            $request->session()->put('analytics.consent', true);
        } else {
            $tracking->withdraw($request->session());
        }
        $request->session()->put('analytics.consent_prompt_until', now()->addHour()->timestamp);

        return response()->noContent();
    }

    public function events(Request $request, WebsiteTracking $tracking): Response
    {
        abort_unless(config('campe.analytics.enabled'), 404);
        abort_if(strlen($request->getContent()) > 8192, 413);
        if (! $request->session()->get('analytics.consent')
            || preg_match('/bot|crawler|spider|headless/i', (string) $request->userAgent())) {
            return response()->noContent();
        }

        $data = $request->validate([
            'events' => 'required|array|min:1|max:15',
            'events.*' => 'required|array:id,name,path',
            'events.*.id' => 'required|uuid',
            'events.*.name' => ['required', Rule::in(WebsiteTracking::CLIENT_EVENTS)],
            'events.*.path' => ['required', 'string', 'max:180', 'regex:~^/[a-z0-9/-]*$~D'],
            'source' => 'required|in:direct,organic,social,referral,paid_search,paid_social,email,other',
            'device' => 'required|in:mobile,tablet,desktop',
            'campaign' => ['nullable', 'string', 'max:60', 'regex:/^(?!.*[0-9]{7})[a-z0-9_-]+$/D'],
        ]);
        $tracking->collect($request->session(), $data['events'], $data['source'], $data['campaign'] ?? null, $data['device']);

        return response()->noContent();
    }
}
