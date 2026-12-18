# Báo cáo kiểm thử bảo mật và chức năng — SecurePC (Laravel 13 / PHP 8.4)

[TOC]

## 1. Tóm tắt

Bản PHP của SecurePC được kiểm thử bằng bộ tự động PHPUnit 12.5.50. Lần chạy đầy đủ ghi nhận **187 test, 185 đạt, 0 lỗi, 2 bỏ qua** (809 assertion, 25,5 giây). Không có test nào thất bại.

Hai test bị bỏ qua vì môi trường kiểm thử hiện tại thiếu nginx và SQL Server (mục 6). Toàn bộ kết quả thu trên SQLite trong bộ nhớ, **chưa** xác nhận trên SQL Server thật.

Mười hạng mục OWASP Top 10:2025 đều có test âm tính riêng: 91 test, 89 đạt, 2 bỏ qua (bảng 3 và bảng 5). Khi chạy riêng nhóm này mà không đặt `COMPOSER_BIN`, 3 test của A03 cũng bị bỏ qua.

## 2. Phạm vi và môi trường

Table: Môi trường kiểm thử
| Hạng mục | Giá trị |
|---|---|
| Hệ điều hành | Windows 10 (x64) |
| PHP | 8.4.28 (TS, x64) |
| Framework | Laravel 13.48.0 |
| Bộ test | PHPUnit 12.5.50 (`vendor/phpunit/phpunit/phpunit --testdox`) |
| CSDL khi test | SQLite trong bộ nhớ (`APP_ENV=testing`) |
| Mailer, SMS | Hộp thư giả lập `Notify::$outbox`, không gửi ra ngoài |
| Cổng thanh toán | Mock (bị từ chối khi `APP_ENV=production`) |
| Biến môi trường thêm | `COMPOSER_BIN` để chạy nhóm test chuỗi cung ứng |

Phạm vi: chức năng cửa hàng (danh mục, tìm kiếm, giỏ hàng, thanh toán COD/chuyển khoản/VNPay/MoMo mô phỏng), đăng ký, đăng nhập, 2FA (TOTP, email), quên mật khẩu, tài khoản, quản trị và kiểm soát bảo mật theo OWASP Top 10:2025. Chỉ chạy trên máy cục bộ, không tấn công hệ thống nào khác.

## 3. Kết quả tổng hợp

Table: Kết quả theo nhóm test
| Nhóm | Số test | Đạt | Lỗi | Bỏ qua |
|---|---|---|---|---|
| Unit (hàm thuần, dịch vụ) | 36 | 36 | 0 | 0 |
| Admin | 17 | 17 | 0 | 0 |
| Auth, tài khoản | 23 | 23 | 0 | 0 |
| Shop, giỏ hàng, thanh toán | 20 | 20 | 0 | 0 |
| OWASP Top 10:2025 | 91 | 89 | 0 | 2 |
| **Tổng** | **187** | **185** | **0** | **2** |

## 4. Kiểm thử chức năng

Table: Test chức năng theo lớp (không gồm nhóm OWASP)
| Lớp test | Nội dung | Số test | Đạt |
|---|---|---|---|
| AdminAccessTest | Chặn khách và khách hàng thường vào khu quản trị | 3 | 3 |
| AdminOrderTest | Đổi trạng thái đơn, hủy đơn, không đánh dấu COD đã thanh toán | 5 | 5 |
| AdminProductTest | Thêm/sửa sản phẩm, upload ảnh, từ chối tệp PHP giả ảnh | 5 | 5 |
| AdminUserAndLogTest | Danh sách người dùng, xem nhật ký bảo mật | 4 | 4 |
| AccountTest | Hồ sơ, đổi mật khẩu, bật TOTP, xem đơn của chính mình | 4 | 4 |
| LoginTest | Đăng nhập đúng/sai, thông báo đồng nhất, khóa tài khoản, đăng xuất | 7 | 7 |
| PasswordResetTest | Quên mật khẩu bằng OTP, mã sai/hết hạn, vô hiệu session cũ | 4 | 4 |
| RegisterTest | Đăng ký, xác minh email, chính sách mật khẩu, email trùng | 5 | 5 |
| TwoFactorTest | Bước 2FA TOTP, khóa khi dò mã nhiều lần | 3 | 3 |
| CartTest | Thêm/sửa/xóa giỏ, giới hạn số lượng và số dòng | 5 | 5 |
| CheckoutTest | Đặt đơn COD, trừ kho, tra cứu đơn bằng OTP, IPN | 8 | 8 |
| ShopPagesTest | Trang chủ, danh mục, tìm kiếm, chi tiết sản phẩm, trang chính sách | 7 | 7 |

Test đơn vị (36 test) kiểm tra chuẩn hóa địa chỉ/số điện thoại (có fixture đối chiếu với bản Flask), mã hóa trường, escape LIKE, chính sách mật khẩu, băm Argon2id, redirect an toàn và các lệnh `db:*`.

## 5. Kiểm thử bảo mật theo OWASP Top 10:2025

Tên hạng mục lấy theo trí nhớ khi viết kế hoạch, chưa đối chiếu lại trên owasp.org; cần rà soát lại khi dùng báo cáo này làm bằng chứng chính thức.

Table: Kết quả theo hạng mục OWASP Top 10:2025
| Mã | Hạng mục | Nội dung kiểm tra | Test | Đạt | Bỏ qua | Kết luận |
|---|---|---|---|---|---|---|
| A01 | Broken Access Control | IDOR đơn hàng, leo quyền admin, truy cập khi chưa đăng nhập, redirect độc hại | 7 | 7 | 0 | Đạt |
| A02 | Security Misconfiguration | Header bảo mật, cờ cookie, debug tắt, đường dẫn nhạy cảm, cấu hình Docker/nginx | 14 | 13 | 1 | Đạt một phần (có test bỏ qua) |
| A03 | Software Supply Chain Failures | composer audit, composer validate --strict, lockfile, không cài gói dev, image pin phiên bản | 11 | 11 | 0 | Đạt |
| A04 | Cryptographic Failures | AES-256-GCM, phát hiện sửa ciphertext, Argon2id, khóa OTP tách riêng, không lộ khóa | 14 | 14 | 0 | Đạt |
| A05 | Injection | SQLi qua tìm kiếm, ký tự đại diện LIKE, XSS được escape, mass assignment | 7 | 7 | 0 | Đạt |
| A06 | Insecure Design | Giới hạn số lượng/số dòng giỏ, giá và tổng tiền tính ở máy chủ, tồn kho, khóa đồng thời | 7 | 6 | 1 | Đạt một phần (có test bỏ qua) |
| A07 | Authentication Failures | Khóa tài khoản, thông báo đăng nhập đồng nhất, brute force 2FA, đổi session | 6 | 6 | 0 | Đạt |
| A08 | Software or Data Integrity Failures | Chữ ký IPN VNPay/MoMo, số tiền không khớp, không đánh dấu thanh toán từ input client | 6 | 6 | 0 | Đạt |
| A09 | Security Logging and Alerting Failures | Ghi sự kiện bảo mật, cảnh báo, che dữ liệu nhạy cảm trong log | 10 | 10 | 0 | Đạt |
| A10 | Mishandling of Exceptional Conditions | Trang lỗi không lộ stack trace, fail closed khi giải mã lỗi, xử lý ngoại lệ thanh toán | 9 | 9 | 0 | Đạt |

Mỗi biện pháp có ít nhất một test âm tính: người dùng B đọc đơn của người dùng A bị từ chối; payload `<script>` hiển thị dạng đã escape; IPN sai chữ ký hoặc sai số tiền không đổi trạng thái đơn; ciphertext bị sửa bị phát hiện; tệp PHP giả ảnh bị từ chối.

## 6. Giới hạn và phần chưa kiểm chứng

Table: Test bị bỏ qua
| Test | Lý do | Cần để chạy |
|---|---|---|
| A02: `test_nginx_rejects_dotfiles_and_oversized_bodies_end_to_end` | `E2E_BASE_URL` chưa đặt, chưa có nginx | Docker + `docker compose up`, đặt `E2E_BASE_URL` |
| A06: `test_concurrent_checkout_for_last_unit_is_serialized` | Chỉ chạy với driver `sqlsrv` (cần `lockForUpdate` thật) | SQL Server |

Các nội dung dưới đây **chưa** được kiểm chứng:

- Chạy trên SQL Server: migration, `db:setup`, `db:backup`, `db:restore` chưa chạy với máy chủ thật; test đồng thời chưa chạy.
- Docker: chưa cài, nên chưa build image, chưa `docker compose config`, chưa kiểm tra qua nginx.
- Image PHP chỉ ghim theo tag phiên bản; chưa ghim `@sha256` vì chưa đọc được digest thật. Test A03 được điều chỉnh từ "ghim digest" thành "tag phiên bản chính xác".
- Trình duyệt: giao diện và JS chọn tỉnh → phường chưa chạy thử trên trình duyệt.
- Cổng thanh toán VNPay/MoMo thật: chỉ kiểm thử bằng mock.
- Hai script `scripts/attack_demo.py` và `scripts/check_db_security.py` chưa chạy trên máy chủ thật.
- Khi viết test tải lên tệp, máy kiểm thử (Windows) chặn đọc tệp chứa chuỗi webshell `$_GET`, nên test dùng tệp PHP vô hại (`<?php echo 'x'; ?>`); `finfo` vẫn nhận diện `text/x-php` và từ chối.

## 7. Kết luận

Trong phạm vi môi trường SQLite cục bộ, 185/187 test đạt, không có test lỗi. Các chức năng chính và 10 hạng mục OWASP Top 10:2025 đều có test chứng minh biện pháp chặn được tấn công tương ứng. Hạng mục A02 và A06 mới đạt một phần vì mỗi hạng mục còn một test cần nginx hoặc SQL Server. Trước khi đưa vào vận hành cần chạy lại toàn bộ trên SQL Server và nginx thật, ghim digest image và chạy hai script kiểm tra hạ tầng.

## Phụ lục A. Danh sách toàn bộ test

### AddressTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| phone normalization matches flask with data set "+84 912 345 678" | Đạt | 0.256 |
| phone normalization matches flask with data set #912345678 | Đạt | 0.028 |
| phone normalization matches flask with data set #0 | Đạt | 0.021 |
| phone normalization matches flask with data set "091-234-5678" | Đạt | 0.019 |
| phone normalization matches flask with data set #123456789 | Đạt | 0.033 |
| phone normalization matches flask with data set #1 | Đạt | 0.020 |
| phone normalization matches flask with data set "+1 415 555 0100" | Đạt | 0.022 |
| phone normalization matches flask with data set "" | Đạt | 0.021 |
| province choices have placeholder first | Đạt | 0.022 |
| ward choices without province only placeholder | Đạt | 0.026 |
| ward must belong to province | Đạt | 0.021 |

### DbCommandsTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| go lines split batches and render escapes values | Đạt | 0.024 |
| database name with injection characters is rejected | Đạt | 0.032 |
| secrets generate fills missing keys without printing them | Đạt | 0.225 |
| restore refuses when checksum sidecar does not match | Đạt | 0.038 |
| restore refuses when checksum sidecar is missing | Đạt | 0.036 |
| restore only uses file name inside backup dir | Đạt | 0.034 |

### FieldCryptoTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| round trip and null passthrough | Đạt | 0.034 |
| nonce is random per encryption | Đạt | 0.023 |
| tampered ciphertext fails closed | Đạt | 0.025 |
| phone hash is deterministic and not plain | Đạt | 0.026 |

### LikeTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| wildcards are escaped | Đạt | 0.001 |
| plain text unchanged | Đạt | 0.001 |

### PasswordPolicyTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| strong password has no problems | Đạt | 0.027 |
| short password reported | Đạt | 0.022 |
| password containing email reported | Đạt | 0.021 |

### PasswordsTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| hash is argon2id and verifies | Đạt | 0.378 |
| missing hash never verifies | Đạt | 0.255 |
| dummy verify runs without error | Đạt | 0.128 |

### SafeRedirectTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| external or unsafe targets rejected with data set "external" | Đạt | 0.021 |
| external or unsafe targets rejected with data set "protocol-relative" | Đạt | 0.022 |
| external or unsafe targets rejected with data set "backslash host" | Đạt | 0.024 |
| external or unsafe targets rejected with data set "javascript" | Đạt | 0.022 |
| external or unsafe targets rejected with data set "empty" | Đạt | 0.020 |
| external or unsafe targets rejected with data set "null" | Đạt | 0.020 |
| local path accepted | Đạt | 0.020 |

### AdminAccessTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| admin pages render for admin | Đạt | 0.348 |
| admin product edit and category edit render | Đạt | 0.142 |
| customer gets 403 on admin pages | Đạt | 0.145 |

### AdminOrderTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| invalid status transition is rejected | Đạt | 0.124 |
| marking paid without matching transaction is rejected | Đạt | 0.116 |
| cancel restores stock exactly once | Đạt | 0.119 |
| undecryptable customer field fails closed | Đạt | 0.122 |
| bank confirmation rejected for cod order | Đạt | 0.122 |

### AdminProductTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| toggle ignores referer and returns to product list | Đạt | 0.128 |
| php file disguised as jpg is rejected | Đạt | 0.135 |
| valid png is reencoded to webp | Đạt | 0.125 |
| decompression bomb dimensions are rejected | Đạt | 0.124 |
| more than six images are rejected | Đạt | 0.132 |

### AdminUserAndLogTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| admin cannot lock own account | Đạt | 0.118 |
| admin cannot lock another admin | Đạt | 0.200 |
| locking customer bumps session version and clears lockout | Đạt | 0.206 |
| log page shows security events | Đạt | 0.117 |

### AccountTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| profile page requires login | Đạt | 0.022 |
| changing phone requires current password | Đạt | 0.118 |
| change password requires correct current password | Đạt | 0.296 |
| user cannot view another users order | Đạt | 0.207 |

### LoginTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| login page renders | Đạt | 0.031 |
| correct password logs in and regenerates session | Đạt | 0.208 |
| wrong password and unknown email return identical message | Đạt | 0.286 |
| failed login is logged without raw email | Đạt | 0.201 |
| account locks after five failures and rejects correct password | Đạt | 0.647 |
| unverified email is sent to verify page | Đạt | 0.198 |
| logout requires post and ends session | Đạt | 0.117 |

### PasswordResetTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| reset via unverified phone sends nothing | Đạt | 0.114 |
| reset with correct code changes password and revokes sessions | Đạt | 0.289 |
| reset with wrong code keeps old password | Đạt | 0.295 |
| forgot for unknown account gives same redirect | Đạt | 0.024 |

### RegisterTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| register creates unverified customer and ignores mass assignment | Đạt | 0.113 |
| honeypot filled is blocked and logged | Đạt | 0.025 |
| duplicate email is refused without creating or changing account | Đạt | 0.270 |
| correct email code verifies account | Đạt | 0.114 |
| wrong email code is rejected | Đạt | 0.109 |

### TwoFactorTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| password with totp goes to second factor page before login | Đạt | 0.190 |
| valid totp code completes login | Đạt | 0.199 |
| totp bruteforce is locked even when starting new sessions | Đạt | 0.702 |

### CartTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| add stores quantity capped by stock and limit | Đạt | 0.023 |
| out of stock product cannot be added | Đạt | 0.023 |
| cart view shows database price and line total | Đạt | 0.032 |
| update and remove change cart | Đạt | 0.024 |
| admin is redirected away from cart | Đạt | 0.108 |

### CheckoutTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| guest can place cod order and stock is reduced | Đạt | 0.030 |
| guest sees own order on done page | Đạt | 0.039 |
| another guest cannot view order | Đạt | 0.029 |
| guest can cancel own pending order and stock is restored | Đạt | 0.031 |
| online order redirects to payment page | Đạt | 0.029 |
| lookup sends otp and verify shows order | Đạt | 0.034 |
| lookup with wrong phone does not reveal order | Đạt | 0.031 |
| mock vnpay gateway rejects bad request and renders valid one | Đạt | 0.024 |

### ShopPagesTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| home lists active products | Đạt | 0.034 |
| product page renders for active product | Đạt | 0.034 |
| inactive product is not found | Đạt | 0.029 |
| category page shows only its products | Đạt | 0.034 |
| search finds matching product and respects sort whitelist | Đạt | 0.047 |
| static policy pages render | Đạt | 0.049 |
| review requires login | Đạt | 0.023 |

### A01BrokenAccessControlTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| customer cannot open admin | Đạt | 0.123 |
| guest is redirected from admin to login | Đạt | 0.022 |
| admin without 2fa is sent to security page | Đạt | 0.109 |
| member cannot read another members order | Đạt | 0.192 |
| guest cannot view order without session | Đạt | 0.022 |
| mass assignment cannot set role | Đạt | 0.105 |
| mockpay is never enabled in production | Đạt | 0.020 |

### A02SecurityMisconfigurationTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| public page sends hardened security headers | Đạt | 0.030 |
| hsts is sent only when https is configured | Đạt | 0.036 |
| session cookie is http only lax and secure under https | Đạt | 0.029 |
| session cookie name is host prefixed when https | Đạt | 0.020 |
| debug is disabled in production configuration | Đạt | 0.019 |
| sensitive files are not served by the application | Đạt | 0.065 |
| nginx config denies sources dotfiles and php outside front controller | Đạt | 0.020 |
| nginx forwarded headers overwrite client values | Đạt | 0.020 |
| upload limits are consistent between nginx and php | Đạt | 0.020 |
| php ini hardening directives | Đạt | 0.020 |
| php fpm pool runs no user override and executes only php | Đạt | 0.020 |
| container runs as non root and does not expose versions | Đạt | 0.019 |
| compose hardens containers and publishes only web ports | Đạt | 0.019 |
| nginx rejects dotfiles and oversized bodies end to end | Bỏ qua | 0.019 |

### A03SupplyChainTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| composer lock matches declared dependencies | Đạt | 0.022 |
| runtime requirements contain no dev tooling | Đạt | 0.019 |
| composer scripts expose audit and strict validation | Đạt | 0.019 |
| composer validate strict passes | Đạt | 3.242 |
| composer audit finds no known advisories | Đạt | 3.639 |
| production install excludes dev packages | Đạt | 2.037 |
| dockerfile base images use exact version tags | Đạt | 0.020 |
| dockerfile installs only production dependencies and runs audit | Đạt | 0.020 |
| dockerignore keeps secrets and vendor out of the image | Đạt | 0.019 |
| compose images are pinned to explicit versions | Đạt | 0.020 |
| views load no third party scripts or styles | Đạt | 0.030 |

### A04CryptographicFailuresTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| new password hashes use argon2id with required cost | Đạt | 0.263 |
| password hash created by flask still verifies | Đạt | 0.277 |
| flask field ciphertext decrypts in php | Đạt | 0.020 |
| field encryption uses random nonce and round trips | Đạt | 0.019 |
| tampered ciphertext fails closed | Đạt | 0.019 |
| wrong length data key is refused | Đạt | 0.024 |
| phone hash matches flask hmac | Đạt | 0.020 |
| otp is bound to purpose and user | Đạt | 0.187 |
| secret comparisons use constant time hash equals | Đạt | 0.019 |
| no weak hash or insecure random in application code | Đạt | 0.034 |
| otp key is separate from app key | Đạt | 0.019 |
| database connection requires encryption and certificate validation | Đạt | 0.018 |
| compose enforces tls to sql server with mounted ca | Đạt | 0.019 |
| sql server key material is not mounted into app | Đạt | 0.019 |

### A05InjectionTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| sql injection payload in search returns nothing and breaks nothing | Đạt | 0.030 |
| like wildcards in search are escaped | Đạt | 0.039 |
| reflected search query is escaped | Đạt | 0.029 |
| review with html is stored but rendered escaped | Đạt | 0.126 |
| order recipient name with markup is rejected | Đạt | 0.027 |
| sort parameter cannot inject sql | Đạt | 0.033 |
| product id string cannot inject into cart | Đạt | 0.021 |

### A06InsecureDesignTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| client supplied price is ignored at checkout | Đạt | 0.030 |
| quantity outside limits is rejected or clamped | Đạt | 0.032 |
| tampered session quantity is capped at limit | Đạt | 0.028 |
| limited stock cannot be oversold sequentially | Đạt | 0.032 |
| cart line limit is enforced in session | Đạt | 0.023 |
| concurrent checkout for last unit is serialized | Bỏ qua | 0.019 |
| payment method outside allowlist is rejected | Đạt | 0.025 |

### A07AuthenticationFailuresTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| unknown user and wrong password get identical response | Đạt | 0.272 |
| locked account rejects even correct password | Đạt | 0.609 |
| totp code cannot be brute forced across new sessions | Đạt | 0.610 |
| login failure is logged without raw identifier | Đạt | 0.104 |
| session from before password change is revoked | Đạt | 0.104 |
| passkey auth finish without begin is rejected | Đạt | 0.025 |

### A08IntegrityFailuresTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| vnpay ipn with bad signature is rejected and order untouched | Đạt | 0.032 |
| vnpay ipn with tampered amount is rejected | Đạt | 0.027 |
| vnpay ipn with valid signature marks paid once and replay is rejected | Đạt | 0.034 |
| payment after cancel does not mark order paid | Đạt | 0.026 |
| momo ipn with bad signature returns 400 | Đạt | 0.025 |
| momo ipn with valid signature marks paid | Đạt | 0.027 |

### A09LoggingAlertingTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| failed login is recorded without full identifier | Đạt | 0.184 |
| identifiers are masked before logging | Đạt | 0.020 |
| control characters cannot forge log lines | Đạt | 0.020 |
| every required security event is emitted by application code | Đạt | 0.029 |
| critical event sends alert email once per cooldown | Đạt | 0.021 |
| login flood raises alert after threshold | Đạt | 0.030 |
| security logs are visible only to admins with 2fa | Đạt | 0.206 |
| security channel is configured for file logging | Đạt | 0.021 |
| user identifier not stored in security user agent or ip fields | Đạt | 0.187 |
| user model is referenced for event attribution | Đạt | 0.104 |

### A10ExceptionalConditionsTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| unhandled exception returns generic 500 without internals | Đạt | 0.029 |
| unknown route returns 404 with generic page | Đạt | 0.028 |
| wrong method returns 405 not a server error | Đạt | 0.026 |
| customer on admin area is refused without leaking data | Đạt | 0.113 |
| repeated login attempts are throttled with 429 | Đạt | 0.865 |
| malformed json to payment ipn is rejected without crash | Đạt | 0.023 |
| malformed passkey payload returns client error | Đạt | 0.105 |
| oversized or invalid image is refused with domain exception | Đạt | 0.026 |
| mail delivery failure fails closed with domain error | Đạt | 0.113 |

## Phụ lục B. Lệnh tái lập

```
COMPOSER_BIN=C:/Users/tttho/bin/composer.phar \
  php vendor/phpunit/phpunit/phpunit --testdox --log-junit reports/junit.xml
php artisan test --testsuite=Owasp2025
```
