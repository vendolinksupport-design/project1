<?php
/** Shared timing for machine heartbeat status and offline notifications. */

if (!defined('MACHINE_HEARTBEAT_TIMEOUT_SECONDS')) {
    define('MACHINE_HEARTBEAT_TIMEOUT_SECONDS', 10);
}

if (!defined('MACHINE_HEARTBEAT_STALE_MULTIPLIER')) {
    define('MACHINE_HEARTBEAT_STALE_MULTIPLIER', 2);
}
