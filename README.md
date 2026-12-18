# SecurePC

Website bán linh kiện máy tính, xây dựng theo hướng secure-by-design và kiểm thử theo OWASP Top 10:2025.

**Stack:** Laravel 13 · PHP 8.4 · SQL Server 2022 (triển khai) · SQLite (test/dev) · nginx · Docker Compose · Tailwind/Vite.

## Tính năng

- Cửa hàng: danh mục, tìm kiếm, giỏ hàng, đặt hàng (COD, chuyển khoản, VNPay, MoMo), tra cứu đơn bằng OTP, đánh giá sản phẩm.
- Tài khoản: đăng ký xác minh email, đăng nhập, quên mật khẩu, 2FA (OTP email/SMS, TOTP), passkey (WebAuthn).
- Quản trị: sản phẩm và ảnh, danh mục, đơn hàng, khóa/mở khách hàng, nhật ký bảo mật. Admin bắt buộc có 2FA.

## Biện pháp bảo mật chính

| Lĩnh vực | Cách làm |
|---|---|
| Mật khẩu | Argon2id (m=65536, t=3, p=2), chính sách độ mạnh |
| Dữ liệu cá nhân | AES-256-GCM ở cột `*_enc` (`FieldCrypto`), HMAC cho `phone_hash` |
| Phiên | Hết hạn rảnh 30 phút, tuyệt đối 8 giờ, vô hiệu hóa qua `session_version` |
| Đăng nhập | Khóa 15 phút sau 5 lần sai, OTP tối đa 5 lần thử |
| Truy cập | Deny by default, `RequireRole`, `RequireAdmin2fa`, kiểm quyền theo từng đơn hàng |
| Đầu vào | FormRequest allowlist, ORM tham số hóa, Blade auto-escape |
| Header | CSP có nonce, HSTS, X-Frame-Options DENY |
| Thanh toán | Kiểm chữ ký IPN (VNPay, MoMo), đối chiếu số tiền, khóa dòng khi trừ kho |
| Hạ tầng | nginx: TLS 1.2+, giới hạn tốc độ, chặn file ẩn/mã nguồn; container non-root, `read_only`, `cap_drop: ALL` |
| CSDL | Tài khoản ứng dụng quyền tối thiểu, TLS bắt buộc, TDE, SQL Audit |
| Nhật ký | `SecurityLog` ghi `security_events` và kênh `security`, cảnh báo email |

## Yêu cầu

- PHP 8.4 với `pdo_sqlsrv` (chỉ khi dùng SQL Server), Composer 2, Node.js (để build Vite).
- Docker và Docker Compose cho triển khai đầy đủ.

## Chạy nhanh (phát triển, SQLite)

```bash
composer setup            # cài phụ thuộc, tạo .env, key, migrate, build asset
php artisan secrets:generate   # sinh DATA_ENCRYPTION_KEY, OTP_HMAC_KEY (xem --help)
composer dev              # chạy máy chủ phát triển
```

Đặt `DB_CONNECTION=sqlite` trong `.env` khi chạy cục bộ. Không dùng cấu hình này cho production.

## Triển khai (Docker Compose + SQL Server)

```bash
python scripts/gen_secrets.py     # tạo .env và .env.admin (quyền 600, không commit)
scripts/make_cert.sh              # chứng chỉ TLS cho nginx và SQL Server
scripts/setup_db.sh               # dựng CSDL, tài khoản shop_app, dữ liệu mẫu
docker compose up -d --build
```

- App chỉ nhận `.env` (tài khoản `shop_app`). Tài khoản `sa` và quản trị ban đầu chỉ nằm ở `.env.admin`, chỉ service `db` và `setup` dùng.
- Cổng 1433 không publish ra host. Chỉ nginx mở cổng 80/443.
- Sao lưu và khôi phục: `php artisan db:backup`, `php artisan db:restore <file.bak>` (kiểm SHA-256).
- Kiểm tra cấu hình CSDL: `python scripts/check_db_security.py`.

## Kiểm thử

```bash
composer test            # toàn bộ test
composer test:owasp      # bộ Owasp2025 (A01..A10)
composer audit           # kiểm tra lỗ hổng phụ thuộc
```

Kết quả lần chạy gần nhất: 187 test, 185 đạt, 0 lỗi, 2 bỏ qua, 809 assertion. Hai test bỏ qua cần môi trường thật: E2E qua nginx (`E2E_BASE_URL`) và kiểm thử đồng thời trên `sqlsrv`.

## Trạng thái kiểm chứng

- Đã kiểm chứng: toàn bộ bộ test trên SQLite, giao diện chạy cục bộ trên SQLite.
- **Chưa kiểm chứng:** build image Docker, chạy trên SQL Server, nginx thật, ghim digest image, cổng VNPay/MoMo thật, passkey trên trình duyệt thật.
- Lỗi đã biết: CSP `form-action` thiếu `'self'` (`app/Http/Middleware/SecurityHeaders.php`); `resources/views/shop/product.blade.php` có `@if` hiện thành chữ thô.

## Cấu trúc thư mục

```
app/Http/              controller, middleware, FormRequest
app/Services/          nghiệp vụ: checkout, thanh toán, OTP, mã hóa, nhật ký
app/Support/           tiện ích: giỏ hàng, upload ảnh, redirect an toàn
database/              migration, seeder, script SQL Server 01..06
deploy/                nginx, php-fpm, php.ini
resources/views/       giao diện Blade
routes/                web.php nạp shop.php, auth.php, admin.php
tests/                 Unit, Feature, Feature/Owasp2025
docs/                  TAI_LIEU_BAO_MAT.md
reports/               báo cáo kiểm thử và đồ án
```

## Tài liệu

- [Tài liệu bảo mật và triển khai](docs/TAI_LIEU_BAO_MAT.md)
- [Báo cáo kiểm thử](reports/bao_cao_kiem_thu.md)

## Giấy phép

Chưa khai báo giấy phép. Thêm tệp `LICENSE` trước khi công khai repo.
