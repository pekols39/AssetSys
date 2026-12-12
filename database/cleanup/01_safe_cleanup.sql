-- =============================================================================
-- AssetSys cleanup 01: safe data fixes after the Finance FFE inventory import
-- Target: MariaDB 10.4+ / MySQL 8
--
-- What it does
--   A. Turns the literal text 'null' in finance_* columns into real NULLs.
--      (The 2026_11_15 / 2026_11_16 backfills used JSON_UNQUOTE on JSON null,
--      which returns the string 'null'.)
--   B. Moves assets off raw Finance statuses (INSTALLED, DISPOSE, DEFECTIVE,
--      ITD SPARE, PULL OUT) that the automatic import creates, onto the
--      AssetSys statuses the workflows understand, then removes the raw ones.
--   C. Deletes import batches left in "preview" for more than 2 days
--      (their staging rows are deleted with them by ON DELETE CASCADE).
--
-- It does not touch departments, locations, categories or test data; see 02-05.
-- updated_at is kept as it was on every asset row.
--
-- Take a full backup first (Administration > Database Backup, or phpMyAdmin
-- Export). Run the PREVIEW block, read the numbers, then run the rest.
-- =============================================================================

-- ---------------------------------------------------------------- PREVIEW ---
SELECT 'A. finance text stored as ''null''' AS check_name, COUNT(*) AS rows_affected
FROM assets
WHERE LOWER(TRIM(finance_price_text)) = 'null'
   OR LOWER(TRIM(finance_date_purchase_text)) = 'null'
   OR LOWER(TRIM(finance_item_name)) = 'null'
   OR LOWER(TRIM(finance_item_id)) = 'null'
   OR LOWER(TRIM(finance_ffe_number)) = 'null'
   OR LOWER(TRIM(finance_code)) = 'null'
   OR LOWER(TRIM(finance_main_location)) = 'null'
   OR LOWER(TRIM(finance_owner_department)) = 'null'
   OR LOWER(TRIM(finance_status)) = 'null'
   OR LOWER(TRIM(finance_supplier)) = 'null'
   OR LOWER(TRIM(finance_po_number)) = 'null'
   OR LOWER(TRIM(finance_location)) = 'null'
UNION ALL
SELECT CONCAT('B. assets on raw status "', s.name, '"'), COUNT(a.id)
FROM asset_statuses s
LEFT JOIN assets a ON a.status_id = s.id
WHERE UPPER(TRIM(s.name)) IN ('INSTALLED', 'DISPOSE', 'DEFECTIVE', 'ITD SPARE', 'PULL OUT', 'PULLOUT', 'SPARE')
GROUP BY s.id, s.name
UNION ALL
SELECT 'C. stale preview batches (rows deleted with them)', COUNT(*)
FROM asset_import_batches
WHERE batch_status = 'preview'
  AND created_at < NOW() - INTERVAL 2 DAY;

-- ------------------------------------------------------------------- RUN ---
START TRANSACTION;

-- A. literal 'null' -> NULL
UPDATE assets SET finance_price_text = NULL, updated_at = updated_at
WHERE LOWER(TRIM(finance_price_text)) = 'null';
UPDATE assets SET finance_date_purchase_text = NULL, updated_at = updated_at
WHERE LOWER(TRIM(finance_date_purchase_text)) = 'null';
UPDATE assets SET finance_item_name = NULL, updated_at = updated_at
WHERE LOWER(TRIM(finance_item_name)) = 'null';
UPDATE assets SET finance_item_id = NULL, updated_at = updated_at
WHERE LOWER(TRIM(finance_item_id)) = 'null';
UPDATE assets SET finance_ffe_number = NULL, updated_at = updated_at
WHERE LOWER(TRIM(finance_ffe_number)) = 'null';
UPDATE assets SET finance_code = NULL, updated_at = updated_at
WHERE LOWER(TRIM(finance_code)) = 'null';
UPDATE assets SET finance_main_location = NULL, updated_at = updated_at
WHERE LOWER(TRIM(finance_main_location)) = 'null';
UPDATE assets SET finance_owner_department = NULL, updated_at = updated_at
WHERE LOWER(TRIM(finance_owner_department)) = 'null';
UPDATE assets SET finance_status = NULL, updated_at = updated_at
WHERE LOWER(TRIM(finance_status)) = 'null';
UPDATE assets SET finance_supplier = NULL, updated_at = updated_at
WHERE LOWER(TRIM(finance_supplier)) = 'null';
UPDATE assets SET finance_po_number = NULL, updated_at = updated_at
WHERE LOWER(TRIM(finance_po_number)) = 'null';
UPDATE assets SET finance_location = NULL, updated_at = updated_at
WHERE LOWER(TRIM(finance_location)) = 'null';

-- B. raw Finance statuses -> AssetSys statuses
INSERT INTO asset_statuses (name, is_active)
SELECT 'In Use', 1
WHERE NOT EXISTS (SELECT 1 FROM asset_statuses WHERE LOWER(TRIM(name)) = 'in use');

DROP TEMPORARY TABLE IF EXISTS tmp_status_alias;
CREATE TEMPORARY TABLE tmp_status_alias (
    alias VARCHAR(50) NOT NULL PRIMARY KEY,
    target VARCHAR(50) NOT NULL
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO tmp_status_alias (alias, target) VALUES
    ('INSTALLED', 'In Use'),
    ('DISPOSE',   'Disposed'),
    ('DEFECTIVE', 'Damaged'),
    ('ITD SPARE', 'Available'),
    ('SPARE',     'Available'),
    ('PULL OUT',  'Available'),
    ('PULLOUT',   'Available');

UPDATE assets a
INNER JOIN asset_statuses src ON src.id = a.status_id
INNER JOIN tmp_status_alias m ON UPPER(TRIM(src.name)) = m.alias
INNER JOIN asset_statuses dst ON LOWER(TRIM(dst.name)) = LOWER(m.target)
SET a.status_id = dst.id,
    a.updated_at = a.updated_at
WHERE src.id <> dst.id;

UPDATE asset_disposals d
INNER JOIN asset_statuses src ON src.id = d.previous_status_id
INNER JOIN tmp_status_alias m ON UPPER(TRIM(src.name)) = m.alias
INNER JOIN asset_statuses dst ON LOWER(TRIM(dst.name)) = LOWER(m.target)
SET d.previous_status_id = dst.id,
    d.updated_at = d.updated_at
WHERE src.id <> dst.id;

DELETE src
FROM asset_statuses src
INNER JOIN tmp_status_alias m ON UPPER(TRIM(src.name)) = m.alias
WHERE NOT EXISTS (SELECT 1 FROM assets a WHERE a.status_id = src.id)
  AND NOT EXISTS (SELECT 1 FROM asset_disposals d WHERE d.previous_status_id = src.id);

DROP TEMPORARY TABLE IF EXISTS tmp_status_alias;

-- C. abandoned import previews (rows first, in case the cascade FK is missing)
DELETE r
FROM asset_import_rows r
INNER JOIN asset_import_batches b ON b.id = r.batch_id
WHERE b.batch_status = 'preview'
  AND b.created_at < NOW() - INTERVAL 2 DAY;

DELETE FROM asset_import_batches
WHERE batch_status = 'preview'
  AND created_at < NOW() - INTERVAL 2 DAY;

COMMIT;

-- ---------------------------------------------------------------- VERIFY ---
SELECT s.name AS status, COUNT(a.id) AS assets
FROM asset_statuses s
LEFT JOIN assets a ON a.status_id = s.id
GROUP BY s.id, s.name
ORDER BY s.id;