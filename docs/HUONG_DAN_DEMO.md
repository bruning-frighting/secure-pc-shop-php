# Hướng dẫn demo SecurePC trên máy cá nhân (Windows)

Bản demo chạy bằng SQLite và máy chủ PHP có sẵn, không cần Docker hay SQL Server. Phần SQL Server (quyền `shop_app`, trigger, TDE, sao lưu mã hóa) chỉ trình bày bằng mã và báo cáo; xem mục 5.

## 1. Chuẩn bị (làm một lần)

- PHP 8.4: `winget install PHP.PHP.8.4`. Trong `php.ini` bật các extension `curl, fileinfo, intl, mbstring, openssl, pdo_sqlite, sodium, zip`, và nên đặt `expose_php = Off`.
- Composer 2, rồi chạy `composer install` trong thư mục project.
- VS Code.

## 2. Mở project và chạy

1. VS Code → File → Open Folder → chọn `D:\secure-pc-shop-php`.
2. Terminal → New Terminal, rồi chạy:

   ```powershell
   powershell -ExecutionPolicy Bypass -File scripts\demo_local.ps1
   ```

   Script lần lượt làm 7 bước và in ra từng bước:
   1. Tìm PHP và kiểm tra các extension.
   2. Kiểm tra thư mục `vendor/`.
   3. Tạo `.env` cho SQLite.
   4. Sinh khóa bí mật (không in giá trị ra màn hình).
   5. Tạo CSDL và chạy migrate.
   6. Nạp dữ liệu mẫu.
   7. Mở máy chủ ở **http://localhost:8000**.
3. Mở trình duyệt vào http://localhost:8000. Muốn dừng máy chủ thì bấm `Ctrl+C` trong terminal.
4. Trước buổi demo nên làm sạch dữ liệu để bắt đầu lại từ đầu (xóa `.env` và CSDL cũ rồi dựng lại):

   ```powershell
   powershell -ExecutionPolicy Bypass -File scripts\demo_local.ps1 -Reset
   ```

**Tài khoản demo:**
- Admin: `admin@demo.local`.
- Khách: `khach@demo.local`.
- Mật khẩu của cả hai nằm trong `database/seeders/DemoSeeder.php`, dòng 72 và 76.

**Mã OTP ở local:** hệ thống không gửi email thật mà ghi mã vào log. Mở terminal thứ hai và chạy lệnh dưới đây; mã 6 số nằm ở dòng cuối kết quả:

```powershell
Select-String -Path storage\logs\laravel.log -Pattern "local\.INFO: \[DEV" -Context 0,1 | Select-Object -Last 1
```

**Nếu terminal mới báo không có lệnh `php`:** script tự tìm được PHP, nhưng các lệnh gõ tay thì cần thêm PHP vào PATH cho terminal đó:

```powershell
$env:Path = "$env:LOCALAPPDATA\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe;$env:Path"
```

## 3. Kịch bản demo theo phân công

### Thành viên A: Injection, XSS, CSRF

**XSS phản chiếu**
- Thao tác: gõ `<script>alert('XSS')</script>` vào ô tìm kiếm.
- Kết quả: đoạn script hiện ra như chữ thường, không có hộp thoại nào bật lên.
- Giải thích: Blade `{{ }}` tự escape; CSP chỉ cho chạy script có nonce.

**SQL injection**
- Thao tác: tìm `' OR 1=1 --`.
- Kết quả: "0 sản phẩm", không lộ dữ liệu.
- Giải thích: Eloquent/PDO dùng tham số hóa.

**CSRF**
- Thao tác: gửi form từ ngoài trang web, không kèm token:

  ```powershell
  curl.exe -s -o NUL -w "HTTP %{http_code}" -X POST http://localhost:8000/dang-nhap -d "identifier=khach@demo.local&password=x"
  ```

- Kết quả: `HTTP 419`. Nhật ký ghi sự kiện `csrf_failed`.

**Header bảo mật**
- Thao tác:

  ```powershell
  curl.exe -sI http://localhost:8000/
  ```

- Kết quả: thấy các header CSP có nonce, `form-action 'self'`, `X-Frame-Options: DENY`, `nosniff`.

### Thành viên B: Phân quyền và xác thực

**Chặn truy cập trái phép**
- Thao tác: đăng nhập khách, rồi mở `http://localhost:8000/quan-tri/`.
- Kết quả: trang **403**.
- Giải thích: `RequireRole`, từ chối mặc định.

**Chặn xem đơn của người khác (IDOR)**
- Thao tác: mở `http://localhost:8000/don-hang/PC0000000000`.
- Kết quả: **404**.
- Giải thích: mọi truy vấn đơn đều lọc theo `user_id`.

**Khóa tài khoản khi đoán mật khẩu**
- Thao tác: nhập sai mật khẩu của khách 5 lần.
- Kết quả: tài khoản bị khóa 15 phút.
- Lưu ý: làm bước này **cuối cùng**, hoặc chạy `-Reset` sau đó.

**Admin bắt buộc dùng 2FA mạnh**
1. Đăng nhập admin. Hệ thống hỏi mã email (lấy mã trong log).
2. Hệ thống chuyển sang trang Bảo mật với lời nhắc "phải bật ứng dụng xác thực". Admin chưa vào được khu quản trị.
3. Vào "Ứng dụng xác thực", quét mã QR bằng **Google Authenticator** trên điện thoại.
4. Nhập mã 6 số. Lần đầu nhập **sai mật khẩu hiện tại** để cho thầy thấy hệ thống từ chối (yêu cầu xác thực lại). Sau đó nhập đúng thì TOTP được bật.
5. Đăng xuất rồi đăng nhập lại. Lần này hệ thống chỉ chấp nhận mã từ ứng dụng xác thực.

### Thành viên C: Thanh toán và mã hóa

**Không tin giá do trình duyệt gửi**
- Thao tác: đặt hàng bằng VNPay hoặc MoMo, dùng cổng giả lập (mock) có sẵn ở local.
- Kết quả: giá và tổng tiền luôn lấy từ CSDL. Chữ ký IPN được kiểm bằng HMAC, và mỗi giao dịch chỉ được ghi nhận một lần.

**Mật khẩu và dữ liệu cá nhân được mã hóa**
- Thao tác: xem dữ liệu thô trong CSDL:

  ```powershell
  php artisan tinker --execute="echo App\Models\User::first()->password_hash;"
  php artisan tinker --execute="echo App\Models\Order::first()->address_enc;"
  ```

- Kết quả:
  - Mật khẩu có dạng `$argon2id$v=19$m=65536,t=3,p=2$...`.
  - Địa chỉ có dạng `v1:...`, là AES-256-GCM; không đọc được nếu thiếu `DATA_ENCRYPTION_KEY`.

### Thành viên D: Cấu hình, nhật ký, CSDL

**Nhật ký bảo mật**
- Thao tác: admin vào Quản trị → **Nhật ký bảo mật**.
- Kết quả: thấy đủ các sự kiện vừa làm: truy cập trái phép, admin chưa có 2FA bị chặn, xác nhận mật khẩu sai, bật 2FA, CSRF.

**Trang lỗi không lộ thông tin**
- Thao tác: mở một đường dẫn không tồn tại.
- Kết quả: trang 404 chung, không có stack trace (`APP_DEBUG=false`).

**Chạy bộ test OWASP**

```powershell
php vendor/bin/phpunit --testsuite=Owasp2025
```

## 4. Câu hỏi thầy có thể hỏi

**"Vì sao trên localhost không có HSTS hay TLS?"**
- Bản demo chạy HTTP để tiện.
- Bản triển khai dùng nginx với TLS 1.2+ và đặt `HTTPS=true`. Khi đó cookie có cờ `Secure` và có HSTS (xem `docker-compose.yml`, `deploy/nginx`).

**"Admin chỉ dùng mã qua email có được không?"**
- Không.
- Email cùng kênh với chức năng quên mật khẩu: ai chiếm được hộp thư là qua được cả hai bước. Vì vậy admin phải dùng ứng dụng xác thực hoặc passkey.

**"Kẻ xấu có dò được email nào đã đăng ký không?"**
- Đăng ký trùng email và quên mật khẩu đều trả lời giống hệt như với email chưa có tài khoản. Chủ tài khoản thật được báo qua email.
- Số điện thoại vẫn dò được (xem mục "Rủi ro còn lại" trong README).

## 5. Phần không chạy được trong demo local

Các phần sau cần Docker và SQL Server 2022 nên chỉ trình bày bằng mã và báo cáo:
- Phân quyền `shop_app`/`role_web_app` (`database/02_security.sql`).
- Trigger chống nâng quyền admin, DDM, TDE, SQL Audit.
- Sao lưu mã hóa (`php artisan db:backup`).
- Script `scripts/check_db_security.py`.

Khi có Docker thì làm theo mục "Triển khai" trong README.
