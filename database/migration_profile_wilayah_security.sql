-- Jalankan setelah migration_pegawai_npwp.sql pada database aplikasi.
SELECT CONCAT_WS(', ',
  IF(SUM(COLUMN_NAME = 'gender') = 0, 'ADD COLUMN gender ENUM(''L'',''P'') NULL', NULL),
  IF(SUM(COLUMN_NAME = 'company_established_date') = 0, 'ADD COLUMN company_established_date DATE NULL', NULL),
  IF(SUM(COLUMN_NAME = 'address_detail') = 0, 'ADD COLUMN address_detail TEXT NULL', NULL),
  IF(SUM(COLUMN_NAME = 'province_id') = 0, 'ADD COLUMN province_id VARCHAR(20) NULL', NULL),
  IF(SUM(COLUMN_NAME = 'province_name') = 0, 'ADD COLUMN province_name VARCHAR(150) NULL', NULL),
  IF(SUM(COLUMN_NAME = 'regency_id') = 0, 'ADD COLUMN regency_id VARCHAR(20) NULL', NULL),
  IF(SUM(COLUMN_NAME = 'regency_name') = 0, 'ADD COLUMN regency_name VARCHAR(150) NULL', NULL),
  IF(SUM(COLUMN_NAME = 'district_id') = 0, 'ADD COLUMN district_id VARCHAR(20) NULL', NULL),
  IF(SUM(COLUMN_NAME = 'district_name') = 0, 'ADD COLUMN district_name VARCHAR(150) NULL', NULL),
  IF(SUM(COLUMN_NAME = 'village_id') = 0, 'ADD COLUMN village_id VARCHAR(20) NULL', NULL),
  IF(SUM(COLUMN_NAME = 'village_name') = 0, 'ADD COLUMN village_name VARCHAR(150) NULL', NULL)
) INTO @additions FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customers';
SET @ddl = IF(@additions = '', 'SELECT 1', CONCAT('ALTER TABLE customers ', @additions));
PREPARE profile_migration FROM @ddl;
EXECUTE profile_migration;
DEALLOCATE PREPARE profile_migration;

CREATE TABLE IF NOT EXISTS auth_rate_limits (
  scope VARCHAR(12) NOT NULL,
  identifier_hash CHAR(64) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  attempts JSON NOT NULL,
  expires_at BIGINT NOT NULL,
  PRIMARY KEY (scope, identifier_hash, ip_address),
  INDEX (expires_at)
) ENGINE=InnoDB;
