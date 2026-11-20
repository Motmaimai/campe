<?php

declare(strict_types=1);

namespace App\Enums\Handover;

use Filament\Support\Contracts\HasLabel;

/** How the signer was identified when signing (stored as evidence beside the drawn signature). */
enum SignatureMethod: string implements HasLabel
{
    /** On the staff device at the counter; staff confirmed the guest's identity document. */
    case InPerson = 'in_person';
    /** Expiring single-use link (QR) opened on the guest's own phone. */
    case SigningLink = 'signing_link';
    /** Staff member signed while logged in with their own account. */
    case StaffAccount = 'staff_account';

    public function getLabel(): string
    {
        return match ($this) {
            self::InPerson => 'Tại quầy, nhân viên đối chiếu giấy tờ',
            self::SigningLink => 'Liên kết ký có thời hạn (QR)',
            self::StaffAccount => 'Tài khoản nhân viên',
        };
    }
}
