<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\ConfigurationError;
use App\Services\SqlScriptRunner;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DbCommandsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'securepc-test-'.bin2hex(random_bytes(4));
        mkdir($this->dir, 0700, true);
        // phpunit.xml đặt DB_DATABASE=:memory: (không phải tên CSDL SQL Server hợp lệ).
        config([
            'database.backup_dir' => $this->dir,
            'database.connections.sqlsrv.database' => 'SecurePC',
        ]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    #[Test]
    public function go_lines_split_batches_and_render_escapes_values(): void
    {
        $sql = "CREATE TABLE a (x int);\nGO\n  go  \nSELECT 1;\nGO\n";
        $this->assertSame(['CREATE TABLE a (x int);', 'SELECT 1;'], SqlScriptRunner::batches($sql));

        $rendered = SqlScriptRunner::render(
            "CREATE LOGIN shop_app WITH PASSWORD = N'{{APP_PASSWORD}}', DEFAULT_DATABASE = [{{DB}}];\nUSE SecurePC;",
            'SecurePC_Test',
            ['APP_PASSWORD' => "p'w"],
        );
        $this->assertStringContainsString("N'p''w'", $rendered);
        $this->assertStringContainsString('[SecurePC_Test]', $rendered);
        $this->assertStringContainsString('USE [SecurePC_Test];', $rendered);
        $this->assertStringNotContainsString('{{', $rendered);
    }

    #[Test]
    public function database_name_with_injection_characters_is_rejected(): void
    {
        $this->expectException(ConfigurationError::class);
        SqlScriptRunner::render('SELECT 1;', 'x]; DROP DATABASE y; --', []);
    }

    #[Test]
    public function secrets_generate_fills_missing_keys_without_printing_them(): void
    {
        $env = $this->dir.'/.env';
        file_put_contents($env, "APP_NAME=SecurePC\nDB_USERNAME=shop_app\n");

        $this->artisan('secrets:generate', ['--env' => $env])
            ->doesntExpectOutputToContain('base64:')
            ->assertExitCode(0);

        $first = $this->parse($env);
        $this->assertSame('SecurePC', $first['APP_NAME']);
        $this->assertStringStartsWith('base64:', $first['APP_KEY']);
        $this->assertSame(32, strlen(base64_decode(substr($first['APP_KEY'], 7), true)));
        $this->assertSame(32, strlen(base64_decode($first['DATA_ENCRYPTION_KEY'], true)));
        $this->assertSame(64, strlen($first['OTP_HMAC_KEY']));
        $this->assertSame(64, strlen($first['MOCK_GATEWAY_SECRET']));

        $this->artisan('secrets:generate', ['--env' => $env])->assertExitCode(0);
        $second = $this->parse($env);
        $this->assertSame($first['DATA_ENCRYPTION_KEY'], $second['DATA_ENCRYPTION_KEY'], 'Khóa đã có không được đổi nếu không --force.');
        $this->assertSame($first['APP_KEY'], $second['APP_KEY']);
    }

    #[Test]
    public function restore_refuses_when_checksum_sidecar_does_not_match(): void
    {
        $backup = $this->dir.'/securepc-test.bak';
        file_put_contents($backup, 'fake backup');
        file_put_contents($backup.'.sha256', str_repeat('0', 64).'  securepc-test.bak'."\n");

        $code = Artisan::call('db:restore', ['file' => 'securepc-test.bak', '--force' => true]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('Checksum SHA-256 không khớp', Artisan::output());
    }

    #[Test]
    public function restore_refuses_when_checksum_sidecar_is_missing(): void
    {
        file_put_contents($this->dir.'/nosidecar.bak', 'fake backup');

        $code = Artisan::call('db:restore', ['file' => 'nosidecar.bak', '--force' => true]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('Thiếu tệp checksum', Artisan::output());
    }

    #[Test]
    public function restore_only_uses_file_name_inside_backup_dir(): void
    {
        $outside = dirname($this->dir).DIRECTORY_SEPARATOR.'securepc-outside-'.bin2hex(random_bytes(3)).'.bak';
        file_put_contents($outside, 'x');
        try {
            $code = Artisan::call('db:restore', ['file' => '../'.basename($outside), '--force' => true]);

            $this->assertSame(1, $code);
            $this->assertStringContainsString('không hợp lệ', Artisan::output());
        } finally {
            @unlink($outside);
        }
    }

    /** @return array<string, string> */
    private function parse(string $path): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\n|\r/', (string) file_get_contents($path)) ?: [] as $line) {
            if (str_contains($line, '=')) {
                [$k, $v] = explode('=', $line, 2);
                $out[$k] = $v;
            }
        }

        return $out;
    }

    #[Test]
    public function backup_is_encrypted_with_server_certificate_when_edition_supports_it(): void
    {
        $sql = \App\Console\Commands\DbBackup::backupSql('SecurePC', '/backups/a.bak', encrypt: true, compress: true);

        $this->assertStringContainsString('CHECKSUM', $sql);
        $this->assertStringContainsString('ENCRYPTION (ALGORITHM = AES_256, SERVER CERTIFICATE = [SecureShopBackupCert])', $sql);
        $this->assertStringContainsString('SecureShopBackupCert', (string) file_get_contents(base_path('database/02_security.sql')));
    }

    #[Test]
    public function express_backup_has_no_compression_or_encryption_clause(): void
    {
        $sql = \App\Console\Commands\DbBackup::backupSql('SecurePC', '/backups/a.bak', encrypt: false, compress: false);

        $this->assertStringNotContainsString('COMPRESSION', $sql);
        $this->assertStringNotContainsString('ENCRYPTION', $sql);
        $this->assertStringContainsString('CHECKSUM', $sql);
    }

    #[Test]
    public function laravel_tables_script_uses_configured_database_and_grants_app_role(): void
    {
        $sql = (string) file_get_contents(base_path('database/06_laravel.sql'));

        $this->assertDoesNotMatchRegularExpression('/^\s*USE\s+SecurePC\s*;/mi', $sql, 'Không ghi cứng tên CSDL');
        $this->assertStringContainsString('USE [{{DB}}];', $sql);
        $rendered = SqlScriptRunner::render($sql, 'ShopProd', []);
        $this->assertStringContainsString('USE [ShopProd];', $rendered);
        foreach (['sessions', 'cache', 'cache_locks'] as $table) {
            $this->assertMatchesRegularExpression('/GRANT SELECT, INSERT, UPDATE, DELETE ON dbo\.'.$table.' TO role_web_app;/', $sql);
        }
    }
}
