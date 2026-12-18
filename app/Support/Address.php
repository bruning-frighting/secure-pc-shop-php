<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Danh mục hành chính VN sau sắp xếp 2025 (port app/address.py). Dữ liệu: public/data/vn-address.json.
 * Máy chủ KIỂM TRA LẠI mã tỉnh và mã phường/xã (phường phải thuộc đúng tỉnh).
 */
final class Address
{
    public const STREET_RE = '/^[0-9A-Za-zÀ-ỹĐđ][0-9A-Za-zÀ-ỹĐđ\s,.\/\-]{4,149}$/u';

    /** Đầu số di động hợp lệ tại Việt Nam. */
    private const MOBILE_RE = '/^0(3[2-9]|5[2689]|7[06-9]|8[1-9]|9\d)\d{7}$/';

    /** @var array{provinces: array<string,string>, wards: array<string,array<string,string>>}|null */
    private static ?array $data = null;

    /** @return array<string,string> mã => tên, có mục đầu '' => placeholder */
    public static function provinceChoices(): array
    {
        return ['' => 'Chọn tỉnh / thành phố'] + self::data()['provinces'];
    }

    /** @return array<string,string> mã => tên, có mục đầu '' => placeholder */
    public static function wardChoices(?string $province): array
    {
        return ['' => 'Chọn phường / xã'] + (self::data()['wards'][$province ?? ''] ?? []);
    }

    public static function provinceName(string $code): string
    {
        return self::data()['provinces'][$code] ?? '';
    }

    public static function wardName(string $province, string $ward): string
    {
        return self::data()['wards'][$province][$ward] ?? '';
    }

    public static function isValid(?string $province, ?string $ward): bool
    {
        return $ward !== null && $ward !== '' && self::wardName((string) $province, $ward) !== '';
    }

    public static function fullAddress(string $street, string $province, string $ward): string
    {
        return trim($street).', '.self::wardName($province, $ward).', '.self::provinceName($province);
    }

    /** Chuẩn hóa SĐT di động về dạng 0xxxxxxxxx. */
    public static function normalizePhone(string $phone): string
    {
        $p = preg_replace('/[\s.\-()]/', '', $phone) ?? '';
        if (str_starts_with($p, '+84')) {
            return '0'.substr($p, 3);
        }
        if (str_starts_with($p, '84') && strlen($p) === 11) {
            return '0'.substr($p, 2);
        }

        return $p;
    }

    public static function isValidMobile(string $phone): bool
    {
        return preg_match(self::MOBILE_RE, self::normalizePhone($phone)) === 1;
    }

    /** @return array{provinces: array<string,string>, wards: array<string,array<string,string>>} */
    private static function data(): array
    {
        if (self::$data !== null) {
            return self::$data;
        }

        $raw = json_decode((string) file_get_contents(public_path('data/vn-address.json')), true, 512, JSON_THROW_ON_ERROR);
        $provinces = [];
        foreach ($raw['provinces'] as [$code, $name]) {
            $provinces[(string) $code] = (string) $name;
        }
        $wards = [];
        foreach ($raw['wards'] as $province => $rows) {
            foreach ($rows as [$code, $name]) {
                $wards[(string) $province][(string) $code] = (string) $name;
            }
        }

        return self::$data = ['provinces' => $provinces, 'wards' => $wards];
    }
}
