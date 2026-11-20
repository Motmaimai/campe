<?php

declare(strict_types=1);

namespace App\Services\Handover;

use App\Models\RoomHandover;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/** Renders the signed handover document (A4, Vietnamese font, private images embedded). */
final class HandoverPdf
{
    public function render(RoomHandover $handover): string
    {
        $disk = Storage::disk('local');
        $embed = fn (?string $path): ?string => $path && $disk->exists($path)
            ? 'data:'.($disk->mimeType($path) ?: 'image/png').';base64,'.base64_encode((string) $disk->get($path))
            : null;

        return Pdf::loadView('pdf.handover', [
            'handover' => $handover,
            'reservation' => $handover->reservation,
            'tz' => $handover->reservation->branch->timezone,
            'signatureImage' => fn ($signature) => $embed($signature?->signature_path),
            'photo' => $embed,
        ])
            ->setPaper('a4')
            ->setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false, 'dpi' => 120])
            ->output();
    }

    public static function filename(RoomHandover $handover): string
    {
        return 'BienBan-'.($handover->type->value === 'check_in' ? 'NhanPhong' : 'TraPhong').'-'.$handover->reservation->code.'.pdf';
    }
}
