<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Geography\ProvinceType;
use App\Enums\Geography\Region;
use App\Models\Province;
use App\Services\Branch\ProvinceService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Vietnam's 34 provincial-level administrative units in effect from 1 July 2025
 * (Resolution 202/2025/QH15), with codes from Decision 19/2025/QĐ-TTg, Appendix I.
 * Idempotent: keyed by the official code, safe to re-run in production.
 * Verify against the official gazette before relying on it for legal purposes.
 */
final class ProvinceSeeder extends Seeder
{
    /** code => [name, type, region] */
    private const PROVINCES = [
        '01' => ['Hà Nội', ProvinceType::Municipality, Region::North],
        '04' => ['Cao Bằng', ProvinceType::Province, Region::North],
        '08' => ['Tuyên Quang', ProvinceType::Province, Region::North],
        '11' => ['Điện Biên', ProvinceType::Province, Region::North],
        '12' => ['Lai Châu', ProvinceType::Province, Region::North],
        '14' => ['Sơn La', ProvinceType::Province, Region::North],
        '15' => ['Lào Cai', ProvinceType::Province, Region::North],
        '19' => ['Thái Nguyên', ProvinceType::Province, Region::North],
        '20' => ['Lạng Sơn', ProvinceType::Province, Region::North],
        '22' => ['Quảng Ninh', ProvinceType::Province, Region::North],
        '24' => ['Bắc Ninh', ProvinceType::Province, Region::North],
        '25' => ['Phú Thọ', ProvinceType::Province, Region::North],
        '31' => ['Hải Phòng', ProvinceType::Municipality, Region::North],
        '33' => ['Hưng Yên', ProvinceType::Province, Region::North],
        '37' => ['Ninh Bình', ProvinceType::Province, Region::North],
        '38' => ['Thanh Hóa', ProvinceType::Province, Region::Central],
        '40' => ['Nghệ An', ProvinceType::Province, Region::Central],
        '42' => ['Hà Tĩnh', ProvinceType::Province, Region::Central],
        '44' => ['Quảng Trị', ProvinceType::Province, Region::Central],
        '46' => ['Huế', ProvinceType::Municipality, Region::Central],
        '48' => ['Đà Nẵng', ProvinceType::Municipality, Region::Central],
        '51' => ['Quảng Ngãi', ProvinceType::Province, Region::Central],
        '52' => ['Gia Lai', ProvinceType::Province, Region::Central],
        '56' => ['Khánh Hòa', ProvinceType::Province, Region::Central],
        '66' => ['Đắk Lắk', ProvinceType::Province, Region::Central],
        '68' => ['Lâm Đồng', ProvinceType::Province, Region::Central],
        '75' => ['Đồng Nai', ProvinceType::Province, Region::South],
        '79' => ['Hồ Chí Minh', ProvinceType::Municipality, Region::South],
        '80' => ['Tây Ninh', ProvinceType::Province, Region::South],
        '82' => ['Đồng Tháp', ProvinceType::Province, Region::South],
        '86' => ['Vĩnh Long', ProvinceType::Province, Region::South],
        '91' => ['An Giang', ProvinceType::Province, Region::South],
        '92' => ['Cần Thơ', ProvinceType::Municipality, Region::South],
        '96' => ['Cà Mau', ProvinceType::Province, Region::South],
    ];

    public function run(): void
    {
        $order = 0;

        foreach (self::PROVINCES as $code => [$name, $type, $region]) {
            Province::query()->updateOrCreate(
                ['code' => (string) $code],
                ['name' => $name, 'slug' => Str::slug($name), 'type' => $type, 'region' => $region, 'sort_order' => $order++],
            );
        }

        app(ProvinceService::class)->flush();
    }
}
