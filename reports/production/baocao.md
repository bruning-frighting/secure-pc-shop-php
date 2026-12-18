[COVER] [Tên đơn vị]||[Bộ phận]||TITLE=BÁO CÁO ĐÁNH GIÁ AN TOÀN THÔNG TIN VÀ MỨC SẴN SÀNG PRODUCTION: HỆ THỐNG WEB VÀ CSDL SECUREPC||GV=[Người phê duyệt]||SV=[Người lập]|[Mã]||DATE=18/12/2026

\pagebreak

[TOC]

# Kết luận điều hành

**Kết luận: CHƯA ĐỦ ĐIỀU KIỆN đưa lên Production. Đủ điều kiện có điều kiện sau khi đóng 5 hạng mục chặn (mục R1 đến R5 ở chương 8).**

| Khía cạnh | Đánh giá | Cơ sở |
|---|---|---|
| Kiểm soát ở tầng ứng dụng | Tốt | 187 test chạy, 185 đạt, 0 lỗi, 2 bỏ qua; 91 test OWASP Top 10:2025 chạy, 89 đạt `[FACT]` |
| Kiểm soát ở tầng hạ tầng và CSDL | Có thiết kế, chưa có bằng chứng chạy thật | Docker, SQL Server, nginx chưa được khởi chạy; kiểm tra chỉ ở mức đọc và so khớp nội dung cấu hình `[FACT]` |
| Vận hành (giám sát, ứng phó, khôi phục) | Yếu | Không có giám sát ngoài, không có quy trình ứng phó sự cố, không có lịch sao lưu, chưa diễn tập khôi phục, chưa khai báo RPO/RTO `[FACT]` |
| Tính đúng đắn khi chạy trên trình duyệt thật | Có lỗi chặn | CSP `form-action` thiếu `'self'` (R1) |

Ba phát hiện quan trọng nhất:

1. **R1.** Chính sách CSP chặn mọi biểu mẫu cùng nguồn trên trình duyệt thật. Test tự động không phát hiện vì không có trình duyệt.
2. **R2.** Toàn bộ tầng triển khai (Docker, SQL Server, nginx) chưa từng chạy; 20 truy vấn tấn công vào CSDL trong `scripts/check_db_security.py` chưa được thực thi.
3. **R3.** Sao lưu không dùng được như thiết kế: `db:backup` ghi ra thư mục mà container ứng dụng không chia sẻ với container CSDL, không mã hóa tệp sao lưu, không có lịch chạy.

# 1. Phạm vi, phương pháp và mức bằng chứng

**Đối tượng.** Ứng dụng Laravel 13 (PHP 8.4), nginx 1.27, SQL Server 2022 chạy bằng Docker Compose. Mã nguồn: kho `secure-pc-shop-php`. Ngày đánh giá: 18/12/2026.

**Vòng đời đánh giá.** Phân tích (chương 2), Thiết kế và Lập trình (chương 3), Kiểm thử (chương 4), Triển khai (chương 5), Bảo trì và vận hành (chương 6). Chương 7 tổng hợp bốn thuộc tính C-I-A-T, chương 8 là sổ rủi ro tồn dư, chương 9 là kết luận.

**Mức bằng chứng.** Mỗi kiểm soát được gắn một mức; không có mức thì không được kết luận "đạt".

| Mức | Ý nghĩa | Giá trị chứng minh |
|---|---|---|
| E1 | Test chạy hành vi thật qua HTTP hoặc CSDL (SQLite) và đạt | Cao |
| E2 | Test hoặc người đánh giá đọc nội dung tệp cấu hình; chưa chạy dịch vụ | Trung bình: cấu hình đúng chưa chứng minh hệ thống chạy đúng |
| E3 | Chưa kiểm chứng | Không dùng để kết luận đạt |

**Giới hạn.** Không có Docker, SQL Server, trình duyệt thật, cổng thanh toán thật. Số liệu test chạy trên SQLite, nên các cơ chế chỉ có ở SQL Server (trigger `db_audit_log`, `DENY`, Dynamic Data Masking, khóa dòng khi thanh toán đồng thời) ở mức E2/E3. Chuẩn tham chiếu ở mức tham chiếu thiết kế; chưa chạy bộ quét CIS-CAT hoặc công cụ tương đương nên **không tuyên bố tuân thủ CIS**.

# 2. Phân tích: tài sản, tác nhân, luồng dữ liệu, ranh giới tin cậy

## 2.1. Tài sản và tác nhân

| Tài sản | Mức nhạy cảm | Nơi lưu | Bảo vệ chính |
|---|---|---|---|
| Mật khẩu | Rất cao | `users.password_hash` | Argon2id (m=65536, t=3, p=2) |
| Họ tên, địa chỉ, SĐT của khách | Cao (dữ liệu cá nhân) | cột `*_enc` | AES-256-GCM theo trường, AAD cố định, khóa tách khỏi CSDL |
| Khóa `DATA_ENCRYPTION_KEY`, `APP_KEY` | Rất cao | biến môi trường, tệp `.env` | Không nằm trong repo; app không có khóa của SQL Server |
| Giao dịch thanh toán | Cao (toàn vẹn) | `payment_transactions` | Chữ ký HMAC, chỉ mục duy nhất `(provider, txn_ref)` |
| Nhật ký bảo mật và kiểm toán | Cao (truy vết) | `security_events`, `db_audit_log`, `security.log` | `DENY` sửa/xóa trong CSDL; che định danh |
| Tính sẵn sàng của cửa hàng | Trung bình | toàn hệ thống | Giới hạn tốc độ; chưa có dự phòng |

Tác nhân: khách vãng lai, khách có tài khoản, quản trị viên (bắt buộc 2 lớp), cổng thanh toán (bên thứ ba), kẻ tấn công từ Internet, quản trị hạ tầng (giữ `.env.admin`).

## 2.2. Ranh giới tin cậy và luồng dữ liệu

{{F:TB}} cho thấy bốn ranh giới và kiểm soát tại mỗi ranh giới. Dữ liệu cá nhân chỉ được giải mã trong bộ nhớ ứng dụng khi hiển thị cho chủ đơn hoặc quản trị viên; CSDL chỉ chứa bản mã.

![Sơ đồ ranh giới tin cậy](img/TB.png)

## 2.3. Mối đe dọa chính và kiểm soát đối ứng

| Mối đe dọa | Kiểm soát | Mã kiểm soát |
|---|---|---|
| Truy cập trái quyền, đọc đơn của người khác | Phân quyền ở server theo đối tượng, mặc định từ chối | C1 |
| Chiếm tài khoản (đoán mật khẩu, đánh cắp phiên) | Khóa 5 lần sai trong 15 phút, 2 lớp, thu hồi phiên | C2 |
| Tiêm SQL, XSS | Truy vấn tham số hóa, escape đầu ra, CSP | C3 |
| Giả mạo thanh toán, sửa giá | Kiểm chữ ký và số tiền ở server; bỏ qua giá từ client | C4 |
| Lộ dữ liệu cá nhân khi CSDL bị đọc | Mã hóa theo trường, Dynamic Data Masking | C5 |
| Chiếm máy chủ qua upload hoặc cấu hình | Re-encode ảnh, `/uploads/` không thực thi, container tối giản quyền | C6 |
| Xóa dấu vết | `DENY` sửa/xóa nhật ký; cảnh báo sự kiện nghiêm trọng | C7 |
| Mất dữ liệu, ngừng dịch vụ | Sao lưu có checksum, khôi phục kiểm tra băm | C8 |

# 3. Thiết kế và lập trình: ma trận kiểm soát

Nhãn: **Đạt** = có bằng chứng E1; **Cấu hình** = chỉ E2; **Thiếu** = không có kiểm soát hoặc không hoạt động. Mã ASVS là chương của ASVS 5.0; các chương dùng gồm V1 Mã hóa và làm sạch dữ liệu, V2 Kiểm tra dữ liệu và nghiệp vụ, V3 Bảo mật giao diện web, V5 Xử lý tệp, V6 Xác thực, V7 Quản lý phiên, V8 Phân quyền, V11 Mật mã, V12 Giao tiếp an toàn, V13 Cấu hình, V14 Bảo vệ dữ liệu, V16 Ghi nhật ký và xử lý lỗi `[FACT]` (đối chiếu danh sách chương trong kho ASVS v5.0.0, tài liệu 2).

Table: {#ctl} Ma trận kiểm soát tầng ứng dụng

| Mã | Kiểm soát | Bằng chứng | Mức | ASVS | NIST |
|---|---|---|---|---|---|
| C1 | Phân quyền theo vai trò và theo đối tượng; chống gán hàng loạt | A01: 7 test (khách vào admin bị chuyển hướng, thành viên đọc đơn người khác bị chặn, không gán được `role`) | Đạt (E1) | V8 | AC-3, AC-6 |
| C2a | Băm mật khẩu Argon2id, thông báo đăng nhập sai đồng nhất | A04, A07: hash `argon2id` đúng tham số; người dùng không tồn tại và sai mật khẩu trả cùng phản hồi | Đạt (E1) | V6, V11 | IA-5, SP 800-63B |
| C2b | Khóa tài khoản, chống vét cạn TOTP qua phiên mới | A07, Login, TwoFactor: sau 5 lần sai khóa, mã đúng vẫn bị từ chối | Đạt (E1) | V6 | AC-7 |
| C2c | Phiên: nhàn rỗi 30 phút, tối đa 8 giờ, thu hồi khi đổi mật khẩu | A07 "phiên trước khi đổi mật khẩu bị thu hồi"; cookie `HttpOnly`, `SameSite=Lax`, tiền tố host khi HTTPS | Đạt (E1) | V7 | SC-23, AC-12 |
| C3a | SQL tham số hóa, escape ký tự `LIKE`, whitelist sắp xếp | A05: 7 test, gồm tiêm SQL qua tìm kiếm và tham số `sort` | Đạt (E1) | V1 | SI-10 |
| C3b | Escape đầu ra, CSP có nonce, không tải script bên thứ ba | A05 (đánh giá chứa HTML hiển thị đã escape); A03 (view không tải tài nguyên ngoài); tiêu đề CSP xem {{F:18_headers}} | Đạt cho escape (E1); CSP **lỗi** (R1) | V1, V3 | SI-10, SC-18 |
| C4 | Giá lấy từ CSDL, số lượng bị chặn, kiểm chữ ký IPN, chỉ xử lý một lần | A06, A08: IPN sai chữ ký, sai số tiền bị từ chối; IPN hợp lệ gửi lại bị từ chối; thanh toán sau khi hủy không đánh dấu đã trả | Đạt (E1) với cổng giả lập; cổng thật E3 | V2 | SI-7 |
| C5 | AES-256-GCM theo trường, nonce ngẫu nhiên, bản mã bị sửa thì từ chối | A04, FieldCrypto: vòng mã hóa đúng, bản mã bị sửa bị từ chối | Đạt (E1) | V11, V14 | SC-28 |
| C5b | Dynamic Data Masking | `02_security.sql`; chưa chạy | Cấu hình (E2) | V14 | SC-28 |
| C6 | Tải ảnh: kiểm tra, mã hóa lại thành WebP, chặn bom giải nén | AdminProduct: tệp PHP đội lốt `.jpg` bị từ chối; ảnh vượt kích thước bị từ chối | Đạt (E1) | V5 | SI-10 |
| C7 | Nhật ký bảo mật: che định danh, chống chèn dòng giả, cảnh báo | A09: 10 test; cảnh báo e-mail một lần mỗi 900 giây cho 4 loại sự kiện; cảnh báo lũ đăng nhập (20 lần sai trong 5 phút) | Đạt (E1) | V16 | AU-2, AU-3, AU-9 |
| C9 | Xử lý lỗi an toàn: 500 chung, 404, 405, 429, lỗi gửi mail thì từ chối | A10: 9 test | Đạt (E1) | V16 | SI-11 |

![Tiêu đề bảo mật HTTP của trang công khai](img/18_headers.png)

{{F:16_forbidden}} là bằng chứng quan sát cho C1: khách hàng mở trang quản trị nhận mã 403, không lộ dữ liệu.

![Khách hàng truy cập trang quản trị bị từ chối](img/16_forbidden.png)

# 4. Kiểm thử

## 4.1. Kết quả

| Chỉ tiêu | Giá trị |
|---|---|
| Tổng số test | 187 (185 đạt, 0 lỗi, 2 bỏ qua) |
| Số khẳng định | 809 |
| Nhóm OWASP Top 10:2025 (A01 đến A10) | 91 test, 89 đạt, 2 bỏ qua |
| Thời gian chạy | 28,6 giây (PHP 8.4.28, PHPUnit 12.5.50) |
| `composer audit` (chạy ngày 18/12/2026) | Không có lỗ hổng đã biết `[FACT]` |

{{F:20_test_owasp}} là kết quả chạy nhóm test OWASP.

![Kết quả chạy nhóm test OWASP Top 10:2025](img/20_test_owasp.png)

## 4.2. Hai test bị bỏ qua (khoảng trống kiểm chứng)

| Test | Lý do bỏ qua | Hệ quả |
|---|---|---|
| A02 nginx từ chối tệp ẩn và body quá lớn, đầu cuối | Cần biến `E2E_BASE_URL` trỏ vào nginx đang chạy | Cấu hình nginx chỉ ở E2 |
| A06 thanh toán đồng thời cho đơn vị cuối cùng | Cần driver `sqlsrv` và SQL Server | Chống bán quá tồn kho khi đồng thời chưa được chứng minh; chỉ chứng minh tuần tự |

## 4.3. Điều test chưa chứng minh

- Nhiều test hạ tầng (A02 nginx, php.ini, compose; A03 Dockerfile) đọc nội dung tệp rồi so khớp chuỗi. Chúng bảo vệ khỏi sửa nhầm cấu hình, nhưng **không** chứng minh dịch vụ chạy đúng cấu hình đó `[FACT]`.
- Test chạy trên SQLite: không kiểm được quyền, che dữ liệu, trigger kiểm toán, giới hạn của SQL Server.
- Không có test trình duyệt: CSP, WebAuthn (passkey), hiển thị thực tế chưa được kiểm chứng.
- Chưa chạy `npm audit` (phần front-end chỉ dùng khi build).
- Test hồi quy chưa phủ luồng chuyển khoản ngân hàng ở nhánh thành công (xem R6).

# 5. Triển khai và hạ tầng

Bảng cho từng lớp. "Bằng chứng" là vị trí cấu hình đã đọc; mọi dòng ở mức E2 trừ khi ghi khác.

Table: {#infra} Kiểm soát hạ tầng và triển khai

| Lớp | Kiểm soát | Bằng chứng | Mức | Tham chiếu |
|---|---|---|---|---|
| Web (nginx) | HTTP 301 sang HTTPS; TLS 1.2 và 1.3, bộ mã AEAD ECDHE, tắt `session_tickets`, ẩn phiên bản | `deploy/nginx/nginx.conf` | E2 | CIS NGINX, ASVS V12 |
| Web (nginx) | Giới hạn tốc độ 20 r/s mỗi IP, đăng nhập 10 r/phút, 30 kết nối, body 2 MB (12 MB cho upload sản phẩm), timeout 10 giây | `nginx.conf` | E2 | CIS NGINX, NIST SC-5 |
| Web (nginx) | Dotfile, mã nguồn, `.php` ngoài `index.php` trả 404; `/uploads/` không thực thi và có CSP `sandbox` | `nginx.conf` | E2 | ASVS V13 |
| Web (PHP) | `display_errors` tắt, `expose_php` tắt, `disable_functions` (exec, system, shell_exec, proc_open, popen...), `session.use_strict_mode`, `opcache.validate_timestamps=0` | `deploy/php/php.ini` | E2 | CIS (PHP), ASVS V13 |
| Container | `read_only`, `cap_drop: ALL`, `no-new-privileges`, chạy `www-data`; chỉ nginx mở cổng 80/443 | `docker-compose.yml` | E2 | CIS Docker, NIST CM-7 |
| Mạng | Mạng `backend` là `internal`, cổng 1433 không publish | `docker-compose.yml` | E2 | NIST SC-7 |
| CSDL | TLS bắt buộc (`forceencryption=1`), app kiểm CA (`DB_TRUST_SERVER_CERT=false`) | compose, A04 | E2 | CIS SQL Server, ASVS V12 |
| CSDL | Tách tài khoản: `shop_app` (quyền theo bảng, không `DELETE` phần lớn bảng), `shop_report` (chỉ view), `shop_backup`; `DENY` sửa/xóa nhật ký | `database/02_security.sql` | E2 (E3 khi chạy) | CIS SQL Server, NIST AC-6 |
| CSDL | Tắt `xp_cmdshell`, Ad Hoc Distributed Queries, CLR | `03_harden_server.sql` | E2 | CIS SQL Server, CM-7 |
| CSDL | TDE AES-256 (tùy chọn); SQL Server Audit ra tệp (50 MB x 20) | `04_tde.sql`, `05_sql_audit.sql` | E2 | CIS SQL Server, AU-2 |
| Chuỗi cung ứng | `composer install --no-dev`, `composer audit` khi build, `sqlsrv` ghim 5.13.0, `.dockerignore` loại bí mật | `Dockerfile`, A03 | E1/E2 | NIST SA-12, SR |
| Bí mật | `.env` ngoài repo; app chỉ nhận `.env` (`shop_app`), `.env.admin` (sa) chỉ service `db` và `setup` | compose, A04 | E2 | ASVS V13, NIST IA-5 |

**Lệch so với yêu cầu Production `[FACT]`:**

- Ảnh nền `php:8.4.28-fpm-bookworm` và `composer:2.8` chỉ ghim theo thẻ phiên bản, không ghim digest; Dockerfile ghi rõ chưa xác minh được digest.
- Không có `healthcheck` cho `app` và `nginx`; `db` có nhưng dùng tài khoản `sa`.
- Chứng chỉ TLS sinh bằng `scripts/make_cert.sh` là CA nội bộ cho dev; Production cần chứng chỉ do CA tin cậy.
- `.env.example` đặt `APP_ENV=local`; Production dựa vào compose đặt `APP_ENV=production` và `APP_DEBUG=false`.
- Giới hạn tốc độ ở nginx trả 503 (không đặt `limit_req_status`), trong khi ứng dụng trả 429.
- Không có cấu hình CI (không có `.github`): test và `composer audit` không tự động chặn thay đổi.

# 6. Vận hành và bảo trì

Table: {#ops} Năng lực vận hành

| Năng lực | Hiện có | Còn thiếu | Mức |
|---|---|---|---|
| Ghi nhật ký | Kênh `security` (`storage/logs/security.log`, giữ 90 ngày), bảng `security_events`, SQL Audit, `db_audit_log` (trigger) | Nhật ký chỉ nằm trên volume `appstorage`, chưa chuyển ra hệ thống tập trung | E1 (ứng dụng), E2 (CSDL) |
| Phát hiện | Cảnh báo e-mail: lũ đăng nhập, chữ ký thanh toán sai, lệch số tiền, sửa trường, khóa tài khoản; thời gian chờ 900 giây | `ADMIN_ALERT_EMAIL` mặc định rỗng: nếu quên khai báo, cảnh báo chỉ ghi vào log | E1 |
| Giám sát | Điểm kiểm tra `/up` | Không có thu thập metric, không có cảnh báo sẵn sàng, `app` và `nginx` không có healthcheck | E2 |
| Ứng phó sự cố | Khóa tài khoản và thu hồi phiên bởi quản trị (`session_version`); không cho khóa quản trị viên | Không có quy trình ứng phó, phân loại, liên lạc, thu thập chứng cứ | E3 |
| Khôi phục | `db:backup` (CHECKSUM, nén, kèm SHA-256), `db:restore` (kiểm băm trước khi khôi phục; test 3 ca) | Xem R3 | E1 (kiểm băm) / E3 (khôi phục) |
| Quản lý khóa | Khóa mã hóa tách khỏi CSDL, tiền tố phiên bản `v1:` | Không có công cụ hay quy trình xoay khóa, mã hóa lại dữ liệu | E3 |
| Bảo trì phụ thuộc | `composer audit` sạch ngày 18/12/2026 | Chưa có lịch cập nhật, chưa có CI | E1 |

**Về sao lưu `[FACT]` đọc từ compose và lệnh `db:backup`:**

1. Lệnh `BACKUP DATABASE ... TO DISK` chạy trên container `db`, nhưng sau đó lệnh kiểm tra và băm tệp ở container `app`. `docker-compose.yml` không có volume chung cho hai bên và `app` chạy `read_only`. `[INFERENCE]` Lệnh sẽ thất bại khi chạy trong compose; chưa chạy thử.
2. Tệp `.bak` không được mã hóa (lệnh không dùng `ENCRYPTION`), dù `02_security.sql` đã tạo chứng chỉ `SecureShopBackupCert`.
3. Không có lịch chạy tự động (không có `Schedule`) và không có chính sách lưu giữ.
4. Không có diễn tập khôi phục, không có RPO và RTO.

# 7. Bốn thuộc tính C-I-A-T

| Thuộc tính | Đã bảo đảm (mức bằng chứng) | Chưa bảo đảm |
|---|---|---|
| **Bí mật** | Argon2id, AES-256-GCM theo trường, TLS (E1, E2); phân quyền theo đối tượng (E1); che định danh trong log (E1) | Khóa mã hóa không có quy trình xoay; sao lưu không mã hóa; TDE tùy chọn |
| **Toàn vẹn** | Giá tính ở server, chữ ký IPN, chỉ xử lý một lần (E1); bản mã có xác thực GCM (E1); `DENY` sửa nhật ký (E2) | Chống bán quá tồn kho khi đồng thời chưa được chứng minh (A06 bỏ qua) |
| **Sẵn sàng** | Giới hạn tốc độ hai tầng, giới hạn kích thước và thời gian chờ (E2) | Một nút duy nhất, không dự phòng, không healthcheck cho `app`/`nginx`, không có RPO/RTO |
| **Truy vết** | Sự kiện bảo mật, trigger kiểm toán, SQL Audit (E1, E2) | Log không được chuyển ra ngoài máy; không giám sát tập trung; `db_audit_log` chỉ hoạt động trên SQL Server |

# 8. Sổ rủi ro tồn dư và đề xuất khắc phục

Mức độ: **Chặn** = phải đóng trước khi go-live; **Cao**, **Trung bình**, **Thấp** = xử lý theo thời hạn.

Table: {#risk} Sổ rủi ro tồn dư

| Mã | Mô tả | Bằng chứng | Mức | Khắc phục | Cách kiểm chứng |
|---|---|---|---|---|---|
| R1 | CSP `form-action` chỉ liệt kê cổng thanh toán, thiếu `'self'`: trình duyệt chặn mọi biểu mẫu cùng nguồn (đăng nhập, đặt hàng) | `app/Http/Middleware/SecurityHeaders.php` dòng 29 đến 31 `[FACT]`; hành vi trên trình duyệt `[INFERENCE]` | Chặn | Thêm `'self'` vào `form-action` | Thêm test khẳng định tiêu đề; thử đăng nhập và đặt hàng trên trình duyệt thật |
| R2 | Docker, SQL Server, nginx chưa chạy; script 01 đến 06 và 20 truy vấn tấn công trong `check_db_security.py` chưa thực thi; 2 test bị bỏ qua | Chương 4.2 `[FACT]` | Chặn | Dựng môi trường staging đúng compose; chạy `docker compose up`, `db:setup`, `check_db_security.py`, bộ test với `E2E_BASE_URL` và `sqlsrv` | Toàn bộ test đạt, 0 bỏ qua; mọi truy vấn tấn công bị chặn |
| R3 | Sao lưu và khôi phục chưa dùng được (mục 6): không chia sẻ volume, không mã hóa, không lịch, không diễn tập | compose, `DbBackup.php` `[FACT]`; hệ quả `[INFERENCE]` | Chặn | Volume sao lưu chung (hoặc sao lưu ra kho riêng); `BACKUP ... WITH ENCRYPTION (SERVER CERTIFICATE = SecureShopBackupCert)`; lịch chạy; lưu giữ; sao lưu chứng chỉ ra ngoài | Diễn tập khôi phục sang CSDL mới, đo RPO và RTO, ghi biên bản |
| R4 | Giám sát và ứng phó sự cố: `ADMIN_ALERT_EMAIL` rỗng thì không ai nhận cảnh báo; log nằm trên một volume; không có quy trình ứng phó | `.env.example` dòng 67, `config/logging.php` `[FACT]` | Chặn | Bắt buộc khai báo `ADMIN_ALERT_EMAIL` khi `APP_ENV=production`; chuyển log ra hệ thống tập trung; viết quy trình ứng phó theo SP 800-61 | Gây sự cố giả lập, đo thời gian từ phát hiện đến người nhận |
| R5 | Chức năng xác nhận chuyển khoản không thể thành công: chỉ `vnpay` và `momo` được tạo `PaymentTransaction`; `applyChange` yêu cầu giao dịch này khi chuyển sang đã trả | `CheckoutController.php:39,137`; `Admin/OrderController.php:105,159 đến 164` `[FACT]` đọc mã, chưa chạy | Chặn (nếu bán bằng chuyển khoản) | Tạo giao dịch `bank` khi đặt đơn, hoặc cho phép quản trị tạo khi xác nhận (có nhật ký); nếu chưa sửa thì tắt phương thức `bank` | Test hồi quy luồng chuyển khoản |
| R6 | Ảnh nền chưa ghim digest; không có CI | `Dockerfile`; không có `.github` `[FACT]` | Cao | Ghim `@sha256`; CI chạy test, `composer audit`, `docker build` | Pipeline xanh, build lặp lại cho cùng digest |
| R7 | Quản lý khóa: một phiên bản `v1:`, không có công cụ xoay | tìm trong mã không thấy lệnh xoay `[FACT]` | Cao | Thiết kế khóa nhiều phiên bản và lệnh mã hóa lại; lưu khóa trong secret store | Test xoay khóa cùng với đọc lại dữ liệu cũ |
| R8 | Một nút, không healthcheck `app`/`nginx`, chưa có RPO/RTO | compose `[FACT]` | Cao | Khai báo healthcheck; đặt mục tiêu RPO/RTO và kiểm chứng | Diễn tập ngắt dịch vụ |
| R9 | TLS dev tự ký; `APP_ENV=local` trong `.env.example` | `make_cert.sh`, `.env.example` `[FACT]` | Trung bình | Chứng chỉ do CA tin cậy; danh sách kiểm tra cấu hình trước go-live | Quét TLS bên ngoài |
| R10 | `limit_req` trả 503 thay vì 429 | `nginx.conf` `[FACT]` | Thấp | `limit_req_status 429` | Test E2E |
| R11 | `LoginController` cố định 5 lần/15 phút; giới hạn OTP cố định trong mã | `LoginController`, `Otp` `[FACT]` | Thấp | Đọc từ `config/security.php` | Test cấu hình |
| R12 | Tài liệu cũ `docs/TAI_LIEU_BAO_MAT.md` sai số liệu (85 đạt, 5 bỏ qua; nói thiếu `db:*`; ghi `^8.3`) | đối chiếu với `composer.json` và kết quả test `[FACT]` | Thấp | Cập nhật hoặc loại bỏ | Rà soát tài liệu |
| R13 | Lỗi giao diện: `@if` hiển thị thành văn bản ở `product.blade.php:35`; nhãn trạng thái đơn không đồng nhất giữa `Order::ORDER_STATUS` và `OrderStatusRequest::STATUS_CHOICES` | đọc mã `[FACT]` | Thấp | Sửa Blade; dùng một nguồn nhãn | Test giao diện |

# 9. Kết luận mức sẵn sàng Production

Danh sách kiểm tra Go/No-Go. Chỉ khi mọi dòng **Chặn** chuyển sang đạt, hệ thống mới được xem là sẵn sàng.

| Điều kiện | Trạng thái |
|---|---|
| Test đầy đủ, 0 bỏ qua, chạy trên SQL Server và nginx thật (R2) | Chưa đạt |
| Sửa CSP `form-action` và thử trên trình duyệt thật (R1) | Chưa đạt |
| Sao lưu mã hóa, có lịch, đã diễn tập khôi phục, có RPO/RTO (R3) | Chưa đạt |
| Cảnh báo có người nhận, log ra ngoài máy, có quy trình ứng phó (R4) | Chưa đạt |
| Luồng chuyển khoản hoạt động hoặc đã tắt (R5) | Chưa đạt |
| Kiểm soát ứng dụng, mật mã, xác thực, thanh toán giả lập | Đạt (E1) |
| `composer audit` không có lỗ hổng đã biết | Đạt (18/12/2026) |

**Kết luận.** Tầng ứng dụng đã được chứng minh bằng test chạy thật ở mức đủ tin cậy cho mục tiêu ASVS Level 2 trong phạm vi các chương đã kiểm. Tầng hạ tầng, CSDL và vận hành mới ở mức thiết kế. Không thể tuyên bố sẵn sàng Production cho đến khi R1 đến R5 được đóng và có bằng chứng chạy thật. Các rủi ro R6 đến R8 nên đóng trong 30 ngày đầu vận hành; R9 đến R13 theo kế hoạch bảo trì.

# Tài liệu tham khảo

1. OWASP Foundation, "OWASP Application Security Verification Standard", https://owasp.org/www-project-application-security-verification-standard/, truy cập 17/12/2026.
2. OWASP Foundation, "ASVS v5.0.0", https://github.com/OWASP/ASVS/tree/v5.0.0, truy cập 18/12/2026.
3. OWASP Foundation, "OWASP Top 10:2025", https://owasp.org/Top10/2025/, truy cập 17/12/2026.
4. Center for Internet Security, "CIS Benchmarks" (Docker, NGINX, Microsoft SQL Server), https://www.cisecurity.org/cis-benchmarks, truy cập 18/12/2026.
5. NIST, "SP 800-53 Rev. 5: Security and Privacy Controls", https://csrc.nist.gov/pubs/sp/800/53/r5/upd1/final, truy cập 18/12/2026.
6. NIST, "SP 800-61 Rev. 3: Incident Response Recommendations", https://csrc.nist.gov/pubs/sp/800/61/r3/final, truy cập 18/12/2026.
7. NIST, "SP 800-63B: Digital Identity Guidelines, Authentication", https://csrc.nist.gov/pubs/sp/800/63/b/upd2/final, truy cập 18/12/2026.
8. NIST, "SP 800-34 Rev. 1: Contingency Planning Guide", https://csrc.nist.gov/pubs/sp/800/34/r1/upd1/final, truy cập 18/12/2026.
9. NIST, "SP 800-92: Guide to Computer Security Log Management", https://csrc.nist.gov/pubs/sp/800/92/final, truy cập 18/12/2026.
10. NIST, "Cybersecurity Framework", https://www.nist.gov/cyberframework, truy cập 18/12/2026.
