-- =============================================================================
-- AssetSys cleanup 03: give imported assets a responsible department
-- Target: MariaDB 10.4+ / MySQL 8
--
-- Imported Finance rows have department_id = NULL. The Excel has no reliable
-- department column ("OWNER / DEPARTMENT" mostly holds a room, or is blank),
-- so this maps each LOCATION (Main) area to an AssetSys department.
--
-- HOW TO USE
--   1. Run 02_merge_duplicate_departments.sql first.
--   2. Make sure every department you need exists (Asset Dropdown Management).
--   3. Fill in the second column below with the exact department name.
--      Leave it '' to skip an area; those assets can still be given a
--      department one by one with "Transfer Department".
--   4. Run the PREVIEW, check it, then run the rest.
--
-- Only assets that still have no department are changed. The list below was
-- built from the local database (Dec 12); the query at the end lists any live
-- areas that are not in it.
-- =============================================================================

DROP TEMPORARY TABLE IF EXISTS tmp_area_department;
CREATE TEMPORARY TABLE tmp_area_department (
    main_location VARCHAR(150) NOT NULL PRIMARY KEY,
    department_name VARCHAR(150) NOT NULL
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- >>> Fill in the department for each area <<<
INSERT INTO tmp_area_department (main_location, department_name) VALUES
    ('ACTIVITY CENTER'              , ''),  -- 34 asset(s)
    ('ADMIN OFFICE'                 , ''),  -- 44 asset(s)
    ('AHU'                          , ''),  -- 3 asset(s)
    ('AP SUPERVISOR'                , ''),  -- 14 asset(s)
    ('AR SUPERVISOR /HEAD CASHIER'  , ''),  -- 11 asset(s)
    ('ARABICA'                      , ''),  -- 44 asset(s)
    ('BADMINTON COURT'              , ''),  -- 27 asset(s)
    ('BASKETBALL COURT'             , ''),  -- 41 asset(s)
    ('BILLING SUPERVISOR'           , ''),  -- 10 asset(s)
    ('BOILER'                       , ''),  -- 2 asset(s)
    ('BOUGAINVILLA'                 , ''),  -- 9 asset(s)
    ('BUNKER'                       , ''),  -- 1 asset(s)
    ('BUSINESS CENTER'              , ''),  -- 1 asset(s)
    ('CADDIES OFFICE'               , ''),  -- 6 asset(s)
    ('CANTEEN'                      , ''),  -- 80 asset(s)
    ('CANTEEN KITCHEN'              , ''),  -- 1 asset(s)
    ('CART AREA'                    , ''),  -- 9 asset(s)
    ('CASHIER'                      , ''),  -- 8 asset(s)
    ('CASHIER 1'                    , ''),  -- 11 asset(s)
    ('CASHIER 2'                    , ''),  -- 14 asset(s)
    ('CASHIER 3'                    , ''),  -- 9 asset(s)
    ('CATLEYA'                      , ''),  -- 11 asset(s)
    ('CHILDRENS PAVILLION'          , ''),  -- 29 asset(s)
    ('CLINIC'                       , ''),  -- 9 asset(s)
    ('COUNTRY CLUB'                 , ''),  -- 31 asset(s)
    ('CREDIT AND COLLECTION'        , ''),  -- 9 asset(s)
    ('CULINARY OFFICE'              , ''),  -- 2 asset(s)
    ('DRIVING RANGE'                , ''),  -- 72 asset(s)
    ('EAGLE LOUNGE'                 , ''),  -- 11 asset(s)
    ('EMPIRE/PROSHOP'               , ''),  -- 15 asset(s)
    ('ENGINEERING OFFICE'           , ''),  -- 21 asset(s)
    ('ENGINEERING OFFICER'          , ''),  -- 7 asset(s)
    ('ENGINEERING STAFF'            , ''),  -- 20 asset(s)
    ('EXCELSIA'                     , ''),  -- 30 asset(s)
    ('EXECUTIVE'                    , ''),  -- 2 asset(s)
    ('EXECUTIVE ASSISTANT'          , ''),  -- 4 asset(s)
    ('FINANCE AUDIT'                , ''),  -- 8 asset(s)
    ('FINANCE OFFICER'              , ''),  -- 8 asset(s)
    ('FIRING RANGE'                 , ''),  -- 8 asset(s)
    ('FRISKING AREA'                , ''),  -- 7 asset(s)
    ('FRONT OFFICE'                 , ''),  -- 8 asset(s)
    ('FUNCTION ROOM'                , ''),  -- 3 asset(s)
    ('GATE 1'                       , ''),  -- 10 asset(s)
    ('GATE 2'                       , ''),  -- 8 asset(s)
    ('GENERAL ACOUNTING'            , ''),  -- 6 asset(s)
    ('GENERAL MANAGER'              , ''),  -- 3 asset(s)
    ('GENERAL MANAGER OFFICE'       , ''),  -- 2 asset(s)
    ('GENSET'                       , ''),  -- 2 asset(s)
    ('GOLF AND SKY OFFICE'          , ''),  -- 1 asset(s)
    ('GOLF LOWER LOBBY'             , ''),  -- 49 asset(s)
    ('GOLF OFFICE'                  , ''),  -- 119 asset(s)
    ('GOLF REGISTRATION'            , ''),  -- 9 asset(s)
    ('GOLF UPPER LOBBY'             , ''),  -- 2 asset(s)
    ('GREENROOM'                    , ''),  -- 15 asset(s)
    ('GYM'                          , ''),  -- 37 asset(s)
    ('GYM LOCKER'                   , ''),  -- 6 asset(s)
    ('HALLWAY'                      , ''),  -- 3 asset(s)
    ('HOTEL LOBBY'                  , ''),  -- 23 asset(s)
    ('HOTEL ROOM LOWER'             , ''),  -- 148 asset(s)
    ('HOTEL ROOM UPPER'             , ''),  -- 155 asset(s)
    ('HOUSE KEEPPING'               , ''),  -- 6 asset(s)
    ('HR'                           , ''),  -- 12 asset(s)
    ('HR OFFICE'                    , ''),  -- 2 asset(s)
    ('ILANG ILANG'                  , ''),  -- 4 asset(s)
    ('ITD OFFICE'                   , ''),  -- 56 asset(s)
    ('JP HALL'                      , ''),  -- 39 asset(s)
    ('KATSU KIMCHI'                 , ''),  -- 113 asset(s)
    ('KTV ROOM'                     , ''),  -- 2 asset(s)
    ('LAUNDRY'                      , ''),  -- 6 asset(s)
    ('LIBERICA'                     , ''),  -- 17 asset(s)
    ('LIBERICA KITCHEN'             , ''),  -- 18 asset(s)
    ('LPG AREA'                     , ''),  -- 1 asset(s)
    ('MAGNOLIA'                     , ''),  -- 6 asset(s)
    ('MAINTENANCE BUILDING'         , ''),  -- 33 asset(s)
    ('MEMBERSHIP COORDINATOR'       , ''),  -- 14 asset(s)
    ('MEMBERSHIP OFFICE'            , ''),  -- 27 asset(s)
    ('MEMBERSHIP OFFICER'           , ''),  -- 12 asset(s)
    ('MEMBERSHIP REGISTRATION'      , ''),  -- 11 asset(s)
    ('MEMBERSHIP SUPERVISOR'        , ''),  -- 6 asset(s)
    ('MENS LOCKER'                  , ''),  -- 57 asset(s)
    ('MJ CARR OFFICE'               , ''),  -- 4 asset(s)
    ('MOTORPOOL'                    , ''),  -- 1 asset(s)
    ('PURCHASING SUPERVISOR'        , ''),  -- 4 asset(s)
    ('ROBUSTA'                      , ''),  -- 45 asset(s)
    ('ROOM 108'                     , ''),  -- 1 asset(s)
    ('ROSAL'                        , ''),  -- 10 asset(s)
    ('SAFETY OFFICER'               , ''),  -- 7 asset(s)
    ('SALES OFFICE'                 , ''),  -- 10 asset(s)
    ('SAMPAGUITA'                   , ''),  -- 5 asset(s)
    ('SANDTRAP'                     , ''),  -- 20 asset(s)
    ('SANDTRAP KITCHEN'             , ''),  -- 12 asset(s)
    ('SECURITY OFFICE'              , ''),  -- 13 asset(s)
    ('SPA'                          , ''),  -- 2 asset(s)
    ('STARTER LOBO'                 , ''),  -- 2 asset(s)
    ('STARTER MALIPUNYO'            , ''),  -- 2 asset(s)
    ('STOCK ROOM'                   , ''),  -- 2 asset(s)
    ('SWIMMING POOL'                , ''),  -- 52 asset(s)
    ('TCC'                          , ''),  -- 9 asset(s)
    ('TCC SPORTS CAFE'              , ''),  -- 81 asset(s)
    ('TEE HOUSE 1'                  , ''),  -- 6 asset(s)
    ('TEE HOUSE 2'                  , ''),  -- 6 asset(s)
    ('TEE HOUSE 3'                  , ''),  -- 7 asset(s)
    ('TENNIS COURT'                 , ''),  -- 34 asset(s)
    ('VOLLEYBALL COURT'             , ''),  -- 24 asset(s)
    ('WOMENS LOCKER'                , '');  -- 38 asset(s)

DELETE FROM tmp_area_department WHERE TRIM(department_name) = '';

-- ---------------------------------------------------------------- PREVIEW ---
-- Rows with department_id NULL here are typos: fix the name and run again.
SELECT m.main_location, m.department_name, d.id AS department_id, d.is_active,
       (SELECT COUNT(*) FROM assets a
         WHERE a.department_id IS NULL
           AND UPPER(TRIM(a.finance_main_location)) = UPPER(TRIM(m.main_location))) AS assets_to_update
FROM tmp_area_department m
LEFT JOIN departments d ON LOWER(TRIM(d.name)) = LOWER(TRIM(m.department_name))
ORDER BY d.id IS NULL DESC, m.main_location;

-- ------------------------------------------------------------------- RUN ---
START TRANSACTION;

UPDATE assets a
INNER JOIN tmp_area_department m
    ON UPPER(TRIM(a.finance_main_location)) = UPPER(TRIM(m.main_location))
INNER JOIN departments d
    ON LOWER(TRIM(d.name)) = LOWER(TRIM(m.department_name))
   AND d.is_active = 1
SET a.department_id = d.id,
    a.updated_at = a.updated_at
WHERE a.department_id IS NULL;

COMMIT;

DROP TEMPORARY TABLE IF EXISTS tmp_area_department;

-- ---------------------------------------------------------------- VERIFY ---
SELECT COALESCE(d.name, '(no department yet)') AS department, COUNT(*) AS assets
FROM assets a
LEFT JOIN departments d ON d.id = a.department_id
GROUP BY d.name
ORDER BY assets DESC;

-- Areas on the live server that still have assets without a department:
SELECT COALESCE(finance_main_location, '(blank)') AS main_location, COUNT(*) AS assets
FROM assets
WHERE department_id IS NULL
GROUP BY finance_main_location
ORDER BY assets DESC;