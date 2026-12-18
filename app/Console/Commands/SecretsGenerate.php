<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Sinh bí mật ứng dụng vào .env. Chỉ điền khóa còn thiếu/rỗng; --force tạo lại toàn bộ.
 * Không in giá trị bí mật ra màn hình hay log.
 */
final class SecretsGenerate extends Command
{
    protected $signature = 'secrets:generate
        {--force : Tạo lại mọi khóa (làm mất dữ liệu mã hóa cũ, OTP đang chờ)}
        {--env= : Đường dẫn tệp .env (mặc định: .env của dự án)}';

    protected $description = 'Sinh APP_KEY, DATA_ENCRYPTION_KEY, OTP_HMAC_KEY, MOCK_GATEWAY_SECRET còn thiếu trong .env';

    public function handle(): int
    {
        $path = (string) ($this->option('env') ?: base_path('.env'));
        $force = (bool) $this->option('force');

        $lines = is_file($path) ? preg_split('/\r\n|\n|\r/', (string) file_get_contents($path)) ?: [] : [];

        $generated = [];
        $kept = [];
        foreach (self::generators() as $key => $generate) {
            $index = self::findKey($lines, $key);
            $current = $index === null ? '' : trim(substr($lines[$index], strlen($key) + 1));

            if ($current !== '' && ! $force) {
                $kept[] = $key;

                continue;
            }

            $line = $key.'='.$generate();
            if ($index === null) {
                $lines[] = $line;
            } else {
                $lines[$index] = $line;
            }
            $generated[] = $key;
        }

        if ($generated !== []) {
            self::write($path, $lines);
        }

        $this->info('Đã sinh: '.($generated === [] ? '(không có)' : implode(', ', $generated)));
        if ($kept !== []) {
            $this->line('Giữ nguyên (đã có giá trị): '.implode(', ', $kept));
        }
        if ($force && $generated !== []) {
            $this->warn('--force: khóa mã hóa cũ đã mất. Dữ liệu đã mã hóa và OTP đang chờ sẽ không đọc được.');
        }

        return self::SUCCESS;
    }

    /** @return array<string, callable(): string> */
    private static function generators(): array
    {
        return [
            'APP_KEY' => fn (): string => 'base64:'.base64_encode(random_bytes(32)),
            'DATA_ENCRYPTION_KEY' => fn (): string => base64_encode(random_bytes(32)),
            'OTP_HMAC_KEY' => fn (): string => bin2hex(random_bytes(32)),
            'MOCK_GATEWAY_SECRET' => fn (): string => bin2hex(random_bytes(32)),
        ];
    }

    /** @param  list<string>  $lines */
    private static function findKey(array $lines, string $key): ?int
    {
        foreach ($lines as $i => $line) {
            if (str_starts_with($line, $key.'=')) {
                return $i;
            }
        }

        return null;
    }

    /** @param  list<string>  $lines */
    private static function write(string $path, array $lines): void
    {
        $content = rtrim(implode("\n", $lines), "\n")."\n";
        $tmp = $path.'.tmp';
        if (file_put_contents($tmp, $content, LOCK_EX) === false) {
            throw new \RuntimeException('Không ghi được tệp .env tạm.');
        }
        @chmod($tmp, 0600);
        if (! rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException('Không thay thế được tệp .env.');
        }
    }
}
