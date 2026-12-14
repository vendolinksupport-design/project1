-- Machine-specific maintenance interlock and per-reminder auto-disable setting.
USE `vendolink_db`;

ALTER TABLE `machines`
    ADD COLUMN IF NOT EXISTS `maintenance_locked` TINYINT(1) NOT NULL DEFAULT 0 AFTER `registration_status`;

ALTER TABLE `maintenance_items`
    ADD COLUMN IF NOT EXISTS `disable_machine_when_due` TINYINT(1) NOT NULL DEFAULT 1 AFTER `is_deleted`,
    MODIFY COLUMN `calendar_interval_unit` ENUM('days', 'weeks', 'months', 'years') NULL DEFAULT NULL;
