-- =============================================================================
-- AssetSys cleanup 04 (OPTIONAL, before go-live): remove test assets
-- Target: MariaDB 10.4+ / MySQL 8
--
-- In the local database every asset that was NOT created by the Finance import
-- is test data (TEST-ASSET-..., TEST-P21-..., "HAHAHAHA", "yweywey", ...), and
-- all transfer / disposal / repair / maintenance / depreciation history sits on
-- those test assets. This removes them together with their history.
--
-- Not removed:
--   * audit_logs (protected by triggers; that is intended)
--   * uploaded photo/document files in storage/uploads (delete by hand if wanted)
--   * test user accounts (deactivate them in User Management instead)
--
-- SAFETY: nothing is deleted unless you change @confirm_purge to 1.
-- Review the PREVIEW list on the live server first; remove any real asset from
-- tmp_purge_assets (see the example DELETE) before confirming.
-- Take a full backup first.
-- =============================================================================

SET @confirm_purge = 0;   -- change to 1 only after reviewing the preview

DROP TEMPORARY TABLE IF EXISTS tmp_purge_assets;
CREATE TEMPORARY TABLE tmp_purge_assets (id INT UNSIGNED NOT NULL PRIMARY KEY);

-- Candidates: assets that no import row points to.
INSERT INTO tmp_purge_assets (id)
SELECT a.id
FROM assets a
WHERE NOT EXISTS (
    SELECT 1 FROM asset_import_rows r WHERE r.asset_id = a.id
);

-- Keep a real, manually added asset, for example:
-- DELETE FROM tmp_purge_assets WHERE id IN (123, 124);

-- ---------------------------------------------------------------- PREVIEW ---
SELECT a.id, a.asset_code, a.asset_name, a.created_at, a.created_by
FROM assets a
INNER JOIN tmp_purge_assets p ON p.id = a.id
ORDER BY a.id;

-- ------------------------------------------------------------------- RUN ---
START TRANSACTION;

DELETE FROM niimbot_print_jobs      WHERE @confirm_purge = 1 AND asset_id IN (SELECT id FROM tmp_purge_assets);
DELETE FROM asset_qr_scan_logs      WHERE @confirm_purge = 1 AND asset_id IN (SELECT id FROM tmp_purge_assets);
DELETE FROM asset_qr_codes          WHERE @confirm_purge = 1 AND asset_id IN (SELECT id FROM tmp_purge_assets);
DELETE FROM depreciation_entries    WHERE @confirm_purge = 1 AND asset_id IN (SELECT id FROM tmp_purge_assets);
DELETE FROM depreciation_schedules  WHERE @confirm_purge = 1 AND asset_id IN (SELECT id FROM tmp_purge_assets);
DELETE FROM asset_assignments       WHERE @confirm_purge = 1 AND asset_id IN (SELECT id FROM tmp_purge_assets);
DELETE FROM asset_transfers         WHERE @confirm_purge = 1 AND asset_id IN (SELECT id FROM tmp_purge_assets);
DELETE FROM asset_department_transfers WHERE @confirm_purge = 1 AND asset_id IN (SELECT id FROM tmp_purge_assets);
DELETE FROM asset_disposals         WHERE @confirm_purge = 1 AND asset_id IN (SELECT id FROM tmp_purge_assets);
DELETE FROM asset_documents         WHERE @confirm_purge = 1 AND asset_id IN (SELECT id FROM tmp_purge_assets);
DELETE FROM asset_photos            WHERE @confirm_purge = 1 AND asset_id IN (SELECT id FROM tmp_purge_assets);
DELETE FROM maintenance_records     WHERE @confirm_purge = 1 AND asset_id IN (SELECT id FROM tmp_purge_assets);
DELETE FROM repair_records          WHERE @confirm_purge = 1 AND asset_id IN (SELECT id FROM tmp_purge_assets);
DELETE FROM assets                  WHERE @confirm_purge = 1 AND id IN (SELECT id FROM tmp_purge_assets);

COMMIT;

SELECT IF(@confirm_purge = 1, 'Test assets removed.', 'Preview only: nothing was deleted.') AS result,
       (SELECT COUNT(*) FROM assets) AS assets_now;

DROP TEMPORARY TABLE IF EXISTS tmp_purge_assets;
