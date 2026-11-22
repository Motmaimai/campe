<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Branch\BranchStatus;
use App\Enums\Branch\BranchType;
use App\Enums\Experience\SceneStatus;
use App\Enums\Review\ReviewStatus;
use Carbon\CarbonImmutable;
use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

/** `status` is not fillable; it changes only through BranchService. */
#[Fillable([
    'province_id', 'name', 'slug', 'type', 'tagline', 'description', 'address', 'ward',
    'seo_title', 'seo_description', 'seo_image_path', 'seo_noindex',
    'latitude', 'longitude', 'google_maps_url', 'phone', 'email', 'timezone', 'check_in_time', 'check_out_time',
    'cover_image_path', 'reservation_policy', 'cancellation_policy', 'free_cancellation_hours',
    'accepts_reservations', 'accepts_orders', 'offers_site_delivery', 'is_featured', 'sort_order',
])]
class Branch extends Model
{
    public const GOOGLE_MAPS_URL_PATTERN = '~\Ahttps://(?:maps\.app\.goo\.gl/[A-Za-z0-9]+|www\.google\.com/maps/[^\s]*)\z~';

    /** @use HasFactory<BranchFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'draft',
    ];

    protected function casts(): array
    {
        return [
            'seo_noindex' => 'boolean',
            'booking_policy_overrides' => 'array',
            'status' => BranchStatus::class,
            'type' => BranchType::class,
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'accepts_reservations' => 'boolean',
            'accepts_orders' => 'boolean',
            'offers_site_delivery' => 'boolean',
            'is_featured' => 'boolean',
            'free_cancellation_hours' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return BelongsTo<Province, $this> */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    /** @return HasMany<BranchOpeningHour, $this> */
    public function openingHours(): HasMany
    {
        return $this->hasMany(BranchOpeningHour::class)->orderBy('day_of_week');
    }

    /** @return BelongsToMany<Amenity, $this> */
    public function amenities(): BelongsToMany
    {
        return $this->belongsToMany(Amenity::class)->orderBy('name');
    }

    /** @return HasMany<BranchImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(BranchImage::class)->orderBy('sort_order');
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('assigned_by')->withTimestamps();
    }

    /** @return HasMany<AccommodationType, $this> */
    public function accommodationTypes(): HasMany
    {
        return $this->hasMany(AccommodationType::class)->orderBy('sort_order');
    }

    /** @return HasMany<BranchMenuItem, $this> */
    public function menuItems(): HasMany
    {
        return $this->hasMany(BranchMenuItem::class);
    }

    /** @return HasOne<BranchScene, $this> */
    public function scene(): HasOne
    {
        return $this->hasOne(BranchScene::class);
    }

    /** @return HasMany<Reservation, $this> */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return HasMany<Review, $this> */
    public function publishedReviews(): HasMany
    {
        return $this->hasMany(Review::class)->where('status', ReviewStatus::Published)->latest('published_at');
    }

    public function scopePubliclyVisible(Builder $query): void
    {
        $query->whereIn('status', BranchStatus::publicCases());
    }

    public function scopeForUserScope(Builder $query, User $user): void
    {
        if (! $user->isSuperAdmin()) {
            $query->whereIn('branches.id', $user->accessibleBranchIds());
        }
    }

    public function hasPublishedScene(): bool
    {
        return $this->relationLoaded('scene')
            ? $this->scene?->status === SceneStatus::Published
            : $this->scene()->where('status', SceneStatus::Published)->exists();
    }

    public function coverUrl(): ?string
    {
        return $this->cover_image_path ? Storage::disk('public')->url($this->cover_image_path) : null;
    }

    public function seoImageUrl(): ?string
    {
        return $this->seo_image_path ? Storage::disk('public')->url($this->seo_image_path) : $this->coverUrl();
    }

    /** Opening hours for the branch's current weekday (uses the loaded relation). */
    public function hoursToday(): ?BranchOpeningHour
    {
        $weekday = CarbonImmutable::now($this->timezone)->dayOfWeek;

        return $this->openingHours->firstWhere('day_of_week', $weekday);
    }

    public function directionsUrl(): ?string
    {
        if ($this->google_maps_url && preg_match(self::GOOGLE_MAPS_URL_PATTERN, $this->google_maps_url)) {
            return $this->google_maps_url;
        }

        if ($this->latitude === null || $this->longitude === null) {
            return null;
        }

        return 'https://www.google.com/maps/dir/?api=1&destination='.$this->latitude.','.$this->longitude;
    }

    public function isBookable(): bool
    {
        return $this->status->acceptsBusiness() && $this->accepts_reservations;
    }

    public function isOrderable(): bool
    {
        return $this->status->acceptsBusiness() && $this->accepts_orders;
    }

    /**
     * Today's calendar date at the branch — the basis for business-date rules.
     * Returned as a timezone-free date (midnight in the app timezone) so it compares
     * correctly with DATE columns such as check_in.
     */
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::now($this->timezone)->format('Y-m-d'));
    }

    /** UTC instant range covering the branch's current business day, for timestamp queries. */
    public function todayUtcRange(): array
    {
        $start = CarbonImmutable::now($this->timezone)->startOfDay();

        return [$start->utc(), $start->addDay()->utc()];
    }
}
