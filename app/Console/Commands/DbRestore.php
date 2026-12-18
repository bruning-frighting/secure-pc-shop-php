<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\ConfigurationError;
use App\Services\SqlScriptRunner;
use Illuminate\Console\Command;

/**
 * Khôi phục CSDL từ DB_BACKUP_DIR. Từ chối nếu thiếu sidecar .sha256 hoặc checksum không khớp.
 * Chỉ nhận tên tệp trong DB_BACKUP_DIR (chống path traversal).
 */
final class DbRestore extends Command
{
    protected $signature = 'db:restore
        {file : Tên tệp .bak trong DB_BACKUP_DIR}
        {--database= : Tên CSDL đích (mặc định: DB_DATABASE)}
        {--force : Bỏ qua xác nhận}';

    protected $description = 'Khôi phục CSDL SQL Server từ bản sao lưu đã xác minh SHA-256';

    public function handle(): int
    {
        try {
            $database = (string) ($this->option('database') ?: config('database.connections.sqlsrv.database'));
            SqlScriptRunner::assertIdentifier($database);

            $path = $this->resolveBackup((string) $this->argument('file'));
            $this->verifyChecksum($path);

            if (! $this->option('force') && ! $this->confirm("Ghi đè CSDL [{$database}] bằng bản sao lưu này?", false)) {
                $this->warn('Đã hủy.');

                return self::FAILURE;
            }

            SqlScriptRunner::run(
                "IF DB_ID(N'{$database}') IS NOT NULL ALTER DATABASE [{$database}] SET SINGLE_USER WITH ROLLBACK IMMEDIATE;"
            );
            SqlScriptRunner::run(
                "RESTORE DATABASE [{$database}] FROM DISK = N'".SqlScriptRunner::literal($path)."' WITH REPLACE, CHECKSUM, STATS = 10;"
            );
            SqlScriptRunner::run("ALTER DATABASE [{$database}] SET MULTI_USER;");

            $this->info("Đã khôi phục CSDL [{$database}] từ ".basename($path));

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('db:restore thất bại: '.$e->getMessage());

            return self::FAILURE;
        }
    }

    /** Chỉ lấy tên tệp, phải nằm trực tiếp trong DB_BACKUP_DIR. */
    private function resolveBackup(string $file): string
    {
        $dir = realpath((string) config('database.backup_dir'));
        if ($dir === false) {
            throw new ConfigurationError('Thư mục sao lưu không tồn tại.');
        }

        $path = realpath($dir.DIRECTORY_SEPARATOR.basename($file));
        if ($path === false || dirname($path) !== $dir || ! is_file($path) || ! str_ends_with($path, '.bak')) {
            throw new ConfigurationError('Tệp sao lưu không hợp lệ hoặc không nằm trong DB_BACKUP_DIR.');
        }

        return $path;
    }

    private function verifyChecksum(string $path): void
    {
        $sidecar = $path.'.sha256';
        if (! is_file($sidecar)) {
            throw new ConfigurationError('Thiếu tệp checksum .sha256. Từ chối khôi phục.');
        }

        $expected = strtolower(strtok((string) file_get_contents($sidecar), " \t\r\n") ?: '');
        $actual = hash_file('sha256', $path);

        if ($expected === '' || $actual === false || ! hash_equals($expected, $actual)) {
            throw new ConfigurationError('Checksum SHA-256 không khớp. Từ chối khôi phục.');
        }
    }
}
