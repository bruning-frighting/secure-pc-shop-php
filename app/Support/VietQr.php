<?php

declare(strict_types=1);

namespace App\Support;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;

/**
 * Mã VietQr (EMVCo / NAPAS 247) cho chuyển khoản. Tạo hoàn toàn trên máy chủ, không gọi dịch vụ ngoài.
 */
final class VietQr
{
    public static function payload(string $bankBin, string $accountNo, int $amount, string $message): string
    {
        $beneficiary = self::tlv('00', $bankBin).self::tlv('01', $accountNo);
        $merchant = self::tlv('00', 'A000000727').self::tlv('01', $beneficiary).self::tlv('02', 'QRIBFTTA');
        $data = self::tlv('00', '01')
            .self::tlv('01', '12')
            .self::tlv('38', $merchant)
            .self::tlv('53', '704')
            .self::tlv('54', (string) $amount)
            .self::tlv('58', 'VN')
            .self::tlv('62', self::tlv('08', mb_substr($message, 0, 50)))
            .'6304';

        return $data.self::crc16($data);
    }

    public static function pngDataUri(string $text, int $size = 240): string
    {
        $result = (new Builder(
            writer: new PngWriter(),
            data: $text,
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: $size,
            margin: 10,
        ))->build();

        return $result->getDataUri();
    }

    private static function tlv(string $tag, string $value): string
    {
        return $tag.sprintf('%02d', mb_strlen($value)).$value;
    }

    private static function crc16(string $data): string
    {
        $crc = 0xFFFF;
        foreach (unpack('C*', $data) as $b) {
            $crc ^= $b << 8;
            for ($i = 0; $i < 8; $i++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return sprintf('%04X', $crc);
    }
}
