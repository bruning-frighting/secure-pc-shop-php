-- =====================================================================
-- (TÙY CHỌN) GIA CỐ CẤU HÌNH MÁY CHỦ SQL SERVER - ảnh hưởng TOÀN BỘ máy chủ.
-- Chạy: python scripts/setup_db.py --harden-server
-- Tắt các tính năng nguy hiểm mà kẻ tấn công thường lợi dụng sau khi SQL Injection thành công.
-- (Phần lớn đã tắt sẵn theo mặc định; script đảm bảo chúng vẫn tắt.)
-- =====================================================================
USE master;
GO
EXEC sp_configure 'show advanced options', 1; RECONFIGURE;
GO
DECLARE @opts TABLE (name NVARCHAR(100));
INSERT INTO @opts VALUES
  (N'xp_cmdshell'),                 -- chặn chạy lệnh hệ điều hành từ SQL
  (N'Ole Automation Procedures'),   -- chặn gọi đối tượng COM
  (N'Ad Hoc Distributed Queries'),  -- chặn OPENROWSET/OPENDATASOURCE tới nguồn ngoài
  (N'clr enabled'),                 -- chặn chạy mã .NET tùy ý
  (N'cross db ownership chaining'),
  (N'remote admin connections'),    -- DAC chỉ dùng tại máy chủ
  (N'Database Mail XPs');
DECLARE @n NVARCHAR(100);
DECLARE c CURSOR LOCAL FOR SELECT name FROM @opts;
OPEN c; FETCH NEXT FROM c INTO @n;
WHILE @@FETCH_STATUS = 0
BEGIN
  BEGIN TRY
    EXEC sp_configure @n, 0;
    PRINT N'Đã tắt: ' + @n;
  END TRY
  BEGIN CATCH
    PRINT N'Bỏ qua (phiên bản không hỗ trợ): ' + @n;
  END CATCH
  FETCH NEXT FROM c INTO @n;
END
CLOSE c; DEALLOCATE c;
RECONFIGURE;
GO
EXEC sp_configure 'show advanced options', 0; RECONFIGURE;
GO
-- Ghi log cả đăng nhập THÀNH CÔNG và THẤT BẠI vào SQL Server error log (cần khởi động lại dịch vụ).
-- Chỉ có trên Windows.
IF SERVERPROPERTY('EngineEdition') IS NOT NULL AND CHARINDEX('Windows', @@VERSION) > 0
  EXEC xp_instance_regwrite N'HKEY_LOCAL_MACHINE', N'Software\Microsoft\MSSQLServer\MSSQLServer', N'AuditLevel', REG_DWORD, 3;
GO
