-- Notification event metadata, archive state and retention query index.
-- Existing installs: run once against the VendoLink database. Fresh installs use vendolink_db.sql.
ALTER TABLE `notifications`
  ADD COLUMN `event_key` varchar(50) DEFAULT NULL AFTER `machine_id`,
  ADD COLUMN `severity` varchar(20) DEFAULT NULL AFTER `category`,
  ADD COLUMN `gpio_pin` varchar(16) DEFAULT NULL AFTER `severity`,
  ADD COLUMN `archived_at` datetime DEFAULT NULL AFTER `read_at`,
  ADD KEY `idx_notif_user_archive` (`user_id`,`archived_at`,`created_at`);

UPDATE `notifications` SET `event_key` = CASE
  WHEN LOWER(`title`) LIKE '%offline%' THEN 'machine_offline'
  WHEN LOWER(`title`) LIKE '%online%' THEN 'machine_online'
  WHEN LOWER(`title`) LIKE '%float%' THEN 'float_sensor_activated'
  WHEN LOWER(`title`) LIKE '%water%' AND LOWER(`title`) LIKE '%low%' THEN 'water_low'
  WHEN LOWER(`title`) LIKE '%water%' THEN 'water_refilled'
  WHEN LOWER(`title`) LIKE '%soap%' AND LOWER(`title`) LIKE '%low%' THEN 'soap_low'
  WHEN LOWER(`title`) LIKE '%soap%' THEN 'soap_refilled'
  WHEN LOWER(`title`) LIKE '%coin%' THEN 'coin_received'
  WHEN LOWER(`title`) LIKE '%wash%' OR LOWER(`title`) LIKE '%transaction%' THEN 'wash_completed'
  ELSE 'activity' END
WHERE `event_key` IS NULL;

UPDATE `notifications` SET `severity` = CASE
  WHEN `is_critical` = 1 OR `category` = 'critical' OR `type` = 'danger' THEN 'alert'
  ELSE 'activity' END
WHERE `severity` IS NULL;

UPDATE `notifications` SET `title` = CASE
  WHEN LOWER(`title`) LIKE '%offline%' THEN 'Machine Offline'
  WHEN LOWER(`title`) LIKE '%online%' THEN 'Machine Online'
  WHEN LOWER(`title`) LIKE '%float%' OR (LOWER(`title`) LIKE '%water%' AND LOWER(`title`) LIKE '%low%') THEN 'Water Level Low'
  WHEN LOWER(`title`) LIKE '%water%' AND (LOWER(`title`) LIKE '%restor%' OR LOWER(`title`) LIKE '%reservoir%') THEN 'Water Tank Refilled'
  WHEN LOWER(`title`) LIKE '%soap%' AND LOWER(`title`) LIKE '%low%' THEN 'Soap Level Low'
  WHEN LOWER(`title`) LIKE '%soap%' AND (LOWER(`title`) LIKE '%restor%' OR LOWER(`title`) LIKE '%reservoir%') THEN 'Soap Tank Refilled'
  WHEN LOWER(`title`) LIKE '%coin%' THEN 'Coin Received'
  WHEN LOWER(`title`) LIKE '%wash%' OR LOWER(`title`) LIKE '%transaction%' THEN 'Wash Completed'
  ELSE `title` END;
