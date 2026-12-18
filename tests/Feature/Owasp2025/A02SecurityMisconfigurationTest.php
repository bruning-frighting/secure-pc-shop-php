<?php

namespace Tests\Feature\Owasp2025;

use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * OWASP Top 10:2025 A02 — Security Misconfiguration.
 *
 * Phần tĩnh (đọc deploy/, Dockerfile, docker-compose.yml) luôn chạy.
 * Phần E2E qua nginx thật chỉ chạy khi đặt E2E_BASE_URL (ví dụ https://localhost).
 */
class A02SecurityMisconfigurationTest extends TestCase
{
    use RefreshDatabase;

    private function read(string $relative): string
    {
        $path = base_path($relative);
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }

    /** Lấy khối cấu hình của một service trong docker-compose.yml (không cần thư viện YAML). */
    private function serviceBlock(string $compose, string $name): string
    {
        preg_match('/^  '.preg_quote($name, '/').":\s*\n(.*?)(?=^  \w+:\s*$|^\S)/ms", $compose, $m);

        return $m[1] ?? '';
    }

    public function test_public_page_sends_hardened_security_headers(): void
    {
        $response = $this->get(route('shop.home'));

        $response->assertOk();
        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self' 'nonce-", $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
        $this->assertNotNull($response->headers->get('Permissions-Policy'));
        $this->assertSame('same-origin', $response->headers->get('Cross-Origin-Opener-Policy'));
        $this->assertSame('same-origin', $response->headers->get('Cross-Origin-Resource-Policy'));
        $this->assertFalse($response->headers->has('X-Powered-By'));
    }

    /**
     * Hồi quy lỗi 1 (báo cáo III.6.2): form-action thiếu 'self' làm trình duyệt chặn mọi form POST cùng origin
     * (đăng nhập, thêm vào giỏ...). Kiểm cả header lẫn action thực tế của các form trên trang.
     */
    public function test_csp_form_action_allows_same_origin_forms(): void
    {
        $response = $this->get(route('auth.login'));
        $response->assertOk();

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression('/(^|;\s*)form-action\s+\'self\'(\s|;|$)/', $csp);

        preg_match('/form-action ([^;]+)/', $csp, $m);
        $allowed = preg_split('/\s+/', trim($m[1] ?? ''));
        $this->assertNotContains('*', $allowed, 'form-action không được mở cho mọi origin');
        foreach ($allowed as $source) {
            $this->assertTrue(
                $source === "'self'" || str_starts_with($source, 'https://'),
                "Nguồn form-action không an toàn: {$source}"
            );
        }

        preg_match_all('/<form[^>]*\baction="([^"]*)"/i', (string) $response->getContent(), $forms);
        $this->assertNotEmpty($forms[1], 'Trang đăng nhập phải có form');
        $origin = rtrim((string) config('app.url'), '/');
        foreach ($forms[1] as $action) {
            $action = html_entity_decode($action);
            $this->assertTrue(
                $action === '' || str_starts_with($action, '/') || str_starts_with($action, $origin.'/'),
                "Form gửi ra ngoài origin: {$action}"
            );
        }
    }

    public function test_hsts_is_sent_only_when_https_is_configured(): void
    {
        config(['security.https' => false]);
        $this->get(route('shop.home'))->assertHeaderMissing('Strict-Transport-Security');

        config(['security.https' => true]);
        $this->get(route('shop.home'))
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_session_cookie_is_http_only_lax_and_secure_under_https(): void
    {
        $this->assertTrue((bool) config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
        $this->assertSame((bool) config('security.https'), (bool) config('session.secure'));
        $this->assertSame('database', config('session.driver'));
        $this->assertTrue((bool) config('session.encrypt'));

        $response = $this->get(route('auth.login'));
        $cookie = collect($response->headers->getCookies())
            ->first(fn ($c) => in_array($c->getName(), ['sid', '__Host-sid'], true));
        $this->assertNotNull($cookie, 'Phản hồi trang đăng nhập phải đặt cookie phiên.');
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', strtolower((string) $cookie->getSameSite()));
    }

    public function test_session_cookie_name_is_host_prefixed_when_https(): void
    {
        $source = $this->read('config/session.php');
        $this->assertMatchesRegularExpression("/'cookie'\\s*=>\\s*\\\$https\\s*\\?\\s*'__Host-sid'\\s*:\\s*'sid'/", $source);
    }

    public function test_debug_is_disabled_in_production_configuration(): void
    {
        $this->assertStringContainsString('APP_DEBUG: "false"', $this->serviceBlock($this->read('docker-compose.yml'), 'app'));
        $this->assertStringContainsString('APP_DEBUG=false', $this->read('.env.example'));
    }

    public function test_sensitive_files_are_not_served_by_the_application(): void
    {
        foreach (['/.env', '/.git/config', '/composer.json', '/composer.lock', '/storage/logs/laravel.log', '/vendor/autoload.php'] as $path) {
            $response = $this->get($path);
            $this->assertContains($response->getStatusCode(), [403, 404], "$path phải bị chặn");
            $this->assertStringNotContainsString('APP_KEY', $response->getContent());
            $this->assertStringNotContainsString('DB_PASSWORD', $response->getContent());
        }
    }

    public function test_nginx_config_denies_sources_dotfiles_and_php_outside_front_controller(): void
    {
        $nginx = $this->read('deploy/nginx/nginx.conf');

        $this->assertStringContainsString('server_tokens off', $nginx);
        $this->assertStringContainsString('location ~ /\. {', $nginx);
        $this->assertStringContainsString('location ~* ^/(composer', $nginx);
        $this->assertStringContainsString('location ~ \.php$ {', $nginx);
        $this->assertStringContainsString('location ^~ /uploads/', $nginx);
        $this->assertStringContainsString('php[0-9]?|phtml|phar', $nginx, 'Thư mục uploads phải chặn .php');
        $this->assertStringContainsString('location = /index.php', $nginx);
        $this->assertStringNotContainsString('fastcgi_pass', str_replace('fastcgi_pass app:9000;', '', $nginx), 'Chỉ được fastcgi_pass trong snippet dùng chung');
        $this->assertSame(1, substr_count($this->read('deploy/nginx/laravel-fastcgi.conf'), 'fastcgi_pass app:9000;'));
    }

    public function test_nginx_forwarded_headers_overwrite_client_values(): void
    {
        $snippet = $this->read('deploy/nginx/laravel-fastcgi.conf');

        $this->assertStringContainsString('fastcgi_param HTTP_X_FORWARDED_FOR $remote_addr;', $snippet);
        $this->assertStringContainsString('fastcgi_param HTTP_PROXY "";', $snippet);
        $this->assertStringNotContainsString('$proxy_add_x_forwarded_for', $snippet);
    }

    public function test_upload_limits_are_consistent_between_nginx_and_php(): void
    {
        $nginx = $this->read('deploy/nginx/nginx.conf');
        $ini = $this->read('deploy/php/php.ini');

        $this->assertStringContainsString('client_max_body_size 2m;', $nginx);
        $this->assertStringContainsString('client_max_body_size 12m;', $nginx);
        $this->assertMatchesRegularExpression('/upload_max_filesize\s*=\s*2M/', $ini);
        $this->assertMatchesRegularExpression('/post_max_size\s*=\s*12M/', $ini);
        $this->assertMatchesRegularExpression('/max_file_uploads\s*=\s*8/', $ini);
    }

    public function test_php_ini_hardening_directives(): void
    {
        $ini = $this->read('deploy/php/php.ini');

        $this->assertMatchesRegularExpression('/^expose_php\s*=\s*Off$/m', $ini);
        $this->assertMatchesRegularExpression('/^display_errors\s*=\s*Off$/m', $ini);
        $this->assertMatchesRegularExpression('/^allow_url_include\s*=\s*Off$/m', $ini);
        $this->assertMatchesRegularExpression('/^opcache\.validate_timestamps\s*=\s*0$/m', $ini);
        preg_match('/^disable_functions\s*=\s*(.*)$/m', $ini, $m);
        $disabled = array_map('trim', explode(',', $m[1] ?? ''));
        foreach (['exec', 'passthru', 'shell_exec', 'system', 'proc_open', 'popen'] as $fn) {
            $this->assertContains($fn, $disabled, "$fn phải nằm trong disable_functions");
        }
    }

    public function test_php_fpm_pool_runs_no_user_override_and_executes_only_php(): void
    {
        $pool = $this->read('deploy/php/www.conf');

        $this->assertMatchesRegularExpression('/^security\.limit_extensions\s*=\s*\.php$/m', $pool);
        $this->assertMatchesRegularExpression('/^listen\s*=\s*9000$/m', $pool);
        $this->assertMatchesRegularExpression('/^request_terminate_timeout\s*=\s*30s$/m', $pool);
        $this->assertDoesNotMatchRegularExpression('/^\s*(user|group)\s*=/m', $pool, 'Pool không được đổi user (phải chạy non-root).');
    }

    public function test_container_runs_as_non_root_and_does_not_expose_versions(): void
    {
        $dockerfile = $this->read('Dockerfile');

        $this->assertMatchesRegularExpression('/^USER\s+www-data\s*$/m', $dockerfile);
        $this->assertDoesNotMatchRegularExpression('/^USER\s+(root|0)\b/m', $dockerfile);
        $this->assertMatchesRegularExpression('/^expose_php\s*=\s*Off$/m', $this->read('deploy/php/php.ini'));
    }

    public function test_compose_hardens_containers_and_publishes_only_web_ports(): void
    {
        $compose = $this->read('docker-compose.yml');

        foreach (['app', 'nginx', 'db', 'setup', 'scheduler'] as $name) {
            $block = $this->serviceBlock($compose, $name);
            $this->assertStringContainsString('cap_drop: [ALL]', $block, "$name phải cap_drop ALL");
            $this->assertStringContainsString('no-new-privileges:true', $block, "$name phải có no-new-privileges");
        }
        $this->assertStringNotContainsString('ports:', $this->serviceBlock($compose, 'scheduler'));
        $this->assertStringNotContainsString('frontend', $this->serviceBlock($compose, 'scheduler'), 'scheduler chỉ cần mạng backend');
        foreach (['app', 'nginx', 'scheduler'] as $name) {
            $this->assertStringContainsString('read_only: true', $this->serviceBlock($compose, $name), "$name phải read_only");
        }
        $this->assertStringNotContainsString('ports:', $this->serviceBlock($compose, 'app'));
        $this->assertStringNotContainsString('ports:', $this->serviceBlock($compose, 'db'), 'SQL Server không được publish ra host');
        $this->assertStringContainsString('"80:80"', $this->serviceBlock($compose, 'nginx'));
        $this->assertStringContainsString('"443:443"', $this->serviceBlock($compose, 'nginx'));
        $this->assertMatchesRegularExpression('/^  backend:\s*\n\s+internal: true$/m', $compose, 'Mạng backend phải internal');
    }

    /**
     * @group e2e
     */
    public function test_nginx_rejects_dotfiles_and_oversized_bodies_end_to_end(): void
    {
        $base = getenv('E2E_BASE_URL') ?: '';
        if ($base === '') {
            $this->markTestSkipped('E2E_BASE_URL chưa đặt: cần nginx đang chạy (docker compose up) để kiểm tra qua HTTP.');
        }
        $base = rtrim($base, '/');

        // verify=false chỉ dùng cho chứng chỉ CA nội bộ của môi trường local (chạy trong test, không ảnh hưởng ứng dụng)
        $client = Http::withOptions(['verify' => false, 'http_errors' => false])->timeout(15);

        $this->assertSame(404, $client->get("$base/.env")->status());
        $this->assertSame(404, $client->get("$base/composer.json")->status());
        $this->assertSame(404, $client->get("$base/uploads/shell.php")->status());

        $home = $client->get("$base/");
        $this->assertDoesNotMatchRegularExpression('#nginx/\d#i', (string) $home->header('Server'));
        $this->assertFalse($home->hasHeader('X-Powered-By'));

        $big = $client->withBody(str_repeat('a', 3 * 1024 * 1024), 'application/x-www-form-urlencoded')->post("$base/dang-nhap");
        $this->assertSame(413, $big->status());
    }
}
