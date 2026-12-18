<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\ConfigurationError;
use App\Services\SqlScriptRunner;
use Illuminate\Console\Command;

/**
 * Sao lưu CSDL SecurePC vào DB_BACKUP_DIR (.bak) và ghi sidecar SHA-256 (.bak.sha256).
 * DB_BACKUP_DIR phải là volume dùng chung, cùng đường dẫn trong container SQL Server và app.
 */
final class DbBackup extends Command
{
    protected $signature = 'db:backup {--database= : Tên CSDL (mặc định: DB_DATABASE)}';

    protected $description = 'Sao lưu CSDL SQL Server kèm checksum SHA-256';

    public function handle(): int
    {
        try {
            $database = (string) ($this->option('database') ?: config('database.connections.sqlsrv.database'));
            SqlScriptRunner::assertIdentifier($database);

            $dir = (string) config('database.backup_dir');
            if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
                throw new ConfigurationError('Không tạo được thư mục sao lưu.');
            }

            $name = 'securepc-'.$database.'-'.now()->format('Ymd-His').'.bak';
            $path = $dir.DIRECTORY_SEPARATOR.$name;

            SqlScriptRunner::run(
                "BACKUP DATABASE [{$database}] TO DISK = N'".SqlScriptRunner::literal($path)."' WITH INIT, CHECKSUM, COMPRESSION, STATS = 10;"
            );

            if (! is_file($path)) {
                throw new ConfigurationError('Không thấy tệp .bak sau khi sao lưu. Kiểm tra DB_BACKUP_DIR có phải volume dùng chung với SQL Server.');
            }

            $hash = hash_file('sha256', $path);
            if ($hash === false) {
                throw new ConfigurationError('Không tính được SHA-256 của tệp sao lưu.');
            }
            file_put_contents($path.'.sha256', $hash.'  '.$name."\n", LOCK_EX);

            $this->info("Đã sao lưu: {$name}");

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('db:backup thất bại: '.$e->getMessage());

            return self::FAILURE;
        }
    }
}
