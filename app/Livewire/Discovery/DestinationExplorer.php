<?php

declare(strict_types=1);

namespace App\Livewire\Discovery;

use App\Data\BranchSearchCriteria;
use App\Enums\Accommodation\AccommodationKind;
use App\Models\Amenity;
use App\Models\Branch;
use App\Models\Province;
use App\Services\Branch\BranchService;
use App\Services\Branch\ProvinceService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Destination search results: province + dates in the top bar, faceted filters
 * (stay types, price band, amenities) in the sidebar, sort and list/map views.
 * All state lives in the URL so results are shareable and survive refresh.
 */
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

    /**
     * Selected stay types. Untyped on purpose: older links (and the homepage
     * shortcuts) send a single "?stay=dome" string, newer ones an array.
     *
     * @var list<string>|string
     */
    #[Url(as: 'stay', except: [])]
    public $kinds = [];

    #[Url(as: 'price', except: '')]
    public string $priceBand = '';

    #[Url(except: BranchSearchCriteria::SORT_RECOMMENDED)]
    public string $sort = BranchSearchCriteria::SORT_RECOMMENDED;

    #[Url(except: 'list')]
    public string $view = 'list';

    /** Stay dates carried into "see availability" links (validated on the rooms page). */
    #[Url(as: 'check_in', except: '')]
    public string $checkIn = '';

    #[Url(as: 'check_out', except: '')]
    public string $checkOut = '';

    #[Url(except: 2)]
    public int $guests = 2;

    public bool $showAllAmenities = false;

    public function mount(?Province $province = null): void
    {
        if ($province !== null && $this->provinceSlug === '') {
            $this->provinceSlug = $province->slug;
        }

        $this->kinds = $this->selectedKindValues();
    }

    public function updated(string $property): void
    {
        if (! in_array($property, ['view', 'showAllAmenities', 'checkIn', 'checkOut', 'guests'], true)) {
            $this->resetPage();
        }
    }

    public function toggleKind(string $value): void
    {
        $current = $this->selectedKindValues();
        $this->kinds = in_array($value, $current, true)
            ? array_values(array_diff($current, [$value]))
            : array_values(array_filter([...$current, AccommodationKind::tryFrom($value)?->value]));
        $this->resetPage();
    }

    public function toggleAmenity(int $id): void
    {
        $this->amenityIds = in_array($id, $this->amenityIds, true)
            ? array_values(array_diff($this->amenityIds, [$id]))
            : [...$this->amenityIds, $id];
        $this->resetPage();
    }

    public function setPrice(string $band): void
    {
        $this->priceBand = $this->priceBand === $band || ! isset(BranchSearchCriteria::PRICE_BANDS[$band]) ? '' : $band;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'amenityIds', 'kinds', 'priceBand']);
        $this->resetPage();
    }

    public function clearDates(): void
    {
        $this->reset(['checkIn', 'checkOut']);
    }

    /** @return list<string> */
    private function selectedKindValues(): array
    {
        $raw = is_array($this->kinds) ? $this->kinds : [(string) $this->kinds];

        return array_values(array_unique(array_filter(array_map(
            fn ($v) => AccommodationKind::tryFrom((string) $v)?->value,
            $raw,
        ))));
    }

    /** @return array<string, string|int> */
    private function stayQuery(): array
    {
        $valid = fn (string $d): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1;

        if (! $valid($this->checkIn) || ! $valid($this->checkOut) || $this->checkOut <= $this->checkIn) {
            return [];
        }

        return ['check_in' => $this->checkIn, 'check_out' => $this->checkOut, 'guests' => max(1, min($this->guests, 20))];
    }

    public static function priceLabel(string $band): string
    {
        [$min, $max] = BranchSearchCriteria::PRICE_BANDS[$band];
        // Short Vietnamese amounts: 500.000 → "500 nghìn", 1.500.000 → "1,5 triệu".
        $fmt = fn (int $v): string => $v >= 1000000
            ? rtrim(rtrim(number_format($v / 1000000, 1, ',', '.'), '0'), ',').' '.__('triệu')
            : number_format($v / 1000, 0, ',', '.').' '.__('nghìn');

        return match (true) {
            $min === null => __('Dưới :max', ['max' => $fmt($max)]),
            $max === null => __('Trên :min', ['min' => $fmt($min)]),
            default => $fmt($min).' – '.$fmt($max),
        };
    }

    public function render(BranchService $branches, ProvinceService $provinces): View
    {
        $allProvinces = $provinces->withPublicBranchCounts();
        $province = $allProvinces->firstWhere('slug', $this->provinceSlug);
        $kindValues = $this->selectedKindValues();
        $this->sort = in_array($this->sort, BranchSearchCriteria::sorts(), true) ? $this->sort : BranchSearchCriteria::SORT_RECOMMENDED;
        $this->view = $this->view === 'map' ? 'map' : 'list';
        $priceBand = isset(BranchSearchCriteria::PRICE_BANDS[$this->priceBand]) ? $this->priceBand : null;
        $amenityIds = array_values(array_filter(array_map('intval', $this->amenityIds)));

        $criteria = new BranchSearchCriteria(
            provinceId: $province?->id,
            search: trim(mb_substr($this->search, 0, 80)) ?: null,
            amenityIds: $amenityIds,
            kinds: array_map(fn (string $v) => AccommodationKind::from($v), $kindValues),
            priceBand: $priceBand,
            sort: $this->sort,
        );

        $results = $branches->search($criteria, $this->view === 'map' ? 50 : 10);
        $facets = $branches->facets($criteria);
        $amenities = Amenity::query()->forBranches()->whereIn('id', array_keys($facets['amenities']))->orderBy('name')->get(['id', 'name']);

        $chips = [];
        foreach ($kindValues as $value) {
            $chips[] = ['label' => __(AccommodationKind::from($value)->getLabel()), 'action' => "toggleKind('{$value}')"];
        }
        if ($priceBand) {
            $chips[] = ['label' => self::priceLabel($priceBand), 'action' => "setPrice('{$priceBand}')"];
        }
        foreach ($amenities->whereIn('id', $amenityIds) as $amenity) {
            $chips[] = ['label' => $amenity->name, 'action' => "toggleAmenity({$amenity->id})"];
        }
        if ($criteria->search) {
            $chips[] = ['label' => '“'.$criteria->search.'”', 'action' => "\$set('search', '')"];
        }

        return view('livewire.discovery.destination-explorer', [
            'province' => $province,
            'provinceOptions' => [
                ['value' => '', 'label' => __('Toàn quốc'), 'hint' => __(':count điểm đến', ['count' => $allProvinces->sum('public_branches_count')])],
                ...$allProvinces->filter(fn (Province $p) => $p->public_branches_count > 0)
                    ->map(fn (Province $p) => ['value' => $p->slug, 'label' => $p->name, 'group' => __($p->region->getLabel()), 'hint' => __(':count điểm đến', ['count' => $p->public_branches_count])])
                    ->values()->all(),
            ],
            'sortOptions' => [
                ['value' => BranchSearchCriteria::SORT_RECOMMENDED, 'label' => __('Phù hợp nhất')],
                ['value' => BranchSearchCriteria::SORT_PRICE_ASC, 'label' => __('Giá thấp đến cao')],
                ['value' => BranchSearchCriteria::SORT_PRICE_DESC, 'label' => __('Giá cao đến thấp')],
                ['value' => BranchSearchCriteria::SORT_NAME, 'label' => __('Tên A – Z')],
            ],
            'kindValues' => $kindValues,
            'priceBand' => $priceBand,
            'amenities' => $amenities,
            'facets' => $facets,
            'results' => $results,
            'chips' => $chips,
            'filterCount' => count($chips),
            'stayQuery' => $this->stayQuery(),
            'minDate' => now((string) config('campe.display_timezone'))->toDateString(),
            'markers' => $results->getCollection()
                ->filter(fn (Branch $b) => $b->latitude !== null && $b->longitude !== null)
                ->map(fn (Branch $b) => [
                    'lat' => (float) $b->latitude, 'lng' => (float) $b->longitude,
                    'title' => $b->name, 'subtitle' => $b->province->name.($b->from_price ? ' · '.__('từ').' '.format_money($b->from_price) : ''),
                    'url' => route('branches.show', $b),
                ])->values()->all(),
        ]);
    }
}
