<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConfigurationError;
use App\Exceptions\DecryptionFailed;

/**
 * Mã hóa trường nhạy cảm AES-256-GCM, tương thích định dạng Flask: 'v1:' . base64(nonce12 . ct . tag16), AAD 'secure-pc-shop'.
 */
final class FieldCrypto
{
    private const CIPHER = 'aes-256-gcm';

    private const AAD = 'secure-pc-shop';

    public static function encrypt(?string $plain): ?string
    {
        if ($plain === null || $plain === '') {
            return null;
        }

        $nonce = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($plain, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $nonce, $tag, self::AAD, 16);
        if ($ct === false) {
            throw new ConfigurationError('Không mã hóa được dữ liệu.');
        }

        return 'v1:'.base64_encode($nonce.$ct.$tag);
    }

    /** Ném DecryptionFailed khi dữ liệu sai định dạng hoặc bị sửa (N4). */
    public static function decrypt(?string $stored): ?string
    {
        if ($stored === null || $stored === '') {
            return null;
        }
        if (! str_starts_with($stored, 'v1:')) {
            throw new DecryptionFailed();
        }

        $raw = base64_decode(substr($stored, 3), true);
        if ($raw === false || strlen($raw) < 28) {
            throw new DecryptionFailed();
        }

        $plain = openssl_decrypt(
            substr($raw, 12, -16),
            self::CIPHER,
            self::key(),
            OPENSSL_RAW_DATA,
            substr($raw, 0, 12),
            substr($raw, -16),
            self::AAD,
        );
        if ($plain === false) {
            throw new DecryptionFailed();
        }

        return $plain;
    }

    /** HMAC-SHA256 hex của SĐT đã chuẩn hóa; khóa = sha256("phone|" . khóa mã hóa), giống Flask. */
    public static function phoneHash(string $normalizedPhone): string
    {
        $key = hash('sha256', 'phone|'.self::key(), true);

        return hash_hmac('sha256', $normalizedPhone, $key);
    }

    private static function key(): string
    {
        $raw = base64_decode((string) config('security.data_encryption_key'), true);
        if ($raw === false || strlen($raw) !== 32) {
            throw new ConfigurationError('DATA_ENCRYPTION_KEY phải là 32 byte (base64).');
        }

        return $raw;
    }
}
