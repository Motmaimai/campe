<?php

declare(strict_types=1);

namespace App\Support;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use InvalidArgumentException;

/**
 * Builds NAPAS VietQR payloads (EMVCo merchant-presented QR, "QRIBFTTA" =
 * transfer to a bank account). Any Vietnamese banking app can scan it and
 * pre-fills the account, amount and transfer content.
 *
 * Layout: 00 version · 01 initiation (11 static, 12 with amount) · 38 merchant
 * account (GUID A000000727 + bank BIN + account + service) · 53 currency 704 ·
 * 54 amount · 58 country · 62/08 purpose · 63 CRC-16/CCITT-FALSE.
 */
final class VietQr
{
    public const GUID = 'A000000727';

    public const SERVICE_ACCOUNT = 'QRIBFTTA';

    /** NAPAS bank identification numbers of common Vietnamese banks. */
    public const BANKS = [
        '970436' => 'Vietcombank',
        '970415' => 'VietinBank',
        '970418' => 'BIDV',
        '970405' => 'Agribank',
        '970407' => 'Techcombank',
        '970422' => 'MB Bank',
        '970416' => 'ACB',
        '970432' => 'VPBank',
        '970423' => 'TPBank',
        '970403' => 'Sacombank',
        '970441' => 'VIB',
        '970443' => 'SHB',
        '970437' => 'HDBank',
        '970448' => 'OCB',
        '970426' => 'MSB',
        '970431' => 'Eximbank',
        '970440' => 'SeABank',
        '970449' => 'LPBank',
        '970428' => 'Nam A Bank',
        '970429' => 'SCB',
    ];

    public static function bankName(string $bin): ?string
    {
        return self::BANKS[$bin] ?? null;
    }

    /**
     * @param  int|null  $amount  whole VND (VND has no minor unit); null for a static QR
     * @param  string|null  $purpose  transfer content; ASCII letters, digits and spaces only
     */
    public static function payload(string $bankBin, string $accountNumber, ?int $amount = null, ?string $purpose = null): string
    {
        if (! preg_match('/^\d{6}$/', $bankBin)) {
            throw new InvalidArgumentException('Bank BIN must be 6 digits.');
        }

        if (! preg_match('/^[A-Za-z0-9]{1,19}$/', $accountNumber)) {
            throw new InvalidArgumentException('Account number must be 1-19 letters or digits.');
        }

        if ($amount !== null && ($amount <= 0 || $amount > 9_999_999_999_999)) {
            throw new InvalidArgumentException('Amount must be a positive whole number.');
        }

        if ($purpose !== null && ! preg_match('/^[A-Za-z0-9 ]{1,25}$/', $purpose)) {
            throw new InvalidArgumentException('Transfer content must be 1-25 ASCII letters, digits or spaces.');
        }

        $beneficiary = self::field('00', $bankBin).self::field('01', $accountNumber);
        $merchant = self::field('00', self::GUID).self::field('01', $beneficiary).self::field('02', self::SERVICE_ACCOUNT);

        $content = self::field('00', '01')
            .self::field('01', $amount === null ? '11' : '12')
            .self::field('38', $merchant)
            .self::field('53', '704')
            .($amount === null ? '' : self::field('54', (string) $amount))
            .self::field('58', 'VN')
            .($purpose === null ? '' : self::field('62', self::field('08', $purpose)));

        $content .= '6304';

        return $content.self::crc16($content);
    }

    /** Inline SVG markup of a QR code (no external service sees the payload). */
    public static function svg(string $payload, string $cssClass = 'vietqr-code'): string
    {
        $options = new QROptions([
            'outputType' => QROutputInterface::MARKUP_SVG,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
            'drawLightModules' => false,
            'connectPaths' => true,
            'svgAddXmlHeader' => false,
            'cssClass' => $cssClass,
        ]);

        return (new QRCode($options))->render($payload);
    }

    /** CRC-16/CCITT-FALSE (poly 0x1021, init 0xFFFF), 4 uppercase hex digits. */
    public static function crc16(string $data): string
    {
        $crc = 0xFFFF;

        for ($i = 0, $n = strlen($data); $i < $n; $i++) {
            $crc ^= ord($data[$i]) << 8;

            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return sprintf('%04X', $crc);
    }

    private static function field(string $id, string $value): string
    {
        $length = strlen($value);

        if ($length > 99) {
            throw new InvalidArgumentException("Field {$id} is too long.");
        }

        return $id.sprintf('%02d', $length).$value;
    }
}
