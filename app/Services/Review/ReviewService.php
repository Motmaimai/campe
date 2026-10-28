<?php

declare(strict_types=1);

namespace App\Services\Review;

use App\Enums\Reservation\ReservationStatus;
use App\Enums\Review\ReviewStatus;
use App\Enums\User\Permission;
use App\Exceptions\Domain\InvalidStateTransition;
use App\Models\Reservation;
use App\Models\Review;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;

/** Only guests with a completed stay can review; reviews publish after moderation. */
final class ReviewService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function canReview(User $user, Reservation $reservation): bool
    {
        return $reservation->user_id === $user->id
            && $reservation->status === ReservationStatus::CheckedOut
            && ! $reservation->review()->exists();
    }

    public function submit(User $user, Reservation $reservation, int $rating, ?string $title, string $body): Review
    {
        if ($reservation->user_id !== $user->id) {
            throw new AuthorizationException('You may only review your own stays.');
        }

        if (! $this->canReview($user, $reservation)) {
            throw new InvalidStateTransition('You can review a stay once after checking out.');
        }

        $review = new Review;
        $review->forceFill([
            'branch_id' => $reservation->branch_id,
            'user_id' => $user->id,
            'reservation_id' => $reservation->id,
            'rating' => max(1, min(5, $rating)),
            'title' => $title,
            'body' => $body,
            'status' => ReviewStatus::Pending,
        ])->save();

        return $review;
    }

    public function moderate(User $actor, Review $review, ReviewStatus $status): Review
    {
        if (! $actor->hasPermission(Permission::ReviewsModerate) || ! $actor->canAccessBranch($review->branch_id)) {
            throw new AuthorizationException('You may not moderate reviews for this branch.');
        }

        $review->forceFill([
            'status' => $status,
            'published_at' => $status === ReviewStatus::Published ? ($review->published_at ?? now()) : null,
            'moderated_by' => $actor->id,
        ])->save();

        $this->audit->log('review.moderated', $review, ['status' => $status->value], $actor);

        return $review;
    }
}
