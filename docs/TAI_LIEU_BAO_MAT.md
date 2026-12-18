# Tài liệu bảo mật và triển khai — SecurePC (Laravel 13 / PHP 8.4)

Tài liệu này mô tả kiến trúc triển khai, cách quản lý bí mật và trạng thái kiểm chứng theo OWASP Top 10:2025.

## 1. Trạng thái kiểm chứng (đọc trước)

| Hạng mục | Trạng thái |
|---|---|
| Bộ test `Owasp2025` (`php artisan test --testsuite=Owasp2025`) | 91 test: 85 đạt, 1 đỏ (A09, xem mục 4), 5 bỏ qua (có điều kiện) |
| Docker / `docker compose config` / build image | Chưa kiểm chứng: máy kiểm thử chưa cài Docker |
| E2E qua nginx (`E2E_BASE_URL`) | Chưa kiểm chứng: cần `docker compose up` |
| Ghim digest image `php:8.4.28-fpm-bookworm` | Chưa kiểm chứng: có xung đột digest (xem mục 5) |

Các test bỏ qua (có điều kiện, không tính là đạt):
- `A02`: E2E nginx, cần `E2E_BASE_URL`.
- `A03`: `composer validate --strict`, `composer audit`, `composer show` cần `COMPOSER_BIN`. Khi đặt `COMPOSER_BIN=C:/Users/tttho/bin/composer.phar`, cả 11 test của `A03` đều đạt.
- `A03`: kiểm tra view CDN, bỏ qua nếu chưa có `resources/views`.
- `A06`: kiểm thử đồng thời thật chỉ chạy trên `sqlsrv`.

## 2. Kiến trúc triển khai

- `docker-compose.yml` gồm 4 service: `db` (SQL Server 2022), `app` (PHP-FPM 8.4), `setup` (profile `setup`, chạy một lần), `nginx` (cổng 80/443).
- Mạng `backend` là `internal: true`: `db` và `app` không ra được Internet và không publish cổng ra host. Chỉ `nginx` có mạng `frontend` và publish `80:80`, `443:443`.
- Container `app` và `nginx`: `read_only: true`, `cap_drop: [ALL]`, `no-new-privileges:true`, `/tmp` và cache là tmpfs.
- PHP: `deploy/php/php.ini` tắt `display_errors`, `expose_php`, `allow_url_include`; `disable_functions` chặn `exec`, `passthru`, `shell_exec`, `system`, `proc_open`, `popen`, `pcntl_exec`; `opcache.validate_timestamps=0`.
- PHP-FPM: `deploy/php/www.conf` chạy pool không cho người dùng ghi đè cấu hình (`php_admin_value`), chỉ thực thi `.php`.
- nginx: `deploy/nginx/nginx.conf` và `laravel-fastcgi.conf` chặn dotfile, giới hạn body (12 MB riêng cho upload sản phẩm admin), `limit_req` cho đăng nhập, header bảo mật.
- Ảnh app: `Dockerfile` một stage (`php:8.4.28-fpm-bookworm`, ghim digest), `.dockerignore` loại `.env`, `.env.*` (trừ `.env.example`), `.git`, `vendor`, `tests`, `storage/logs`.

## 3. Quản lý bí mật

- `app` chỉ nhận `.env` với tài khoản DB `shop_app` (quyền hạn chế). Không có `DB_ADMIN_*` hay `MSSQL_SA_PASSWORD` trong `app`.
- `.env.admin` chỉ được đọc bởi `db` và `setup`.
- `scripts/gen_secrets.py` sinh khóa mới (APP_KEY, DATA_ENCRYPTION_KEY, OTP_HMAC_KEY, mật khẩu DB). Không commit giá trị thật.
- `.env`, `.env.admin`, `deploy/mssql/certs/`, `deploy/nginx/certs/` phải nằm trong `.gitignore` (việc này thuộc phạm vi Main, chưa xác nhận trong `.gitignore`).
- TLS tới SQL Server: `forceencryption 1`, `DB_ENCRYPT=yes`, `DB_TRUST_SERVER_CERT=false`, mount CA công khai `ca.crt` vào `app` và `setup`. Khóa riêng `server.key` không bao giờ mount vào `app` hay `setup`.
- `scripts/make_cert.sh` tạo chứng chỉ tự ký cho môi trường dev.

## 4. OWASP Top 10:2025

| Mã | Hạng mục | File kiểm thử | Trạng thái | Ghi chú |
|---|---|---|---|---|
| A01 | Broken Access Control | `tests/Feature/Owasp2025/A01BrokenAccessControlTest.php` | Đạt (chạy toàn bộ suite) | Do nhóm khác viết |
| A02 | Security Misconfiguration | `A02SecurityMisconfigurationTest.php` | Đạt (E2E nginx bỏ qua) | Header, cookie, file nhạy cảm, php.ini, FPM, compose |
| A03 | Software Supply Chain | `A03SupplyChainTest.php` | Đạt (11/11 khi có `COMPOSER_BIN`) | Digest, `composer validate/audit` |
| A04 | Cryptographic Failures | `A04CryptographicFailuresTest.php` | Đạt | Tương thích FieldCrypto với Flask, Argon2id, TLS DB |
| A05 | Injection | `A05InjectionTest.php` | Đạt (chạy toàn bộ suite) | Do nhóm khác viết |
| A06 | Insecure Design | `A06InsecureDesignTest.php` | Đạt, 1 bỏ qua (sqlsrv) | Do nhóm khác viết |
| A07 | Authentication Failures | `A07AuthenticationFailuresTest.php` | Đạt (chạy toàn bộ suite) | Do nhóm khác viết |
| A08 | Software/Data Integrity | `A08IntegrityFailuresTest.php` | Đạt (chạy toàn bộ suite) | Do nhóm khác viết |
| A09 | Logging & Alerting | `A09LoggingAlertingTest.php` | **Chưa đạt: 1 test đỏ** | `csrf_failed` và `access_denied` không được ghi bằng `SecurityLog::event` trong `app/` |
| A10 | Exceptional Conditions | `A10ExceptionalConditionsTest.php` | Đạt | 500 chung chung, 404, 405, 429, IPN lỗi không 5xx |

Ghi chú về A09: `LogController` chỉ có nhãn hiển thị và danh sách cảnh báo cho hai sự kiện này, nhưng không có lời gọi phát sinh. Cần Foundation/app bổ sung `SecurityLog::event('csrf_failed', ...)` (trong handler CSRF) và `SecurityLog::event('access_denied', ...)` (trong middleware phân quyền). Test không được sửa để che lỗi này.

## 5. Vấn đề đã biết

- Xung đột digest `php:8.4.28-fpm-bookworm`: `Dockerfile` ghim `sha256:54ce0ded…`, nhưng Docker Hub báo `e2465a77…`. Cần xác minh bằng `docker buildx imagetools inspect php:8.4.28-fpm-bookworm` trước khi build production.
- Digest của `composer:2.8`, `nginx:1.27-alpine` và image MSSQL chưa được xác minh.
- `composer.json` ghi `"php": "^8.3"`, trong khi hợp đồng yêu cầu PHP 8.4.
- Các lệnh Artisan `db:setup`, `secrets:generate`, `db:backup`, `db:restore` được `scripts/setup_db.sh` và tài liệu nhắc tới nhưng chưa có trong `app/Console`.

## 6. Cách chạy kiểm thử

```
php artisan test --testsuite=Owasp2025
COMPOSER_BIN=C:/Users/tttho/bin/composer.phar php artisan test tests/Feature/Owasp2025/A03SupplyChainTest.php
E2E_BASE_URL=https://localhost php artisan test tests/Feature/Owasp2025/A02SecurityMisconfigurationTest.php   # cần docker compose up
```
