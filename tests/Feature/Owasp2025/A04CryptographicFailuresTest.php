<?php

namespace Tests\Feature\Owasp2025;

use App\Exceptions\ConfigurationError;
use App\Exceptions\DecryptionFailed;
use App\Services\FieldCrypto;
use App\Services\Otp;
use App\Services\Passwords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Auth\CreatesAuthUsers;
use Tests\TestCase;

/**
 * OWASP Top 10:2025 A04 — Cryptographic Failures.
 *
 * Fixture sinh từ mã Flask gốc (argon2-cffi, cryptography AESGCM, HMAC phone_hash) với khóa cố định
 * 0123456789abcdef0123456789abcdef. Các giá trị này phải giải mã/xác minh được bằng bản PHP:
 * chứng minh dữ liệu cũ tương thích và thuật toán không đổi.
 */
class A04CryptographicFailuresTest extends TestCase
{
    use CreatesAuthUsers;
    use RefreshDatabase;

    private const FLASK_KEY_B64 = 'MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY=';
    private const FLASK_PHONE = '0912345678';
    private const FLASK_CIPHER = 'v1:AAECAwQFBgcICQoLHdyKTuos55qf5AVBbBn5PiUfJTeim9f2kEo=';
    private const FLASK_PHONE_HASH = 'beeef5501394ea2ad744a4637f7e4587a3efa20eafea4e0118d1b48cb02e4771';
    private const FLASK_PASSWORD = 'MatKhau!2025xyz';
    private const FLASK_PASSWORD_HASH = '$argon2id$v=19$m=65536,t=3,p=2$i5O4NblciaUEK+CFQn50wA$Kx4wuePiOx5lVxx5xsJ5y3bUDuoZ1E2+2UNr+NCLhPg';

    protected function setUp(): void
    {
        parent::setUp();
        config(['security.data_encryption_key' => self::FLASK_KEY_B64]);
    }

    public function test_new_password_hashes_use_argon2id_with_required_cost(): void
    {
        $hash = Passwords::hash('MatKhauMoi!2025');

        $this->assertStringStartsWith('$argon2id$v=19$m=65536,t=3,p=2$', $hash);
        $this->assertTrue(Passwords::verify('MatKhauMoi!2025', $hash));
        $this->assertFalse(Passwords::verify('sai-mat-khau', $hash));
    }

    public function test_password_hash_created_by_flask_still_verifies(): void
    {
        $this->assertTrue(Passwords::verify(self::FLASK_PASSWORD, self::FLASK_PASSWORD_HASH));
        $this->assertFalse(Passwords::verify('MatKhau!2025xy', self::FLASK_PASSWORD_HASH));
        $this->assertFalse(Passwords::verify(self::FLASK_PASSWORD, null));
    }

    public function test_flask_field_ciphertext_decrypts_in_php(): void
    {
        $this->assertSame(self::FLASK_PHONE, FieldCrypto::decrypt(self::FLASK_CIPHER));
    }

    public function test_field_encryption_uses_random_nonce_and_round_trips(): void
    {
        $a = FieldCrypto::encrypt('0987654321');
        $b = FieldCrypto::encrypt('0987654321');

        $this->assertStringStartsWith('v1:', $a);
        $this->assertNotSame($a, $b, 'Cùng plaintext phải cho ciphertext khác nhau (nonce ngẫu nhiên)');
        $this->assertSame('0987654321', FieldCrypto::decrypt($a));
    }

    public function test_tampered_ciphertext_fails_closed(): void
    {
        $raw = base64_decode(substr(self::FLASK_CIPHER, 3), true);
        $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 0x01);
        $tampered = 'v1:'.base64_encode($raw);

        $this->expectException(DecryptionFailed::class);
        FieldCrypto::decrypt($tampered);
    }

    public function test_wrong_length_data_key_is_refused(): void
    {
        config(['security.data_encryption_key' => base64_encode(str_repeat('k', 16))]);

        $this->expectException(ConfigurationError::class);
        FieldCrypto::encrypt('0912345678');
    }

    public function test_phone_hash_matches_flask_hmac(): void
    {
        $this->assertSame(self::FLASK_PHONE_HASH, FieldCrypto::phoneHash(self::FLASK_PHONE));
    }

    public function test_otp_is_bound_to_purpose_and_user(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $this->useArrayMailer();

        $otpId = Otp::issue('login_2fa', 'email', $user->email, $user->id);
        $code = $this->lastOtpCode();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        $this->assertFalse(Otp::verify($otpId, $code, 'reset', $user->id), 'Mã đăng nhập không được dùng cho mục đích khác');
        $this->assertFalse(Otp::verify($otpId, $code, 'login_2fa', $other->id), 'Mã của người này không được dùng cho người khác');
        $this->assertTrue(Otp::verify($otpId, $code, 'login_2fa', $user->id));
    }

    public function test_secret_comparisons_use_constant_time_hash_equals(): void
    {
        $this->assertStringContainsString('hash_equals(', (string) file_get_contents(base_path('app/Services/Otp.php')));
    }

    public function test_no_weak_hash_or_insecure_random_in_application_code(): void
    {
        $pattern = '/(?<![\w>])(md5|sha1|crypt|rand|mt_rand|mt_srand|uniqid)\s*\(/';
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app')));
        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            $this->assertDoesNotMatchRegularExpression($pattern, $code, $file->getPathname().' dùng hàm băm/ngẫu nhiên yếu');
        }
    }

    public function test_otp_key_is_separate_from_app_key(): void
    {
        $otp = (string) file_get_contents(base_path('app/Services/Otp.php'));

        $this->assertStringNotContainsString("config('app.key')", $otp);
        $this->assertStringContainsString("config('security.otp_hmac_key')", $otp);
    }

    public function test_database_connection_requires_encryption_and_certificate_validation(): void
    {
        $sqlsrv = config('database.connections.sqlsrv');

        $this->assertSame('yes', $sqlsrv['encrypt']);
        $this->assertSame('false', $sqlsrv['trust_server_certificate']);
    }

    private function serviceBlock(string $compose, string $name): string
    {
        preg_match('/^  '.preg_quote($name, '/').":\s*\n(.*?)(?=^  \w+:\s*$|^\S)/ms", $compose, $m);

        return $m[1] ?? '';
    }

    public function test_compose_enforces_tls_to_sql_server_with_mounted_ca(): void
    {
        $compose = (string) file_get_contents(base_path('docker-compose.yml'));
        $app = $this->serviceBlock($compose, 'app');

        $this->assertStringContainsString('DB_ENCRYPT: "yes"', $app);
        $this->assertStringContainsString('DB_TRUST_SERVER_CERT: "false"', $app);
        $this->assertStringContainsString('./deploy/mssql/certs/ca.crt:/run/secrets/mssql-ca.pem:ro', $app);

        $this->assertStringContainsString('network.forceencryption 1', $compose);
        $this->assertStringContainsString('network.tlscert', $compose);
    }

    public function test_sql_server_key_material_is_not_mounted_into_app(): void
    {
        $compose = (string) file_get_contents(base_path('docker-compose.yml'));
        foreach (['app', 'setup'] as $service) {
            $block = $this->serviceBlock($compose, $service);
            $this->assertStringNotContainsString('ca.key', $block);
            $this->assertStringNotContainsString('server.key', $block, "$service không được mount khóa riêng SQL Server");
        }
    }
}
