[COVER] TRƯỜNG [Tên trường]||KHOA [Tên khoa]||TITLE=ĐỒ ÁN: XÂY DỰNG WEBSITE BÁN LINH KIỆN MÁY TÍNH AN TOÀN (SECUREPC) VÀ KIỂM THỬ THEO OWASP TOP 10:2025||GV=[Giảng viên hướng dẫn]||SV=[Họ tên sinh viên]|[MSSV]||DATE=Tháng 12 năm 2026

\pagebreak

[TOC]

# DANH SÁCH HÌNH, BẢNG

**Danh sách hình**

[LOF]

**Danh sách bảng**

Bảng 1: Phạm vi của đồ án

Bảng 2: Mười nhóm rủi ro OWASP Top 10:2025 và hướng xử lý trong SecurePC

Bảng 3: Các cơ chế mật mã dùng trong SecurePC

Bảng 4: Yêu cầu chức năng (FR)

Bảng 5: Yêu cầu phi chức năng (NFR) về bảo mật

Bảng 6: Dịch vụ trong docker-compose.yml

Bảng 7: Middleware

Bảng 8: Controller

Bảng 9: FormRequest và quy tắc kiểm tra chính

Bảng 10: 11 service

Bảng 11: Các thành phần còn lại

Bảng 12: Chức năng, route, controller và kiểm soát truy cập

Bảng 13: Cột nhạy cảm và biện pháp

Bảng 14: Mối đe dọa, biện pháp và nhóm OWASP

Bảng 15: Truy vết yêu cầu, thành phần và test

Bảng 16: Môi trường chạy kiểm thử và chụp màn hình

Bảng 17: Hạng mục chưa chạy hoặc chưa kiểm chứng

Bảng 18: Điểm bất thường đọc từ mã

Bảng 19: Mục tiêu và kết quả


# TÓM TẮT

Đồ án xây dựng SecurePC, một website bán linh kiện máy tính. Hệ thống dùng Laravel 13, PHP 8.4 và SQL Server. Mục tiêu là an toàn ngay trong mã nguồn, không dựa vào sản phẩm bảo mật bên ngoài.

Báo cáo gồm bốn phần. Phần một nêu cơ sở lý thuyết: OWASP Top 10:2025, ASVS 5.0 và các cơ chế mật mã dùng trong hệ thống. Phần hai trình bày thiết kế: yêu cầu, kiến trúc, cơ sở dữ liệu, thiết kế bảo mật và các luồng nghiệp vụ. Phần ba mô tả triển khai và kiểm thử theo từng nhóm A01 đến A10. Phần bốn kết luận.

Kết quả kiểm thử tự động: 187 test, 185 đạt, 0 lỗi, 2 bỏ qua, 809 assertion. Riêng bộ test OWASP 2025 có 91 test, 89 đạt, 2 bỏ qua. `[FACT]` Số liệu lấy từ lần chạy lại trên SQLite, không phải SQL Server.

Giới hạn chính: Docker, SQL Server và nginx chưa được chạy. Cổng thanh toán VNPay và MoMo chỉ chạy bằng cổng giả lập. Khi chụp màn hình, em phát hiện hai lỗi của ứng dụng và ghi lại ở mục III.6.

**Từ khóa:** OWASP Top 10:2025, ASVS, Laravel, AES-256-GCM, Argon2id, kiểm thử bảo mật, thương mại điện tử.

# 1. TỔNG QUAN

## 1.1. Giới thiệu

### 1.1.1. Bối cảnh

Bán linh kiện máy tính qua mạng cần lưu họ tên, số điện thoại, địa chỉ và lịch sử đơn hàng. Đây là dữ liệu cá nhân. Website còn nhận thanh toán, nên lỗi bảo mật gây thiệt hại trực tiếp: lộ dữ liệu, sửa giá, chiếm tài khoản quản trị.

Nhiều đồ án web chỉ kiểm tra chức năng. Đồ án này đặt bảo mật làm yêu cầu chính và đo nó bằng test.

### 1.1.2. Mục tiêu

1. Xây website bán hàng đủ luồng: xem sản phẩm, giỏ hàng, đặt hàng, thanh toán, quản trị.
2. Thiết kế bảo mật theo OWASP ASVS 5.0, mục tiêu Level 2.
3. Viết test tự động cho từng nhóm trong OWASP Top 10:2025, gồm test âm tính (tấn công phải bị chặn).
4. Ghi trung thực những gì chưa kiểm chứng được.

### 1.1.3. Phạm vi

Báo cáo chỉ nói về sản phẩm hiện tại: ứng dụng Laravel trong thư mục `secure-pc-shop-php`. Không có khảo sát thị trường và không có triển khai production.

Bảng dưới liệt kê các phần thuộc phạm vi.

Table: Phạm vi của đồ án

| Thuộc phạm vi | Ngoài phạm vi |
|---|---|
| Ứng dụng Laravel, 18 controller, 11 service | Giao diện di động riêng |
| Cơ sở dữ liệu SQL Server (script) và SQLite (test, demo) | Vận hành production, giám sát 24/7 |
| Bộ test PHPUnit, trong đó có nhóm Owasp2025 | Pentest bởi bên thứ ba |
| Cổng thanh toán VNPay, MoMo (giả lập và cấu hình sandbox) | Giao dịch tiền thật |

### 1.1.4. Phương pháp

Em làm theo vòng: xác định tài sản và điểm vào, chọn biện pháp trong mã, viết test chứng minh biện pháp chặn được tấn công, rồi chạy lại toàn bộ. Mỗi nhận định trong báo cáo được gắn `[FACT]` (đã chạy hoặc đã đọc thấy) hoặc `[INFERENCE]` (suy luận).

### 1.1.5. Bố cục báo cáo

- Chương I: tổng quan và cơ sở lý thuyết.
- Chương II: thiết kế hệ thống.
- Chương III: triển khai và kiểm thử theo OWASP.
- Chương IV: kết luận.
- Phụ lục A: danh sách toàn bộ test.

## 1.2. Cơ sở lý thuyết

### 1.2.1. OWASP Top 10:2025

OWASP Top 10 là danh sách mười nhóm rủi ro phổ biến nhất của ứng dụng web. Bản 2025 gồm mười nhóm trong bảng dưới. `[FACT]` Tên nhóm được đối chiếu với trang https://owasp.org/Top10/2025/ [1].

Table: Mười nhóm rủi ro OWASP Top 10:2025 và hướng xử lý trong SecurePC

| Mã | Tên nhóm | Hướng xử lý chính trong SecurePC |
|---|---|---|
| A01 | Broken Access Control | Middleware `customer`/`admin`, kiểm tra chủ đơn hàng |
| A02 | Security Misconfiguration | Header bảo mật, cookie, cấu hình nginx/PHP/Docker |
| A03 | Software Supply Chain Failures | `composer.lock`, `composer audit`, image ghim phiên bản |
| A04 | Cryptographic Failures | Argon2id, AES-256-GCM, HMAC, TLS tới CSDL |
| A05 | Injection | Truy vấn tham số hóa, escape LIKE, Blade auto-escape |
| A06 | Insecure Design | Giá tính ở server, giới hạn số lượng, khóa tồn kho |
| A07 | Authentication Failures | Khóa tài khoản, 2FA, đáp ứng đồng nhất |
| A08 | Software or Data Integrity Failures | Chữ ký IPN, chống phát lại |
| A09 | Security Logging and Alerting Failures | `security_events`, che định danh, cảnh báo email |
| A10 | Mishandling of Exceptional Conditions | Trang lỗi chung, throttle 429, từ chối khi lỗi |

### 1.2.2. OWASP ASVS 5.0

ASVS (Application Security Verification Standard) là bộ yêu cầu kiểm tra bảo mật ứng dụng, chia ba mức. Đồ án nhắm Level 2, mức khuyến nghị cho ứng dụng có dữ liệu cá nhân và thanh toán [2][3]. ASVS cho danh sách yêu cầu cụ thể; Top 10 cho danh sách rủi ro. Báo cáo dùng Top 10 để chia nhóm test và ASVS để chọn biện pháp.

### 1.2.3. Laravel

Laravel 13.48.0 cung cấp sẵn: middleware, bảo vệ CSRF, Blade tự escape, Eloquent tham số hóa truy vấn, FormRequest để kiểm tra đầu vào [4][5]. Đồ án dùng các cơ chế này thay vì tự viết lại. Phần tự viết chỉ là chỗ framework không có: mã hóa cột, OTP, chữ ký cổng thanh toán. Cách quản lý phiên, chống CSRF và chống SQL injection đối chiếu với các Cheat Sheet của OWASP [14][15][16].

### 1.2.4. Mật mã

Table: Các cơ chế mật mã dùng trong SecurePC

| Cơ chế | Dùng để | Tham số thật trong mã |
|---|---|---|
| Argon2id | Băm mật khẩu | m=65536 KiB, t=3, p=2 (`Passwords`) |
| AES-256-GCM | Mã hóa cột nhạy cảm | nonce 12 byte, tag 16 byte, định dạng `v1:`+base64 (`FieldCrypto`) |
| HMAC-SHA256 | Băm số điện thoại để tra cứu, ký IPN | `phoneHash`, chữ ký VNPay/MoMo |
| TOTP (RFC 6238) | Mã 2FA ứng dụng | cửa sổ ±1, không dùng lại counter [6] |

Argon2id làm chậm việc dò mật khẩu bằng chi phí bộ nhớ [7]. AES-GCM vừa mã hóa vừa xác thực: dữ liệu bị sửa thì giải mã thất bại. AAD cố định `secure-pc-shop` gắn bản mã với ứng dụng. Sodium và OpenSSL của PHP cung cấp các hàm này [8][9].

### 1.2.5. OTP, TOTP và WebAuthn

OTP gửi qua email hoặc SMS dùng cho xác minh, quên mật khẩu, đăng nhập 2FA và tra cứu đơn. Mỗi mã gắn với một mục đích, hết hạn sau 5 phút, sai tối đa 5 lần. TOTP là mã 6 số đổi theo thời gian từ khóa chia sẻ. WebAuthn là chuẩn passkey của W3C: khóa riêng nằm trên thiết bị, máy chủ chỉ giữ khóa công khai [10].

### 1.2.6. Chữ ký IPN của cổng thanh toán

IPN là thông báo máy chủ-tới-máy chủ báo kết quả thanh toán. Ai cũng gọi được URL này, nên phải kiểm chữ ký HMAC, kiểm số tiền khớp đơn hàng, và chặn xử lý lặp. VNPay và MoMo có cách ký khác nhau; mã xử lý riêng từng bên [11].

### 1.2.7. Kiểm thử bằng PHPUnit và test âm tính

PHPUnit 12.5.50 chạy test tự động [12]. Test dương tính chứng minh chức năng chạy. Test âm tính chứng minh tấn công bị chặn: user B đọc đơn của user A phải nhận 403/404; chuỗi `<script>` phải hiện ra dưới dạng đã escape. Mỗi biện pháp bảo mật trong đồ án có ít nhất một test âm tính.

**Điểm cần lưu ý**

- Top 10 là danh sách rủi ro, không phải danh sách kiểm tra đầy đủ. Đạt test nhóm A01–A10 không có nghĩa là đạt ASVS Level 2.
- Tham số Argon2id và AES-GCM ở trên là giá trị trong mã, không phải khuyến nghị chung.
- CSP và header đo ở phần sau chỉ là phần của biện pháp; tài liệu MDN cho chi tiết từng chỉ thị [13].
# 2. THIẾT KẾ HỆ THỐNG

## 2.1. Phân tích yêu cầu

### 2.1.1. Tài sản, actor và điểm vào

Tài sản cần bảo vệ: tài khoản (mật khẩu, TOTP, passkey), thông tin giao hàng (họ tên, số điện thoại, địa chỉ), đơn hàng và giao dịch, quyền quản trị, nhật ký bảo mật. Actor: khách vãng lai, khách hàng đã đăng nhập, quản trị viên, cổng thanh toán (gọi IPN), kẻ tấn công. Điểm vào: biểu mẫu web, tham số URL, cookie phiên, endpoint IPN, tệp ảnh tải lên.

Như Hình 1 cho thấy, ba actor chính dùng hệ thống theo ba nhóm chức năng khác nhau. Cổng thanh toán chỉ gọi vào hai endpoint IPN. Quản trị viên phải có 2FA trước khi vào khu `/quan-tri`.

![Sơ đồ use-case của SecurePC](img/D4.png)

### 2.1.2. Yêu cầu chức năng

Table: Yêu cầu chức năng (FR)

| Mã | Yêu cầu | Actor |
|---|---|---|
| FR01 | Xem danh mục, sản phẩm, tìm kiếm | Khách vãng lai |
| FR02 | Giỏ hàng (tối đa 30 dòng, số lượng 1–10) | Khách vãng lai |
| FR03 | Đặt hàng COD, chuyển khoản, VNPay, MoMo | Khách vãng lai, khách hàng |
| FR04 | Tra cứu đơn của khách vãng lai bằng mã đơn và OTP | Khách vãng lai |
| FR05 | Đăng ký, xác minh email, đăng nhập | Khách hàng |
| FR06 | 2FA: OTP email/SMS, TOTP, passkey | Khách hàng, quản trị viên |
| FR07 | Quên và đặt lại mật khẩu bằng OTP | Khách hàng |
| FR08 | Hồ sơ, địa chỉ, đổi mật khẩu, đăng xuất mọi thiết bị | Khách hàng |
| FR09 | Xem lịch sử đơn của mình, đánh giá sản phẩm | Khách hàng |
| FR10 | Quản lý sản phẩm, danh mục, ảnh | Quản trị viên |
| FR11 | Quản lý đơn: đổi trạng thái, xác nhận chuyển khoản, hủy | Quản trị viên |
| FR12 | Khóa/mở khóa khách hàng, xem nhật ký bảo mật | Quản trị viên |

### 2.1.3. Yêu cầu phi chức năng

Table: Yêu cầu phi chức năng (NFR) về bảo mật

| Mã | Yêu cầu | Nhóm OWASP |
|---|---|---|
| NFR01 | Mọi request kiểm quyền ở server; truy vấn đơn lọc theo chủ sở hữu | A01 |
| NFR02 | Header bảo mật, cookie an toàn, không lộ phiên bản | A02 |
| NFR03 | Phụ thuộc có khóa phiên bản, audit không có lỗ hổng đã biết | A03 |
| NFR04 | Mật khẩu Argon2id; dữ liệu cá nhân mã hóa AES-256-GCM | A04 |
| NFR05 | Không nối chuỗi vào SQL/HTML; escape đầu ra | A05 |
| NFR06 | Giá, tồn kho, giới hạn do server quyết định | A06 |
| NFR07 | Khóa tài khoản, giới hạn tốc độ, đáp ứng đồng nhất | A07 |
| NFR08 | IPN phải có chữ ký đúng, số tiền khớp, không xử lý lặp | A08 |
| NFR09 | Sự kiện bảo mật được ghi, che định danh, cảnh báo khi nghiêm trọng | A09 |
| NFR10 | Lỗi không lộ chi tiết nội bộ; lỗi gửi mail thì từ chối | A10 |

**Điểm cần lưu ý**

- FR và NFR được nối với test ở bảng truy vết cuối chương (mục 2.8).
- Quản trị viên không mua hàng: `Support\Cart` chặn tài khoản admin.

## 2.2. Kiến trúc tổng thể

### 2.2.1. Mô hình triển khai

Như Hình 2 cho thấy, người dùng chỉ chạm tới nginx. PHP-FPM nằm sau nginx. SQL Server nằm trong mạng `backend` nội bộ và không publish cổng ra ngoài. `[FACT]` Đọc từ `docker-compose.yml`. `[FACT]` Docker chưa được chạy; sơ đồ phản ánh cấu hình, không phản ánh một lần chạy thực.

![Mô hình triển khai Docker: nginx, PHP-FPM, SQL Server](img/D1.png)

Table: Dịch vụ trong docker-compose.yml

| Dịch vụ | Image / vai trò | Cấu hình bảo mật chính |
|---|---|---|
| `db` | SQL Server 2022 CU27 | TLS bắt buộc, không publish cổng, mạng `backend` internal |
| `app` | PHP-FPM, `php:8.4.28-fpm-bookworm` | `read_only`, `cap_drop ALL`, chạy `www-data` |
| `setup` | Tạo CSDL (profile `setup`) | Chạy một lần với tài khoản quản trị CSDL |
| `nginx` | `nginx:1.27-alpine` | Giới hạn 20 r/s theo IP, 10 r/phút trang xác thực, chặn dotfile |

### 2.2.2. Phân lớp ứng dụng

Như Hình 3 cho thấy, một request đi qua bốn lớp: middleware, controller, service/support, model. Lớp trên chỉ gọi lớp dưới. Controller không chứa logic mật mã hay tính giá; phần đó nằm ở service.

![Các lớp của ứng dụng Laravel](img/D2.png)

### 2.2.3. Đường đi của một request: `POST /thanh-toan`

1. nginx giới hạn tốc độ rồi chuyển cho PHP-FPM.
2. `SecurityHeaders` sinh nonce CSP; `SessionGuard` kiểm tra phiên (không hoạt động quá 30 phút hoặc quá 8 giờ thì hủy).
3. `throttle:10,1` trên route: quá 10 lần mỗi phút thì trả 429.
4. Laravel kiểm tra CSRF token.
5. `CheckoutRequest` kiểm tra đầu vào theo allowlist.
6. `CheckoutController::place` gọi `CheckoutService::place`.
7. Service mở transaction, khóa dòng sản phẩm bằng `lockForUpdate`, kiểm tồn kho, tính giá từ CSDL, mã hóa số điện thoại và địa chỉ, ghi đơn.
8. Với VNPay/MoMo, controller chuyển sang cổng; với COD thì sang trang hoàn tất.

`[FACT]` Thứ tự đọc từ `bootstrap/app.php`, `routes/` và các file trên.

**Điểm cần lưu ý**

- `lockForUpdate` chỉ có tác dụng trên SQL Server; trên SQLite nó là no-op. Test tranh chấp tồn kho vì vậy bị bỏ qua (xem III.6).
- Nginx là lớp giới hạn tốc độ thứ hai, sau `throttle` của Laravel. Lớp nginx chưa được chạy thực.

## 2.3. Vai trò từng thành phần

`[FACT]` Số lượng dưới đây đếm từ mã nguồn. Có 18 controller cụ thể, cộng một lớp `Controller` cơ sở và trait `LoginFlow`.

### 2.3.1. Middleware

Table: Middleware

| Thành phần | Vai trò |
|---|---|
| `SecurityHeaders` | Nonce CSP mỗi request; header bảo mật; `no-store` cho trang nhạy cảm; xóa `Server`, `X-Powered-By` |
| `SessionGuard` | Kiểm tra `session_version`, `is_active`, hết hạn nhàn rỗi 30 phút, tuyệt đối 8 giờ |
| `RequireRole` | Alias `customer`/`admin`; khách vào trang admin nhận 403 và ghi `access_denied` |
| `RequireAdmin2fa` | Admin chưa có MFA chỉ được vào `account.*` và đăng xuất |
| `auth.shop` | `Authenticate` của framework, chuyển khách chưa đăng nhập về `auth.login` |

### 2.3.2. Controller

Table: Controller

| Nhóm | Controller | Vai trò |
|---|---|---|
| Cửa hàng | `ShopController` | Trang chủ, danh mục, sản phẩm, tìm kiếm, đánh giá, trang chính sách |
| | `CartController` | Thêm, cập nhật, xóa; chuyển hướng qua `SafeRedirect` |
| | `CheckoutController` | Đặt hàng, thanh toán, IPN, tra cứu đơn |
| | `MockpayController` | Cổng thanh toán giả lập (chỉ khi `APP_ENV` khác production) |
| | `PasskeyController` | Đăng ký và xác thực WebAuthn |
| Xác thực | `Auth\LoginController`, `RegisterController`, `TwoFactorController`, `PasswordResetController` | Đăng nhập, đăng ký, 2FA, quên mật khẩu |
| Tài khoản | `Account\ProfileController`, `SecurityController`, `OrderController` | Hồ sơ, bảo mật tài khoản, đơn của tôi (lọc theo `user_id`) |
| Quản trị | `Admin\DashboardController`, `ProductController`, `CategoryController`, `OrderController`, `UserController`, `LogController` | Thống kê, sản phẩm, danh mục, đơn, khách, nhật ký |

### 2.3.3. FormRequest

Có 15 FormRequest. Tất cả `authorize()` trả `true`; việc kiểm quyền nằm ở middleware và controller. Các quy tắc chính:

Table: FormRequest và quy tắc kiểm tra chính

| FormRequest | Quy tắc chính |
|---|---|
| `RegisterRequest` | Họ tên 2–120 ký tự, regex loại ký tự nguy hiểm; mật khẩu theo `PasswordPolicy`; trường bẫy `website` |
| `LoginRequest` | `identifier` ≤255, `password` ≤128 |
| `CodeRequest` | `code` đúng 6 chữ số |
| `ResetPasswordRequest`, `ChangePasswordRequest` | Mật khẩu theo chính sách, xác nhận trùng |
| `ProfileRequest` | Đổi số điện thoại phải có mật khẩu hiện tại |
| `CheckoutRequest` | Người nhận, SĐT di động, tỉnh/phường hợp lệ, `payment_method` thuộc allowlist |
| `OrderLookupRequest` | Mã đơn dạng `PC` + 10 ký tự `[A-Z0-9]` |
| `ProductRequest` | SKU `[A-Z0-9-]{3,50}` duy nhất; giá 1.000–2.000.000.000 |
| `OrderStatusRequest` | `status`, `payment_status` thuộc danh sách khóa định nghĩa trong `Order` |
| Các request còn lại | `ForgotPasswordRequest`, `PasswordConfirmRequest`, `PasskeyNameRequest`, `CategoryRequest`, `ReviewRequest` |

### 2.3.4. Service

Như Hình 4 cho thấy, `CheckoutService`, `OrderService` và `Payments` là trung tâm của luồng đặt hàng. `FieldCrypto`, `Passwords`, `Otp`, `Totp` phục vụ bảo mật và được nhiều controller gọi chung.

![Quan hệ giữa các service](img/D3.png)

Table: 11 service

| Service | Vai trò |
|---|---|
| `CheckoutService` | Tạo đơn trong một transaction; khóa dòng; tính giá và phí ship |
| `FieldCrypto` | AES-256-GCM, `v1:`+base64(nonce‖ct‖tag); `phoneHash` bằng HMAC-SHA256 |
| `Notify` | Gửi email, SMS; lỗi ở production ném `DeliveryError` |
| `OrderService` | Hủy đơn (hoàn tồn), áp kết quả thanh toán |
| `Otp` | Tạo, lưu HMAC, xác thực mã; tối đa 5 lần thử; 60 giây mới được gửi lại |
| `PasswordPolicy` | 10–128 ký tự, hoa, thường, số, ký tự đặc biệt, không phổ biến, không chứa phần tên email |
| `Passwords` | Argon2id m=65536, t=3, p=2; `dummyVerify` khi không có hash |
| `Payments` | URL và chữ ký VNPay (HMAC-SHA512), chữ ký MoMo, chế độ giả lập |
| `SecurityLog` | Ghi `security_events` và kênh log; cảnh báo email có cooldown |
| `SqlScriptRunner` | Chạy script SQL tách theo `GO` bằng tài khoản quản trị |
| `Totp` | RFC 6238, cửa sổ ±1, chặn dùng lại, khóa tạm khi sai nhiều |

### 2.3.5. Support, Model, View, Command

Table: Các thành phần còn lại

| Nhóm | Thành phần | Vai trò |
|---|---|---|
| Support (9) | `Address` | Tỉnh/phường, chuẩn hóa SĐT |
| | `Cart` | Giỏ trong session, kẹp số lượng, 30 dòng |
| | `ErrorPage` | Ánh xạ lỗi sang thông báo chung |
| | `ImageUploader` | ≤2 MB, MIME thật, mã hóa lại WebP ≤1400 px |
| | `Like` | Escape ký tự đặc biệt của LIKE |
| | `SafeRedirect` | Chỉ nhận đường dẫn tương đối cùng origin |
| | `SecurityExceptionLogger` | Ghi `csrf_failed`, `access_denied` |
| | `VietQr` | Tạo mã VietQR trên máy chủ |
| | `helpers.php` | `money()`, `vn_datetime()` |
| Model (12) | `User`, `Order`, `OrderItem`, `PaymentTransaction`, `Product`, `ProductImage`, `Category`, `Review`, `OtpCode`, `WebAuthnCredential`, `SecurityEvent`, `DbAuditLog` | Cột `role`, `is_active`, `session_version`, `totp_*`, `mfa_*` không nằm trong `$fillable` |
| View | 55 file Blade, 10 nhóm | Escape tự động bằng `{{ }}` |
| Command (4) | `db:setup`, `db:backup`, `db:restore`, `secrets:generate` | Dựng CSDL, sao lưu có checksum, khôi phục, sinh khóa |
| Exception (5) | `ConfigurationError`, `DecryptionFailed`, `DeliveryError`, `OtpError`, `PaymentUnavailable` | Lỗi nghiệp vụ có kiểu riêng |

`[FACT]` `db:restore` chỉ nhận tên file trong thư mục sao lưu và từ chối nếu thiếu hoặc sai `.sha256`.

### 2.3.6. Hạ tầng và cấu hình

Hạ tầng gồm `Dockerfile`, `docker-compose.yml`, cấu hình nginx, php-fpm, `php.ini`, các script trong `scripts/` và sáu file SQL `database/01..06_*.sql`. Cấu hình ứng dụng nằm trong `config/` (`security.php`, `payments.php`, `shop.php`, `session.php`). Bí mật lấy từ biến môi trường: `APP_KEY`, `DATA_ENCRYPTION_KEY`, `OTP_HMAC_KEY`, `MOCK_GATEWAY_SECRET`; lệnh `secrets:generate` sinh các khóa còn thiếu.

**Điểm cần lưu ý**

- Ranh giới trách nhiệm: FormRequest kiểm tra hình dạng dữ liệu; middleware kiểm tra quyền; service quyết định nghiệp vụ.
- `config/session.php` đặt cứng `driver=database`; biến `SESSION_DRIVER` bị bỏ qua (xem III.6).

## 2.4. Chức năng chi tiết

Bảng dưới liệt kê các chức năng chính theo route thật (90 route, đọc từ `route:list`). Ảnh chụp danh sách route quản trị nằm ở Hình 5.

Table: Chức năng, route, controller và kiểm soát truy cập

| Chức năng | Route | Controller@method | Truy cập | Throttle |
|---|---|---|---|---|
| Trang chủ | `GET /` | `ShopController@home` | Công khai | — |
| Tìm kiếm | `GET /tim-kiem` | `ShopController@search` | Công khai | 60/phút |
| Xem sản phẩm | `GET /san-pham/{slug}` | `ShopController@product` | Công khai | — |
| Đánh giá | `POST /san-pham/{slug}/danh-gia` | `ShopController@addReview` | Đăng nhập | 5/phút |
| Thêm giỏ | `POST /gio-hang/them` | `CartController@add` | Công khai | — |
| Đặt hàng | `POST /thanh-toan` | `CheckoutController@place` | Công khai | 10/phút |
| Thanh toán lại | `GET /don-hang/{code}/thanh-toan` | `CheckoutController@pay` | Chủ đơn | 20/phút |
| IPN VNPay | `GET /thanh-toan/vnpay/ipn` | `CheckoutController@vnpayIpn` | Chữ ký | 60/phút |
| IPN MoMo | `POST /thanh-toan/momo/ipn` | `CheckoutController@momoIpn` | Chữ ký (miễn CSRF) | 60/phút |
| Tra cứu đơn | `POST /tra-cuu-don-hang` | `CheckoutController@lookup` | Công khai + OTP | 10/giờ |
| Đăng ký | `POST /dang-ky` | `Auth\RegisterController@store` | Công khai | 5/giờ |
| Đăng nhập | `POST /dang-nhap` | `Auth\LoginController@login` | Công khai | 10/phút |
| Xác thực 2FA | `POST /dang-nhap/xac-thuc` | `Auth\TwoFactorController@verify` | Phiên chờ 2FA | 10/phút |
| Passkey đăng nhập | `POST /dang-nhap/khoa-bao-mat/xac-thuc` | `PasskeyController@authFinish` | Công khai | 10/phút |
| Quên mật khẩu | `POST /quen-mat-khau` | `Auth\PasswordResetController@forgot` | Công khai | 5/giờ |
| Đổi mật khẩu | `POST /tai-khoan/doi-mat-khau` | `Account\SecurityController@changePassword` | Đăng nhập | 5/phút |
| Đơn của tôi | `GET /tai-khoan/don-hang/{code}` | `Account\OrderController@show` | Chủ đơn | — |
| Dashboard | `GET /quan-tri` | `Admin\DashboardController@index` | Admin + 2FA | — |
| Sản phẩm | `POST /quan-tri/san-pham/moi` | `Admin\ProductController@store` | Admin + 2FA | — |
| Đổi trạng thái đơn | `POST /quan-tri/don-hang/{code}` | `Admin\OrderController@update` | Admin + 2FA | — |
| Khóa khách | `POST /quan-tri/khach-hang/{uid}/khoa` | `Admin\UserController@toggle` | Admin + 2FA | — |
| Nhật ký bảo mật | `GET /quan-tri/nhat-ky` | `Admin\LogController@index` | Admin + 2FA | — |

![Danh sách route khu quản trị (route:list)](img/21_routes.png)

Hai route `storage/{path}` và `up` là của framework (lưu trữ cục bộ và kiểm tra sức khỏe); ứng dụng không thêm logic vào đó.

**Điểm cần lưu ý**

- Route admin đều đi qua `auth.shop`, `admin` và `RequireAdmin2fa`. Cấp quyền kiểm ở server, không dựa vào việc ẩn nút trên giao diện.
- Cột Throttle lấy từ `route:list`. Giới hạn nginx cộng thêm bên ngoài.

## 2.5. Thiết kế cơ sở dữ liệu

### 2.5.1. Mô hình quan hệ

Như Hình 6 cho thấy, CSDL có 13 bảng: `users`, `webauthn_credentials`, `otp_codes`, `categories`, `products`, `product_images`, `reviews`, `orders`, `order_items`, `payment_transactions`, `security_events`, `db_audit_log`, `sessions`.

![Sơ đồ quan hệ thực thể (ERD)](img/D5.png)

Như Hình 7 cho thấy, các bảng bảo mật và phiên (`otp_codes`, `webauthn_credentials`, `security_events`, `db_audit_log`, `sessions`) tách khỏi nhóm bảng cửa hàng. `[FACT]` `sessions.user_id`, `security_events.user_id` và `db_audit_log` không có khóa ngoại; chỉ `sessions.user_id` có chỉ mục.

![ERD các bảng bảo mật và phiên](img/D5b.png)

### 2.5.2. Cột được mã hóa và ràng buộc

Table: Cột nhạy cảm và biện pháp

| Cột | Bảng | Biện pháp |
|---|---|---|
| `phone_enc`, `address_enc`, `email_enc` | `users`, `orders` | AES-256-GCM qua `FieldCrypto` |
| `totp_secret_enc` | `users` | AES-256-GCM |
| `phone_hash` | `users` | HMAC-SHA256, unique; dùng để tra cứu mà không giải mã |
| `password_hash` | `users` | Argon2id |
| `code_hash`, `target_hash` | `otp_codes` | HMAC với khóa OTP riêng; không lưu mã rõ |
| (`provider`, `txn_ref`) | `payment_transactions` | Chỉ mục unique để chặn ghi trùng giao dịch |

### 2.5.3. Kiểm toán và phân quyền CSDL

Trên SQL Server, `01_schema.sql` tạo trigger ghi `db_audit_log`; `02_security.sql` tạo vai trò và quyền DENY để tài khoản ứng dụng không sửa được bảng nhật ký. `03_harden_server.sql`, `04_tde.sql`, `05_sql_audit.sql` làm cứng máy chủ, bật TDE và audit. `[FACT]` Đọc từ các file script. `[FACT]` Chưa chạy trên SQL Server. Trên SQLite (test, demo), `db_audit_log` là bảng thường, không có trigger, nên ảnh nhật ký ở Chương III không có dòng kiểm toán.

**Điểm cần lưu ý**

- Mã hóa cột bảo vệ khi CSDL bị đọc trộm; không bảo vệ khi kẻ tấn công chiếm được `DATA_ENCRYPTION_KEY`.
- Số điện thoại tìm bằng `phone_hash`, nên khóa HMAC mà lộ thì có thể dò số điện thoại; vì thế khóa tách riêng khỏi `APP_KEY`.

## 2.6. Thiết kế bảo mật

### 2.6.1. Chuỗi kiểm soát

Như Hình 8 cho thấy, request phải qua nhiều lớp kiểm soát độc lập. Một lớp sai không làm mất toàn bộ phòng thủ.

![Chuỗi kiểm soát bảo mật của một request](img/D9.png)

### 2.6.2. Luồng dữ liệu nhạy cảm

Như Hình 9 cho thấy, dữ liệu cá nhân được mã hóa trước khi ghi và chỉ giải mã khi cần hiển thị cho đúng chủ hoặc quản trị viên.

![Luồng dữ liệu nhạy cảm](img/D10.png)

### 2.6.3. OTP

Như Hình 10 cho thấy, OTP gắn với một mục đích và một người dùng. Mã sinh ngẫu nhiên, lưu dạng HMAC, dùng một lần, hết hạn sau 5 phút, sai tối đa 5 lần.

![Các luồng OTP](img/D11.png)

### 2.6.4. Ghi nhật ký

Như Hình 11 cho thấy, `SecurityLog::event` ghi đồng thời vào bảng `security_events` và kênh log `security`. Định danh được che trước khi ghi. Một số sự kiện nghiêm trọng gửi email cảnh báo, có cooldown để không gửi dồn.

![Luồng ghi nhật ký bảo mật](img/D12.png)

### 2.6.5. Bảng mối đe dọa và biện pháp

Table: Mối đe dọa, biện pháp và nhóm OWASP

| Mối đe dọa | Biện pháp trong mã | Nhóm |
|---|---|---|
| Khách đọc đơn của người khác (IDOR) | `Account\OrderController` lọc theo `user_id`; không thấy thì 404 | A01 |
| Khách vào `/quan-tri` | `RequireRole` trả 403, ghi `access_denied` | A01 |
| Gán `role=admin` qua form | `role` không nằm trong `$fillable` | A01 |
| Lộ header, cookie yếu | `SecurityHeaders`, cookie `httponly`, `samesite=lax` | A02 |
| Thư viện có lỗ hổng | `composer audit`, `composer.lock`, image tag cố định | A03 |
| Lộ dữ liệu khi CSDL bị đọc | AES-256-GCM, Argon2id, TLS tới CSDL | A04 |
| SQL injection, XSS | Eloquent tham số hóa, `Like`, Blade escape, CSP nonce | A05 |
| Sửa giá, vượt tồn kho | Giá đọc từ CSDL, `lockForUpdate`, kẹp số lượng | A06 |
| Dò mật khẩu, liệt kê tài khoản | Khóa 5 lần/15 phút, đáp ứng đồng nhất, `dummyVerify` | A07 |
| Giả IPN, phát lại | Chữ ký HMAC, so số tiền, unique (`provider`,`txn_ref`) | A08 |
| Che dấu tấn công, giả dòng log | Che định danh, loại ký tự điều khiển, cảnh báo | A09 |
| Lộ stack trace, lỗi làm hỏng luồng | `ErrorPage`, trang 404/500 chung, từ chối khi gửi mail lỗi | A10 |

**Điểm cần lưu ý**

- Mỗi hàng trong bảng trên có test tương ứng ở Chương III.
- Chữ ký IPN phải kiểm trước mọi thao tác ghi; test A08 kiểm đơn không đổi khi chữ ký sai.
- CSP dùng nonce thay cho `unsafe-inline`; nhờ đó script chèn vào bị trình duyệt chặn dù escape bị lỡ.

## 2.7. Luồng nghiệp vụ

### 2.7.1. Đăng nhập có 2FA

Như Hình 12 cho thấy, mật khẩu đúng chưa đủ để vào phiên đầy đủ khi tài khoản bật 2FA. Phiên ở trạng thái chờ cho đến khi mã được xác minh. Sai mật khẩu và tài khoản không tồn tại cho cùng một phản hồi.

![Sơ đồ tuần tự đăng nhập có 2FA](img/D6.png)

### 2.7.2. Đặt hàng và thanh toán qua cổng

Như Hình 13 cho thấy, đơn được tạo trước khi chuyển sang cổng. Kết quả thanh toán chỉ được áp dụng sau khi chữ ký được kiểm (bước 13) và số tiền khớp với đơn (bước 16). Cả IPN và URL trả về đều gọi cùng hàm `applyPaymentResult`, nên kết quả không bị xử lý hai lần.

![Sơ đồ tuần tự đặt hàng và IPN VNPay/MoMo](img/D7.png)

### 2.7.3. Vòng đời đơn hàng

Như Hình 14 cho thấy, đơn chỉ chuyển theo các cạnh cho phép trong `STATUS_NEXT`. `completed` và `cancelled` là trạng thái cuối. Thanh toán có bảng chuyển riêng: `unpaid`→`paid`; `failed`→`unpaid`/`paid`; `paid`→`refunded`.

![Sơ đồ trạng thái đơn hàng](img/D8.png)

**Điểm cần lưu ý**

- Hủy đơn chỉ được khi đơn ở `pending` hoặc `awaiting_payment`; tồn kho được hoàn khi hủy.
- `[FACT]` Khi thanh toán trực tuyến thất bại, mã không hoàn tồn kho (`OrderService.php:113-117`). Ghi ở III.6.

## 2.8. Truy vết yêu cầu sang thành phần và test

Table: Truy vết yêu cầu, thành phần và test

| Yêu cầu | Thành phần chính | Test (tên thật) |
|---|---|---|
| NFR01 | `RequireRole`, `Account\OrderController` | Customer cannot open admin; Member cannot read another members order |
| NFR02 | `SecurityHeaders`, cấu hình session | Public page sends hardened security headers; Session cookie is http only lax and secure under https |
| NFR03 | `composer.lock`, `Dockerfile` | Composer audit finds no known advisories; Composer lock matches declared dependencies |
| NFR04 | `FieldCrypto`, `Passwords` | Field encryption uses random nonce and round trips; Tampered ciphertext fails closed |
| NFR05 | `Like`, Blade | Sql injection payload in search returns nothing and breaks nothing; Reflected search query is escaped |
| NFR06 | `CheckoutService`, `Cart` | Client supplied price is ignored at checkout; Limited stock cannot be oversold sequentially |
| NFR07 | `LoginController`, `Totp` | Unknown user and wrong password get identical response; Locked account rejects even correct password |
| NFR08 | `Payments`, `OrderService` | Vnpay ipn with bad signature is rejected and order untouched; Vnpay ipn with valid signature marks paid once and replay is rejected |
| NFR09 | `SecurityLog` | Failed login is recorded without full identifier; Control characters cannot forge log lines |
| NFR10 | `ErrorPage`, `Notify` | Unhandled exception returns generic 500 without internals; Mail delivery failure fails closed with domain error |
# 3. TRIỂN KHAI VÀ KIỂM THỬ

## 3.1. Môi trường

Table: Môi trường chạy kiểm thử và chụp màn hình

| Hạng mục | Giá trị | Trạng thái |
|---|---|---|
| Hệ điều hành | Windows 10 | FACT |
| PHP | 8.4.28 | FACT |
| Laravel | 13.48.0 | FACT |
| PHPUnit | 12.5.50 | FACT |
| CSDL khi test và chụp màn hình | SQLite | FACT |
| Trình duyệt chụp màn hình | Chromium, 1600×1000 | FACT |
| SQL Server 2022, nginx, Docker | Chưa chạy | FACT |

Dữ liệu demo do `database/seeders/DemoSeeder.php` tạo: 4 danh mục, 12 sản phẩm, một tài khoản quản trị và một tài khoản khách. Tài khoản demo chỉ tồn tại trong tệp SQLite cục bộ, không có trong repo. Mọi ảnh chụp trong chương này chạy trên SQLite, không phải SQL Server.

## 3.2. Cấu trúc mã nguồn

```
app/
  Console/Commands/   db:setup, db:backup, db:restore, secrets:generate
  Exceptions/         5 lớp lỗi nghiệp vụ
  Http/
    Controllers/      18 controller (Account/, Admin/, Auth/)
    Middleware/       SecurityHeaders, SessionGuard, RequireRole, RequireAdmin2fa
    Requests/         15 FormRequest
  Models/             12 model
  Providers/          AppServiceProvider
  Services/           11 service
  Support/            9 tệp hỗ trợ
bootstrap/app.php     middleware, xử lý lỗi, ngoại lệ CSRF
config/               security.php, payments.php, shop.php, session.php
database/             migrations, seeders, 01..06_*.sql (SQL Server)
resources/views/      55 file Blade
routes/               web.php (nạp shop.php, auth.php, admin.php)
tests/Feature/        bộ test, gồm Owasp2025/
deploy/ scripts/      nginx, php-fpm, script vận hành
Dockerfile, docker-compose.yml
```

## 3.3. Các chức năng đã cài đặt

Các ảnh dưới đây chụp từ ứng dụng đang chạy trên SQLite. Trình duyệt chụp ảnh bị tắt CSP (xem III.6.2), nên ảnh phản ánh giao diện, không phản ánh việc CSP có chặn hay không.

### 3.3.1. Cửa hàng

Như Hình 15 cho thấy, trang chủ liệt kê sản phẩm nổi bật và danh mục.

![Trang chủ (SQLite, dữ liệu demo)](img/01_home.png)

Như Hình 16 cho thấy, trang danh mục lọc sản phẩm theo nhóm linh kiện.

![Trang danh mục](img/02_category.png)

Như Hình 17 cho thấy, trang sản phẩm có giá, tồn kho và đánh giá. Ảnh này cũng cho thấy lỗi hiển thị chữ `@if` thô ở dòng VAT (xem III.6.2).

![Trang sản phẩm; dòng VAT hiện chữ `@if` thô do lỗi Blade](img/03_product.png)

### 3.3.2. Giỏ hàng và đặt hàng

Như Hình 18 cho thấy, giỏ hàng tính tạm tính và phí ship từ giá trong CSDL.

![Giỏ hàng có hai sản phẩm](img/05_cart.png)

Như Hình 19 cho thấy, biểu mẫu thanh toán yêu cầu họ tên, số điện thoại, tỉnh, phường, địa chỉ và phương thức thanh toán.

![Biểu mẫu thanh toán đã điền](img/06_checkout.png)

Như Hình 20 cho thấy, đơn COD của khách vãng lai được tạo với mã dạng `PC` + 10 ký tự.

![Đặt hàng COD hoàn tất](img/07_order_done.png)

### 3.3.3. Tài khoản và xác thực

Như Hình 21 cho thấy, biểu mẫu đăng ký nêu chính sách mật khẩu.

![Trang đăng ký](img/08_register.png)

Như Hình 22 cho thấy, tài khoản quản trị đăng nhập xong phải qua bước "Xác thực 2 lớp". Ảnh này là trang OTP qua email, không phải TOTP. Mã OTP được đọc từ log vì môi trường demo đặt `MAIL_MAILER=log`.

![Bước xác thực 2 lớp bằng OTP email](img/10_2fa.png)

Như Hình 23 cho thấy, trang tài khoản của khách.

![Trang tài khoản](img/11_account.png)

### 3.3.4. Quản trị

Như Hình 24 cho thấy, dashboard tổng hợp doanh thu và số liệu bảo mật. Trên SQLite, controller dùng Eloquent; thủ tục `dbo.usp_sales_summary` chỉ dùng với SQL Server.

![Dashboard quản trị](img/12_admin_dashboard.png)

Như Hình 25 cho thấy, danh sách sản phẩm với thao tác ẩn/hiện và sửa.

![Quản lý sản phẩm](img/13_admin_products.png)

Như Hình 26 cho thấy, danh sách đơn hàng để đổi trạng thái.

![Quản lý đơn hàng](img/14_admin_orders.png)

**Điểm cần lưu ý**

- Ảnh chụp là bằng chứng giao diện chạy được trên SQLite. Chúng không chứng minh hành vi trên SQL Server.
- Dữ liệu trong ảnh là dữ liệu demo, không có dữ liệu cá nhân thật.

## 3.4. Kiểm thử theo OWASP Top 10:2025

Bộ test nằm trong `tests/Feature/Owasp2025/`, một lớp cho mỗi nhóm. Các bảng dưới liệt kê test thật theo từng nhóm. Tên test lấy từ `reports/junit.xml` đã chạy lại.

### 3.4.1. A01 Broken Access Control

**Vấn đề.** Khách bình thường vào trang quản trị hoặc đọc đơn của người khác.

**Cơ chế.** `RequireRole` kiểm vai trò và ghi `access_denied`. `Account\OrderController` luôn lọc theo `user_id`. `role` không nằm trong `$fillable` nên không gán hàng loạt được. Cổng giả lập chỉ bật khi `APP_ENV` khác production.

**Bằng chứng.** 7 test, bảng dưới. Như Hình 27 cho thấy, khách vào `/quan-tri` nhận trang 403.

| Test | Kết quả |
|---|---|
| customer cannot open admin | Đạt |
| guest is redirected from admin to login | Đạt |
| admin without 2fa is sent to security page | Đạt |
| member cannot read another members order | Đạt |
| guest cannot view order without session | Đạt |
| mass assignment cannot set role | Đạt |
| mockpay is never enabled in production | Đạt |

![Trang 403 khi khách vào khu quản trị](img/16_forbidden.png)

**Giới hạn.** Test chạy với một vài vai trò mẫu. Chưa có kiểm thử trên toàn bộ 90 route.

### 3.4.2. A02 Security Misconfiguration

**Vấn đề.** Thiếu header bảo mật, cookie yếu, lộ file cấu hình, container chạy root.

**Cơ chế.** `SecurityHeaders` đặt CSP có nonce, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`. HSTS chỉ gửi khi cấu hình HTTPS. Cookie phiên `httponly`, `samesite=lax`, thêm `secure` và tiền tố `__Host-` khi HTTPS. Một số test đọc thẳng file cấu hình nginx, php-fpm và compose.

**Bằng chứng.** 14 test, bảng dưới. Như Hình 28 cho thấy, phản hồi của `/dang-nhap` có CSP, X-Frame-Options và cookie phiên. Giá trị cookie đã rút gọn. HSTS không có vì demo chạy HTTP. Ảnh này là bản vẽ lại từ đầu ra của `curl -I`, không phải ảnh chụp terminal gốc.

| Test | Kết quả |
|---|---|
| public page sends hardened security headers | Đạt |
| hsts is sent only when https is configured | Đạt |
| session cookie is http only lax and secure under https | Đạt |
| session cookie name is host prefixed when https | Đạt |
| debug is disabled in production configuration | Đạt |
| sensitive files are not served by the application | Đạt |
| nginx config denies sources dotfiles and php outside front controller | Đạt |
| nginx forwarded headers overwrite client values | Đạt |
| upload limits are consistent between nginx and php | Đạt |
| php ini hardening directives | Đạt |
| php fpm pool runs no user override and executes only php | Đạt |
| container runs as non root and does not expose versions | Đạt |
| compose hardens containers and publishes only web ports | Đạt |
| nginx rejects dotfiles and oversized bodies end to end | Bỏ qua |

![Header phản hồi của /dang-nhap](img/18_headers.png)

**Giới hạn.** Test cấu hình nginx chỉ đọc tệp. Test chạy thật qua nginx cần Docker và bị bỏ qua.

### 3.4.3. A03 Software Supply Chain Failures

**Vấn đề.** Thư viện có lỗ hổng hoặc bị thay đổi, image không rõ nguồn.

**Cơ chế.** `composer.lock` khớp `composer.json`; `composer audit` không có advisory; bản production không cài gói dev; `Dockerfile` và compose dùng tag phiên bản cụ thể; `.dockerignore` loại bí mật; view không tải script hay style của bên thứ ba.

**Bằng chứng.** 11 test, bảng dưới.

| Test | Kết quả |
|---|---|
| composer lock matches declared dependencies | Đạt |
| runtime requirements contain no dev tooling | Đạt |
| composer scripts expose audit and strict validation | Đạt |
| composer validate strict passes | Đạt |
| composer audit finds no known advisories | Đạt |
| production install excludes dev packages | Đạt |
| dockerfile base images use exact version tags | Đạt |
| dockerfile installs only production dependencies and runs audit | Đạt |
| dockerignore keeps secrets and vendor out of the image | Đạt |
| compose images are pinned to explicit versions | Đạt |
| views load no third party scripts or styles | Đạt |

**Giới hạn.** `[FACT]` Image dùng tag chính xác nhưng chưa ghim digest. Tài liệu của dự án cũng ghi mâu thuẫn digest của image PHP chưa được xác minh. Test `composer audit` cần mạng và công cụ `composer` (biến `COMPOSER_BIN`).

### 3.4.4. A04 Cryptographic Failures

**Vấn đề.** Mật khẩu băm yếu, dữ liệu cá nhân lưu rõ, bản mã bị sửa mà vẫn dùng được.

**Cơ chế.** Argon2id (m=65536, t=3, p=2). `FieldCrypto` dùng AES-256-GCM với nonce ngẫu nhiên; dữ liệu bị sửa thì ném `DecryptionFailed`, không trả chuỗi thay thế. Khóa sai độ dài bị từ chối. OTP dùng khóa HMAC riêng. So sánh bí mật dùng `hash_equals`. Kết nối CSDL yêu cầu mã hóa và kiểm chứng chứng chỉ.

**Bằng chứng.** 14 test, bảng dưới. Một số test kiểm tính tương thích với vector mã hóa và băm tạo sẵn bên ngoài ứng dụng; tên test trong bảng được viết theo đó.

| Test | Kết quả |
|---|---|
| new password hashes use argon2id with required cost | Đạt |
| password hash created by reference still verifies | Đạt |
| reference field ciphertext decrypts in php | Đạt |
| field encryption uses random nonce and round trips | Đạt |
| tampered ciphertext fails closed | Đạt |
| wrong length data key is refused | Đạt |
| phone hash matches reference hmac | Đạt |
| otp is bound to purpose and user | Đạt |
| secret comparisons use constant time hash equals | Đạt |
| no weak hash or insecure random in application code | Đạt |
| otp key is separate from app key | Đạt |
| database connection requires encryption and certificate validation | Đạt |
| compose enforces tls to sql server with mounted ca | Đạt |
| sql server key material is not mounted into app | Đạt |

**Giới hạn.** `[INFERENCE]` Một số luồng (2FA, tài khoản) gọi `FieldCrypto::decrypt` mà không bắt `DecryptionFailed`; khi dữ liệu bị sửa, request có thể trả 500 thay vì thông báo. Chưa có test cho các luồng đó.

### 3.4.5. A05 Injection

**Vấn đề.** Chèn SQL qua tìm kiếm hoặc sắp xếp; chèn HTML/JS qua đánh giá, tên người nhận.

**Cơ chế.** Eloquent dùng tham số. `Support\Like` escape `%`, `_`, `[`, `\`. Tham số sắp xếp qua allowlist. Blade `{{ }}` tự escape. FormRequest loại ký tự nguy hiểm khỏi tên.

**Bằng chứng.** 7 test, bảng dưới. Như Hình 29 cho thấy, chuỗi `<script>` trong ô tìm kiếm hiện ra dưới dạng chữ, không thực thi.

| Test | Kết quả |
|---|---|
| sql injection payload in search returns nothing and breaks nothing | Đạt |
| like wildcards in search are escaped | Đạt |
| reflected search query is escaped | Đạt |
| review with html is stored but rendered escaped | Đạt |
| order recipient name with markup is rejected | Đạt |
| sort parameter cannot inject sql | Đạt |
| product id string cannot inject into cart | Đạt |

![Chuỗi script trong tìm kiếm được escape](img/04_search_xss.png)

**Giới hạn.** Test dùng một số payload mẫu, không phải bộ payload đầy đủ.

### 3.4.6. A06 Insecure Design

**Vấn đề.** Sửa giá ở client, đặt số lượng âm, mua quá tồn kho khi nhiều người cùng đặt.

**Cơ chế.** Giá đọc từ CSDL, bỏ qua giá client gửi. Số lượng kẹp 1–10, giỏ tối đa 30 dòng. `CheckoutService` khóa dòng sản phẩm bằng `lockForUpdate` trong transaction. Phương thức thanh toán nằm trong allowlist.

**Bằng chứng.** 7 test, bảng dưới.

| Test | Kết quả |
|---|---|
| client supplied price is ignored at checkout | Đạt |
| quantity outside limits is rejected or clamped | Đạt |
| tampered session quantity is capped at limit | Đạt |
| limited stock cannot be oversold sequentially | Đạt |
| cart line limit is enforced in session | Đạt |
| concurrent checkout for last unit is serialized | Bỏ qua |
| payment method outside allowlist is rejected | Đạt |

**Giới hạn.** `[FACT]` Test đặt hàng đồng thời cho đơn vị cuối cùng bị bỏ qua vì cần driver `sqlsrv`. Việc khóa dòng chưa được chứng minh bằng test chạy thật.

### 3.4.7. A07 Authentication Failures

**Vấn đề.** Dò mật khẩu, liệt kê tài khoản, dò mã TOTP, phiên cũ còn hiệu lực sau đổi mật khẩu.

**Cơ chế.** Sai mật khẩu và người dùng không tồn tại cho cùng phản hồi. Khóa tài khoản sau 5 lần sai trong 15 phút. TOTP có giới hạn thử và không dùng lại counter. Đổi mật khẩu tăng `session_version` nên phiên cũ bị hủy. Passkey `finish` mà chưa `begin` bị từ chối.

**Bằng chứng.** 6 test, bảng dưới. Như Hình 30 cho thấy, đăng nhập sai chỉ hiện một thông báo chung.

| Test | Kết quả |
|---|---|
| unknown user and wrong password get identical response | Đạt |
| locked account rejects even correct password | Đạt |
| totp code cannot be brute forced across new sessions | Đạt |
| login failure is logged without raw identifier | Đạt |
| session from before password change is revoked | Đạt |
| passkey auth finish without begin is rejected | Đạt |

![Đăng nhập sai chỉ hiện lỗi chung](img/09_login_error.png)

**Giới hạn.** `[INFERENCE]` Luồng quên mật khẩu không gọi `dummyVerify`, nên thời gian phản hồi có thể khác nhau giữa tài khoản có và không có. Test không đo thời gian. Ngoài ra đăng ký báo tài khoản trùng (`RegisterController.php:42-54`), nên có thể dùng để dò email.

### 3.4.8. A08 Software or Data Integrity Failures

**Vấn đề.** Kẻ tấn công gọi giả IPN để đánh dấu đơn đã thanh toán, hoặc phát lại IPN thật.

**Cơ chế.** `Payments` kiểm chữ ký HMAC (VNPay HMAC-SHA512). Số tiền phải khớp đơn. Chỉ mục unique (`provider`,`txn_ref`) chặn ghi trùng. Đơn đã hủy không được đánh dấu đã thanh toán.

**Bằng chứng.** 6 test, bảng dưới.

| Test | Kết quả |
|---|---|
| vnpay ipn with bad signature is rejected and order untouched | Đạt |
| vnpay ipn with tampered amount is rejected | Đạt |
| vnpay ipn with valid signature marks paid once and replay is rejected | Đạt |
| payment after cancel does not mark order paid | Đạt |
| momo ipn with bad signature returns 400 | Đạt |
| momo ipn with valid signature marks paid | Đạt |

**Giới hạn.** `[FACT]` Chỉ kiểm với cổng giả lập và khóa thử. Chưa gọi VNPay, MoMo thật.

### 3.4.9. A09 Security Logging and Alerting Failures

**Vấn đề.** Sự kiện tấn công không để lại dấu; kẻ tấn công giả dòng log; nhật ký chứa dữ liệu cá nhân.

**Cơ chế.** `SecurityLog::event` ghi `security_events` và kênh log. Định danh được che. Ký tự điều khiển bị loại để không giả dòng log. Sự kiện nghiêm trọng gửi email cảnh báo, có cooldown. Chỉ admin đã qua 2FA xem được nhật ký.

**Bằng chứng.** 10 test, bảng dưới. Như Hình 31 cho thấy, nhật ký ghi đăng nhập sai, đăng nhập thành công, truy cập trái phép và xác thực 2 lớp. Cột định danh đã bị che.

| Test | Kết quả |
|---|---|
| failed login is recorded without full identifier | Đạt |
| identifiers are masked before logging | Đạt |
| control characters cannot forge log lines | Đạt |
| every required security event is emitted by application code | Đạt |
| critical event sends alert email once per cooldown | Đạt |
| login flood raises alert after threshold | Đạt |
| security logs are visible only to admins with 2fa | Đạt |
| security channel is configured for file logging | Đạt |
| user identifier not stored in security UA header or ip fields | Đạt |
| user model is referenced for event attribution | Đạt |

![Nhật ký bảo mật trong khu quản trị](img/15_admin_logs.png)

**Giới hạn.** `[FACT]` Trên SQLite, bảng `db_audit_log` không có trigger nên rỗng. `[FACT]` Nhãn `password_reset_done` trong màn hình quản trị không khớp tên sự kiện thực phát ra (`password_reset`), và đăng ký thành công không được ghi.

### 3.4.10. A10 Mishandling of Exceptional Conditions

**Vấn đề.** Lỗi làm lộ stack trace, hoặc lỗi gửi mail làm luồng tiếp tục như thể thành công.

**Cơ chế.** `ErrorPage` ánh xạ ngoại lệ sang thông báo chung. Route không có trả 404, sai method trả 405, vượt giới hạn trả 429. Ảnh không hợp lệ bị từ chối bằng lỗi nghiệp vụ. Gửi mail lỗi thì từ chối (fail closed).

**Bằng chứng.** 9 test, bảng dưới. Như Hình 32 cho thấy, trang 404 là trang tối giản, không có stack trace. Ảnh nhỏ vì trang này đúng là rất ngắn.

| Test | Kết quả |
|---|---|
| unhandled exception returns generic 500 without internals | Đạt |
| unknown route returns 404 with generic page | Đạt |
| wrong method returns 405 not a server error | Đạt |
| customer on admin area is refused without leaking data | Đạt |
| repeated login attempts are throttled with 429 | Đạt |
| malformed json to payment ipn is rejected without crash | Đạt |
| malformed passkey payload returns client error | Đạt |
| oversized or invalid image is refused with domain exception | Đạt |
| mail delivery failure fails closed with domain error | Đạt |

![Trang 404 tối giản](img/17_error_page.png)

**Giới hạn.** `[FACT]` `PaymentUnavailable` được khai báo nhưng không có nơi nào ném, nên lỗi kết nối cổng thanh toán chưa có xử lý riêng.

**Điểm cần lưu ý**

- Mỗi nhóm có test dương tính lẫn âm tính; bảng test ở trên là danh sách thật.
- Nhiều test A02, A03, A04 đọc tệp cấu hình thay vì chạy dịch vụ thật. Chúng chứng minh cấu hình đúng, chưa chứng minh môi trường chạy đúng.

## 3.5. Tổng hợp kết quả

Như Hình 33 cho thấy, toàn bộ bộ test: 187 test, 185 đạt, 0 lỗi, 2 bỏ qua, 809 assertion.

![Kết quả chạy toàn bộ bộ test](img/19_test_all.png)

Như Hình 34 cho thấy, riêng nhóm Owasp2025 có 91 test: 89 đạt, 2 bỏ qua.

![Kết quả chạy nhóm Owasp2025](img/20_test_owasp.png)

Bảng nhóm test theo lớp:

| Nhóm | Số test | Đạt | Lỗi | Bỏ qua |
|---|---|---|---|---|
| Unit (hàm thuần, dịch vụ) | 36 | 36 | 0 | 0 |
| Admin | 17 | 17 | 0 | 0 |
| Auth, tài khoản | 23 | 23 | 0 | 0 |
| Shop, giỏ hàng, thanh toán | 20 | 20 | 0 | 0 |
| OWASP Top 10:2025 | 91 | 89 | 0 | 2 |
| **Tổng** | **187** | **185** | **0** | **2** |

Bảng theo nhóm OWASP:

| Mã | Lớp test | Số test | Đạt | Bỏ qua |
|---|---|---|---|---|
| A01 | A01BrokenAccessControlTest | 7 | 7 | 0 |
| A02 | A02SecurityMisconfigurationTest | 14 | 13 | 1 |
| A03 | A03SupplyChainTest | 11 | 11 | 0 |
| A04 | A04CryptographicFailuresTest | 14 | 14 | 0 |
| A05 | A05InjectionTest | 7 | 7 | 0 |
| A06 | A06InsecureDesignTest | 7 | 6 | 1 |
| A07 | A07AuthenticationFailuresTest | 6 | 6 | 0 |
| A08 | A08IntegrityFailuresTest | 6 | 6 | 0 |
| A09 | A09LoggingAlertingTest | 10 | 10 | 0 |
| A10 | A10ExceptionalConditionsTest | 9 | 9 | 0 |

Như Hình 35 cho thấy, quy trình kiểm thử đi từ chạy lại trong môi trường sạch, đến sinh bảng kết quả từ `junit.xml`.

![Quy trình kiểm thử](img/D13.png)

**Điểm cần lưu ý**

- `[FACT]` Số liệu lấy từ lần chạy lại cuối cùng. Một lần chạy trước đó trả 419 và 17 lỗi vì biến môi trường của bản demo lọt vào phiên chạy test. Đó là lỗi môi trường chạy, không phải lỗi ứng dụng; chạy lại trong môi trường sạch thì đạt.
- Test đạt không có nghĩa là không còn lỗ hổng. Mục tiếp theo nêu các lỗi đã tìm thấy.

## 3.6. Giới hạn và lỗi phát hiện

### 3.6.1. Những gì chưa kiểm chứng

Table: Hạng mục chưa chạy hoặc chưa kiểm chứng

| Hạng mục | Lý do | Ảnh hưởng |
|---|---|---|
| Docker, `docker compose up` | Docker chưa cài trên máy làm đồ án | Cấu hình hạ tầng mới được đọc, chưa chạy |
| SQL Server, trigger, DENY, TDE, audit | Không có SQL Server | Bảo vệ ở tầng CSDL chưa kiểm chứng |
| nginx thật | Cần Docker | 1 test A02 bị bỏ qua (cần `E2E_BASE_URL`) |
| Đặt hàng đồng thời | Cần driver `sqlsrv` | 1 test A06 bị bỏ qua |
| Digest image | Chưa ghim, chưa xác minh | Chuỗi cung ứng image chưa chặt |
| Passkey bằng thiết bị thật | Chưa có | Chỉ test luồng từ chối |
| VNPay, MoMo thật | Chỉ có cổng giả lập | Chữ ký kiểm với khóa thử |
| `scripts/attack_demo.py`, `check_db_security.py` | Chưa chạy | Chưa có kết quả tấn công mô phỏng |

### 3.6.2. Lỗi phát hiện

Hai lỗi dưới đây có tái hiện được; các mục sau là điểm bất thường đọc từ mã.

**Lỗi 1: CSP `form-action` thiếu `'self'`.** `[FACT]` Tại `app/Http/Middleware/SecurityHeaders.php:31`, chỉ thị `form-action` chỉ liệt kê `https://sandbox.vnpayment.vn`, `https://test-payment.momo.vn` và `https://payment.momo.vn`. Trong Chromium, form POST cùng origin (ví dụ thêm vào giỏ) bị chặn: bấm nút không có gì xảy ra và không có request nào được gửi. Khi tắt CSP trong trình duyệt kiểm thử (`setBypassCSP`), form chạy bình thường. Mọi ảnh chụp trong báo cáo, kể cả đăng nhập, được chụp với CSP bị tắt. Bộ test PHPUnit không bắt được lỗi này vì nó không chạy trình duyệt. Cách sửa: thêm `'self'` vào đầu chỉ thị `form-action`, rồi thêm test kiểm chỉ thị này. Em chưa sửa mã ứng dụng.

**Lỗi 2: Blade hiện chữ thô.** `[FACT]` `resources/views/shop/product.blade.php:35` có `VAT@if (...) · Miễn phí giao hàng@endif` trên một dòng. Chỉ thị `@if` đứng sát chữ nên không được biên dịch và hiện ra trên trang (Hình 17). Cách sửa: tách `@if` sang dòng riêng hoặc thêm khoảng trắng.

**Các điểm bất thường khác.**

Table: Điểm bất thường đọc từ mã

| Vị trí | Mô tả | Nhãn |
|---|---|---|
| `CheckoutService.php:20` và `CheckoutController.php:39` | `ONLINE_METHODS` ở hai nơi không giống nhau: nơi trước có `bank`, nơi sau không | FACT |
| `OrderService.php:113-117` | Thanh toán trực tuyến thất bại không hoàn tồn kho | FACT |
| `RegisterController.php:42-54` | Đăng ký báo tài khoản đã tồn tại | FACT |
| `RegisterController` | Đăng ký thành công không ghi sự kiện | FACT |
| Nhãn nhật ký | `password_reset_done` khác `password_reset` | FACT |
| `PasswordResetController` (nhánh `forgot`) | Không gọi `dummyVerify` | INFERENCE: lộ qua thời gian phản hồi |
| `TwoFactorController`, `ProfileController`, `SecurityController` | `decrypt` không bắt `DecryptionFailed` | INFERENCE: có thể 500 khi dữ liệu bị sửa |
| `app/Exceptions/PaymentUnavailable.php` | Khai báo nhưng chưa được ném | FACT |
| `config/payments.php:37-41` | Thông tin ngân hàng có giá trị mặc định cố định | FACT |
| `config/session.php:10` | `driver=database` đặt cứng | FACT |
| `docker-compose.yml` | Trỏ tới `deploy/*/certs/*` chưa có trong repo; cần chạy `scripts/make_cert.sh` | FACT |

**Điểm cần lưu ý**

- Hai lỗi đầu có thể sửa bằng vài dòng nhưng đều cần test hồi quy trước khi coi là xong.
- Đây là phần giới hạn quan trọng nhất: kết quả "đạt" của bộ test không loại trừ những lỗi này.

# 4. KẾT LUẬN

## 4.1. Kết quả so với mục tiêu

Table: Mục tiêu và kết quả

| Mục tiêu | Kết quả |
|---|---|
| Website bán hàng đủ luồng | Đã chạy trên SQLite: xem sản phẩm, giỏ, đặt COD, tài khoản, 2FA, quản trị |
| Thiết kế theo ASVS | Có bảng truy vết yêu cầu–thành phần–test; chưa có đánh giá ASVS Level 2 đầy đủ |
| Test cho A01–A10 | 91 test nhóm Owasp2025; 89 đạt, 2 bỏ qua |
| Toàn bộ bộ test | 187 test, 185 đạt, 0 lỗi, 2 bỏ qua |
| Ghi trung thực giới hạn | Mục III.6: hai lỗi, danh sách hạng mục chưa chạy |

## 4.2. Hạn chế

- Chưa chạy trên SQL Server, Docker, nginx. Các bảo vệ ở tầng CSDL và tầng web server mới dừng ở cấu hình.
- Cổng thanh toán chỉ giả lập.
- Bộ test không chạy trình duyệt, nên bỏ sót lỗi CSP `form-action`.
- Chưa đo thời gian phản hồi để kiểm liệt kê tài khoản.

## 4.3. Hướng phát triển

1. Sửa hai lỗi ở III.6 và thêm test hồi quy; thêm một test chạy trình duyệt cho form POST cùng origin.
2. Chạy `docker compose` trên máy có Docker, ghim digest image, chạy test end-to-end qua nginx.
3. Chạy bộ test trên SQL Server để kiểm khóa dòng, trigger và quyền DENY.
4. Thử với VNPay, MoMo sandbox thật.
5. Bắt `DecryptionFailed` ở mọi luồng và thống nhất `ONLINE_METHODS`.

# TÀI LIỆU THAM KHẢO

1. OWASP Foundation, "OWASP Top 10:2025", https://owasp.org/Top10/2025/, truy cập 17/12/2026.
2. OWASP Foundation, "OWASP Application Security Verification Standard", https://owasp.org/www-project-application-security-verification-standard/, truy cập 17/12/2026.
3. OWASP Foundation, "ASVS (kho mã nguồn)", https://github.com/OWASP/ASVS, truy cập 17/12/2026.
4. Laravel, "Laravel 13.x Documentation", https://laravel.com/docs/13.x, truy cập 17/12/2026.
5. Laravel, "CSRF Protection", https://laravel.com/docs/13.x/csrf, truy cập 17/12/2026.
6. IETF, "RFC 6238: TOTP: Time-Based One-Time Password Algorithm", https://www.rfc-editor.org/rfc/rfc6238, truy cập 17/12/2026.
7. OWASP Cheat Sheet Series, "Password Storage Cheat Sheet", https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html, truy cập 17/12/2026.
8. The PHP Group, "Sodium", https://www.php.net/manual/en/book.sodium.php, truy cập 17/12/2026.
9. The PHP Group, "openssl_encrypt", https://www.php.net/manual/en/function.openssl-encrypt.php, truy cập 17/12/2026.
10. W3C, "Web Authentication: An API for accessing Public Key Credentials Level 2", https://www.w3.org/TR/webauthn-2/, truy cập 17/12/2026.
11. VNPAY, "Tài liệu API thanh toán (sandbox)", https://sandbox.vnpayment.vn/apis/docs/thanh-toan-pay/pay.html, truy cập 17/12/2026.
12. PHPUnit, "Documentation", https://phpunit.de/documentation.html, truy cập 17/12/2026.
13. MDN Web Docs, "Content-Security-Policy (CSP)", https://developer.mozilla.org/en-US/docs/Web/HTTP/CSP, truy cập 17/12/2026.
14. OWASP Cheat Sheet Series, "Session Management Cheat Sheet", https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html, truy cập 17/12/2026.
15. OWASP Cheat Sheet Series, "Cross-Site Request Forgery Prevention Cheat Sheet", https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html, truy cập 17/12/2026.
16. OWASP Cheat Sheet Series, "SQL Injection Prevention Cheat Sheet", https://cheatsheetseries.owasp.org/cheatsheets/SQL_Injection_Prevention_Cheat_Sheet.html, truy cập 17/12/2026.

# PHỤ LỤC A. Danh sách toàn bộ test

## AddressTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| phone normalization matches reference with data set "+84 912 345 678" | Đạt | 0.252 |
| phone normalization matches reference with data set #912345678 | Đạt | 0.021 |
| phone normalization matches reference with data set #0 | Đạt | 0.022 |
| phone normalization matches reference with data set "091-234-5678" | Đạt | 0.022 |
| phone normalization matches reference with data set #123456789 | Đạt | 0.029 |
| phone normalization matches reference with data set #1 | Đạt | 0.029 |
| phone normalization matches reference with data set "+1 415 555 0100" | Đạt | 0.026 |
| phone normalization matches reference with data set "" | Đạt | 0.027 |
| province choices have placeholder first | Đạt | 0.028 |
| ward choices without province only placeholder | Đạt | 0.028 |
| ward must belong to province | Đạt | 0.024 |

## DbCommandsTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| go lines split batches and render escapes values | Đạt | 0.022 |
| database name with injection characters is rejected | Đạt | 0.028 |
| secrets generate fills missing keys without printing them | Đạt | 0.184 |
| restore refuses when checksum sidecar does not match | Đạt | 0.032 |
| restore refuses when checksum sidecar is missing | Đạt | 0.029 |
| restore only uses file name inside backup dir | Đạt | 0.032 |

## FieldCryptoTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| round trip and null passthrough | Đạt | 0.030 |
| nonce is random per encryption | Đạt | 0.020 |
| tampered ciphertext fails closed | Đạt | 0.022 |
| phone hash is deterministic and not plain | Đạt | 0.022 |

## LikeTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| wildcards are escaped | Đạt | 0.001 |
| plain text unchanged | Đạt | 0.001 |

## PasswordPolicyTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| strong password has no problems | Đạt | 0.022 |
| short password reported | Đạt | 0.020 |
| password containing email reported | Đạt | 0.020 |

## PasswordsTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| hash is argon2id and verifies | Đạt | 0.319 |
| missing hash never verifies | Đạt | 0.226 |
| dummy verify runs without error | Đạt | 0.125 |

## SafeRedirectTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| external or unsafe targets rejected with data set "external" | Đạt | 0.033 |
| external or unsafe targets rejected with data set "protocol-relative" | Đạt | 0.025 |
| external or unsafe targets rejected with data set "backslash host" | Đạt | 0.022 |
| external or unsafe targets rejected with data set "javascript" | Đạt | 0.022 |
| external or unsafe targets rejected with data set "empty" | Đạt | 0.023 |
| external or unsafe targets rejected with data set "null" | Đạt | 0.023 |
| local path accepted | Đạt | 0.023 |

## AdminAccessTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| admin pages render for admin | Đạt | 0.366 |
| admin product edit and category edit render | Đạt | 0.146 |
| customer gets 403 on admin pages | Đạt | 0.157 |

## AdminOrderTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| invalid status transition is rejected | Đạt | 0.142 |
| marking paid without matching transaction is rejected | Đạt | 0.123 |
| cancel restores stock exactly once | Đạt | 0.136 |
| undecryptable customer field fails closed | Đạt | 0.134 |
| bank confirmation rejected for cod order | Đạt | 0.120 |

## AdminProductTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| toggle ignores referer and returns to product list | Đạt | 0.127 |
| php file disguised as jpg is rejected | Đạt | 0.139 |
| valid png is reencoded to webp | Đạt | 0.144 |
| decompression bomb dimensions are rejected | Đạt | 0.148 |
| more than six images are rejected | Đạt | 0.159 |

## AdminUserAndLogTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| admin cannot lock own account | Đạt | 0.130 |
| admin cannot lock another admin | Đạt | 0.226 |
| locking customer bumps session version and clears lockout | Đạt | 0.240 |
| log page shows security events | Đạt | 0.142 |

## AccountTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| profile page requires login | Đạt | 0.025 |
| changing phone requires current password | Đạt | 0.130 |
| change password requires correct current password | Đạt | 0.321 |
| user cannot view another users order | Đạt | 0.222 |

## LoginTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| login page renders | Đạt | 0.032 |
| correct password logs in and regenerates session | Đạt | 0.238 |
| wrong password and unknown email return identical message | Đạt | 0.320 |
| failed login is logged without raw email | Đạt | 0.248 |
| account locks after five failures and rejects correct password | Đạt | 0.780 |
| unverified email is sent to verify page | Đạt | 0.238 |
| logout requires post and ends session | Đạt | 0.149 |

## PasswordResetTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| reset via unverified phone sends nothing | Đạt | 0.138 |
| reset with correct code changes password and revokes sessions | Đạt | 0.362 |
| reset with wrong code keeps old password | Đạt | 0.379 |
| forgot for unknown account gives same redirect | Đạt | 0.032 |

## RegisterTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| register creates unverified customer and ignores mass assignment | Đạt | 0.131 |
| honeypot filled is blocked and logged | Đạt | 0.027 |
| duplicate email is refused without creating or changing account | Đạt | 0.345 |
| correct email code verifies account | Đạt | 0.137 |
| wrong email code is rejected | Đạt | 0.127 |

## TwoFactorTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| password with totp goes to second factor page before login | Đạt | 0.245 |
| valid totp code completes login | Đạt | 0.229 |
| totp bruteforce is locked even when starting new sessions | Đạt | 0.889 |

## CartTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| add stores quantity capped by stock and limit | Đạt | 0.028 |
| out of stock product cannot be added | Đạt | 0.027 |
| cart view shows database price and line total | Đạt | 0.039 |
| update and remove change cart | Đạt | 0.029 |
| admin is redirected away from cart | Đạt | 0.128 |

## CheckoutTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| guest can place cod order and stock is reduced | Đạt | 0.040 |
| guest sees own order on done page | Đạt | 0.044 |
| another guest cannot view order | Đạt | 0.031 |
| guest can cancel own pending order and stock is restored | Đạt | 0.033 |
| online order redirects to payment page | Đạt | 0.030 |
| lookup sends otp and verify shows order | Đạt | 0.036 |
| lookup with wrong phone does not reveal order | Đạt | 0.033 |
| mock vnpay gateway rejects bad request and renders valid one | Đạt | 0.027 |

## ShopPagesTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| home lists active products | Đạt | 0.038 |
| product page renders for active product | Đạt | 0.037 |
| inactive product is not found | Đạt | 0.042 |
| category page shows only its products | Đạt | 0.038 |
| search finds matching product and respects sort whitelist | Đạt | 0.054 |
| static policy pages render | Đạt | 0.065 |
| review requires login | Đạt | 0.026 |

## A01BrokenAccessControlTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| customer cannot open admin | Đạt | 0.138 |
| guest is redirected from admin to login | Đạt | 0.024 |
| admin without 2fa is sent to security page | Đạt | 0.117 |
| member cannot read another members order | Đạt | 0.249 |
| guest cannot view order without session | Đạt | 0.026 |
| mass assignment cannot set role | Đạt | 0.124 |
| mockpay is never enabled in production | Đạt | 0.022 |

## A02SecurityMisconfigurationTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| public page sends hardened security headers | Đạt | 0.033 |
| hsts is sent only when https is configured | Đạt | 0.040 |
| session cookie is http only lax and secure under https | Đạt | 0.035 |
| session cookie name is host prefixed when https | Đạt | 0.021 |
| debug is disabled in production configuration | Đạt | 0.023 |
| sensitive files are not served by the application | Đạt | 0.073 |
| nginx config denies sources dotfiles and php outside front controller | Đạt | 0.022 |
| nginx forwarded headers overwrite client values | Đạt | 0.026 |
| upload limits are consistent between nginx and php | Đạt | 0.023 |
| php ini hardening directives | Đạt | 0.022 |
| php fpm pool runs no user override and executes only php | Đạt | 0.022 |
| container runs as non root and does not expose versions | Đạt | 0.022 |
| compose hardens containers and publishes only web ports | Đạt | 0.022 |
| nginx rejects dotfiles and oversized bodies end to end | Bỏ qua | 0.021 |

## A03SupplyChainTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| composer lock matches declared dependencies | Đạt | 0.026 |
| runtime requirements contain no dev tooling | Đạt | 0.020 |
| composer scripts expose audit and strict validation | Đạt | 0.021 |
| composer validate strict passes | Đạt | 3.451 |
| composer audit finds no known advisories | Đạt | 3.845 |
| production install excludes dev packages | Đạt | 2.040 |
| dockerfile base images use exact version tags | Đạt | 0.031 |
| dockerfile installs only production dependencies and runs audit | Đạt | 0.020 |
| dockerignore keeps secrets and vendor out of the image | Đạt | 0.019 |
| compose images are pinned to explicit versions | Đạt | 0.020 |
| views load no third party scripts or styles | Đạt | 0.033 |

## A04CryptographicFailuresTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| new password hashes use argon2id with required cost | Đạt | 0.341 |
| password hash created by reference still verifies | Đạt | 0.348 |
| reference field ciphertext decrypts in php | Đạt | 0.020 |
| field encryption uses random nonce and round trips | Đạt | 0.021 |
| tampered ciphertext fails closed | Đạt | 0.021 |
| wrong length data key is refused | Đạt | 0.025 |
| phone hash matches reference hmac | Đạt | 0.021 |
| otp is bound to purpose and user | Đạt | 0.256 |
| secret comparisons use constant time hash equals | Đạt | 0.021 |
| no weak hash or insecure random in application code | Đạt | 0.041 |
| otp key is separate from app key | Đạt | 0.022 |
| database connection requires encryption and certificate validation | Đạt | 0.021 |
| compose enforces tls to sql server with mounted ca | Đạt | 0.024 |
| sql server key material is not mounted into app | Đạt | 0.020 |

## A05InjectionTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| sql injection payload in search returns nothing and breaks nothing | Đạt | 0.033 |
| like wildcards in search are escaped | Đạt | 0.044 |
| reflected search query is escaped | Đạt | 0.034 |
| review with html is stored but rendered escaped | Đạt | 0.171 |
| order recipient name with markup is rejected | Đạt | 0.028 |
| sort parameter cannot inject sql | Đạt | 0.034 |
| product id string cannot inject into cart | Đạt | 0.023 |

## A06InsecureDesignTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| client supplied price is ignored at checkout | Đạt | 0.033 |
| quantity outside limits is rejected or clamped | Đạt | 0.036 |
| tampered session quantity is capped at limit | Đạt | 0.036 |
| limited stock cannot be oversold sequentially | Đạt | 0.035 |
| cart line limit is enforced in session | Đạt | 0.024 |
| concurrent checkout for last unit is serialized | Bỏ qua | 0.021 |
| payment method outside allowlist is rejected | Đạt | 0.027 |

## A07AuthenticationFailuresTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| unknown user and wrong password get identical response | Đạt | 0.350 |
| locked account rejects even correct password | Đạt | 0.764 |
| totp code cannot be brute forced across new sessions | Đạt | 0.810 |
| login failure is logged without raw identifier | Đạt | 0.118 |
| session from before password change is revoked | Đạt | 0.129 |
| passkey auth finish without begin is rejected | Đạt | 0.026 |

## A08IntegrityFailuresTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| vnpay ipn with bad signature is rejected and order untouched | Đạt | 0.030 |
| vnpay ipn with tampered amount is rejected | Đạt | 0.028 |
| vnpay ipn with valid signature marks paid once and replay is rejected | Đạt | 0.037 |
| payment after cancel does not mark order paid | Đạt | 0.031 |
| momo ipn with bad signature returns 400 | Đạt | 0.029 |
| momo ipn with valid signature marks paid | Đạt | 0.030 |

## A09LoggingAlertingTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| failed login is recorded without full identifier | Đạt | 0.230 |
| identifiers are masked before logging | Đạt | 0.021 |
| control characters cannot forge log lines | Đạt | 0.023 |
| every required security event is emitted by application code | Đạt | 0.035 |
| critical event sends alert email once per cooldown | Đạt | 0.025 |
| login flood raises alert after threshold | Đạt | 0.037 |
| security logs are visible only to admins with 2fa | Đạt | 0.242 |
| security channel is configured for file logging | Đạt | 0.023 |
| user identifier not stored in security UA header or ip fields | Đạt | 0.229 |
| user model is referenced for event attribution | Đạt | 0.118 |

## A10ExceptionalConditionsTest

| Test | Kết quả | Thời gian (s) |
|---|---|---|
| unhandled exception returns generic 500 without internals | Đạt | 0.037 |
| unknown route returns 404 with generic page | Đạt | 0.032 |
| wrong method returns 405 not a server error | Đạt | 0.031 |
| customer on admin area is refused without leaking data | Đạt | 0.125 |
| repeated login attempts are throttled with 429 | Đạt | 1.073 |
| malformed json to payment ipn is rejected without crash | Đạt | 0.027 |
| malformed passkey payload returns client error | Đạt | 0.128 |
| oversized or invalid image is refused with domain exception | Đạt | 0.029 |
| mail delivery failure fails closed with domain error | Đạt | 0.144 |

