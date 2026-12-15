-- Live coin insertion credit and monotonic event cursor tracking for VendoLink.
-- Idempotent across both MySQL 5.7/8.0+ and MariaDB (no hardcoded database name).

SET @db_name := DATABASE();

SET @sql_add_live_credit := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'machines' AND COLUMN_NAME = 'live_credit'
        ),
        'SELECT 1',
        'ALTER TABLE `machines` ADD COLUMN `live_credit` DECIMAL(8,2) NOT NULL DEFAULT 0.00'
    )
);
PREPARE stmt_live_credit FROM @sql_add_live_credit;
EXECUTE stmt_live_credit;
DEALLOCATE PREPARE stmt_live_credit;

SET @sql_add_last_coin_amount := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'machines' AND COLUMN_NAME = 'last_coin_amount'
        ),
        'SELECT 1',
        'ALTER TABLE `machines` ADD COLUMN `last_coin_amount` DECIMAL(8,2) NULL DEFAULT NULL'
    )
);
PREPARE stmt_last_coin_amount FROM @sql_add_last_coin_amount;
EXECUTE stmt_last_coin_amount;
DEALLOCATE PREPARE stmt_last_coin_amount;

SET @sql_add_last_coin_at := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'machines' AND COLUMN_NAME = 'last_coin_at'
        ),
        'SELECT 1',
        'ALTER TABLE `machines` ADD COLUMN `last_coin_at` DATETIME NULL DEFAULT NULL'
    )
);
PREPARE stmt_last_coin_at FROM @sql_add_last_coin_at;
EXECUTE stmt_last_coin_at;
DEALLOCATE PREPARE stmt_last_coin_at;

SET @sql_add_coin_seq := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'machines' AND COLUMN_NAME = 'coin_event_seq'
        ),
        'SELECT 1',
        'ALTER TABLE `machines` ADD COLUMN `coin_event_seq` BIGINT UNSIGNED NOT NULL DEFAULT 0'
    )
);
PREPARE stmt_coin_seq FROM @sql_add_coin_seq;
EXECUTE stmt_coin_seq;
DEALLOCATE PREPARE stmt_coin_seq;
