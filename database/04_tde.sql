-- =====================================================================
-- (TÙY CHỌN) TDE - Transparent Data Encryption: mã hóa TOÀN BỘ file dữ liệu (.mdf/.ldf) và file backup.
-- Hỗ trợ: Developer, Enterprise, Standard (từ SQL Server 2019). KHÔNG hỗ trợ bản Express.
-- Chạy: python scripts/setup_db.py --tde
-- QUAN TRỌNG: hãy sao lưu chứng chỉ TDE (BACKUP CERTIFICATE ...) ra nơi an toàn,
-- mất chứng chỉ = mất khả năng khôi phục dữ liệu.
-- =====================================================================
USE master;
GO
IF NOT EXISTS (SELECT 1 FROM sys.certificates WHERE name = 'SecureShopTDECert')
  CREATE CERTIFICATE SecureShopTDECert WITH SUBJECT = N'SecurePC Shop TDE', EXPIRY_DATE = '20301231';
GO
USE [{{DB}}];
GO
IF NOT EXISTS (SELECT 1 FROM sys.dm_database_encryption_keys WHERE database_id = DB_ID())
  CREATE DATABASE ENCRYPTION KEY WITH ALGORITHM = AES_256 ENCRYPTION BY SERVER CERTIFICATE SecureShopTDECert;
GO
ALTER DATABASE [{{DB}}] SET ENCRYPTION ON;
GO
