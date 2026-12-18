<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConfigurationError;
use Illuminate\Support\Facades\DB;

/** Chạy script T-SQL của database/*.sql trên kết nối sqlsrv_admin: thay {{KEY}}, tách lô theo GO. */
final class SqlScriptRunner
{
    /** @return list<string> */
    public static function batches(string $sql): array
    {
        $parts = preg_split('/^\s*GO\s*;?\s*$/mi', $sql) ?: [];

        return array_values(array_filter(array_map('trim', $parts), fn (string $b): bool => $b !== ''));
    }

    /**
     * Thay {{KEY}} bằng giá trị đã escape cho chuỗi N'...'; thay USE SecurePC bằng CSDL đích.
     *
     * @param  array<string, string>  $placeholders
     */
    public static function render(string $sql, string $database, array $placeholders): string
    {
        self::assertIdentifier($database);

        $values = $placeholders + ['DB' => $database];
        foreach ($values as $key => $value) {
            $sql = str_replace('{{'.$key.'}}', str_replace("'", "''", $value), $sql);
        }

        return preg_replace('/^\s*USE\s+SecurePC\s*;/mi', "USE [{$database}];", $sql) ?? $sql;
    }

    /** Chạy từng lô trên kết nối admin. Kết nối giữ ngữ cảnh USE giữa các lô. */
    public static function run(string $sql): void
    {
        $pdo = DB::connection('sqlsrv_admin')->getPdo();
        foreach (self::batches($sql) as $batch) {
            $pdo->exec($batch);
        }
    }

    public static function assertIdentifier(string $name): void
    {
        if (! preg_match('/^[A-Za-z0-9_]{1,128}$/', $name)) {
            throw new ConfigurationError('Tên CSDL chỉ được chứa chữ, số và dấu gạch dưới.');
        }
    }

    /** Escape đường dẫn/chuỗi để đặt trong N'...'. */
    public static function literal(string $value): string
    {
        return str_replace("'", "''", $value);
    }
}
