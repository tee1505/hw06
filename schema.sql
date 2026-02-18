-- =========================================================
-- SQL: Cat Popular API (รูปเก็บใน DB + image_url)
-- ใช้ได้กับ MySQL 5.7+ (ใช้เช็คคอลัมน์ผ่าน information_schema)
-- =========================================================

-- 0) เปลี่ยน DB ให้ตรงของคุณ (ถ้าจำเป็น)
-- USE it67040233114;

-- 1) ขยายความยาว image_url (ถ้ามีอยู่แล้ว)
ALTER TABLE cat MODIFY image_url VARCHAR(1000) NULL;

-- 2) เพิ่มคอลัมน์แบบ "ถ้าไม่มีค่อยเพิ่ม" (กัน error ซ้ำ)
SET @db := DATABASE();

-- is_visible
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA=@db AND TABLE_NAME='cat' AND COLUMN_NAME='is_visible');
SET @sql := IF(@c=0,
  'ALTER TABLE cat ADD COLUMN is_visible TINYINT(1) NOT NULL DEFAULT 1 AFTER image_url',
  'SELECT ''is_visible exists''');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- image_blob
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA=@db AND TABLE_NAME='cat' AND COLUMN_NAME='image_blob');
SET @sql := IF(@c=0,
  'ALTER TABLE cat ADD COLUMN image_blob LONGBLOB NULL AFTER is_visible',
  'SELECT ''image_blob exists''');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- image_mime
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA=@db AND TABLE_NAME='cat' AND COLUMN_NAME='image_mime');
SET @sql := IF(@c=0,
  'ALTER TABLE cat ADD COLUMN image_mime VARCHAR(80) NULL AFTER image_blob',
  'SELECT ''image_mime exists''');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- created_at (ถ้ายังไม่มี)
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA=@db AND TABLE_NAME='cat' AND COLUMN_NAME='created_at');
SET @sql := IF(@c=0,
  'ALTER TABLE cat ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
  'SELECT ''created_at exists''');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3) ซ่อมข้อมูลเก่า: ถ้ามีรูป blob แต่ image_url ว่าง -> ตั้งให้ชี้ endpoint รูป
UPDATE cat
SET image_url = CONCAT('cat.php?image=1&id=', id)
WHERE (image_url IS NULL OR image_url = '')
  AND image_blob IS NOT NULL;

-- เสร็จ
