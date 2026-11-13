<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\VietQr;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VietQrTest extends TestCase
{
    // Reference vectors from the vietnam-qr-pay library (ACB 970416, account 257678859).
    public function test_static_payload_matches_reference_vector(): void
    {
        $this->assertSame(
            '00020101021138530010A0000007270123000697041601092576788590208QRIBFTTA53037045802VN6304AE9F',
            VietQr::payload('970416', '257678859'),
        );
    }

    public function test_dynamic_payload_with_amount_and_purpose_matches_reference_vector(): void
    {
        $this->assertSame(
            '00020101021238530010A0000007270123000697041601092576788590208QRIBFTTA53037045405100005802VN62150811Chuyen tien630453E6',
            VietQr::payload('970416', '257678859', 10000, 'Chuyen tien'),
        );
    }

    public function test_crc_is_ccitt_false(): void
    {
        $this->assertSame('29B1', VietQr::crc16('123456789'));
    }

    public function test_svg_contains_a_qr_drawing(): void
    {
        $svg = VietQr::svg(VietQr::payload('970436', '0123456789', 45000, 'CPAYABCDEFGHIJ'));

        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringContainsString('<path', $svg);
    }

    /** @return array<string, array{string, string, ?int, ?string}> */
    public static function invalidInputs(): array
    {
        return [
            'short BIN' => ['97041', '257678859', null, null],
            'account with symbols' => ['970416', '2576-78859', null, null],
            'zero amount' => ['970416', '257678859', 0, null],
            'diacritics in purpose' => ['970416', '257678859', 1000, 'Chuyển tiền'],
            'purpose too long' => ['970416', '257678859', 1000, str_repeat('A', 26)],
        ];
    }

    #[DataProvider('invalidInputs')]
    public function test_rejects_invalid_input(string $bin, string $account, ?int $amount, ?string $purpose): void
    {
        $this->expectException(InvalidArgumentException::class);
        VietQr::payload($bin, $account, $amount, $purpose);
    }
}
