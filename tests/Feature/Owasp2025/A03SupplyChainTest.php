<?php

namespace Tests\Feature\Owasp2025;

use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * OWASP Top 10:2025 A03 — Software Supply Chain Failures.
 *
 * Kiểm tra tĩnh (composer.json/lock, Dockerfile, .dockerignore, views) luôn chạy.
 * composer validate/audit chỉ chạy khi đặt COMPOSER_BIN (đường dẫn composer hoặc composer.phar).
 */
class A03SupplyChainTest extends TestCase
{
    private const DEV_ONLY_HINTS = ['phpunit/', 'mockery/', 'fakerphp/', 'laravel/pint', 'laravel/pail', 'laravel/sail', 'nunomaduro/', 'pestphp/'];

    private function readJson(string $relative): array
    {
        return json_decode((string) file_get_contents(base_path($relative)), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, true> */
    private function lockedNames(array $section): array
    {
        $names = [];
        foreach ($section as $pkg) {
            $names[strtolower($pkg['name'])] = true;
        }

        return $names;
    }

    private function composer(array $args): Process
    {
        $bin = (string) getenv('COMPOSER_BIN');
        if ($bin === '') {
            $this->markTestSkipped('COMPOSER_BIN chưa đặt: không chạy được composer validate/audit.');
        }
        $cmd = str_ends_with($bin, '.phar') ? [PHP_BINARY, $bin, ...$args] : [$bin, ...$args];
        $process = new Process($cmd, base_path(), null, null, 300);
        $process->run();

        return $process;
    }

    public function test_composer_lock_matches_declared_dependencies(): void
    {
        $composer = $this->readJson('composer.json');
        $lock = $this->readJson('composer.lock');

        $this->assertArrayHasKey('content-hash', $lock, 'composer.lock thiếu content-hash');

        $packages = $this->lockedNames($lock['packages']);
        $devPackages = $this->lockedNames($lock['packages-dev'] ?? []);

        foreach (array_keys($composer['require']) as $name) {
            if ($name === 'php' || str_starts_with($name, 'ext-') || str_starts_with($name, 'lib-')) {
                continue;
            }
            $this->assertArrayHasKey(strtolower($name), $packages, "$name khai báo trong require nhưng không có trong lock (packages)");
        }

        foreach (array_keys($composer['require-dev'] ?? []) as $name) {
            if (isset($composer['require'][$name])) {
                continue;
            }
            $this->assertArrayNotHasKey(strtolower($name), $packages, "$name là dev-only nhưng nằm trong packages (sẽ được cài khi build production)");
            $this->assertArrayHasKey(strtolower($name), $devPackages, "$name thiếu trong packages-dev của lock");
        }
    }

    public function test_runtime_requirements_contain_no_dev_tooling(): void
    {
        $require = array_keys($this->readJson('composer.json')['require']);
        foreach ($require as $name) {
            foreach (self::DEV_ONLY_HINTS as $hint) {
                $this->assertStringNotContainsString($hint, $name, "$name là công cụ phát triển, phải nằm trong require-dev");
            }
        }
    }

    public function test_composer_scripts_expose_audit_and_strict_validation(): void
    {
        $scripts = $this->readJson('composer.json')['scripts'] ?? [];

        $this->assertArrayHasKey('audit', $scripts);
        $this->assertArrayHasKey('validate:strict', $scripts);
        $this->assertStringContainsString('--strict', json_encode($scripts['validate:strict']));
    }

    public function test_composer_validate_strict_passes(): void
    {
        $process = $this->composer(['validate', '--strict', '--no-interaction']);

        $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
    }

    public function test_composer_audit_finds_no_known_advisories(): void
    {
        $process = $this->composer(['audit', '--no-interaction']);

        $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
    }

    public function test_production_install_excludes_dev_packages(): void
    {
        $process = $this->composer(['show', '--locked', '--no-dev', '--name-only', '--no-interaction']);
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        $installed = preg_split('/\s+/', trim($process->getOutput())) ?: [];
        $this->assertNotContains('phpunit/phpunit', $installed);
        $this->assertNotContains('laravel/pint', $installed);
    }

    public function test_dockerfile_base_images_use_exact_version_tags(): void
    {
        // Digest (@sha256) chưa ghim được vì chưa có Docker để đọc digest thật; yêu cầu tối thiểu: tag phiên bản chính xác, không latest.
        $dockerfile = (string) file_get_contents(base_path('Dockerfile'));
        preg_match_all('/^FROM\s+(\S+)/m', $dockerfile, $matches);

        $this->assertNotEmpty($matches[1], 'Dockerfile phải có ít nhất một FROM');
        foreach ($matches[1] as $image) {
            if (str_contains($image, '$') || ! str_contains($image, '/') && ! str_contains($image, ':')) {
                continue; // alias của stage trước (FROM build AS ...)
            }
            $this->assertDoesNotMatchRegularExpression('/:latest$|^[^:@]+$/', $image, "Image $image không có tag phiên bản chính xác");
            $this->assertMatchesRegularExpression('/:\d+\.\d+(\.\d+)?/', $image, "Image $image cần tag phiên bản cụ thể");
        }
    }

    public function test_dockerfile_installs_only_production_dependencies_and_runs_audit(): void
    {
        $dockerfile = (string) file_get_contents(base_path('Dockerfile'));

        $this->assertStringContainsString('composer install --no-dev', $dockerfile);
        $this->assertStringContainsString('composer audit --no-dev', $dockerfile);
        $this->assertStringContainsString('--classmap-authoritative', $dockerfile);
        $this->assertMatchesRegularExpression('/pecl install sqlsrv-5\.13\.0 pdo_sqlsrv-5\.13\.0/', $dockerfile);
    }

    public function test_dockerignore_keeps_secrets_and_vendor_out_of_the_image(): void
    {
        $lines = array_map('trim', file(base_path('.dockerignore'), FILE_IGNORE_NEW_LINES) ?: []);

        foreach (['.env', '.env.*', 'vendor', 'deploy/mssql/certs'] as $pattern) {
            $this->assertContains($pattern, $lines, "$pattern phải nằm trong .dockerignore");
        }
    }

    public function test_compose_images_are_pinned_to_explicit_versions(): void
    {
        $compose = (string) file_get_contents(base_path('docker-compose.yml'));

        $this->assertMatchesRegularExpression('/^    image: mcr\.microsoft\.com\/mssql\/server:2022-CU\d+-ubuntu-22\.04$/m', $compose);
        $this->assertMatchesRegularExpression('/^    image: nginx:\d+\.\d+-alpine$/m', $compose);
        $this->assertStringNotContainsString(':latest', $compose);
    }

    public function test_views_load_no_third_party_scripts_or_styles(): void
    {
        $views = base_path('resources/views');
        if (! is_dir($views)) {
            $this->markTestSkipped('Chưa có resources/views.');
        }

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($views));
        foreach ($iterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $html = (string) file_get_contents($file->getPathname());
            $this->assertDoesNotMatchRegularExpression('/<script[^>]+src=["\']https?:\/\//i', $html, $file->getPathname().' tải script bên thứ ba (CDN)');
            $this->assertDoesNotMatchRegularExpression('/<link[^>]+href=["\']https?:\/\//i', $html, $file->getPathname().' tải CSS/font bên thứ ba');
        }
    }
}
