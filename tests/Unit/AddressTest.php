<?php

namespace Tests\Unit;

use App\Support\Address;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AddressTest extends TestCase
{
    /**
     * Kết quả lấy từ app/address.py của Flask (tests/Fixtures/flask_compat.json).
     * Data provider chạy trước khi ứng dụng khởi động nên dùng đường dẫn tương đối theo file test.
     */
    public static function flaskPhones(): array
    {
        $fixture = json_decode(
            (string) file_get_contents(dirname(__DIR__, 2).'/tests/Fixtures/flask_compat.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $cases = [];
        foreach ($fixture['normalize_phone'] as $input => $expected) {
            $cases[$input] = [(string) $input, $expected, $fixture['is_valid_mobile'][$input]];
        }

        return $cases;
    }

    #[DataProvider('flaskPhones')]
    public function test_phone_normalization_matches_flask(string $input, string $expected, bool $validMobile): void
    {
        $this->assertSame($expected, Address::normalizePhone($input));
        $this->assertSame($validMobile, Address::isValidMobile($input));
    }

    public function test_province_choices_have_placeholder_first(): void
    {
        $choices = Address::provinceChoices();
        $this->assertSame('', array_key_first($choices));
        $this->assertGreaterThan(10, count($choices));
    }

    public function test_ward_choices_without_province_only_placeholder(): void
    {
        $this->assertSame(['' => 'Chọn phường / xã'], Address::wardChoices(null));
        $this->assertSame(['' => 'Chọn phường / xã'], Address::wardChoices('99999'));
    }

    public function test_ward_must_belong_to_province(): void
    {
        $province = array_key_last(Address::provinceChoices());
        $wards = Address::wardChoices($province);
        $this->assertGreaterThan(1, count($wards));
        $ward = array_key_last($wards);

        $this->assertTrue(Address::isValid($province, $ward));
        $this->assertFalse(Address::isValid('99999', $ward));
        $this->assertFalse(Address::isValid($province, '99999999'));
    }
}
