-- Pilih database aplikasi dahulu. NPWP pegawai memakai indeks UNIQUE nik_npwp.
-- Tambahkan hanya kolom yang belum ada, tanpa menulis ulang identitas lama.
SELECT CONCAT_WS(', ',
    IF(COUNT(CASE WHEN COLUMN_NAME = 'customer_type' THEN 1 END) = 0,
       'ADD COLUMN customer_type ENUM(''perorangan'',''pegawai'') NOT NULL DEFAULT ''perorangan'' AFTER nik_npwp', NULL),
    IF(COUNT(CASE WHEN COLUMN_NAME = 'company_name' THEN 1 END) = 0,
       'ADD COLUMN company_name VARCHAR(150) NULL AFTER customer_type', NULL),
    IF(COUNT(CASE WHEN COLUMN_NAME = 'job_title' THEN 1 END) = 0,
       'ADD COLUMN job_title VARCHAR(100) NULL AFTER company_name', NULL)
) INTO @customer_columns
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customers';

SET @migration = IF(@customer_columns = '', 'SELECT 1', CONCAT('ALTER TABLE customers ', @customer_columns));
PREPARE migrate_customers FROM @migration;
EXECUTE migrate_customers;
DEALLOCATE PREPARE migrate_customers;
