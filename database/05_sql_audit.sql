-- =====================================================================
-- (TÙY CHỌN) SQL SERVER AUDIT: kiểm toán ở mức máy chủ, ghi ra file mà ứng dụng không chạm tới được.
--  - Server audit spec: đăng nhập thành công/thất bại, thay đổi login/quyền
--  - Database audit spec: mọi SELECT/INSERT/UPDATE/DELETE trên bảng users, orders của role ứng dụng,
--    và mọi thay đổi phân quyền trong CSDL
-- Hỗ trợ đầy đủ ở Developer/Enterprise; Standard (2016 SP1+) hỗ trợ database audit.
-- Chạy: python scripts/setup_db.py --sql-audit
-- Xem log: SELECT * FROM sys.fn_get_audit_file('{{AUDIT_DIR}}*.sqlaudit', DEFAULT, DEFAULT);
-- =====================================================================
USE master;
GO
IF NOT EXISTS (SELECT 1 FROM sys.server_audits WHERE name = 'SecureShopAudit')
  CREATE SERVER AUDIT SecureShopAudit TO FILE (FILEPATH = N'{{AUDIT_DIR}}', MAXSIZE = 50 MB, MAX_ROLLOVER_FILES = 20)
  WITH (ON_FAILURE = CONTINUE);
GO
ALTER SERVER AUDIT SecureShopAudit WITH (STATE = ON);
GO
IF NOT EXISTS (SELECT 1 FROM sys.server_audit_specifications WHERE name = 'SecureShopServerSpec')
  CREATE SERVER AUDIT SPECIFICATION SecureShopServerSpec FOR SERVER AUDIT SecureShopAudit
    ADD (FAILED_LOGIN_GROUP), ADD (SUCCESSFUL_LOGIN_GROUP), ADD (SERVER_PRINCIPAL_CHANGE_GROUP),
    ADD (SERVER_ROLE_MEMBER_CHANGE_GROUP), ADD (AUDIT_CHANGE_GROUP)
  WITH (STATE = ON);
GO
USE [{{DB}}];
GO
IF NOT EXISTS (SELECT 1 FROM sys.database_audit_specifications WHERE name = 'SecureShopDbSpec')
  CREATE DATABASE AUDIT SPECIFICATION SecureShopDbSpec FOR SERVER AUDIT SecureShopAudit
    ADD (SELECT, INSERT, UPDATE, DELETE ON dbo.users BY role_web_app),
    ADD (UPDATE, DELETE ON dbo.orders BY role_web_app),
    ADD (DATABASE_ROLE_MEMBER_CHANGE_GROUP), ADD (DATABASE_PERMISSION_CHANGE_GROUP),
    ADD (SCHEMA_OBJECT_CHANGE_GROUP)
  WITH (STATE = ON);
GO
