-- =====================================================================
-- GREATER FMS - database update
--
-- Engine : MySQL 8.0 (written against the Sql1800295_2 export of 2026-11-01)
--
-- Part 1  users.email_notifications_enabled: per-user email notification setting.
--         Every user defaults to 1 (enabled).
-- Part 2  forex_rates.partner_id: each partner keeps its own Forex rates.
--         One rate per date becomes one rate per date for each partner.
-- Part 3  staff.title: an academic or courtesy title shown before the name,
--         e.g. "Prof. Dr.-Ing.", "Prof." or "Dr.". Empty (NULL) for everyone.
-- Part 4  Project Deliverables: private deliverable pages (first: D5.1 Training
--         Material). New tables `deliverables`, `deliverable_files` and
--         `deliverable_access`, and a new role `deliverable_viewer` for accounts
--         that may open only the deliverables shared with them.
-- Part 5  users.password_locked: marks a shared account (the reviewer account)
--         whose password only a Super Admin sets, in the database. Forgot
--         Password and Change Password leave it alone. 0 for everyone.
--
-- Data   : no existing row is changed. All existing Forex rates keep partner_id
--          NULL, which makes them the shared default rates, so every expense
--          converts exactly as before until a partner enters a rate of its own.
--          Part 4 only adds rows: the new role and the D5.1 deliverable (no files,
--          nobody but Super Admins has access).
--
-- HOW TO APPLY (manually, against the existing database)
--   1. Back up the database first.
--   2. phpMyAdmin: select the database, open Import, choose this file, click Go.
--      Or from a shell:  mysql -u <user> -p <database_name> < db/database_update.sql
--   3. Safe to run again, including if Parts 1 and 2 were applied earlier: each step checks
--      first and skips what is already done.
--      (MySQL has no ADD COLUMN IF NOT EXISTS, hence the checks below.)
--
-- HOW TO VERIFY
--   SHOW COLUMNS FROM `users` LIKE 'email_notifications_enabled';
--   SHOW COLUMNS FROM `forex_rates` LIKE 'partner_id';
--   SHOW INDEX FROM `forex_rates` WHERE Key_name = 'unique_partner_date';
--   SELECT partner_id, COUNT(*) AS rates FROM `forex_rates` GROUP BY partner_id;
--   Right after applying, the last query shows one line: NULL and your rate count.
--   SHOW COLUMNS FROM `staff` LIKE 'title';
--   SHOW TABLES LIKE 'deliverable%';                 -- 3 tables
--   SELECT role_id, role_name FROM `roles` WHERE role_name = 'deliverable_viewer';
--   SELECT code, title FROM `deliverables`;          -- D5.1 Training Material
--   SHOW COLUMNS FROM `users` LIKE 'password_locked';
--
-- HOW TO UNDO
--   Part 1 (discards every user's saved preference):
--     ALTER TABLE `users` DROP COLUMN `email_notifications_enabled`;
--   Part 2 (discards every rate entered by a partner; run these one at a time):
--     DELETE FROM `forex_rates` WHERE `partner_id` IS NOT NULL;
--     ALTER TABLE `forex_rates` DROP FOREIGN KEY `forex_rates_ibfk_1`;
--     ALTER TABLE `forex_rates` DROP INDEX `unique_partner_date`;
--     ALTER TABLE `forex_rates` DROP COLUMN `partner_id`;
--     ALTER TABLE `forex_rates` ADD UNIQUE KEY `unique_date` (`rate_date`);
--   Part 3 (discards every saved title):
--     ALTER TABLE `staff` DROP COLUMN `title`;
--   Part 4 (removes the deliverable pages and who may see them; first delete the
--   accounts that have the deliverable_viewer role on the Users page, and the
--   uploaded files in assets/deliverables/ on the server):
--     DROP TABLE `deliverable_access`;
--     DROP TABLE `deliverable_files`;
--     DROP TABLE `deliverables`;
--     DELETE FROM `roles` WHERE `role_name` = 'deliverable_viewer';
--   Part 5 (the reviewer account's password can then be reset and changed again):
--     ALTER TABLE `users` DROP COLUMN `password_locked`;
-- =====================================================================

-- ---------------------------------------------------------------------
-- Part 1: users.email_notifications_enabled
-- ---------------------------------------------------------------------

SET @fms_column_exists := (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'users'
    AND COLUMN_NAME = 'email_notifications_enabled'
);

SET @fms_statement := IF(
  @fms_column_exists = 0,
  'ALTER TABLE `users` ADD COLUMN `email_notifications_enabled` tinyint(1) NOT NULL DEFAULT ''1'' COMMENT ''1 = receives optional email notifications, 0 = turned off'' AFTER `force_password_change`',
  'SELECT ''users.email_notifications_enabled already exists, nothing to do'' AS result'
);

PREPARE fms_update FROM @fms_statement;
EXECUTE fms_update;
DEALLOCATE PREPARE fms_update;

-- ---------------------------------------------------------------------
-- Part 2: forex_rates.partner_id
-- ---------------------------------------------------------------------

-- 2a. The new column. NULL = shared default rate.
SET @fms_column_exists := (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'forex_rates'
    AND COLUMN_NAME = 'partner_id'
);

SET @fms_statement := IF(
  @fms_column_exists = 0,
  'ALTER TABLE `forex_rates` ADD COLUMN `partner_id` int DEFAULT NULL COMMENT ''NULL = shared default rate, otherwise the partner that owns this rate'' AFTER `id`',
  'SELECT ''forex_rates.partner_id already exists, nothing to do'' AS result'
);

PREPARE fms_update FROM @fms_statement;
EXECUTE fms_update;
DEALLOCATE PREPARE fms_update;

-- 2b. Remove the old limit of one rate per date across all partners.
SET @fms_index_exists := (
  SELECT COUNT(*)
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'forex_rates'
    AND INDEX_NAME = 'unique_date'
);

SET @fms_statement := IF(
  @fms_index_exists > 0,
  'ALTER TABLE `forex_rates` DROP INDEX `unique_date`',
  'SELECT ''forex_rates.unique_date already removed, nothing to do'' AS result'
);

PREPARE fms_update FROM @fms_statement;
EXECUTE fms_update;
DEALLOCATE PREPARE fms_update;

-- 2c. One rate per date for each partner.
SET @fms_index_exists := (
  SELECT COUNT(*)
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'forex_rates'
    AND INDEX_NAME = 'unique_partner_date'
);

SET @fms_statement := IF(
  @fms_index_exists = 0,
  'ALTER TABLE `forex_rates` ADD UNIQUE KEY `unique_partner_date` (`partner_id`,`rate_date`)',
  'SELECT ''forex_rates.unique_partner_date already exists, nothing to do'' AS result'
);

PREPARE fms_update FROM @fms_statement;
EXECUTE fms_update;
DEALLOCATE PREPARE fms_update;

-- 2d. A rate must belong to a real partner, and is removed along with its partner.
SET @fms_fk_exists := (
  SELECT COUNT(*)
  FROM information_schema.TABLE_CONSTRAINTS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'forex_rates'
    AND CONSTRAINT_NAME = 'forex_rates_ibfk_1'
);

SET @fms_statement := IF(
  @fms_fk_exists = 0,
  'ALTER TABLE `forex_rates` ADD CONSTRAINT `forex_rates_ibfk_1` FOREIGN KEY (`partner_id`) REFERENCES `partners` (`partner_id`) ON DELETE CASCADE',
  'SELECT ''forex_rates_ibfk_1 already exists, nothing to do'' AS result'
);

PREPARE fms_update FROM @fms_statement;
EXECUTE fms_update;
DEALLOCATE PREPARE fms_update;

-- ---------------------------------------------------------------------
-- Part 3: staff.title
-- ---------------------------------------------------------------------

SET @fms_column_exists := (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'staff'
    AND COLUMN_NAME = 'title'
);

SET @fms_statement := IF(
  @fms_column_exists = 0,
  'ALTER TABLE `staff` ADD COLUMN `title` varchar(50) DEFAULT NULL COMMENT ''Title shown before the name, e.g. Prof. Dr.-Ing.'' AFTER `staff_id`',
  'SELECT ''staff.title already exists, nothing to do'' AS result'
);

PREPARE fms_update FROM @fms_statement;
EXECUTE fms_update;
DEALLOCATE PREPARE fms_update;

-- ---------------------------------------------------------------------
-- Part 4: Project Deliverables (private by default)
-- ---------------------------------------------------------------------
-- A deliverable page lists its files. Only Super Admins and the people listed
-- in deliverable_access can open it. Files are stored outside the web's reach in
-- assets/deliverables/<deliverable_id>/ and are served only through the FMS.

-- 4a. The deliverables themselves.
CREATE TABLE IF NOT EXISTS `deliverables` (
  `deliverable_id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(20) NOT NULL COMMENT 'Deliverable number, e.g. D5.1',
  `title` varchar(255) NOT NULL,
  `description` text,
  `created_by` int DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`deliverable_id`),
  UNIQUE KEY `unique_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 4b. Its files. rel_path keeps the original folder structure, e.g.
--     Materials/GREATER_Training_2023-09_INES/Training_Programme.pdf
--     stored_name is the random name of the copy on disk.
CREATE TABLE IF NOT EXISTS `deliverable_files` (
  `file_id` int NOT NULL AUTO_INCREMENT,
  `deliverable_id` int NOT NULL,
  `rel_path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `stored_name` char(32) NOT NULL,
  `size` bigint NOT NULL DEFAULT '0',
  `sha256` char(64) DEFAULT NULL,
  `uploaded_by` int DEFAULT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`file_id`),
  UNIQUE KEY `unique_deliverable_path` (`deliverable_id`, `rel_path`),
  UNIQUE KEY `unique_stored_name` (`stored_name`),
  CONSTRAINT `deliverable_files_ibfk_1` FOREIGN KEY (`deliverable_id`) REFERENCES `deliverables` (`deliverable_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 4c. Who may open which deliverable (besides Super Admins). One row per person and
--     deliverable; deleting the row (Revoke) or the account removes the access.
CREATE TABLE IF NOT EXISTS `deliverable_access` (
  `deliverable_id` int NOT NULL,
  `user_id` int NOT NULL,
  `granted_by` int DEFAULT NULL,
  `granted_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`deliverable_id`, `user_id`),
  KEY `deliverable_access_user` (`user_id`),
  CONSTRAINT `deliverable_access_ibfk_1` FOREIGN KEY (`deliverable_id`) REFERENCES `deliverables` (`deliverable_id`) ON DELETE CASCADE,
  CONSTRAINT `deliverable_access_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 4d. Accounts that may open only the deliverables shared with them (no other FMS page).
INSERT INTO `roles` (`role_name`, `role_description`, `permissions`)
SELECT 'deliverable_viewer',
       'Deliverable Viewer - can only view and download the deliverables a Super Admin has shared with them',
       '{"view_shared_deliverables": true}'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `roles` WHERE `role_name` = 'deliverable_viewer');

-- 4e. The first deliverable page (empty; the Super Admin uploads the report and materials).
INSERT INTO `deliverables` (`code`, `title`, `description`)
SELECT 'D5.1', 'Training Material',
       'Report and training materials of the GREATER training events (WP5 Training and coaching).'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `deliverables` WHERE `code` = 'D5.1');

-- ---------------------------------------------------------------------
-- Part 5: users.password_locked
-- ---------------------------------------------------------------------

SET @fms_column_exists := (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'users'
    AND COLUMN_NAME = 'password_locked'
);

SET @fms_statement := IF(
  @fms_column_exists = 0,
  'ALTER TABLE `users` ADD COLUMN `password_locked` tinyint(1) NOT NULL DEFAULT ''0'' COMMENT ''1 = shared account: password set by a Super Admin only, Forgot/Change Password refused'' AFTER `force_password_change`',
  'SELECT ''users.password_locked already exists, nothing to do'' AS result'
);

PREPARE fms_update FROM @fms_statement;
EXECUTE fms_update;
DEALLOCATE PREPARE fms_update;
