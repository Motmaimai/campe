<?php

declare(strict_types=1);

namespace App\Livewire\Discovery;

use App\Data\BranchSearchCriteria;
use App\Enums\Accommodation\AccommodationKind;
use App\Models\Amenity;
use App\Models\Province;
use App\Services\Branch\BranchService;
use App\Services\Branch\ProvinceService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Province-based discovery with search and facility filters; state lives in the URL. */
final class DestinationExplorer extends Component
{
    use WithPagination;

    #[Url(as: 'province', except: '')]
    public string $provinceSlug = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** @var list<int> */
    #[Url(as: 'amenities', except: [])]
    public array $amenityIds = [];

    #[Url(as: 'stay', except: '')]
    public string $kind = '';

    /** Stay dates carried from the search bar into "see availability" links (validated on the rooms page). */
    #[Url(as: 'check_in', except: '')]
    public string $checkIn = '';

    #[Url(as: 'check_out', except: '')]
    public string $checkOut = '';

    #[Url(except: 2)]
    public int $guests = 2;

    public function mount(?Province $province = null): void
    {
        if ($province !== null) {
            $this->provinceSlug = $province->slug;
        }
    }

    public function updated(string $property): void
    {
        $this->resetPage();
    }

    public function toggleAmenity(int $id): void
    {
        $this->amenityIds = in_array($id, $this->amenityIds, true)
            ? array_values(array_diff($this->amenityIds, [$id]))
            : [...$this->amenityIds, $id];
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'amenityIds', 'kind', 'checkIn', 'checkOut']);
        $this->resetPage();
    }

    /** @return array<string, string|int> */
    private function stayQuery(): array
    {
        $valid = fn (string $d): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1;

        if (! $valid($this->checkIn) || ! $valid($this->checkOut)) {
            return [];
        }

        return ['check_in' => $this->checkIn, 'check_out' => $this->checkOut, 'guests' => max(1, min($this->guests, 20))];
    }

    public function render(BranchService $branches, ProvinceService $provinces): View
    {
        $allProvinces = $provinces->withPublicBranchCounts();
        $province = $allProvinces->firstWhere('slug', $this->provinceSlug);
        $kind = AccommodationKind::tryFrom($this->kind);

        $results = $branches->search(new BranchSearchCriteria(
            provinceId: $province?->id,
            search: trim(mb_substr($this->search, 0, 80)) ?: null,
            amenityIds: array_values(array_filter(array_map('intval', $this->amenityIds))),
            accommodationKind: $kind,
        ));

        return view('livewire.discovery.destination-explorer', [
            'province' => $province,
            'provincesByRegion' => $allProvinces->filter(fn (Province $p) => $p->public_branches_count > 0)->groupBy(fn (Province $p) => $p->region->getLabel()),
            'amenities' => Amenity::query()->forBranches()->whereHas('branches')->orderBy('name')->get(['id', 'name']),
            'kindOptions' => [
                ['value' => '', 'label' => __('Tất cả loại chỗ ở')],
                ...array_map(fn (AccommodationKind $k) => ['value' => $k->value, 'label' => __($k->getLabel())], AccommodationKind::cases()),
            ],
            'stayQuery' => $this->stayQuery(),
            'minDate' => now((string) config('campe.display_timezone'))->toDateString(),
            'results' => $results,
            'markers' => $results->getCollection()
                ->filter(fn ($b) => $b->latitude !== null && $b->longitude !== null)
                ->map(fn ($b) => [
                    'lat' => (float) $b->latitude, 'lng' => (float) $b->longitude,
                    'title' => $b->name, 'subtitle' => $b->province->name, 'url' => route('branches.show', $b),
                ])->values()->all(),
            'hasFilters' => $this->search !== '' || $this->amenityIds !== [] || $kind !== null,
        ]);
    }
}
