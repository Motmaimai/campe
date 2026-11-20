<?php

declare(strict_types=1);

namespace App\Http\Controllers\Staff;

use App\Enums\User\Permission;
use App\Http\Controllers\Controller;
use App\Models\RoomHandover;
use App\Models\RoomHandoverItem;
use App\Services\Handover\HandoverPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Private handover files (PDF, evidence photos) — never on the public disk. */
final class HandoverFileController extends Controller
{
    public function pdf(Request $request, RoomHandover $handover): StreamedResponse
    {
        $this->authorizeStaff($request, $handover);

        return $this->download($handover);
    }

    /** The guest who owns the reservation, once the document is signed. */
    public function customerPdf(Request $request, RoomHandover $handover): StreamedResponse
    {
        abort_unless($handover->reservation->user_id === $request->user()->id && $handover->status->isFinal(), 404);

        return $this->download($handover);
    }

    public function photo(Request $request, RoomHandover $handover, int $item, int $index): StreamedResponse
    {
        $this->authorizeStaff($request, $handover);
        $row = RoomHandoverItem::query()->where('room_handover_id', $handover->id)->findOrFail($item);
        $path = ($row->photo_paths ?? [])[$index] ?? abort(404);

        abort_unless(str_starts_with($path, "handovers/{$handover->uuid}/") && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, max-age=600']);
    }

    private function download(RoomHandover $handover): StreamedResponse
    {
        abort_unless($handover->pdf_path && Storage::disk('local')->exists($handover->pdf_path), 404);

        return Storage::disk('local')->download($handover->pdf_path, HandoverPdf::filename($handover), ['Cache-Control' => 'private, no-store']);
    }

    private function authorizeStaff(Request $request, RoomHandover $handover): void
    {
        $user = $request->user();
        abort_unless($user->hasPermission(Permission::ReservationsView) && $user->canAccessBranch($handover->branch_id), 404);
    }
}
