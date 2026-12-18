-- =====================================================================
-- SecurePC Shop - Lược đồ CSDL Microsoft SQL Server (2019/2022/2025)
-- Chạy bằng tài khoản quản trị (sa hoặc Windows Authentication), KHÔNG phải tài khoản ứng dụng.
-- scripts/setup_db.py tự chạy file này (tách lệnh theo dòng GO, giống SSMS).
-- Bao gồm: bảng, ràng buộc toàn vẹn, view che dữ liệu, trigger kiểm toán / chặn leo thang đặc quyền.
-- =====================================================================

IF OBJECT_ID('dbo.users', 'U') IS NULL
CREATE TABLE dbo.users (
  id INT IDENTITY(1,1) PRIMARY KEY,
  email NVARCHAR(255) NOT NULL CONSTRAINT uq_users_email UNIQUE,
  email_verified BIT NOT NULL CONSTRAINT df_users_ev DEFAULT 0,
  password_hash NVARCHAR(255) NOT NULL,           -- Argon2id, không bao giờ lưu mật khẩu gốc
  full_name NVARCHAR(120) NOT NULL,
  phone_enc NVARCHAR(MAX) NULL,                   -- mã hóa AES-256-GCM ở tầng ứng dụng
  phone_hash NVARCHAR(64) NULL,                   -- HMAC-SHA256 của SĐT: tìm kiếm/đăng nhập mà không lưu bản rõ
  phone_verified BIT NOT NULL CONSTRAINT df_users_pv DEFAULT 0,
  address_enc NVARCHAR(MAX) NULL,                 -- mã hóa AES-256-GCM ở tầng ứng dụng
  role NVARCHAR(20) NOT NULL CONSTRAINT df_users_role DEFAULT N'customer',
  is_active BIT NOT NULL CONSTRAINT df_users_active DEFAULT 1,
  failed_logins INT NOT NULL CONSTRAINT df_users_failed DEFAULT 0,
  locked_until DATETIME2 NULL,
  totp_secret_enc NVARCHAR(MAX) NULL,
  totp_enabled BIT NOT NULL CONSTRAINT df_users_totp DEFAULT 0,
  totp_last_counter BIGINT NULL,
  mfa_email BIT NOT NULL CONSTRAINT df_users_mfa_email DEFAULT 0,
  mfa_sms BIT NOT NULL CONSTRAINT df_users_mfa_sms DEFAULT 0,
  session_version INT NOT NULL CONSTRAINT df_users_sv DEFAULT 1,
  created_at DATETIME2 NOT NULL CONSTRAINT df_users_created DEFAULT SYSUTCDATETIME(),
  last_login_at DATETIME2 NULL,
  password_changed_at DATETIME2 NULL,
  CONSTRAINT chk_users_role CHECK (role IN (N'customer', N'admin')),
  CONSTRAINT chk_users_email CHECK (email LIKE N'%_@_%._%')
);
GO
-- Mỗi số điện thoại chỉ gắn với 1 tài khoản (chỉ mục duy nhất có lọc, bỏ qua NULL)
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'uq_users_phone_hash')
  CREATE UNIQUE INDEX uq_users_phone_hash ON dbo.users(phone_hash) WHERE phone_hash IS NOT NULL;
GO

IF OBJECT_ID('dbo.webauthn_credentials', 'U') IS NULL
CREATE TABLE dbo.webauthn_credentials (
  id INT IDENTITY(1,1) PRIMARY KEY,
  user_id INT NOT NULL CONSTRAINT fk_webauthn_user REFERENCES dbo.users(id),
  credential_id NVARCHAR(255) NOT NULL CONSTRAINT uq_webauthn_cred UNIQUE,
  public_key NVARCHAR(MAX) NOT NULL,              -- chỉ lưu KHÓA CÔNG KHAI của passkey
  sign_count BIGINT NOT NULL CONSTRAINT df_webauthn_count DEFAULT 0,
  name NVARCHAR(60) NOT NULL,
  is_active BIT NOT NULL CONSTRAINT df_webauthn_active DEFAULT 1,
  created_at DATETIME2 NOT NULL CONSTRAINT df_webauthn_created DEFAULT SYSUTCDATETIME(),
  last_used_at DATETIME2 NULL
);
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_webauthn_user')
  CREATE INDEX idx_webauthn_user ON dbo.webauthn_credentials(user_id);
GO

-- Mã xác thực một lần (email/SMS). Chỉ lưu HMAC của mã, có hạn dùng và giới hạn số lần thử.
IF OBJECT_ID('dbo.otp_codes', 'U') IS NULL
CREATE TABLE dbo.otp_codes (
  id INT IDENTITY(1,1) PRIMARY KEY,
  user_id INT NULL CONSTRAINT fk_otp_user REFERENCES dbo.users(id),
  purpose NVARCHAR(30) NOT NULL,
  channel NVARCHAR(10) NOT NULL,
  target_hash NVARCHAR(64) NOT NULL,
  ref NVARCHAR(64) NULL,
  code_hash NVARCHAR(64) NOT NULL,
  attempts INT NOT NULL CONSTRAINT df_otp_attempts DEFAULT 0,
  expires_at DATETIME2 NOT NULL,
  consumed_at DATETIME2 NULL,
  created_at DATETIME2 NOT NULL CONSTRAINT df_otp_created DEFAULT SYSUTCDATETIME(),
  CONSTRAINT chk_otp_channel CHECK (channel IN (N'email', N'sms')),
  CONSTRAINT chk_otp_attempts CHECK (attempts BETWEEN 0 AND 10)
);
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_otp_lookup')
  CREATE INDEX idx_otp_lookup ON dbo.otp_codes(purpose, target_hash, created_at);
GO

IF OBJECT_ID('dbo.categories', 'U') IS NULL
CREATE TABLE dbo.categories (
  id INT IDENTITY(1,1) PRIMARY KEY,
  name NVARCHAR(100) NOT NULL,
  slug NVARCHAR(100) NOT NULL CONSTRAINT uq_categories_slug UNIQUE,
  icon NVARCHAR(50) NOT NULL CONSTRAINT df_categories_icon DEFAULT N'laptop',
  sort_order INT NOT NULL CONSTRAINT df_categories_sort DEFAULT 0,
  is_active BIT NOT NULL CONSTRAINT df_categories_active DEFAULT 1
);
GO

IF OBJECT_ID('dbo.products', 'U') IS NULL
CREATE TABLE dbo.products (
  id INT IDENTITY(1,1) PRIMARY KEY,
  category_id INT NOT NULL CONSTRAINT fk_products_category REFERENCES dbo.categories(id),
  sku NVARCHAR(50) NOT NULL CONSTRAINT uq_products_sku UNIQUE,
  name NVARCHAR(200) NOT NULL,
  slug NVARCHAR(220) NOT NULL CONSTRAINT uq_products_slug UNIQUE,
  brand NVARCHAR(60) NOT NULL,
  short_desc NVARCHAR(300) NOT NULL CONSTRAINT df_products_short DEFAULT N'',
  description NVARCHAR(MAX) NOT NULL CONSTRAINT df_products_desc DEFAULT N'',
  specs NVARCHAR(MAX) NOT NULL CONSTRAINT df_products_specs DEFAULT N'',
  highlights NVARCHAR(300) NOT NULL CONSTRAINT df_products_hl DEFAULT N'',
  price BIGINT NOT NULL,
  old_price BIGINT NULL,
  stock INT NOT NULL CONSTRAINT df_products_stock DEFAULT 0,
  warranty_months INT NOT NULL CONSTRAINT df_products_warranty DEFAULT 12,
  image NVARCHAR(100) NULL,
  is_active BIT NOT NULL CONSTRAINT df_products_active DEFAULT 1,
  is_featured BIT NOT NULL CONSTRAINT df_products_featured DEFAULT 0,
  created_at DATETIME2 NOT NULL CONSTRAINT df_products_created DEFAULT SYSUTCDATETIME(),
  CONSTRAINT chk_products_price CHECK (price > 0),
  CONSTRAINT chk_products_stock CHECK (stock >= 0),    -- CSDL tự chặn tồn kho âm
  CONSTRAINT chk_products_old_price CHECK (old_price IS NULL OR old_price >= price)
);
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_products_cat')
  CREATE INDEX idx_products_cat ON dbo.products(category_id, is_active);
GO

IF OBJECT_ID('dbo.product_images', 'U') IS NULL
CREATE TABLE dbo.product_images (
  id INT IDENTITY(1,1) PRIMARY KEY,
  product_id INT NOT NULL CONSTRAINT fk_images_product REFERENCES dbo.products(id),
  filename NVARCHAR(100) NOT NULL,
  alt NVARCHAR(200) NOT NULL CONSTRAINT df_images_alt DEFAULT N'',
  credit NVARCHAR(400) NOT NULL CONSTRAINT df_images_credit DEFAULT N'',
  sort_order INT NOT NULL CONSTRAINT df_images_sort DEFAULT 0,
  is_active BIT NOT NULL CONSTRAINT df_images_active DEFAULT 1,
  CONSTRAINT chk_images_filename CHECK (filename NOT LIKE N'%/%' AND filename NOT LIKE N'%\%' AND filename NOT LIKE N'%..%')
);
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_images_product')
  CREATE INDEX idx_images_product ON dbo.product_images(product_id, sort_order);
GO

IF OBJECT_ID('dbo.reviews', 'U') IS NULL
CREATE TABLE dbo.reviews (
  id INT IDENTITY(1,1) PRIMARY KEY,
  product_id INT NOT NULL CONSTRAINT fk_reviews_product REFERENCES dbo.products(id),
  user_id INT NOT NULL CONSTRAINT fk_reviews_user REFERENCES dbo.users(id),
  rating SMALLINT NOT NULL,
  content NVARCHAR(MAX) NOT NULL,
  created_at DATETIME2 NOT NULL CONSTRAINT df_reviews_created DEFAULT SYSUTCDATETIME(),
  CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5)
);
GO

IF OBJECT_ID('dbo.orders', 'U') IS NULL
CREATE TABLE dbo.orders (
  id INT IDENTITY(1,1) PRIMARY KEY,
  order_code NVARCHAR(20) NOT NULL CONSTRAINT uq_orders_code UNIQUE,
  user_id INT NULL CONSTRAINT fk_orders_user REFERENCES dbo.users(id),   -- NULL = khách vãng lai
  status NVARCHAR(20) NOT NULL CONSTRAINT df_orders_status DEFAULT N'pending',
  payment_method NVARCHAR(20) NOT NULL,
  payment_status NVARCHAR(20) NOT NULL CONSTRAINT df_orders_ps DEFAULT N'unpaid',
  subtotal BIGINT NOT NULL,
  shipping_fee BIGINT NOT NULL CONSTRAINT df_orders_ship DEFAULT 0,
  total BIGINT NOT NULL,
  recipient_name NVARCHAR(120) NOT NULL,
  phone_enc NVARCHAR(MAX) NOT NULL,
  email_enc NVARCHAR(MAX) NULL,
  province_code NVARCHAR(5) NOT NULL,
  ward_code NVARCHAR(10) NOT NULL,
  address_enc NVARCHAR(MAX) NOT NULL,
  note NVARCHAR(500) NOT NULL CONSTRAINT df_orders_note DEFAULT N'',
  created_at DATETIME2 NOT NULL CONSTRAINT df_orders_created DEFAULT SYSUTCDATETIME(),
  paid_at DATETIME2 NULL,
  CONSTRAINT chk_orders_total CHECK (total = subtotal + shipping_fee AND total > 0),
  CONSTRAINT chk_orders_status CHECK (status IN (N'pending', N'awaiting_payment', N'paid', N'processing', N'shipping', N'completed', N'cancelled')),
  CONSTRAINT chk_orders_contact CHECK (user_id IS NOT NULL OR email_enc IS NOT NULL),   -- khách vãng lai phải có email
  CONSTRAINT chk_orders_pm CHECK (payment_method IN (N'cod', N'bank', N'vnpay', N'momo')),
  CONSTRAINT chk_orders_ps CHECK (payment_status IN (N'unpaid', N'paid', N'failed', N'refunded'))
);
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_orders_user')
  CREATE INDEX idx_orders_user ON dbo.orders(user_id, created_at);
GO

IF OBJECT_ID('dbo.order_items', 'U') IS NULL
CREATE TABLE dbo.order_items (
  id INT IDENTITY(1,1) PRIMARY KEY,
  order_id INT NOT NULL CONSTRAINT fk_items_order REFERENCES dbo.orders(id),
  product_id INT NOT NULL CONSTRAINT fk_items_product REFERENCES dbo.products(id),
  product_name NVARCHAR(200) NOT NULL,
  unit_price BIGINT NOT NULL,
  quantity INT NOT NULL,
  CONSTRAINT chk_items_qty CHECK (quantity BETWEEN 1 AND 10),
  CONSTRAINT chk_items_price CHECK (unit_price > 0)
);
GO

IF OBJECT_ID('dbo.payment_transactions', 'U') IS NULL
CREATE TABLE dbo.payment_transactions (
  id INT IDENTITY(1,1) PRIMARY KEY,
  order_id INT NOT NULL CONSTRAINT fk_txn_order REFERENCES dbo.orders(id),
  provider NVARCHAR(20) NOT NULL,
  txn_ref NVARCHAR(64) NOT NULL,
  amount BIGINT NOT NULL,
  status NVARCHAR(20) NOT NULL CONSTRAINT df_txn_status DEFAULT N'created',
  gateway_txn_no NVARCHAR(64) NULL,
  response_code NVARCHAR(10) NULL,
  created_at DATETIME2 NOT NULL CONSTRAINT df_txn_created DEFAULT SYSUTCDATETIME(),
  updated_at DATETIME2 NULL,
  CONSTRAINT uq_provider_txn UNIQUE (provider, txn_ref)   -- chống ghi nhận trùng giao dịch
);
GO
-- Tìm giao dịch theo đơn khi đang giữ khóa dòng (IPN, xác nhận chuyển khoản, hủy quá hạn): không có chỉ mục thì
-- SQL Server quét cả bảng dưới khóa -> dễ chờ khóa / deadlock giữa các giao dịch đồng thời.
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_txn_order')
  CREATE INDEX idx_txn_order ON dbo.payment_transactions(order_id, status);
GO


IF OBJECT_ID('dbo.security_events', 'U') IS NULL
CREATE TABLE dbo.security_events (
  id INT IDENTITY(1,1) PRIMARY KEY,
  user_id INT NULL,
  event NVARCHAR(50) NOT NULL,
  ip NVARCHAR(45) NULL,
  user_agent NVARCHAR(255) NULL,
  detail NVARCHAR(500) NULL,
  created_at DATETIME2 NOT NULL CONSTRAINT df_sec_created DEFAULT SYSUTCDATETIME()
);
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'idx_sec_events')
  CREATE INDEX idx_sec_events ON dbo.security_events(event, created_at);
GO

-- Bảng kiểm toán: chỉ TRIGGER được ghi. Tài khoản ứng dụng chỉ có quyền SELECT (bị DENY INSERT/UPDATE/DELETE).
IF OBJECT_ID('dbo.db_audit_log', 'U') IS NULL
CREATE TABLE dbo.db_audit_log (
  id INT IDENTITY(1,1) PRIMARY KEY,
  table_name NVARCHAR(64) NOT NULL,
  record_id INT NULL,
  action NVARCHAR(10) NOT NULL,
  old_data NVARCHAR(MAX) NULL,      -- JSON
  new_data NVARCHAR(MAX) NULL,      -- JSON
  db_user NVARCHAR(128) NOT NULL,   -- login thực hiện (ORIGINAL_LOGIN)
  app_name NVARCHAR(128) NULL,      -- chương trình kết nối (APP_NAME)
  host_name NVARCHAR(128) NULL,
  changed_at DATETIME2 NOT NULL CONSTRAINT df_audit_time DEFAULT SYSUTCDATETIME()
);
GO

-- ---------------------------------------------------------------------
-- VIEW che dữ liệu nhạy cảm: dùng cho tài khoản báo cáo (chỉ đọc)
-- ---------------------------------------------------------------------
CREATE OR ALTER VIEW dbo.v_orders_report AS
  SELECT o.order_code, o.status, o.payment_method, o.payment_status, o.total, o.created_at,
         CASE WHEN u.id IS NULL THEN N'(khách vãng lai)'
              ELSE LEFT(u.email, 2) + N'***@' + SUBSTRING(u.email, CHARINDEX(N'@', u.email) + 1, 255) END AS customer_email_masked,
         o.province_code
  FROM dbo.orders o LEFT JOIN dbo.users u ON u.id = o.user_id;
GO

CREATE OR ALTER VIEW dbo.v_product_sales AS
  SELECT p.sku, p.name, SUM(i.quantity) AS sold, SUM(i.quantity * i.unit_price) AS revenue
  FROM dbo.order_items i JOIN dbo.products p ON p.id = i.product_id
  JOIN dbo.orders o ON o.id = i.order_id WHERE o.status <> N'cancelled'
  GROUP BY p.sku, p.name;
GO

-- ---------------------------------------------------------------------
-- TRIGGER BẢO VỆ & KIỂM TOÁN
-- Trigger thuộc schema dbo nên nhờ "ownership chaining" nó ghi được vào db_audit_log
-- dù tài khoản ứng dụng KHÔNG có quyền INSERT/UPDATE/DELETE trên bảng này.
-- ---------------------------------------------------------------------

-- Chặn leo thang đặc quyền: ứng dụng không được tự tạo admin / đổi role
CREATE OR ALTER TRIGGER dbo.trg_users_protect_role ON dbo.users
AFTER INSERT, UPDATE
AS
BEGIN
  SET NOCOUNT ON;
  IF IS_SRVROLEMEMBER('sysadmin') = 1 OR IS_MEMBER('db_owner') = 1
    RETURN;
  IF EXISTS (SELECT 1 FROM inserted i LEFT JOIN deleted d ON d.id = i.id
             WHERE (d.id IS NULL AND i.role = N'admin') OR (d.id IS NOT NULL AND i.role <> d.role))
  BEGIN
    ROLLBACK TRANSACTION;
    THROW 50001, N'Không được phép tạo tài khoản admin hoặc thay đổi vai trò từ ứng dụng', 1;
  END
END;
GO

CREATE OR ALTER TRIGGER dbo.trg_users_audit ON dbo.users
AFTER UPDATE, DELETE
AS
BEGIN
  SET NOCOUNT ON;
  INSERT INTO dbo.db_audit_log(table_name, record_id, action, old_data, new_data, db_user, app_name, host_name)
  SELECT N'users', d.id, CASE WHEN i.id IS NULL THEN N'DELETE' ELSE N'UPDATE' END,
    (SELECT d.email, d.role, d.is_active, d.totp_enabled, d.mfa_email, d.mfa_sms, d.locked_until,
            CASE WHEN i.password_hash <> d.password_hash THEN 1 ELSE 0 END AS password_changed
     FOR JSON PATH, WITHOUT_ARRAY_WRAPPER, INCLUDE_NULL_VALUES),
    (SELECT i.email, i.role, i.is_active, i.totp_enabled, i.mfa_email, i.mfa_sms, i.locked_until
     FOR JSON PATH, WITHOUT_ARRAY_WRAPPER, INCLUDE_NULL_VALUES),
    ORIGINAL_LOGIN(), APP_NAME(), HOST_NAME()
  FROM deleted d LEFT JOIN inserted i ON i.id = d.id
  WHERE i.id IS NULL OR i.role <> d.role OR i.is_active <> d.is_active OR i.password_hash <> d.password_hash
     OR i.email <> d.email OR i.totp_enabled <> d.totp_enabled OR i.mfa_email <> d.mfa_email OR i.mfa_sms <> d.mfa_sms
     OR ISNULL(i.locked_until, '19000101') <> ISNULL(d.locked_until, '19000101');
END;
GO

-- Không cho sửa tổng tiền của đơn đã tạo (chống gian lận giá)
CREATE OR ALTER TRIGGER dbo.trg_orders_lock_total ON dbo.orders
AFTER UPDATE
AS
BEGIN
  SET NOCOUNT ON;
  IF EXISTS (SELECT 1 FROM inserted i JOIN deleted d ON d.id = i.id
             WHERE i.total <> d.total OR i.subtotal <> d.subtotal OR i.shipping_fee <> d.shipping_fee)
  BEGIN
    ROLLBACK TRANSACTION;
    THROW 50002, N'Không được sửa tổng tiền đơn hàng', 1;
  END
END;
GO

CREATE OR ALTER TRIGGER dbo.trg_orders_audit ON dbo.orders
AFTER UPDATE
AS
BEGIN
  SET NOCOUNT ON;
  INSERT INTO dbo.db_audit_log(table_name, record_id, action, old_data, new_data, db_user, app_name, host_name)
  SELECT N'orders', i.id, N'UPDATE',
    (SELECT d.order_code AS code, d.status, d.payment_status, d.total FOR JSON PATH, WITHOUT_ARRAY_WRAPPER),
    (SELECT i.order_code AS code, i.status, i.payment_status, i.total FOR JSON PATH, WITHOUT_ARRAY_WRAPPER),
    ORIGINAL_LOGIN(), APP_NAME(), HOST_NAME()
  FROM inserted i JOIN deleted d ON d.id = i.id
  WHERE i.status <> d.status OR i.payment_status <> d.payment_status;
END;
GO

CREATE OR ALTER TRIGGER dbo.trg_products_audit ON dbo.products
AFTER UPDATE
AS
BEGIN
  SET NOCOUNT ON;
  INSERT INTO dbo.db_audit_log(table_name, record_id, action, old_data, new_data, db_user, app_name, host_name)
  SELECT N'products', i.id, N'UPDATE',
    (SELECT d.sku, d.price, d.old_price, d.stock, d.is_active FOR JSON PATH, WITHOUT_ARRAY_WRAPPER),
    (SELECT i.sku, i.price, i.old_price, i.stock, i.is_active FOR JSON PATH, WITHOUT_ARRAY_WRAPPER),
    ORIGINAL_LOGIN(), APP_NAME(), HOST_NAME()
  FROM inserted i JOIN deleted d ON d.id = i.id
  WHERE i.price <> d.price OR i.is_active <> d.is_active OR ISNULL(i.old_price, -1) <> ISNULL(d.old_price, -1);
END;
GO

-- Ghi lại mọi lần thêm/thu hồi khóa bảo mật (passkey) của tài khoản
CREATE OR ALTER TRIGGER dbo.trg_webauthn_audit ON dbo.webauthn_credentials
AFTER INSERT, UPDATE
AS
BEGIN
  SET NOCOUNT ON;
  INSERT INTO dbo.db_audit_log(table_name, record_id, action, old_data, new_data, db_user, app_name, host_name)
  SELECT N'webauthn_credentials', i.id, CASE WHEN d.id IS NULL THEN N'INSERT' ELSE N'UPDATE' END,
    (SELECT d.user_id, d.name, d.is_active FOR JSON PATH, WITHOUT_ARRAY_WRAPPER),
    (SELECT i.user_id, i.name, i.is_active FOR JSON PATH, WITHOUT_ARRAY_WRAPPER),
    ORIGINAL_LOGIN(), APP_NAME(), HOST_NAME()
  FROM inserted i LEFT JOIN deleted d ON d.id = i.id
  WHERE d.id IS NULL OR i.is_active <> d.is_active;
END;
GO

-- ---------------------------------------------------------------------
-- STORED PROCEDURE: thống kê doanh thu cho trang quản trị / báo cáo.
-- Tham số có kiểu rõ ràng -> không thể chèn SQL; người gọi chỉ cần quyền EXECUTE,
-- không cần quyền SELECT trực tiếp trên bảng (nhờ ownership chaining).
-- ---------------------------------------------------------------------
CREATE OR ALTER PROCEDURE dbo.usp_sales_summary
  @days INT = 30
AS
BEGIN
  SET NOCOUNT ON;
  IF @days IS NULL OR @days < 1 OR @days > 365
    THROW 50010, N'Số ngày phải từ 1 đến 365', 1;
  DECLARE @from DATETIME2 = DATEADD(DAY, -@days, SYSUTCDATETIME());
  SELECT
    COUNT(*) AS orders,
    SUM(CASE WHEN payment_status = N'paid' THEN total ELSE 0 END) AS revenue,
    SUM(CASE WHEN status IN (N'pending', N'awaiting_payment') THEN 1 ELSE 0 END) AS waiting,
    SUM(CASE WHEN status = N'cancelled' THEN 1 ELSE 0 END) AS cancelled,
    SUM(CASE WHEN user_id IS NULL THEN 1 ELSE 0 END) AS guest_orders
  FROM dbo.orders WHERE created_at >= @from;
END;
GO

CREATE OR ALTER TRIGGER dbo.trg_txn_audit ON dbo.payment_transactions
AFTER UPDATE
AS
BEGIN
  SET NOCOUNT ON;
  INSERT INTO dbo.db_audit_log(table_name, record_id, action, old_data, new_data, db_user, app_name, host_name)
  SELECT N'payment_transactions', i.id, N'UPDATE',
    (SELECT d.txn_ref, d.status, d.amount FOR JSON PATH, WITHOUT_ARRAY_WRAPPER),
    (SELECT i.txn_ref, i.status, i.amount, i.gateway_txn_no FOR JSON PATH, WITHOUT_ARRAY_WRAPPER),
    ORIGINAL_LOGIN(), APP_NAME(), HOST_NAME()
  FROM inserted i JOIN deleted d ON d.id = i.id
  WHERE i.status <> d.status;
END;
GO
