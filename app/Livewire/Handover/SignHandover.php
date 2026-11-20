<?php

declare(strict_types=1);

namespace App\Livewire\Handover;

use App\Enums\Handover\HandoverStatus;
use App\Enums\Handover\SignerRole;
use App\Enums\User\Permission;
use App\Exceptions\Domain\DomainException;
use App\Models\RoomHandover;
use App\Models\User;
use App\Services\Handover\HandoverService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Guest-facing handover review and signature. Two entry points:
 * - /staff/handovers/{uuid}/customer: on the staff device, staff vouch for the guest's identity;
 * - /handover/{uuid}/sign?token=…: signed, expiring, single-use link on the guest's phone.
 * The token is re-validated on every request (Livewire updates bypass route middleware).
 */
#[Layout('components.layouts.display', ['title' => 'Biên bản bàn giao'])]
final class SignHandover extends Component
{
    #[Locked]
    public int $handoverId;

    #[Locked]
    public ?string $token = null;

    #[Locked]
    public bool $inPerson = false;

    public string $name = '';

    public bool $identityChecked = false;

    public string $comment = '';

    public bool $done = false;

    public ?string $failure = null;

    /** $mode comes only from the staff route's defaults (never from the query string). */
    public function mount(RoomHandover $handover, HandoverService $svc, ?string $mode = null): void
    {
        $this->handoverId = $handover->id;
        $this->inPerson = $mode === 'in_person';

        if ($this->inPerson) {
            $user = auth()->user();
            abort_unless($user instanceof User && $user->hasPermission(Permission::ReservationsCheckIn) && $user->canAccessBranch($handover->branch_id), 404);
        } else {
            $this->token = (string) request()->query('token', '');
            abort_unless($svc->tokenIsValid($handover, $this->token), 403, 'Liên kết ký đã hết hạn hoặc đã được sử dụng.');
        }

        $this->name = (string) $handover->reservation->guest_name;
    }

    public function sign(string $dataUrl, HandoverService $svc): void
    {
        $this->attempt(function () use ($dataUrl, $svc): void {
            $handover = $this->handover();
            $svc->signAsCustomer(
                $handover, $dataUrl, $this->name,
                staff: $this->inPerson ? auth()->user() : null,
                identityChecked: $this->identityChecked,
                token: $this->inPerson ? null : $this->token,
                context: ['ip' => request()->ip(), 'agent' => request()->userAgent()],
            );
            $this->done = true;
        });
    }

    public function disagree(HandoverService $svc): void
    {
        $this->attempt(function () use ($svc): void {
            $svc->recordRefusal($this->handover(), $this->comment, $this->inPerson ? auth()->user() : null, $this->inPerson ? null : $this->token);
            $this->done = true;
        });
    }

    public function render(HandoverService $svc): View
    {
        $handover = $this->handover()->load(['items', 'incidents', 'signatures', 'reservation.branch:id,name,address', 'reservation.accommodationType:id,name']);

        // Link mode: once used, expired or superseded, show nothing but the outcome.
        $live = $this->inPerson || $svc->tokenIsValid($handover, $this->token);

        return view('livewire.handover.sign-handover', [
            'handover' => $handover,
            'r' => $handover->reservation,
            'live' => $live && $handover->status === HandoverStatus::AwaitingSignatures && $handover->signatureFor(SignerRole::Customer) === null,
            'checkout' => $handover->type->value === 'check_out',
            'groups' => $handover->items->groupBy(fn ($i) => $i->unit_name ?? 'Chỗ ở'),
        ]);
    }

    private function attempt(\Closure $action): void
    {
        $this->failure = null;

        try {
            $action();
        } catch (DomainException|AuthorizationException $e) {
            $this->failure = __($e->getMessage());
        }
    }

    private function handover(): RoomHandover
    {
        $handover = RoomHandover::query()->findOrFail($this->handoverId);

        if ($this->inPerson) {
            abort_unless(auth()->user()?->canAccessBranch($handover->branch_id), 404);
        }

        return $handover;
    }
}
