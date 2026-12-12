-- Allow a department-transfer request for an asset that has no department yet.
-- Assets imported from the Finance workbook are created without department_id;
-- the first approved request sets their responsible department.
-- A NULL source_department_id means "first department assignment".
-- Safe to re-run.

ALTER TABLE asset_department_transfers
    MODIFY source_department_id INT(10) UNSIGNED NULL;

-- Rollback (only if no request has a NULL source):
-- ALTER TABLE asset_department_transfers
--     MODIFY source_department_id INT(10) UNSIGNED NOT NULL;
