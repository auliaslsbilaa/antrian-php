-- Sesudah migration_profile_wilayah_security.sql. Hanya perlebar VARCHAR pendek.
SELECT GROUP_CONCAT(CONCAT('MODIFY COLUMN `', COLUMN_NAME, '` VARCHAR(20)',
    ' CHARACTER SET ', CHARACTER_SET_NAME, ' COLLATE ', COLLATION_NAME,
    IF(IS_NULLABLE='YES',' NULL',' NOT NULL'),
    IF(COLUMN_DEFAULT IS NULL OR COLUMN_DEFAULT='NULL','', CONCAT(' DEFAULT ',QUOTE(COLUMN_DEFAULT))),
    ' COMMENT ', QUOTE(COLUMN_COMMENT)) ORDER BY ORDINAL_POSITION SEPARATOR ', ')
INTO @wilayah_columns
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers'
  AND COLUMN_NAME IN ('province_id','regency_id','district_id','village_id')
  AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH < 20;
SET @wilayah_sql = IFNULL(CONCAT('ALTER TABLE customers ', @wilayah_columns), 'SELECT 1');
PREPARE wilayah_stmt FROM @wilayah_sql;
EXECUTE wilayah_stmt;
DEALLOCATE PREPARE wilayah_stmt;
