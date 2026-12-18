<?php

namespace Tests\Unit;

use App\Exceptions\DecryptionFailed;
use App\Services\FieldCrypto;
use Tests\TestCase;

class FieldCryptoTest extends TestCase
{
    public function test_round_trip_and_null_passthrough(): void
    {
        $cipher = FieldCrypto::encrypt('0912345678');
        $this->assertStringStartsWith('v1:', $cipher);
        $this->assertStringNotContainsString('0912345678', $cipher);
        $this->assertSame('0912345678', FieldCrypto::decrypt($cipher));

        $this->assertNull(FieldCrypto::encrypt(null));
        $this->assertNull(FieldCrypto::decrypt(null));
    }

    public function test_nonce_is_random_per_encryption(): void
    {
        $this->assertNotSame(FieldCrypto::encrypt('abc'), FieldCrypto::encrypt('abc'));
    }

    public function test_tampered_ciphertext_fails_closed(): void
    {
        $cipher = FieldCrypto::encrypt('0912345678');
        $raw = base64_decode(substr($cipher, 3), true);
        $raw[strlen($raw) - 1] = $raw[strlen($raw) - 1] ^ "\x01";
        $tampered = 'v1:'.base64_encode($raw);

        $this->expectException(DecryptionFailed::class);
        FieldCrypto::decrypt($tampered);
    }

    public function test_phone_hash_is_deterministic_and_not_plain(): void
    {
        $hash = FieldCrypto::phoneHash('0912345678');
        $this->assertSame($hash, FieldCrypto::phoneHash('0912345678'));
        $this->assertNotSame('0912345678', $hash);
        $this->assertNotSame($hash, FieldCrypto::phoneHash('0912345679'));
    }
}
