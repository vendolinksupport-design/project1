-- ============================================================
-- VendoLink — Database Schema v11: Cross-Device Session Version
-- ============================================================
-- Adds `session_version` to `users` so "Sign out all other
-- devices", "Sign out other sessions", and password resets
-- immediately revoke active PHP sessions across all browsers.
-- ============================================================

ALTER TABLE `users`
    ADD COLUMN `session_version` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `remember_token`;
