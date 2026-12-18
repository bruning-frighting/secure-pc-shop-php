-- Bảng hỗ trợ Laravel (phiên, cache, khóa cache) cho SQL Server.
-- Chạy sau 01_schema.sql. Khớp migration sessions (0001_01_01_000000) và cache (0001_01_01_000001).
USE SecurePC;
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
CREATE INDEX idx_sessions_user_id ON dbo.sessions (user_id);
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
