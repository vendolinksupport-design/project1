---
RequestFeedback: true
UserFacing: true
---

# Water float alert reliability

## Approved scope

Trace both float inputs and the device heartbeat through the ESP32, tank endpoint, machine state update, notification insert, and live popup path. Make online/offline transitions visible sooner, preserve service behavior, and make failed reports diagnosable.

## Changes applied

1. Normalize stored and server-returned ESP32 machine types before exact profile checks.
2. Keep a stable debounced water state and use it for relay availability, heartbeat tank status, and the LCD tank-empty state.
3. Print the tank API response body. Keep a pending alert when HTTP or JSON application success fails, and print a clear warning when the server returns an ignored machine type.
4. Log notification creation failures in the PHP error log and include the notification result in the tank API JSON response.
5. Ensure the machine tank status and timestamp columns exist before processing tank requests, so a missing soap-specific column cannot crash the endpoint with HTTP 500.
6. Debounce soap consistently with water, include each requested tank state in Serial Monitor, and apply a short retry backoff that preserves newer sensor changes.
7. Reduce the ESP32 heartbeat interval to 5 seconds and mark a machine offline after the 10-second online window plus the 10-second stale window.
8. Return a safe JSON error reference from tank API exceptions instead of an empty HTTP 500 response.
9. Keep the faster machine-status timing in a small deployable config file, since the existing sync tool deliberately skips `config/config.php` to preserve production settings.

## Validation

- PHP syntax checks passed for `models/Machine.php`, `api/machine/tank.php`, and `api/machine/heartbeat.php`.
- Added an idempotent schema check for the water and soap status/timestamp columns. It attempts to add missing fields and logs a clear error if the database account lacks permission.
- Firmware compilation passed with the installed ESP32 board core. The LiquidCrystal_I2C library emitted its generic architecture compatibility warning; no compile errors occurred.
- Hardware transition and live notification checks remain unverified in this turn.
- Deploy the PHP files and `config/machine_status.php` to the same host used by the ESP32. Upload firmware with the updated `config.h` and sketch.
- Hardware transitions, live popup latency, and configured email delivery still need confirmation against the deployed host.
