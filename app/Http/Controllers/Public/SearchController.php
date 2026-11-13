<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Enums\Accommodation\AccommodationKind;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Province;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Homepage search bar target. Validates the query and redirects to the most
 * specific page: a branch's availability, a province, or all destinations.
 * Availability itself is computed on those pages, never here.
 */
final class SearchController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'destination' => ['nullable', 'string', 'max:160', 'regex:/^[pb]:[a-z0-9-]+$/'],
            'check_in' => ['nullable', 'date_format:Y-m-d'],
            'check_out' => ['nullable', 'date_format:Y-m-d'],
            'guests' => ['nullable', 'integer', 'between:1,20'],
            'stay' => ['nullable', Rule::enum(AccommodationKind::class)],
        ]);

        $query = $this->stayQuery($data);
        $destination = (string) ($data['destination'] ?? '');

        if (str_starts_with($destination, 'b:')) {
            $branch = Branch::query()->publiclyVisible()->where('slug', substr($destination, 2))->first();

            if ($branch !== null) {
                return redirect()->route('branches.rooms', ['branch' => $branch, ...$query]);
            }
        }

        if (str_starts_with($destination, 'p:')) {
            $province = Province::query()->where('slug', substr($destination, 2))->first();

            if ($province !== null) {
                return redirect()->route('destinations.province', ['province' => $province, ...$query]);
            }
        }

        return redirect()->route('destinations.index', $query);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string|int>
     */
    private function stayQuery(array $data): array
    {
        $query = [];

        if (! empty($data['check_in'])) {
            $in = CarbonImmutable::parse($data['check_in']);
            $out = ! empty($data['check_out']) ? CarbonImmutable::parse($data['check_out']) : null;

            // A missing or inverted check-out becomes a one-night stay; the rooms page validates the rest.
            if ($out === null || $out->lte($in)) {
                $out = $in->addDay();
            }

            $query['check_in'] = $in->toDateString();
            $query['check_out'] = $out->toDateString();
        }

        if (! empty($data['guests'])) {
            $query['guests'] = (int) $data['guests'];
        }

        if (! empty($data['stay'])) {
            $query['stay'] = (string) $data['stay'];
        }

        return $query;
    }
}
