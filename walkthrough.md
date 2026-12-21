# Water float alert update

The ESP32 now normalizes its saved and server-provided machine type before checking for the carwash profile. Its debounced water reading feeds the relay availability, heartbeat report, and LCD tank state. Tank API replies are printed in Serial Monitor, and unsuccessful replies keep the alert queued for another attempt.

The PHP tank update now records notification creation failures in the server error log and returns the notification result in its JSON response. This makes it possible to distinguish a sensor/reporting problem from a notification insert problem.

The machine model also checks for all four tank status and timestamp columns when it is initialized. If the hosting database is missing a field such as `soap_tank_updated_at`, it attempts to add it before handling the alert and logs a specific schema error if the database user cannot apply the change.

The water and soap float states now both use their debounced readings for heartbeat and service availability. Tank request logs include the requested state and back off for three seconds after an error while preserving a newer sensor transition. The heartbeat interval is five seconds; machine status is online through 10 seconds, stale through 20 seconds, then offline. Shared timing is in `config/machine_status.php` so deployment does not need to overwrite the production `config/config.php`. Tank endpoint exceptions now return a JSON error reference and write the underlying exception to the PHP error log. Notification delivery failures are logged without interrupting heartbeat telemetry.

The deployment helper now supports `--dry-run` with an explicit file list. Its dry run was checked for the five intended PHP files and reported that it created no package and uploaded nothing. TLS certificate verification is enabled for real deployments.

## Validation

- PHP syntax checks passed for `models/Machine.php`, `api/machine/tank.php`, and `api/machine/heartbeat.php`.
- PHP syntax checks passed for `models/AdminDashboard.php` after matching its online, stale, and offline thresholds to the updated timeout.
- ESP32 firmware compilation passed with the installed ESP32 board core. The LiquidCrystal_I2C library emitted its generic architecture compatibility warning.
- Upload `config/machine_status.php`, the changed PHP model/API files, and then upload the sketch and `config.h` to the ESP32. Confirm low/normal transitions for both tanks, dashboard alerts, reconnect/offline timing, and configured email delivery.
