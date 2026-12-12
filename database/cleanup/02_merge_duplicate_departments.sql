-- =============================================================================
-- AssetSys cleanup 02: merge duplicate departments
-- Target: MariaDB 10.4+ / MySQL 8
--
-- The old Add Asset form and the location-transfer form created a department
-- from whatever was typed, which produced duplicates. In the local database:
--     HR             -> Human Resources
--     IT             -> Information Technology
--     IT Department  -> Information Technology
--
-- Check the department list on the live server first and edit the
-- tmp_department_merge rows below to match it. Every reference to a duplicate
-- is moved to the department you keep; the duplicate is then deactivated
-- (not deleted, so audit history that mentions its ID still resolves).
--
-- A duplicate that is still used by Materials (material_stocks,
-- material_replenishments, physical_stock_audits) is skipped and listed,
-- because material_stocks has a per-department unique key. Merge those by hand.
--
-- Take a full backup first.
-- =============================================================================

DROP TEMPORARY TABLE IF EXISTS tmp_department_merge;
CREATE TEMPORARY TABLE tmp_department_merge (
    duplicate_name VARCHAR(150) NOT NULL PRIMARY KEY,
    keep_name VARCHAR(150) NOT NULL,
    duplicate_id INT UNSIGNED NULL,
    keep_id INT UNSIGNED NULL
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- >>> Edit this list to match the live server <<<
INSERT INTO tmp_department_merge (duplicate_name, keep_name) VALUES
    ('HR',            'Human Resources'),
    ('IT',            'Information Technology'),
    ('IT Department', 'Information Technology');

UPDATE tmp_department_merge m
LEFT JOIN departments d ON d.name = m.duplicate_name
LEFT JOIN departments k ON k.name = m.keep_name
SET m.duplicate_id = d.id,
    m.keep_id = k.id;

-- Skip rows that cannot be merged safely.
DELETE FROM tmp_department_merge
WHERE duplicate_id IS NULL
   OR keep_id IS NULL
   OR duplicate_id = keep_id;

-- ---------------------------------------------------------------- PREVIEW ---
SELECT
    m.duplicate_name,
    m.duplicate_id,
    m.keep_name,
    m.keep_id,
    (SELECT COUNT(*) FROM assets a WHERE a.department_id = m.duplicate_id) AS assets,
    (SELECT COUNT(*) FROM users u WHERE u.department_id = m.duplicate_id) AS users,
    (SELECT COUNT(*) FROM asset_transfers t
        WHERE t.from_department_id = m.duplicate_id OR t.to_department_id = m.duplicate_id) AS location_transfers,
    (SELECT COUNT(*) FROM asset_department_transfers t
        WHERE t.source_department_id = m.duplicate_id OR t.destination_department_id = m.duplicate_id) AS department_transfers,
    (SELECT COUNT(*) FROM material_stocks s WHERE s.department_id = m.duplicate_id)
      + (SELECT COUNT(*) FROM material_replenishments r WHERE r.department_id = m.duplicate_id)
      + (SELECT COUNT(*) FROM physical_stock_audits p WHERE p.department_id = m.duplicate_id) AS material_refs_skip_if_not_0
FROM tmp_department_merge m;

-- Leave out duplicates that Materials still uses.
DELETE m FROM tmp_department_merge m
WHERE EXISTS (SELECT 1 FROM material_stocks s WHERE s.department_id = m.duplicate_id)
   OR EXISTS (SELECT 1 FROM material_replenishments r WHERE r.department_id = m.duplicate_id)
   OR EXISTS (SELECT 1 FROM physical_stock_audits p WHERE p.department_id = m.duplicate_id);

-- ------------------------------------------------------------------- RUN ---
START TRANSACTION;

UPDATE assets a
INNER JOIN tmp_department_merge m ON m.duplicate_id = a.department_id
SET a.department_id = m.keep_id,
    a.updated_at = a.updated_at;

UPDATE users u
INNER JOIN tmp_department_merge m ON m.duplicate_id = u.department_id
SET u.department_id = m.keep_id;

UPDATE asset_transfers t
INNER JOIN tmp_department_merge m ON m.duplicate_id = t.from_department_id
SET t.from_department_id = m.keep_id;

UPDATE asset_transfers t
INNER JOIN tmp_department_merge m ON m.duplicate_id = t.to_department_id
SET t.to_department_id = m.keep_id;

UPDATE asset_department_transfers t
INNER JOIN tmp_department_merge m ON m.duplicate_id = t.source_department_id
SET t.source_department_id = m.keep_id,
    t.updated_at = t.updated_at;

UPDATE asset_department_transfers t
INNER JOIN tmp_department_merge m ON m.duplicate_id = t.destination_department_id
SET t.destination_department_id = m.keep_id,
    t.updated_at = t.updated_at;

-- A request whose source and destination are now the same department is moot.
UPDATE asset_department_transfers
SET request_status = 'cancelled',
    review_notes = 'Cancelled automatically: duplicate departments were merged.'
WHERE request_status = 'pending'
  AND source_department_id = destination_department_id;

UPDATE departments d
INNER JOIN tmp_department_merge m ON m.duplicate_id = d.id
SET d.is_active = 0;

COMMIT;

DROP TEMPORARY TABLE IF EXISTS tmp_department_merge;

-- ---------------------------------------------------------------- VERIFY ---
SELECT d.id, d.name, d.is_active,
       (SELECT COUNT(*) FROM assets a WHERE a.department_id = d.id) AS assets,
       (SELECT COUNT(*) FROM users u WHERE u.department_id = d.id) AS users
FROM departments d
ORDER BY d.is_active DESC, d.name;