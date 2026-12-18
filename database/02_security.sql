-- =====================================================================
-- PHÂN QUYỀN TỐI THIỂU (Least Privilege) theo mô hình SQL Server:
--      Login (máy chủ)  ->  User (CSDL)  ->  Role  ->  Quyền trên từng đối tượng
-- Các giá trị {{...}} được scripts/setup_db.py thay bằng mật khẩu trong .env
-- =====================================================================

-- ------------------------------------------------------------
-- 1) LOGIN mức máy chủ. CHECK_POLICY = ON: áp dụng chính sách mật khẩu của Windows
--    (độ phức tạp, độ dài, KHÓA TÀI KHOẢN khi nhập sai nhiều lần).
--    Tài khoản báo cáo/sao lưu còn bắt buộc đổi mật khẩu định kỳ (CHECK_EXPIRATION = ON).
-- ------------------------------------------------------------
USE master;
GO
IF SUSER_ID(N'shop_app') IS NULL
  CREATE LOGIN shop_app WITH PASSWORD = N'{{APP_PASSWORD}}', DEFAULT_DATABASE = [{{DB}}],
       CHECK_POLICY = ON, CHECK_EXPIRATION = OFF;
ELSE
  ALTER LOGIN shop_app WITH PASSWORD = N'{{APP_PASSWORD}}', CHECK_POLICY = ON;
GO
IF SUSER_ID(N'shop_report') IS NULL
  CREATE LOGIN shop_report WITH PASSWORD = N'{{REPORT_PASSWORD}}', DEFAULT_DATABASE = [{{DB}}],
       CHECK_POLICY = ON, CHECK_EXPIRATION = ON;
ELSE
  ALTER LOGIN shop_report WITH PASSWORD = N'{{REPORT_PASSWORD}}', CHECK_POLICY = ON;
GO
IF SUSER_ID(N'shop_backup') IS NULL
  CREATE LOGIN shop_backup WITH PASSWORD = N'{{BACKUP_PASSWORD}}', DEFAULT_DATABASE = [{{DB}}],
       CHECK_POLICY = ON, CHECK_EXPIRATION = ON;
ELSE
  ALTER LOGIN shop_backup WITH PASSWORD = N'{{BACKUP_PASSWORD}}', CHECK_POLICY = ON;
GO

-- Khóa dùng để MÃ HÓA FILE SAO LƯU (Backup Encryption). Khóa chính được bảo vệ bằng mật khẩu.
IF NOT EXISTS (SELECT 1 FROM sys.symmetric_keys WHERE name = '##MS_DatabaseMasterKey##')
  CREATE MASTER KEY ENCRYPTION BY PASSWORD = N'{{MASTER_KEY_PASSWORD}}';
GO
IF NOT EXISTS (SELECT 1 FROM sys.certificates WHERE name = 'SecureShopBackupCert')
  CREATE CERTIFICATE SecureShopBackupCert WITH SUBJECT = N'SecurePC Shop backup encryption', EXPIRY_DATE = '20301231';
GO
IF USER_ID(N'shop_backup') IS NULL CREATE USER shop_backup FOR LOGIN shop_backup;
GO
GRANT VIEW DEFINITION ON CERTIFICATE::SecureShopBackupCert TO shop_backup;
GO

-- ------------------------------------------------------------
-- 2) USER + ROLE trong CSDL của website
-- ------------------------------------------------------------
USE [{{DB}}];
GO
IF USER_ID(N'shop_app') IS NULL CREATE USER shop_app FOR LOGIN shop_app WITH DEFAULT_SCHEMA = dbo;
IF USER_ID(N'shop_report') IS NULL CREATE USER shop_report FOR LOGIN shop_report WITH DEFAULT_SCHEMA = dbo;
IF USER_ID(N'shop_backup') IS NULL CREATE USER shop_backup FOR LOGIN shop_backup;
IF DATABASE_PRINCIPAL_ID(N'role_web_app') IS NULL CREATE ROLE role_web_app;
IF DATABASE_PRINCIPAL_ID(N'role_report') IS NULL CREATE ROLE role_report;
GO
ALTER ROLE role_web_app ADD MEMBER shop_app;
ALTER ROLE role_report ADD MEMBER shop_report;
ALTER ROLE db_backupoperator ADD MEMBER shop_backup;   -- chỉ được BACKUP, không đọc/ghi dữ liệu
GO

-- Role của ứng dụng web: chỉ SELECT/INSERT/UPDATE đúng bảng cần.
-- KHÔNG có DELETE, không CREATE/ALTER/DROP, không EXECUTE thủ tục hệ thống.
GRANT SELECT, INSERT, UPDATE ON dbo.categories TO role_web_app;
GRANT SELECT, INSERT, UPDATE ON dbo.users TO role_web_app;
GRANT SELECT, INSERT, UPDATE ON dbo.products TO role_web_app;
GRANT SELECT, INSERT, UPDATE ON dbo.product_images TO role_web_app;   -- "xóa" ảnh = ẩn (is_active = 0)
GRANT SELECT, INSERT, UPDATE ON dbo.webauthn_credentials TO role_web_app;  -- thu hồi passkey = is_active = 0
GRANT SELECT, INSERT, UPDATE ON dbo.otp_codes TO role_web_app;
GRANT SELECT, INSERT ON dbo.reviews TO role_web_app;
GRANT SELECT, INSERT, UPDATE ON dbo.orders TO role_web_app;
GRANT SELECT, INSERT ON dbo.order_items TO role_web_app;
GRANT SELECT, INSERT, UPDATE ON dbo.payment_transactions TO role_web_app;
GRANT SELECT, INSERT ON dbo.security_events TO role_web_app;
GRANT SELECT ON dbo.db_audit_log TO role_web_app;
-- DENY luôn thắng GRANT: kể cả khi sau này ai đó lỡ cấp thêm quyền, nhật ký kiểm toán vẫn không bị sửa/xóa
DENY INSERT, UPDATE, DELETE ON dbo.db_audit_log TO role_web_app;
DENY DELETE ON dbo.security_events TO role_web_app;
DENY UPDATE ON dbo.security_events TO role_web_app;
GRANT UNMASK TO role_web_app;   -- ứng dụng cần thấy email thật (xem Dynamic Data Masking bên dưới)
GRANT EXECUTE ON dbo.usp_sales_summary TO role_web_app;
GO

-- Role báo cáo: chỉ đọc 2 VIEW đã che dữ liệu, không đọc được bảng gốc
GRANT SELECT ON dbo.v_orders_report TO role_report;
GRANT SELECT ON dbo.v_product_sales TO role_report;
GRANT EXECUTE ON dbo.usp_sales_summary TO role_report;   -- chạy thủ tục thống kê được nhưng không đọc được bảng orders
DENY SELECT ON dbo.users TO role_report;
DENY SELECT ON dbo.orders TO role_report;
GO

-- ------------------------------------------------------------
-- 3) DYNAMIC DATA MASKING: ai không có quyền UNMASK (vd: nhân viên chạy truy vấn trực tiếp)
--    chỉ thấy email dạng aXXX@XXXX.com và tên người nhận bị che.
-- ------------------------------------------------------------
IF NOT EXISTS (SELECT 1 FROM sys.masked_columns WHERE object_id = OBJECT_ID('dbo.users') AND name = 'email')
  ALTER TABLE dbo.users ALTER COLUMN email ADD MASKED WITH (FUNCTION = 'email()');
IF NOT EXISTS (SELECT 1 FROM sys.masked_columns WHERE object_id = OBJECT_ID('dbo.orders') AND name = 'recipient_name')
  ALTER TABLE dbo.orders ALTER COLUMN recipient_name ADD MASKED WITH (FUNCTION = 'partial(1,"***",0)');
GO

-- ------------------------------------------------------------
-- 4) Tắt tài khoản "guest" trong CSDL (tránh truy cập ẩn danh)
-- ------------------------------------------------------------
REVOKE CONNECT FROM guest;
GO
