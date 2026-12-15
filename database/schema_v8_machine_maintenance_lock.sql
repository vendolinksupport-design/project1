-- Machine-specific maintenance interlock and per-reminder auto-disable setting.
-- Idempotent across both MySQL 5.7/8.0+ and MariaDB (no hardcoded database name).

SET @db_name := DATABASE();

SET @sql_add_locked := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'machines' AND COLUMN_NAME = 'maintenance_locked'
        ),
        'SELECT 1',
        'ALTER TABLE `machines` ADD COLUMN `maintenance_locked` TINYINT(1) NOT NULL DEFAULT 0 AFTER `registration_status`'
    )
);
PREPARE stmt_locked FROM @sql_add_locked;
EXECUTE stmt_locked;
DEALLOCATE PREPARE stmt_locked;

SET @sql_add_disable := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'maintenance_items' AND COLUMN_NAME = 'disable_machine_when_due'
        ),
        'SELECT 1',
        'ALTER TABLE `maintenance_items` ADD COLUMN `disable_machine_when_due` TINYINT(1) NOT NULL DEFAULT 1 AFTER `is_deleted`'
    )
);
PREPARE stmt_disable FROM @sql_add_disable;
EXECUTE stmt_disable;
DEALLOCATE PREPARE stmt_disable;

ALTER TABLE `maintenance_items`
    MODIFY COLUMN `calendar_interval_unit` ENUM('days', 'weeks', 'months', 'years') NULL DEFAULT NULL;
