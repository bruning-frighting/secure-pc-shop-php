# Inventory thành phần SecurePC (Laravel 13, PHP 8.4)

Phạm vi: mã nguồn trong thư mục `APP` (đường dẫn tương đối tính từ `APP`). Mọi mục đều đọc từ mã nguồn. Ký hiệu `chưa xác minh` nghĩa là chưa đọc được hoặc không có bằng chứng trong mã.

Tổng quan số lượng đã xác minh: 18 controller cụ thể + 1 base `Controller` + 1 trait `LoginFlow`; 4 middleware; 15 FormRequest; 11 service; 9 file Support; 12 model; 5 exception; 4 command Artisan; 1 ServiceProvider; 10 nhóm view với 55 file Blade.

## 1. Controllers

| Thành phần | Vị trí | Vai trò | Phụ thuộc chính |
|---|---|---|---|
| ShopController | `app/Http/Controllers/ShopController.php` | Trang chủ, danh mục, tìm kiếm (LIKE đã escape), chi tiết sản phẩm, đánh giá (chỉ người đã mua), trang chính sách. | Product, Category, Review, Order, `Support\Like`, `ReviewRequest` |
| CartController | `app/Http/Controllers/CartController.php` | Xem, thêm, sửa số lượng, xóa dòng giỏ. Session chỉ lưu `[productId => qty]`; giá đọc lại từ CSDL. | `Support\Cart`, `Support\SafeRedirect`, Product |
| CheckoutController | `app/Http/Controllers/CheckoutController.php` | Đặt hàng, trang đơn hoàn tất, trang thanh toán đơn online, hủy đơn, tra cứu đơn bằng OTP, callback/IPN VNPay và MoMo. | `CheckoutService`, `OrderService`, `Payments`, `Otp`, `Notify`, `FieldCrypto`, `Support\VietQr`, `SecurityLog` |
| MockpayController | `app/Http/Controllers/MockpayController.php` | Cổng thanh toán giả lập (`/cong-thanh-toan-thu-nghiem/*`, `/vnpay`, `/momo`); trả 404 khi mock không bật; xác thực chữ ký bằng khóa mock. | `Payments`, `OrderService::applyPaymentResult` |
| PasskeyController | `app/Http/Controllers/PasskeyController.php` | Đăng ký và đăng nhập passkey (WebAuthn) qua bốn endpoint `begin`/`finish`; RP ID lấy từ host của `public_base_url`. | thư viện WebAuthn, `Totp` (khóa tạm khi đăng nhập), `LoginFlow`, `WebAuthnCredential` |
| Auth\LoginController | `app/Http/Controllers/Auth/LoginController.php` | Đăng nhập bằng email hoặc số điện thoại; khóa tài khoản theo số lần sai; thông báo lỗi chung. | `LoginRequest`, `Passwords`, `LoginFlow`, `SecurityLog` |
| Auth\RegisterController | `app/Http/Controllers/Auth/RegisterController.php` | Đăng ký khách hàng, xác minh email bằng OTP, gửi lại mã. | `RegisterRequest`, `CodeRequest`, `Passwords`, `Otp`, `FieldCrypto` |
| Auth\TwoFactorController | `app/Http/Controllers/Auth/TwoFactorController.php` | Bước xác thực 2FA sau mật khẩu: TOTP, OTP email, OTP SMS; khóa theo số lần sai. | `Totp`, `Otp`, `Notify`, `LoginFlow` |
| Auth\PasswordResetController | `app/Http/Controllers/Auth/PasswordResetController.php` | Quên mật khẩu: gửi OTP qua email hoặc SMS, đặt mật khẩu mới, tăng `session_version`. | `ForgotPasswordRequest`, `ResetPasswordRequest`, `Otp`, `PasswordPolicy`, `Passwords` |
| Auth\Concerns\LoginFlow (trait) | `app/Http/Controllers/Auth/Concerns/LoginFlow.php` | Dùng chung cho login, đăng ký và passkey: làm mới session, chuyển sang xác minh email, chuyển sang 2FA, hoàn tất đăng nhập. | `SessionGuard::start`, `SafeRedirect`, `SecurityLog` |
| Account\ProfileController | `app/Http/Controllers/Account/ProfileController.php` | Xem và sửa hồ sơ, địa chỉ (mã hóa), đổi số điện thoại (yêu cầu mật khẩu hiện tại), xác minh SĐT bằng OTP SMS. | `ProfileRequest`, `FieldCrypto`, `Otp`, `Address` |
| Account\SecurityController | `app/Http/Controllers/Account/SecurityController.php` | Đổi mật khẩu, đăng xuất mọi thiết bị, bật/tắt TOTP, bật/tắt MFA email/SMS, thu hồi passkey. | `Passwords`, `Totp`, `Otp`, `PasswordConfirmRequest`, `ChangePasswordRequest` |
| Account\OrderController | `app/Http/Controllers/Account/OrderController.php` | Danh sách và chi tiết đơn của khách; truy vấn luôn lọc theo `user_id` đăng nhập (chống IDOR), không tìm thấy thì 404. | Order, OrderItem |
| Admin\DashboardController | `app/Http/Controllers/Admin/DashboardController.php` | Thống kê doanh thu và số liệu bảo mật. Với driver `sqlsrv` gọi thủ tục `dbo.usp_sales_summary`; với driver khác dùng Eloquent. | Order, User, `DB` |
| Admin\ProductController | `app/Http/Controllers/Admin/ProductController.php` | Danh sách, thêm, sửa, ẩn/hiện sản phẩm; tải và quản lý ảnh (ẩn ảnh, đặt ảnh đại diện). | `ProductRequest`, `Support\ImageUploader`, Product, ProductImage |
| Admin\CategoryController | `app/Http/Controllers/Admin/CategoryController.php` | Danh sách, thêm, sửa danh mục; slug sinh tự động khi tạo. | `CategoryRequest`, Category |
| Admin\OrderController | `app/Http/Controllers/Admin/OrderController.php` | Danh sách đơn, chi tiết đơn (giải mã phone/email/address), đổi trạng thái và trạng thái thanh toán, xác nhận chuyển khoản, hủy đơn. | `OrderStatusRequest`, `OrderService`, `FieldCrypto`, `SecurityLog` |
| Admin\UserController | `app/Http/Controllers/Admin/UserController.php` | Tìm khách hàng (email, SĐT đã che), khóa/mở khóa; không tự khóa mình và không khóa admin khác. | User, `SecurityLog` |
| Admin\LogController | `app/Http/Controllers/Admin/LogController.php` | Xem nhật ký bảo mật (`security_events`, tối đa 300 dòng) và nhật ký kiểm toán CSDL (`db_audit_log`, tối đa 200 dòng); có bảng nhãn tiếng Việt. | SecurityEvent, DbAuditLog |

Ghi chú: kế hoạch trước ghi 21 controller; số đếm thực tế là 18 controller cụ thể cộng base `Controller` và trait `LoginFlow`.

## 2. Middleware, alias, throttle và CSP

### 2.1 Middleware

| Thành phần | Vị trí | Vai trò | Phụ thuộc chính |
|---|---|---|---|
| SecurityHeaders | `app/Http/Middleware/SecurityHeaders.php` | Gắn nonce CSP cho mỗi request; đặt các header bảo mật; `Cache-Control: no-store` cho trang nhạy cảm; xóa `Server` và `X-Powered-By`. | `config('security.https')`, View share `cspNonce` |
| SessionGuard | `app/Http/Middleware/SessionGuard.php` | Kiểm tra phiên: `session_version`, `is_active`, hết hạn tuyệt đối (8 giờ), hết hạn nhàn rỗi (30 phút). Phiên lỗi thì đăng xuất và chuyển về đăng nhập. | `config('security.session_absolute_hours')`, `config('session.lifetime')` |
| RequireRole | `app/Http/Middleware/RequireRole.php` | Kiểm tra vai trò `admin` hoặc `customer` (tham số). Admin vào trang khách bị chuyển về dashboard; khách vào trang admin bị 403 và ghi `access_denied`. | `SecurityLog`, `RequireAdmin2fa` (với admin) |
| RequireAdmin2fa | `app/Http/Middleware/RequireAdmin2fa.php` | Khi `security.admin_require_2fa` bật, admin chưa có MFA chỉ được vào route `account.*` và `auth.logout`; còn lại chuyển đến `account.security`. | `User::has_mfa`, `SecurityLog` |

### 2.2 Alias (bootstrap/app.php)

| Alias | Ánh xạ | Ghi chú |
|---|---|---|
| `auth.shop` | `Authenticate` (framework) | Chuyển khách chưa đăng nhập về `auth.login` (cấu hình `redirectGuestsTo`) |
| `customer` | `RequireRole:customer` | Dùng cho nhóm route khách |
| `admin` | `RequireRole:admin` | Dùng cho nhóm `/quan-tri`, kèm `RequireAdmin2fa` |

Middleware `SecurityHeaders` và `SessionGuard` nằm trong nhóm `web`. Không có middleware nào định nghĩa theo tên limiter; mọi giới hạn tốc độ là `throttle:N,M` gắn trực tiếp trên route.

### 2.3 Throttle theo route (từ `routes/*.php`)

| Route | Giới hạn |
|---|---|
| `/tim-kiem` | `throttle:60,1` |
| `/san-pham/{slug}/danh-gia` (POST) | `throttle:5,1` |
| `/thanh-toan` (POST) | `throttle:10,1` |
| `/don-hang/{code}/thanh-toan` (GET) | `throttle:20,1` |
| `/tra-cuu-don-hang` (POST) | `throttle:10,60` |
| `/tra-cuu-don-hang/xac-thuc` (POST) | `throttle:10,1` |
| `/thanh-toan/vnpay/ipn`, `/thanh-toan/momo/ipn` | `throttle:60,1` |
| `/dang-ky` (POST) | `throttle:5,60` |
| `/xac-minh-email` (POST) | `throttle:10,1` |
| `/xac-minh-email/gui-lai` | `throttle:5,60` |
| `/dang-nhap` (POST) | `throttle:10,1` |
| `/dang-nhap/xac-thuc` (POST) | `throttle:10,1` |
| `/dang-nhap/xac-thuc/gui-ma` | `throttle:5,10` |
| Passkey đăng nhập (begin/finish) | `throttle:10,1` |
| `/quen-mat-khau` (POST) | `throttle:5,60` |
| `/dat-lai-mat-khau` (POST) | `throttle:10,60` |
| Tài khoản: gửi/xác nhận SĐT, đổi mật khẩu, đăng xuất mọi nơi, bật/tắt TOTP, MFA email/SMS | `throttle:5,1` hoặc `throttle:10,1` (xem `routes/auth.php`) |

Lớp giới hạn tốc độ thứ hai nằm ở nginx: `limit_req` 20 r/s theo IP (burst 40) và 10 r/phút cho các trang đăng nhập/đăng ký/quên mật khẩu (xem mục 9).

### 2.4 Chuỗi CSP đầy đủ (SecurityHeaders.php:29-31, và phần thêm có điều kiện)

Chuỗi được ghép theo đúng thứ tự trong mã:

```
default-src 'self'; script-src 'self' 'nonce-{nonce}'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action https://sandbox.vnpayment.vn https://test-payment.momo.vn https://payment.momo.vn; frame-ancestors 'none'
```

- `{nonce}` là chuỗi `Str::random(22)` sinh cho mỗi request.
- Khi `config('security.https')` bật, nối thêm `; upgrade-insecure-requests` và header HSTS `max-age=31536000; includeSubDomains`.
- Các header khác: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()`, `Cross-Origin-Opener-Policy: same-origin`, `Cross-Origin-Resource-Policy: same-origin`.
- `Cache-Control: no-store` khi người dùng đã đăng nhập hoặc path bắt đầu bằng `/tai-khoan`, `/quan-tri`, `/thanh-toan`, `/don-hang`, `/tra-cuu`, `/dat-lai`, `/xac-minh`.

## 3. FormRequest

Tất cả FormRequest có `authorize()` trả về `true`. Kiểm tra quyền nằm ở middleware và controller.

| Thành phần | Vị trí | Vai trò (rule chính) | Phụ thuộc chính |
|---|---|---|---|
| RegisterRequest | `app/Http/Requests/RegisterRequest.php` | Họ tên 2-120 ký tự, lọc ký tự nguy hiểm (regex NAME_RE); email ≤255; SĐT di động hợp lệ; mật khẩu theo chính sách; xác nhận trùng; `agree` bắt buộc; trường `website` làm honeypot (`max:0`), nếu có giá trị thì ghi `bot_register_blocked` và chuyển về đăng nhập. | `PasswordPolicy`, `Address::isValidMobile` |
| LoginRequest | `app/Http/Requests/LoginRequest.php` | `identifier` ≤255; `password` ≤128; `next` ≤2048 (đích chuyển hướng vẫn được lọc bởi `SafeRedirect`). | — |
| TwoFactor (CodeRequest) | `app/Http/Requests/CodeRequest.php` | `code` là chuỗi đúng 6 chữ số (`digits:6`). | — |
| ForgotPasswordRequest | `app/Http/Requests/ForgotPasswordRequest.php` | `identifier` ≤255 (email hoặc SĐT). | — |
| ResetPasswordRequest | `app/Http/Requests/ResetPasswordRequest.php` | `code` 6 chữ số; mật khẩu theo chính sách; xác nhận trùng. | `PasswordPolicy` |
| ChangePasswordRequest | `app/Http/Requests/ChangePasswordRequest.php` | Mật khẩu hiện tại ≤128; mật khẩu mới theo chính sách; xác nhận trùng. | `PasswordPolicy` |
| PasswordConfirmRequest | `app/Http/Requests/PasswordConfirmRequest.php` | `password` ≤128, dùng để xác nhận lại trước thao tác nhạy cảm (tắt TOTP, đổi kênh MFA). | — |
| ProfileRequest | `app/Http/Requests/ProfileRequest.php` | Họ tên 2-120 (NAME_RE); SĐT di động bắt buộc; `current_password` bắt buộc khi đổi SĐT; đường phố (STREET_RE) tùy chọn. | `Address` |
| PasskeyNameRequest | `app/Http/Requests/PasskeyNameRequest.php` | Tên khóa tùy chọn ≤60, theo NAME_RE. | — |
| CheckoutRequest | `app/Http/Requests/CheckoutRequest.php` | Người nhận 2-120 (NAME_RE); SĐT di động; email `rfc`; tỉnh và phường mã ≤10 (phường phải thuộc tỉnh); đường phố 5-150 (STREET_RE); ghi chú ≤500; `payment_method` thuộc `cod,bank,vnpay,momo`. | `Address::isValid`, `Address::isValidMobile` |
| OrderLookupRequest | `app/Http/Requests/OrderLookupRequest.php` | Mã đơn đúng dạng `PC` + 10 ký tự `[A-Z0-9]`; SĐT di động hợp lệ. | `Address` |
| ProductRequest | `app/Http/Requests/ProductRequest.php` | Tên ≥3 ≤200; SKU `[A-Z0-9-]{3,50}` duy nhất (bỏ qua chính sản phẩm đang sửa); thương hiệu 1-60; danh mục tồn tại; giá 1.000-2.000.000.000; giá cũ (nếu có) không nhỏ hơn giá bán; tồn kho 0-100.000; bảo hành 0-120 tháng; mô tả, thông số, nổi bật có giới hạn độ dài; mỗi ảnh ≤2 MB, số ảnh tối đa `ImageUploader::MAX_IMAGES`. | `ImageUploader::MAX_IMAGES`, Category |
| CategoryRequest | `app/Http/Requests/CategoryRequest.php` | Tên 2-100; icon thuộc danh sách `ICONS`; `sort_order` 0-999; `is_active` boolean. | — |
| OrderStatusRequest | `app/Http/Requests/OrderStatusRequest.php` | `status` thuộc khóa của `Order::ORDER_STATUS`; `payment_status` thuộc khóa của `Order::PAYMENT_STATUS`. | Order |
| ReviewRequest | `app/Http/Requests/ReviewRequest.php` | Điểm 1-5; nội dung 5-1000 ký tự. | — |

## 4. Services

Mọi service nằm trong `app/Services/`. Chữ ký dưới đây là các method public chính.

| Thành phần | Vị trí | Vai trò | Chữ ký / ghi chú |
|---|---|---|---|
| CheckoutService | `app/Services/CheckoutService.php` | Tạo đơn trong một transaction: khóa dòng sản phẩm (`lockForUpdate`), kiểm tra hiệu lực, số lượng 1-10, tồn kho; trừ tồn; tính phí ship; mã hóa thông tin người nhận. | `placeOrder(array $cart, array $data, ?int $userId): Order`. Trạng thái ban đầu `awaiting_payment` với `bank`, `vnpay`, `momo`; còn lại `pending`. `order_code` = `PC` + 10 ký tự từ CSPRNG. |
| FieldCrypto | `app/Services/FieldCrypto.php` | Mã hóa và giải mã trường nhạy cảm bằng AES-256-GCM; tạo HMAC tra cứu SĐT. | `encrypt(?string): ?string` (định dạng `v1:` + base64(nonce12 ‖ ct ‖ tag16), AAD `secure-pc-shop`); `decrypt(?string): ?string` (ném `DecryptionFailed`); `phoneHash(string): string` (HMAC-SHA256, khóa suy từ `DATA_ENCRYPTION_KEY`). |
| Notify | `app/Services/Notify.php` | Gửi email (SMTP) và SMS (Twilio; WhatsApp khi kênh là `whatsapp`). Môi trường không có SMTP thì ghi ra log; lỗi khi production ném `DeliveryError`. | `sendEmail(string $to, string $subject, string $text, ?string $html = null): void`; `sendSms(string $phone, string $text): void`; `phoneChannel(): string`; `toE164Vn(string): string`. Thuộc tính `static $outbox` chỉ dùng khi test. |
| OrderService | `app/Services/OrderService.php` | Hủy đơn (hoàn tồn kho), áp kết quả thanh toán từ cổng (IPN hoặc return). | `cancel(Order $order, string $actor): void` (chỉ khi trạng thái `pending` hoặc `awaiting_payment` và chưa thanh toán). `applyPaymentResult(string $provider, string $txnRef, int $amount, bool $success, string $gatewayTxnNo, string $code): array{0:string,1:string}`. |
| Otp | `app/Services/Otp.php` | Tạo, lưu HMAC và xác thực mã OTP; giới hạn số lần thử và thời hạn; chỉ dùng một lần. | `PURPOSES` = `verify_email`, `verify_phone`, `reset_password`, `login_2fa`, `enable_mfa`, `order_lookup`. `issue(string $purpose, string $channel, string $target, ?int $userId, ?string $ref = null): int`; `verify(int $otpId, string $code, string $purpose, ?int $userId = null, ?string $ref = null): bool`; `targetHash(string): string`. Ngưỡng: `otp_max_attempts` = 5, `otp_resend_seconds` = 60, `otp_ttl_minutes` mặc định 5. |
| PasswordPolicy | `app/Services/PasswordPolicy.php` | Kiểm tra độ mạnh mật khẩu. | `problems(string $pw, string $email = ''): list<string>`: 10-128 ký tự, có chữ thường, hoa, số, ký tự đặc biệt; không nằm trong danh sách mật khẩu phổ biến; không chứa phần local của email (từ 4 ký tự). |
| Passwords | `app/Services/Passwords.php` | Băm và kiểm tra mật khẩu bằng Argon2id. | `hash(string): string` (m=65536, t=3, p=2); `verify(string, ?string): bool` (luôn chạy `dummyVerify` khi hash null); `needsRehash`; `dummyVerify(): void`. |
| Payments | `app/Services/Payments.php` | Tạo URL thanh toán VNPay, ký và xác thực chữ ký VNPay (HMAC-SHA512), tạo và xác thực chữ ký MoMo, gọi API tạo thanh toán MoMo. Chế độ mock khi không có khóa thật và không phải production. | `newTxnRef(string $orderCode): string`; `vnpayPaymentUrl(Order $order, string $txnRef, string $clientIp): string`; `vnpaySign(array): string`; `vnpayVerify(array): bool`; `momoCreatePayment(Order $order, string $txnRef): string`; `momoVerify(array): bool`; `vnpayIsMock()`, `momoIsMock()`, `isMock()`. |
| SecurityLog | `app/Services/SecurityLog.php` | Ghi sự kiện bảo mật vào bảng `security_events` và kênh log `security`; gửi cảnh báo email có cooldown cho một số sự kiện; cảnh báo flood đăng nhập. | `event(string $event, ?string $detail = null, ?int $userId = null): void`; `mask(string): string` (email `a***@domain`, SĐT `012****789`); `clean(...)` (bỏ ký tự điều khiển, giới hạn độ dài). Sự kiện cảnh báo: `payment_bad_signature`, `payment_amount_mismatch`, `field_tamper`, `account_locked`. |
| SqlScriptRunner | `app/Services/SqlScriptRunner.php` | Tách script SQL theo dòng `GO`, thay placeholder `{{...}}`, và chạy SQL bằng kết nối `sqlsrv_admin`. Dùng cho các lệnh `db:setup`, `db:backup`, `db:restore`. | `batches(string): list<string>`; `render(string $sql, string $database, array $placeholders): string` (escape dấu nháy, `USE SecurePC` thành `USE [db]`); `run(string $sql): void`; `assertIdentifier(string): void`; `literal(string): string`. |
| Totp | `app/Services/Totp.php` | Tạo khóa TOTP (RFC 6238), xác thực mã với cửa sổ ±1 bước, chống dùng lại cùng một bước, khóa tạm sau nhiều lần sai. | `newSecret(): string`; `verify(User $user, string $code): bool` (giải mã `totp_secret_enc`, cập nhật `totp_last_counter` nguyên tử); `isLocked(User): bool`; `recordFailure(User): void`; `clearFailures(User): void`. Trạng thái khóa lưu trong cache. |

### 4.1 Trạng thái đơn hàng (OrderService, Admin\OrderController)

`Admin\OrderController::STATUS_NEXT` định nghĩa các chuyển trạng thái đơn được phép:

| Từ | Tới |
|---|---|
| `pending` | `awaiting_payment`, `paid`, `processing`, `cancelled` |
| `awaiting_payment` | `pending`, `paid`, `cancelled` |
| `paid` | `processing`, `shipping`, `completed` |
| `processing` | `shipping`, `completed` |
| `shipping` | `completed` |
| `completed`, `cancelled` | (không có) |

Trạng thái thanh toán (`PAYMENT_NEXT`): `unpaid` → `paid`; `failed` → `unpaid`, `paid`; `paid` → `refunded`; `refunded` → (không có). Hủy đơn từ admin gọi `OrderService::cancel`. Chuyển sang `paid` hoặc `refunded` yêu cầu có giao dịch thanh toán (`needsTransaction`).

## 5. Support

| Thành phần | Vị trí | Vai trò | Phụ thuộc chính |
|---|---|---|---|
| Address | `app/Support/Address.php` | Danh mục tỉnh/phường (sau sắp xếp 2025) đọc từ `public/data/vn-address.json`; kiểm tra mã tỉnh và phường thuộc đúng tỉnh; chuẩn hóa và kiểm tra SĐT di động (+84 và 84 về 0). | `public/data/vn-address.json`; hằng `STREET_RE`, `MOBILE_RE` |
| Cart | `app/Support/Cart.php` | Đọc và ghi giỏ trong session; lấy dòng giỏ với giá hiện tại từ CSDL (bỏ sản phẩm ẩn hoặc xóa); tính tạm tính và phí ship; kẹp số lượng 1-10; giới hạn 30 dòng; chặn tài khoản admin mua hàng. | Product, `payments.shipping`, session |
| ErrorPage | `app/Support/ErrorPage.php` | Ánh xạ ngoại lệ sang mã HTTP và thông báo tiếng Việt chung; không trả chi tiết nội bộ. | `HttpExceptionInterface` |
| ImageUploader | `app/Support/ImageUploader.php` | Kiểm tra ảnh tải lên (≤2 MB, MIME thật bằng finfo, `getimagesize`, ≤30 triệu điểm ảnh), giải mã và mã hóa lại WebP cạnh dài ≤1400 px, đặt tên ngẫu nhiên và ghi vào `public/uploads`. | GD (`imagecreatefromstring`, `imagewebp`); hằng `MAX_IMAGES` = 6 |
| Like | `app/Support/Like.php` | Escape ký tự đặc biệt của LIKE (`\`, `%`, `_`, `[`) để dùng với `ESCAPE '\'`. | ShopController |
| SafeRedirect | `app/Support/SafeRedirect.php` | Chỉ chấp nhận đường dẫn tương đối cùng origin (chặn `//`, `/\`, scheme, host) để chống open redirect. | LoginFlow, CartController |
| SecurityExceptionLogger | `app/Support/SecurityExceptionLogger.php` | Ghi `csrf_failed` (419) và `access_denied` (403) theo tên route; bỏ qua nếu middleware đã ghi (`security_logged`). | `SecurityLog`, `bootstrap/app.php` |
| VietQr | `app/Support/VietQr.php` | Tạo payload VietQR (EMVCo, NAPAS 247, CRC-16) và ảnh PNG dạng data URI; tạo hoàn toàn trên máy chủ. | `endroid/qr-code` (Builder, PngWriter) |
| helpers.php | `app/Support/helpers.php` | Hàm toàn cục `money()` (định dạng VND kiểu Việt Nam) và `vn_datetime()` (UTC sang UTC+7). | Carbon |

## 6. Models

Quy ước chung: các model dùng `public $timestamps = false`, khai báo `$fillable` và `casts()`. Cột `role`, `is_active`, `session_version`, `failed_logins`, `locked_until`, `totp_*`, `mfa_*` của `User` không nằm trong `$fillable`.

| Model | Bảng | Quan hệ | Cast và cột đặc biệt |
|---|---|---|---|
| User | `users` | `passkeys()` (HasMany WebAuthnCredential, chỉ `is_active`), `orders()`, `reviews()` | Cast: `email_verified`, `phone_verified`, `is_active`, `totp_enabled`, `mfa_email`, `mfa_sms` (bool); `failed_logins`, `session_version`, `totp_last_counter` (int); `locked_until`, `last_login_at`, `password_changed_at`, `created_at` (datetime). Accessor: `is_admin`, `mfa_methods`, `has_mfa`. `hidden`: `password_hash`, `phone_enc`, `phone_hash`, `address_enc`, `totp_secret_enc`. Cột mã hóa: `phone_enc`, `address_enc`, `totp_secret_enc`; tra cứu bằng `phone_hash`. |
| Order | `orders` | `user()`, `items()`, `transactions()`; `isGuest()` | Cast: `subtotal`, `shipping_fee`, `total` (int); `created_at`, `paid_at` (datetime). Cột mã hóa không khai báo cast mà giải mã thủ công bằng `FieldCrypto`: `phone_enc`, `email_enc` (nullable), `address_enc`. Hằng: `ORDER_STATUS`, `PAYMENT_STATUS`, `PAYMENT_METHODS`. |
| OrderItem | `order_items` | `order()`, `product()` | `unit_price`, `quantity` (int). |
| PaymentTransaction | `payment_transactions` | `order()` | `amount` (int); `created_at`, `updated_at`. |
| Product | `products` | `category()`, `images()` (ảnh active theo `sort_order`), `reviews()`; `scopeActive` | Cast: `price`, `old_price`, `stock`, `warranty_months` (int); `is_active`, `is_featured` (bool). Method: `discountPercent()`, `highlightList()`, `specRows()`, `cover()`. |
| ProductImage | `product_images` | `product()` | `sort_order` (int), `is_active` (bool). |
| Category | `categories` | `products()`; `scopeActive` | `sort_order` (int), `is_active` (bool). |
| Review | `reviews` | `product()`, `user()` | `rating` (int), `created_at`. |
| OtpCode | `otp_codes` | — | `user_id`, `attempts` (int); `expires_at`, `consumed_at`, `created_at`. Lưu `target_hash`, `code_hash` (HMAC), không lưu bản rõ. |
| WebAuthnCredential | `webauthn_credentials` | `user()` | `sign_count` (int); `is_active` (bool); `created_at`, `last_used_at`. Chỉ lưu khóa công khai. |
| SecurityEvent | `security_events` | — | `created_at` (datetime). |
| DbAuditLog | `db_audit_log` | — | Chỉ đọc; `record_id` (int), `changed_at` (datetime). Bảng do trigger ghi trên SQL Server. |

## 7. Exception, Console Command và Provider

### 7.1 Exception (app/Exceptions/)

| Thành phần | Vị trí | Vai trò | Ghi chú |
|---|---|---|---|
| ConfigurationError | `app/Exceptions/ConfigurationError.php` | Cấu hình bí mật hoặc môi trường sai hoặc thiếu. | Dùng trong các command `db:*` và `RequireRole` (vai trò không hợp lệ). |
| DecryptionFailed | `app/Exceptions/DecryptionFailed.php` | Ciphertext bị sửa hoặc sai khóa; không bao giờ trả chuỗi thay thế. | Thrown bởi `FieldCrypto::decrypt`. |
| DeliveryError | `app/Exceptions/DeliveryError.php` | Gửi email hoặc SMS thất bại; thông báo cho người dùng không chứa chi tiết nhà cung cấp. | Thrown bởi `Notify` ở production. |
| OtpError | `app/Exceptions/OtpError.php` | Lỗi nghiệp vụ OTP (chờ gửi lại, không gửi được); thông báo dùng trực tiếp cho người dùng. | Thrown bởi `Otp`. |
| PaymentUnavailable | `app/Exceptions/PaymentUnavailable.php` | Cổng thanh toán timeout hoặc lỗi kết nối; đơn không đổi trạng thái. | Lớp đã khai báo nhưng chưa thấy nơi nào `throw` (xem mục 12). |

### 7.2 Console Command (app/Console/Commands/)

| Thành phần | Vị trí | Vai trò | Ghi chú |
|---|---|---|---|
| DbSetup (`db:setup`) | `app/Console/Commands/DbSetup.php` | Dựng CSDL SQL Server từ `database/01_schema.sql` đến `06_laravel.sql` bằng tài khoản `sqlsrv_admin`; `--test` dùng `DB_TEST_DATABASE`; `--reset` xóa và dựng lại (cần xác nhận). | Thay placeholder `APP_PASSWORD`, `REPORT_PASSWORD`, `BACKUP_PASSWORD`, `MASTER_KEY_PASSWORD`, `AUDIT_DIR` từ biến môi trường; thiếu biến thì báo tên biến. |
| DbBackup (`db:backup`) | `app/Console/Commands/DbBackup.php` | `BACKUP DATABASE ... WITH CHECKSUM, COMPRESSION` vào `DB_BACKUP_DIR`; ghi sidecar `.bak.sha256`. | Dùng `SqlScriptRunner::run`. |
| DbRestore (`db:restore`) | `app/Console/Commands/DbRestore.php` | Khôi phục từ `DB_BACKUP_DIR`; chỉ nhận tên file nằm trực tiếp trong thư mục; từ chối nếu thiếu hoặc sai `.sha256`. | Chống path traversal bằng `realpath`. |
| SecretsGenerate (`secrets:generate`) | `app/Console/Commands/SecretsGenerate.php` | Sinh `APP_KEY`, `DATA_ENCRYPTION_KEY`, `OTP_HMAC_KEY`, `MOCK_GATEWAY_SECRET` còn thiếu trong tệp `.env` (hoặc `--env=`); ghi tệp tạm rồi đổi tên, quyền 0600. | Không in giá trị bí mật. `--force` tạo lại toàn bộ. |

### 7.3 Provider

| Thành phần | Vị trí | Vai trò | Ghi chú |
|---|---|---|---|
| AppServiceProvider | `app/Providers/AppServiceProvider.php` | View composer cho `layouts.base`: cung cấp `shop` (từ `config('shop')` và ngưỡng free ship), `navCategories` (danh mục đang bật, trừ khi route là `admin.*`), `cartCount`. | Không định nghĩa named rate limiter. |

`bootstrap/providers.php` chỉ đăng ký `AppServiceProvider`.

## 8. Views (resources/views/)

Tổng cộng 55 file Blade trong 10 nhóm. Nhóm theo thư mục:

| Nhóm | File | Vai trò |
|---|---|---|
| layouts | `layouts/base.blade.php`, `layouts/admin.blade.php` | Khung giao diện cho khách (có view composer) và cho trang quản trị. |
| components | `components/flashes.blade.php`, `components/icon.blade.php`, `components/shop/field.blade.php`, `components/shop/product-card.blade.php`, `components/shop/product-img.blade.php`, `components/shop/status-badges.blade.php` | Thành phần dùng lại: thông báo flash, icon SVG, ô nhập, thẻ sản phẩm, ảnh sản phẩm, huy hiệu trạng thái. |
| shop | `shop/_page.blade.php`, `shop/home.blade.php`, `shop/list.blade.php`, `shop/product.blade.php`, `shop/privacy.blade.php`, `shop/terms.blade.php`, `shop/returns.blade.php`, `shop/credits.blade.php` | Trang chủ, danh sách, chi tiết sản phẩm và trang chính sách. `_page` là khung dùng chung cho trang chính sách. |
| cart | `cart/cart.blade.php` | Giỏ hàng. |
| checkout | `checkout/checkout.blade.php`, `checkout/_order.blade.php`, `checkout/done.blade.php`, `checkout/lookup.blade.php`, `checkout/lookup_verify.blade.php` | Form đặt hàng, thông tin đơn (dùng chung), trang hoàn tất, tra cứu đơn và nhập OTP tra cứu. |
| auth | `auth/_layout.blade.php`, `auth/_field.blade.php`, `auth/login.blade.php`, `auth/register.blade.php`, `auth/verify_email.blade.php`, `auth/twofa_verify.blade.php`, `auth/forgot.blade.php`, `auth/reset.blade.php` | Đăng nhập, đăng ký, xác minh email, 2FA, quên và đặt lại mật khẩu. |
| account | `account/_layout.blade.php`, `account/_address.blade.php`, `account/profile.blade.php`, `account/verify_phone.blade.php`, `account/security.blade.php`, `account/change_password.blade.php`, `account/totp_setup.blade.php`, `account/mfa_channel.blade.php`, `account/orders.blade.php`, `account/order_detail.blade.php` | Hồ sơ, xác minh SĐT, bảo mật, đổi mật khẩu, thiết lập TOTP, kênh MFA, đơn hàng của khách. |
| admin | `admin/dashboard.blade.php`, `admin/products.blade.php`, `admin/product_form.blade.php`, `admin/categories.blade.php`, `admin/category_form.blade.php`, `admin/orders.blade.php`, `admin/order_detail.blade.php`, `admin/users.blade.php`, `admin/logs.blade.php`, `admin/_partials/field.blade.php`, `admin/_partials/select.blade.php`, `admin/_partials/status_badge.blade.php`, `admin/_partials/pay_badge.blade.php` | Trang quản trị: dashboard, sản phẩm, danh mục, đơn hàng, người dùng, nhật ký. `_partials` là thành phần dùng lại. |
| mockpay | `mockpay/gateway.blade.php` | Trang cổng thanh toán giả lập. |
| errors | `errors/error.blade.php` | Trang lỗi chung (dùng bởi `bootstrap/app.php` và `ErrorPage`). |

## 9. Hạ tầng

| Thành phần | Vị trí | Vai trò | Ghi chú |
|---|---|---|---|
| Dockerfile | `Dockerfile` | Image `php:8.4.28-fpm-bookworm`; cài `msodbcsql18`, `pdo_sqlsrv`/`sqlsrv` 5.13.0, gd, intl, zip, opcache; chạy `composer audit --no-dev`; chạy với `USER www-data`; `EXPOSE 9000`; `ENTRYPOINT app-entrypoint`, `CMD php-fpm -F`. | Digest image chưa ghim (ghi trong chú thích của Dockerfile). |
| docker-compose.yml | `docker-compose.yml` | Bốn service: `db` (SQL Server 2022 CU27, TLS bắt buộc, không publish cổng, mạng `backend` internal), `app` (PHP-FPM, `read_only`, `cap_drop ALL`), `setup` (profile `setup`, đọc thêm `.env.admin`), `nginx` (publish 80 và 443, mạng `frontend`). | Volume: `dbdata`, `appstorage`, `bootstrapcache`, `uploads`. Tệp `deploy/mssql/certs/*` và `deploy/nginx/certs/*` không có trong repo; do `scripts/make_cert.sh` tạo. |
| nginx.conf | `deploy/nginx/nginx.conf` | Redirect 80 sang 443; TLS 1.2/1.3; `limit_req` và `limit_conn`; chặn file ẩn và thư mục nguồn (404); `/uploads/` chỉ phục vụ tĩnh, chặn script và SVG, CSP `default-src 'none'; img-src 'self'; sandbox`; `client_max_body_size` 2 MB, 12 MB cho `/quan-tri/san-pham`; chỉ `index.php` được chuyển cho PHP-FPM. | Zone `login` 10 r/phút cho đăng nhập, đăng ký, quên và đặt lại mật khẩu, xác minh email. |
| laravel-fastcgi.conf | `deploy/nginx/laravel-fastcgi.conf` | Snippet FastCGI tới `app:9000`; đặt tường minh `SCRIPT_FILENAME`, `HTTPS on`, `X-Forwarded-*` (ghi đè), vô hiệu `HTTP_PROXY` (chống httpoxy). | Không include `fastcgi_params` mặc định. |
| app-entrypoint.sh | `deploy/php/app-entrypoint.sh` | Nếu có CA nội bộ tại `/run/secrets/mssql-ca.pem` thì ghép vào bó CA và đặt `SSL_CERT_FILE`; sau đó `exec "$@"`. | Dùng cho `TrustServerCertificate=no`. |
| php-fpm.conf | `deploy/php/php-fpm.conf` | Cấu hình global của PHP-FPM: log ra stderr, `include` pool `www.conf`. | — |
| www.conf | `deploy/php/www.conf` | Pool `www`: `listen 9000`; `pm dynamic` (max 10 worker); `request_terminate_timeout 30s`; `security.limit_extensions .php`. | — |
| php.ini | `deploy/php/php.ini` | `expose_php Off`, `display_errors Off`, `allow_url_include Off`, `disable_functions` (exec, shell_exec, system, proc_open, popen và các hàm tương tự), `upload_max_filesize 2M`, `post_max_size 12M`, `max_file_uploads 8`, `session.use_strict_mode`, `session.cookie_httponly`, `opcache` bật, `date.timezone Asia/Ho_Chi_Minh`. | Ghi vào `zz-securepc.ini` trong image. |
| attack_demo.py | `scripts/attack_demo.py` | Chạy các kịch bản tấn công HTTP theo OWASP ở môi trường dev; in `[CHẶN]` hoặc `[LỌT]`. | Chỉ dùng trên máy dev. |
| check_db_security.py | `scripts/check_db_security.py` | Kiểm tra bảo mật CSDL từ bên ngoài bằng tài khoản `shop_app` (pyodbc, `Encrypt=yes;TrustServerCertificate=no`). | Không đọc tài khoản `sa` hay `DB_ADMIN_*`. |
| gen_secrets.py | `scripts/gen_secrets.py` | Sinh `.env` (bí mật ứng dụng, mật khẩu `shop_app`) và `.env.admin` (mật khẩu `sa`, admin ban đầu), quyền 600. | Không commit. |
| make_cert.sh | `scripts/make_cert.sh` | Tạo CA nội bộ và chứng chỉ TLS cho nginx (`deploy/nginx/certs/`) và SQL Server (`deploy/mssql/certs/`). | `ca.key` không mount vào container nào. |
| setup_db.sh | `scripts/setup_db.sh` | Dựng CSDL lần đầu (tạo DB, login `shop_app`, bảng, dữ liệu mẫu, admin ban đầu); yêu cầu `.env` và `.env.admin`. | Có tùy chọn `--reset`. |
| 01_schema.sql | `database/01_schema.sql` | Tạo 13 bảng (`users`, `webauthn_credentials`, `otp_codes`, `categories`, `products`, `product_images`, `reviews`, `orders`, `order_items`, `payment_transactions`, `security_events`, `db_audit_log`, ...), ràng buộc (CHECK vai trò, email, liên hệ đơn), chỉ mục, view `v_orders_report` và `v_product_sales`, thủ tục `usp_sales_summary`, trigger. | Trigger: `trg_users_protect_role` (chặn tạo admin hoặc đổi role từ ứng dụng), `trg_orders_lock_total` (chặn sửa tổng tiền), `trg_users_audit`, `trg_orders_audit`, `trg_products_audit`, `trg_webauthn_audit`, `trg_txn_audit`. |
| 02_security.sql | `database/02_security.sql` | Phân quyền: login `shop_app`, `shop_report`, `shop_backup`; master key và certificate sao lưu; role `role_web_app`, `role_report`; DENY trên `db_audit_log`, `security_events` (INSERT/UPDATE/DELETE), `users` và `orders` cho `role_report`; Dynamic Data Masking cho `users.email` và `orders.recipient_name`; `REVOKE CONNECT FROM guest`. | `role_web_app` có SELECT/INSERT/UPDATE trên các bảng nghiệp vụ, không có DELETE; có EXECUTE `usp_sales_summary`; có UNMASK. |
| 03_harden_server.sql | `database/03_harden_server.sql` | Tùy chọn: tắt các tính năng nguy hiểm của máy chủ SQL (`sp_configure`) và bật ghi log đăng nhập (AuditLevel 3). | Ảnh hưởng toàn máy chủ. |
| 04_tde.sql | `database/04_tde.sql` | Tùy chọn: TDE (certificate, database encryption key AES_256, `ENCRYPTION ON`). | Không hỗ trợ bản Express. |
| 05_sql_audit.sql | `database/05_sql_audit.sql` | Tùy chọn: SQL Server Audit ghi ra file (`AUDIT_DIR`), server spec và database spec. | — |
| 06_laravel.sql | `database/06_laravel.sql` | Tạo bảng `sessions`, `cache`, `cache_locks` cho SQL Server. | Khớp migration tương ứng. |
| Migration 0001_01_01_000000 | `database/migrations/0001_01_01_000000_create_shop_tables.php` | Tạo bảng nghiệp vụ và bảng `sessions` (13 bảng nghiệp vụ gồm `db_audit_log`). | Trên SQLite (demo) `db_audit_log` là bảng thường, không có trigger. |
| Migration 0001_01_01_000001 | `database/migrations/0001_01_01_000001_create_cache_table.php` | Tạo `cache`, `cache_locks`. | — |
| Migration 0001_01_01_000002 | `database/migrations/0001_01_01_000002_create_jobs_table.php` | Tạo `jobs`, `job_batches`, `failed_jobs`. | Hàng đợi chưa được dùng trong mã đã đọc (chưa xác minh). |
| DatabaseSeeder | `database/seeders/DatabaseSeeder.php` | Chỉ tạo một user bằng factory mặc định. | Không có dữ liệu cửa hàng. |
| DemoSeeder | `database/seeders/DemoSeeder.php` | Dữ liệu demo: danh mục, sản phẩm, ảnh, admin, khách, đơn COD và đơn VNPay đã thanh toán. | Chỉ chạy khi `APP_ENV=local`; ném `RuntimeException` ở môi trường khác. |
| Factories | `database/factories/{Category,Product,User,Order}Factory.php` | Tạo dữ liệu giả cho test và seeder. | — |

## 10. Cấu hình (config/)

Chỉ liệt kê tên khóa và ý nghĩa. Không ghi giá trị.

| Tệp | Khóa chính (ý nghĩa) |
|---|---|
| `config/security.php` | `data_encryption_key`, `otp_hmac_key` (khóa mã hóa và HMAC); `https` (bật cookie `__Host-`, HSTS, upgrade); `trust_proxy`; `max_failed_logins`, `lockout_minutes` (khóa đăng nhập); `mfa_max_failures`, `mfa_failure_window_minutes`; `session_absolute_hours`; `otp_ttl_minutes`, `otp_max_attempts`, `otp_resend_seconds`; `phone_otp_channel`; `twilio.*` (SID, token, số gửi, WhatsApp); `alert_email`, `alert_cooldown_seconds`, `alert_login_flood_threshold`, `alert_login_flood_window_minutes`; `admin_require_2fa` (được đọc bởi `RequireAdmin2fa`). |
| `config/payments.php` | `public_base_url` (RP ID và URL callback); `shipping.fee`, `shipping.free_from`; `vnpay.tmn_code`, `vnpay.hash_secret`, `vnpay.url`; `momo.partner_code`, `momo.access_key`, `momo.secret_key`, `momo.endpoint`; `mock.enabled` (bật khi `APP_ENV` khác production), `mock.secret`; `bank.bin`, `bank.name`, `bank.account_no`, `bank.account_name` (dùng cho VietQR). |
| `config/shop.php` | `name`, `hotline`, `email`, `address` (thông tin hiển thị ở chân trang). |
| `config/session.php` | `driver` (cố định `database`), `lifetime` (`SESSION_IDLE_MINUTES`), `encrypt`, `connection`, `table` = `sessions`, `cookie` (`__Host-sid` khi HTTPS), `secure`, `http_only`, `same_site` = `lax`. |
| `config/logging.php` | Kênh `stack`, `single`, `daily`, `security` (file `security.log`, giữ `SECURITY_LOG_DAYS`), `stderr`, `null`, `emergency`. |
| `config/hashing.php` | `driver` = `argon2id`; `memory` 65536, `threads` 2, `time` 3. |
| `config/mail.php` | Mailer mặc định `MAIL_MAILER`; `smtp` (host, port, user, password, timeout), `log`, `array`; `from` (`SMTP_FROM`, `SHOP_NAME`). |
| `config/database.php` | Kết nối `sqlite` (dùng cho demo và test), `sqlsrv` (ứng dụng, `shop_app`), `sqlsrv_admin` (chỉ lệnh `db:*`, đọc `DB_ADMIN_*`); `backup_dir` (`DB_BACKUP_DIR`). |
| `config/app.php`, `config/auth.php`, `config/cache.php`, `config/filesystems.php`, `config/queue.php`, `config/services.php` | Cấu hình mặc định của Laravel; không có khóa riêng của dự án được xác minh trong các tệp này (chưa xác minh chi tiết). |

## 11. Luồng chính

a. **Đăng ký.** `auth.register` (throttle 5/60 phút) → `RegisterRequest` (honeypot, NAME_RE, SĐT, `PasswordPolicy`) → `RegisterController::store` kiểm tra trùng email và `phone_hash` → tạo `User` (Argon2id, `phone_enc`, `phone_hash`, role `customer`, `session_version` 1) → `LoginFlow::startEmailVerification` → `Otp::issue('verify_email')` → `Notify::sendEmail` → `auth.verify_email` → `CodeRequest` → `Otp::verify` → `email_verified` = true → `afterPasswordOk`.

b. **Đăng nhập và 2FA.** `auth.login.store` (throttle 10/1 phút) → `LoginRequest` → tìm user theo email hoặc `phone_hash` → `Passwords::verify` (gọi `dummyVerify` khi không có user hoặc đang khóa) → tăng `failed_logins`; đủ 5 lần thì `locked_until` = 15 phút → nếu email chưa xác minh thì sang bước `a` → `afterPasswordOk`: có MFA thì lưu `mfa_uid` (TTL 600 giây) và chuyển sang `auth.login_2fa` → `TwoFactorController::verify`: TOTP qua `Totp::verify`, OTP email/SMS qua `Otp::verify('login_2fa')`; sai thì `Totp::recordFailure`, đủ ngưỡng thì khóa → `finishLogin`: `session()->invalidate()`, `Auth::login`, `SessionGuard::start`, ghi `last_login_at` và `login_success`. Passkey đi theo nhánh `PasskeyController::authBegin/authFinish` và dùng cùng `finishLogin`.

c. **Đặt hàng COD hoặc chuyển khoản.** `checkout.checkout` (GET) → `CheckoutRequest` (POST `/thanh-toan`, throttle 10/1 phút) → `CheckoutController::place` → `CheckoutService::placeOrder` (transaction, khóa dòng, trừ tồn, mã hóa người nhận) → COD và `bank` đi tới `checkout.done` (bank có trạng thái `awaiting_payment`). Khách vãng lai lưu mã đơn vào session `guest_orders` (tối đa 5).

d. **Thanh toán online VNPay.** `checkout.pay` (GET `/don-hang/{code}/thanh-toan`) → `Payments::vnpayPaymentUrl` (tạo `txn_ref`, ký HMAC-SHA512) → trình duyệt chuyển tới cổng → `checkout.vnpay_return` (chỉ hiển thị trạng thái) → `checkout.vnpay_ipn` (throttle 60/1 phút; xác thực chữ ký, gọi `OrderService::applyPaymentResult`; trả mã `00`, `01`, `02`, `04` theo kết quả).

e. **Thanh toán online MoMo.** `checkout.pay` → `Payments::momoCreatePayment` (POST tới `momo.endpoint`, `resultCode` phải là `0`) → cổng → `checkout.momo_return` (chỉ hiển thị) → `checkout.momo_ipn` (POST; nằm ngoài CSRF theo `bootstrap/app.php`; xác thực chữ ký `momoVerify`; áp kết quả qua `OrderService`).

f. **Tra cứu đơn của khách vãng lai.** `checkout.lookup` (POST, throttle 10/60 phút) → `OrderLookupRequest` (mã đơn đúng định dạng, SĐT hợp lệ) → khớp SĐT qua `CheckoutController::phoneMatches` → `Otp::issue('order_lookup', ..., ref = mã đơn)` → `checkout.lookup_verify` (POST, throttle 10/1 phút) → `Otp::verify` → `lookupLimited` (tối đa 5 lần sai mỗi mã đơn mỗi giờ, trong cache) → hiển thị đơn.

g. **Quên và đặt lại mật khẩu.** `auth.forgot.store` (throttle 5/60) → `ForgotPasswordRequest` → nếu tài khoản tồn tại, đang hoạt động và kênh đã xác minh thì `Otp::issue('reset_password')`; luôn chuyển đến trang đặt lại (không tiết lộ tài khoản tồn tại) → `auth.reset_password.store` (throttle 10/60) → `ResetPasswordRequest` → `Otp::verify('reset_password')` → cập nhật `password_hash`, tăng `session_version`, xóa `failed_logins` và `locked_until`.

h. **Quản trị đơn hàng.** `/quan-tri/don-hang/{code}` (middleware `auth.shop`, `admin`, `RequireAdmin2fa`) → `Admin\OrderController::update` (`OrderStatusRequest`) → `applyChange` (transaction, khóa dòng) → kiểm tra `STATUS_NEXT` và `PAYMENT_NEXT` → hủy qua `OrderService::cancel`; xác nhận chuyển khoản (`confirmBank`) chỉ cho phương thức `bank` và ghi `bank_transfer_confirmed`.

## 12. Điểm bất thường

Mọi mục dưới đây đã đọc trong mã. Mục nào là suy luận được gắn nhãn `[INFERENCE]`.

1. **CSP `form-action` không có `'self'`.** `app/Http/Middleware/SecurityHeaders.php:31`. Chuỗi chỉ cho phép ba host cổng thanh toán. Trình duyệt hỗ trợ `form-action` có thể chặn form POST cùng origin (ví dụ đăng nhập, giỏ hàng). `[INFERENCE]` Cần kiểm chứng trên trình duyệt thật trước khi báo cáo là lỗi chức năng.
2. **Lệch phương thức online giữa service và controller.** `app/Services/CheckoutService.php:20` đặt `ONLINE_METHODS = ['bank', 'vnpay', 'momo']` (bank có trạng thái `awaiting_payment`). `app/Http/Controllers/CheckoutController.php:39` đặt `ONLINE_METHODS = ['vnpay', 'momo']`. Khi đặt hàng chuyển khoản, `place()` chuyển khách tới trang hoàn tất thay vì trang thanh toán; đơn ở trạng thái chờ thanh toán nhưng không có luồng xác nhận tự động (xác nhận thủ công qua `Admin\OrderController::confirmBank`).
3. **Thất bại thanh toán online không hoàn tồn kho.** `app/Services/OrderService.php:113-117`: khi kết quả thất bại, `payment_status` đổi thành `failed` nhưng trạng thái đơn không đổi và tồn kho không được trả lại. Tồn kho chỉ hoàn khi hủy đơn (`OrderService::cancel`). Khách có thể thử lại qua `checkout.pay`. `[INFERENCE]` Tồn kho bị giữ cho đến khi hủy hoặc hết hạn (chưa có job dọn đơn quá hạn trong mã đã đọc).
4. **Lộ thông tin tài khoản khi đăng ký.** `app/Http/Controllers/Auth/RegisterController.php:42-54`: email hoặc SĐT trùng trả về thông báo cho biết đã tồn tại tài khoản (`register_duplicate`). Đăng nhập (`LoginController`) thì dùng thông báo chung. Hai luồng không nhất quán.
5. **Không ghi sự kiện đăng ký thành công.** `app/Http/Controllers/Auth/RegisterController.php::store` không gọi `SecurityLog::event`. Nhãn `register` trong `Admin/LogController.php:23` không bao giờ được phát sinh.
6. **Nhãn nhật ký không khớp.** `app/Http/Controllers/Admin/LogController.php:29` có nhãn `password_reset_done`, nhưng `PasswordResetController.php:114` ghi sự kiện `password_reset`. Sự kiện này hiển thị với nhãn mặc định.
7. **Quên mật khẩu không gọi `dummyVerify`.** `app/Http/Controllers/Auth/PasswordResetController.php` (nhánh `forgot`, khoảng dòng 54-67) không gọi `Passwords::dummyVerify`, trong khi `LoginController.php:46,53` và `RegisterController.php:48` có gọi. Thời gian phản hồi và số thao tác (ghi nhật ký, gửi OTP) khác nhau giữa tài khoản tồn tại và không tồn tại. `[INFERENCE]` Đây là khả năng liệt kê tài khoản qua thời gian phản hồi.
8. **Giải mã không có try trong luồng 2FA và tài khoản.** `TwoFactorController.php:54,120`, `PasswordResetController.php:58`, `ProfileController.php:95,131,139`, `SecurityController.php:259,296` gọi `FieldCrypto::decrypt` không bắt `DecryptionFailed`. Khi dữ liệu bị sửa, request có thể kết thúc bằng lỗi 500 thay vì thông báo. `[INFERENCE]` Chỉ `Admin\OrderController::show` và `CheckoutController::safeDecrypt` xử lý lỗi này có chủ đích.
9. **Lớp `PaymentUnavailable` chưa được ném.** `app/Exceptions/PaymentUnavailable.php` chỉ được khai báo; mã đã đọc không `throw` lớp này. Lỗi kết nối cổng thanh toán nên được xử lý theo cách đã ghi trong docblock nhưng hiện chưa có cơ chế tương ứng trong mã đã đọc.
10. **Bảng `db_audit_log` không có trigger trên SQLite.** `database/migrations/0001_01_01_000000_create_shop_tables.php` tạo `db_audit_log` như bảng thường. Các trigger và quyền DENY chỉ có trong `database/01_schema.sql` và `02_security.sql` (SQL Server). Môi trường demo SQLite không có các bảo vệ này.
11. **Driver session cố định.** `config/session.php:10` đặt `'driver' => 'database'`, không đọc từ biến môi trường. Mọi cấu hình `SESSION_DRIVER` bị bỏ qua; môi trường SQLite cần bảng `sessions` (có trong migration).
12. **Tham chiếu tệp không tồn tại trong tiêu đề SQL.** `database/01_schema.sql:4`, `02_security.sql:4`, `03_harden_server.sql:3`, `04_tde.sql:4`, `05_sql_audit.sql:7` ghi `scripts/setup_db.py`, nhưng repo chỉ có `scripts/setup_db.sh`.
13. **Chưa có tệp chứng chỉ trong repo.** `docker-compose.yml` mount `deploy/mssql/certs/*` và `deploy/nginx/certs/*`; hai thư mục này không tồn tại trong repo. Phải chạy `scripts/make_cert.sh` trước khi `docker compose up`.
14. **Digest image chưa ghim.** `Dockerfile` dùng tag `php:8.4.28-fpm-bookworm` và `nginx:1.27-alpine`, `mssql/server:2022-CU27-ubuntu-22.04`; không có digest. Chú thích trong Dockerfile ghi việc ghim là việc còn lại.
15. **Thông tin ngân hàng có giá trị mặc định cố định.** `config/payments.php:37-41` đặt sẵn giá trị cho `bank.bin`, `bank.name`, `bank.account_no`, `bank.account_name` khi biến môi trường trống. Nếu triển khai mà quên đặt biến, mã VietQR sẽ dùng tài khoản mẫu. Không ghi giá trị ở đây.
