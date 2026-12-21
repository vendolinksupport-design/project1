# Notification retention schedule

Run `php /path/to/vendolink/cron/notification_retention.php` once a day from the hosting control panel's cron scheduler.

The job moves notifications past each owner's selected 30, 90, or 365-day feed period into History. Unread critical alerts stay in the live feed. Archived rows are deleted after 12 months; when an owner enables CSV export, the job writes the rows to the private `storage/notification_exports` directory before deleting them.
