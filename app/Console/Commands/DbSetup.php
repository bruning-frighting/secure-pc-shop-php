<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\ConfigurationError;
use App\Services\SqlScriptRunner;
use Illuminate\Console\Command;

/**
 * Dựng CSDL SecurePC trên SQL Server bằng tài khoản DB_ADMIN_* (chỉ service setup có).
 * Chạy database/01..06 theo thứ tự. --test dựng CSDL DB_TEST_DATABASE (mặc định SecurePC_Test).
 */
final class DbSetup extends Command
{
    /** Tệp script theo thứ tự chạy. */
    private const SCRIPTS = [
        '01_schema.sql',
        '02_security.sql',
        '03_harden_server.sql',
        '04_tde.sql',
        '05_sql_audit.sql',
        '06_laravel.sql',
    ];

    protected $signature = 'db:setup
        {--test : Dựng CSDL kiểm thử (DB_TEST_DATABASE, mặc định SecurePC_Test)}
        {--reset : Xóa CSDL đích rồi dựng lại (mất dữ liệu)}
        {--force : Bỏ qua xác nhận khi dùng --reset}';

    protected $description = 'Dựng CSDL SecurePC trên SQL Server từ database/01..06 (DB_ADMIN_*)';

    public function handle(): int
    {
        try {
            $database = $this->option('test')
                ? (string) env('DB_TEST_DATABASE', 'SecurePC_Test')
                : (string) config('database.connections.sqlsrv.database');
            SqlScriptRunner::assertIdentifier($database);

            $placeholders = $this->placeholders();

            if ($this->option('reset')) {
                if (! $this->option('force') && ! $this->confirm("Xóa và tạo lại CSDL [{$database}]? Mọi dữ liệu sẽ mất.", false)) {
                    $this->warn('Đã hủy.');

                    return self::FAILURE;
                }
                SqlScriptRunner::run(
                    "IF DB_ID(N'{$database}') IS NOT NULL BEGIN ALTER DATABASE [{$database}] SET SINGLE_USER WITH ROLLBACK IMMEDIATE; DROP DATABASE [{$database}]; END"
                );
                $this->info("Đã xóa CSDL [{$database}].");
            }

            SqlScriptRunner::run("IF DB_ID(N'{$database}') IS NULL CREATE DATABASE [{$database}]");

            foreach (self::SCRIPTS as $file) {
                $path = database_path($file);
                if (! is_file($path)) {
                    throw new ConfigurationError("Thiếu tệp script: database/{$file}");
                }
                $sql = SqlScriptRunner::render((string) file_get_contents($path), $database, $placeholders);
                SqlScriptRunner::run($sql);
                $this->line("Đã chạy {$file}");
            }

            $this->info("Dựng xong CSDL [{$database}].");

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('db:setup thất bại: '.$e->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Giá trị cho {{...}} trong script. Thiếu biến nào thì báo tên biến (không in giá trị).
     *
     * @return array<string, string>
     */
    private function placeholders(): array
    {
        $map = [
            'APP_PASSWORD' => 'DB_PASSWORD',
            'REPORT_PASSWORD' => 'DB_REPORT_PASSWORD',
            'BACKUP_PASSWORD' => 'DB_BACKUP_PASSWORD',
            'MASTER_KEY_PASSWORD' => 'DB_MASTER_KEY_PASSWORD',
            'AUDIT_DIR' => 'DB_AUDIT_DIR',
        ];

        $values = [];
        $missing = [];
        foreach ($map as $placeholder => $env) {
            $value = (string) env($env, '');
            if ($value === '') {
                $missing[] = $env;
            }
            $values[$placeholder] = $value;
        }
        if ($missing !== []) {
            throw new ConfigurationError('Thiếu biến môi trường: '.implode(', ', $missing));
        }

        if (config('database.connections.sqlsrv_admin.username') === null || config('database.connections.sqlsrv_admin.password') === null) {
            throw new ConfigurationError('Thiếu DB_ADMIN_USER hoặc DB_ADMIN_PASSWORD.');
        }

        return $values;
    }
}
