<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\ConfigurationError;
use App\Services\SqlScriptRunner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sao lưu CSDL SecurePC vào DB_BACKUP_DIR (.bak) và ghi sidecar SHA-256 (.bak.sha256).
 * DB_BACKUP_DIR phải là volume dùng chung, cùng đường dẫn trong container SQL Server và app.
 */
final class DbBackup extends Command
{
    protected $signature = 'db:backup
        {--database= : Tên CSDL (mặc định: DB_DATABASE)}
        {--allow-unencrypted : Cho phép sao lưu KHÔNG mã hóa trên bản Express (bản này không hỗ trợ Backup Encryption)}';

    /** SERVERPROPERTY('EngineEdition') = 4: SQL Server Express (không có COMPRESSION, không mã hóa khi sao lưu). */
    private const EDITION_EXPRESS = 4;

    /** Chứng chỉ máy chủ tạo trong database/02_security.sql để mã hóa file sao lưu. */
    public const BACKUP_CERT = 'SecureShopBackupCert';

    protected $description = 'Sao lưu CSDL SQL Server (mã hóa AES-256, CHECKSUM) kèm checksum SHA-256';

    /**
     * Câu lệnh BACKUP. Luôn có CHECKSUM (phát hiện hỏng dữ liệu); mã hóa AES-256 bằng chứng chỉ máy chủ khi bản
     * SQL Server hỗ trợ (Developer/Standard/Enterprise). COMPRESSION không có trên Express (Msg 1844).
     */
    public static function backupSql(string $database, string $path, bool $encrypt, bool $compress): string
    {
        SqlScriptRunner::assertIdentifier($database);
        $options = ['INIT', 'CHECKSUM'];
        if ($compress) {
            $options[] = 'COMPRESSION';
        }
        if ($encrypt) {
            $options[] = 'ENCRYPTION (ALGORITHM = AES_256, SERVER CERTIFICATE = ['.self::BACKUP_CERT.'])';
        }
        $options[] = 'STATS = 10';

        return "BACKUP DATABASE [{$database}] TO DISK = N'".SqlScriptRunner::literal($path)."' WITH ".implode(', ', $options).';';
    }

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

            $edition = (int) (DB::connection('sqlsrv_admin')
                ->selectOne("SELECT CAST(SERVERPROPERTY('EngineEdition') AS INT) AS e")?->e ?? 0);
            $express = $edition === self::EDITION_EXPRESS;
            if ($express && ! $this->option('allow-unencrypted')) {
                throw new ConfigurationError(
                    'SQL Server Express không mã hóa được file sao lưu. Dùng bản Developer/Standard, '
                    .'hoặc chạy lại với --allow-unencrypted nếu chấp nhận rủi ro (chỉ cho môi trường thử).'
                );
            }

            SqlScriptRunner::run(self::backupSql($database, $path, encrypt: ! $express, compress: ! $express));
            if ($express) {
                $this->warn('CẢNH BÁO: bản sao lưu KHÔNG được mã hóa (SQL Server Express). Bảo vệ thư mục sao lưu.');
            }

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
