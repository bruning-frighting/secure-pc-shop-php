-- Bảng hỗ trợ Laravel (phiên, cache, khóa cache) cho SQL Server.
-- Chạy sau 01_schema.sql và 02_security.sql. Khớp migration sessions (0001_01_01_000000) và cache (0001_01_01_000001).
-- Tên CSDL lấy từ cấu hình như các script khác (không ghi cứng).
USE [{{DB}}];
GO

IF OBJECT_ID(N'dbo.sessions', N'U') IS NULL
CREATE TABLE dbo.sessions (
    id            NVARCHAR(255) NOT NULL CONSTRAINT pk_sessions PRIMARY KEY,
    user_id       BIGINT NULL,
    ip_address    NVARCHAR(45) NULL,
    user_agent    NVARCHAR(MAX) NULL,
    payload       NVARCHAR(MAX) NOT NULL,
    last_activity INT NOT NULL
);
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = N'idx_sessions_user_id' AND object_id = OBJECT_ID(N'dbo.sessions'))
  CREATE INDEX idx_sessions_user_id ON dbo.sessions (user_id);
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = N'idx_sessions_last_activity' AND object_id = OBJECT_ID(N'dbo.sessions'))
  CREATE INDEX idx_sessions_last_activity ON dbo.sessions (last_activity);
GO

IF OBJECT_ID(N'dbo.cache', N'U') IS NULL
CREATE TABLE dbo.cache (
    [key]      NVARCHAR(255) NOT NULL CONSTRAINT pk_cache PRIMARY KEY,
    value      NVARCHAR(MAX) NOT NULL,
    expiration INT NOT NULL
);
GO

IF OBJECT_ID(N'dbo.cache_locks', N'U') IS NULL
CREATE TABLE dbo.cache_locks (
    [key]      NVARCHAR(255) NOT NULL CONSTRAINT pk_cache_locks PRIMARY KEY,
    owner      NVARCHAR(255) NOT NULL,
    expiration INT NOT NULL
);
GO

-- Quyền cho tài khoản ứng dụng (role_web_app, tạo ở 02_security.sql). Thiếu các quyền này thì app không đọc/ghi
-- được phiên đăng nhập (SESSION_DRIVER=database) và mọi request đều lỗi.
-- NGOẠI LỆ CÓ CHỦ ĐÍCH với quy tắc "không DELETE" ở 02: Laravel phải xóa phiên hết hạn / phiên bị hủy khi đăng xuất,
-- xóa khóa cache và bộ đếm giới hạn tốc độ. Ba bảng này không chứa dữ liệu nghiệp vụ hay dấu vết kiểm toán.
GRANT SELECT, INSERT, UPDATE, DELETE ON dbo.sessions TO role_web_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON dbo.cache TO role_web_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON dbo.cache_locks TO role_web_app;
GO
