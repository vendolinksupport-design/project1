<?php
/**
 * ============================================================
 * VendoLink - Cross-Device Sign-Out & Session Revocation Test
 * ============================================================
 *
 * Verifies:
 *   1. Self-healing `users.session_version` column & schema.
 *   2. User::invalidateAllSessions() and User::updatePassword() version bumps.
 *   3. Multi-device HTTP simulation (Phone vs PC) across Owner and Admin roles:
 *      - Single-device logout keeps other active PHP sessions signed in.
 *      - `?all_devices=1` immediately revokes all other active PHP sessions on refresh,
 *        live_sync (HTTP 401), and csrf_keepalive (HTTP 401).
 *      - Profile `sign_out_other_sessions` keeps current session valid and revokes others.
 *
 * Run: C:\xampp\php\php.exe tests\sign_out_all_devices_test.php
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../models/User.php';

$passCount = 0;
$failCount = 0;

function test_assert(bool $condition, string $label): void
{
    global $passCount, $failCount;
    if ($condition) {
        echo "  [PASS] {$label}\n";
        $passCount++;
    } else {
        echo "  [FAIL] {$label}\n";
        $failCount++;
    }
}

function http_request(string $path, string $cookieJar, array $opts = []): array
{
    $url = 'http://127.0.0.1/vendolink_claude_v1/' . ltrim($path, '/');
    $ch = curl_init($url);
    $headersOut = [];

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => false,
        CURLOPT_FOLLOWLOCATION => $opts['follow'] ?? false,
        CURLOPT_COOKIEJAR      => $cookieJar,
        CURLOPT_COOKIEFILE     => $cookieJar,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HEADERFUNCTION => function ($curl, $header) use (&$headersOut) {
            $len = strlen($header);
            $parts = explode(':', $header, 2);
            if (count($parts) === 2) {
                $headersOut[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return $len;
        },
    ]);

    if (!empty($opts['post'])) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($opts['post']));
    }
    if (!empty($opts['headers'])) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $opts['headers']);
    }

    $body = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    if (PHP_VERSION_ID < 80000) {
        curl_close($ch);
    } else {
        unset($ch);
    }

    return [
        'status'  => $status,
        'headers' => $headersOut,
        'body'    => (string)$body,
        'error'   => $error,
    ];
}

echo "=== CROSS-DEVICE SIGN-OUT & SESSION VERSION TEST SUITE ===\n\n";

// ------------------------------------------------------------
// 1. Schema & User Model Unit Checks
// ------------------------------------------------------------
echo "1. Checking schema & User model methods...\n";
$pdo = Database::getInstance()->getConnection();
test_assert(vl_ensure_session_version_column($pdo), 'vl_ensure_session_version_column() succeeded');

$col = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'session_version'")->fetch();
test_assert(!empty($col), 'Column `users.session_version` exists in database');

$userModel = new User();
$testUser = $userModel->findByUsername('test_owner');
if (!$testUser) {
    // Seed via dev_login hit once if absent
    $tmpJar = tempnam(sys_get_temp_dir(), 'vl_seed_');
    http_request('auth/dev_login.php?as=owner', $tmpJar);
    @unlink($tmpJar);
    $testUser = $userModel->findByUsername('test_owner');
}
test_assert($testUser !== null, 'Local test_owner account available');

if ($testUser) {
    $uid = (int)$testUser['id'];
    $v0 = $userModel->getSessionVersion($uid);
    $v1 = $userModel->invalidateAllSessions($uid);
    test_assert($v1 === $v0 + 1, "invalidateAllSessions() incremented version ({$v0} -> {$v1})");

    $rowAfter = $userModel->findById($uid);
    test_assert($rowAfter['remember_token'] === null, 'invalidateAllSessions() cleared remember_token');

    $userModel->updatePassword($uid, 'Password123!');
    $v2 = $userModel->getSessionVersion($uid);
    test_assert($v2 === $v1 + 1, "updatePassword() incremented version ({$v1} -> {$v2})");

    // Pre-patch session compatibility check (missing session_version)
    $_SESSION = [];
    test_assert(vl_is_session_version_valid(['session_version' => 1]) === true, 'Pre-patch session without session_version remains valid at DB v1');
    test_assert(($_SESSION['session_version'] ?? 0) === 1, 'Pre-patch session pins session_version=1 at DB v1');
    $_SESSION = [];
    test_assert(vl_is_session_version_valid(['session_version' => 2]) === false, 'Pre-patch session without session_version is rejected when DB >= v2');
    $_SESSION = [];
}

// ------------------------------------------------------------
// 2. Live HTTP Multi-Device Tests (Phone vs PC)
// ------------------------------------------------------------
echo "\n2. Simulating live cross-device sessions (Phone vs PC)...\n";

$jars = [];
$newJar = function (string $prefix) use (&$jars): string {
    $p = tempnam(sys_get_temp_dir(), $prefix);
    $jars[] = $p;
    return $p;
};

// Control: Single-device logout keeps PC alive
$phoneControl = $newJar('vl_ph_ctrl_');
$pcControl    = $newJar('vl_pc_ctrl_');
http_request('auth/dev_login.php?as=owner', $phoneControl, ['follow' => true]);
http_request('auth/dev_login.php?as=owner', $pcControl, ['follow' => true]);

$pcBeforeSingle = http_request('dashboard/index.php', $pcControl);
test_assert($pcBeforeSingle['status'] === 200, 'Control: PC initially signed in (HTTP 200)');

http_request('auth/logout.php', $phoneControl);
$phoneAfterSingle = http_request('dashboard/index.php', $phoneControl);
$pcAfterSingle    = http_request('dashboard/index.php', $pcControl);
test_assert($phoneAfterSingle['status'] === 302, 'Control: Single-device logout signed out Phone (HTTP 302)');
test_assert($pcAfterSingle['status'] === 200, 'Control: Single-device logout left PC signed in (HTTP 200)');

// Main bug fix: Phone uses "Also sign out all other devices" (?all_devices=1)
$phoneJar  = $newJar('vl_ph_owner_');
$pcPageJar = $newJar('vl_pc_page_');
$pcSyncJar = $newJar('vl_pc_sync_');
$pcKeepJar = $newJar('vl_pc_keep_');

foreach ([$phoneJar, $pcPageJar, $pcSyncJar, $pcKeepJar] as $jar) {
    http_request('auth/dev_login.php?as=owner', $jar, ['follow' => true]);
}

$pcDashCheck = http_request('dashboard/index.php', $pcPageJar);
test_assert($pcDashCheck['status'] === 200, 'Owner: PC Dashboard accessible prior to Phone Sign Out All (HTTP 200)');

$phoneLogoutAll = http_request('auth/logout.php?all_devices=1', $phoneJar);
test_assert($phoneLogoutAll['status'] === 302, 'Owner: Phone logout?all_devices=1 returned HTTP 302');
test_assert(
    str_contains($phoneLogoutAll['headers']['location'] ?? '', 'logged_out=1&all_devices=1'),
    'Owner: Phone redirected with logged_out=1&all_devices=1 notice'
);

$pcDashAfter = http_request('dashboard/index.php', $pcPageJar);
test_assert($pcDashAfter['status'] === 302, 'Owner: PC refresh on dashboard/index.php blocked (HTTP 302)');
test_assert(
    str_contains($pcDashAfter['headers']['location'] ?? '', 'auth/login.php?reason=signed_out'),
    'Owner: PC redirected to auth/login.php?reason=signed_out'
);

$pcLiveSyncAfter = http_request('api/live_sync.php?scope=dashboard', $pcSyncJar, [
    'headers' => ['Accept: application/json'],
]);
test_assert($pcLiveSyncAfter['status'] === 401, 'Owner: PC api/live_sync.php returned HTTP 401 after revocation');

$pcKeepaliveAfter = http_request('api/csrf_keepalive.php', $pcKeepJar, [
    'headers' => ['Accept: application/json'],
]);
$keepJson = json_decode($pcKeepaliveAfter['body'], true);
test_assert($pcKeepaliveAfter['status'] === 401, 'Owner: PC api/csrf_keepalive.php returned HTTP 401 after revocation');
test_assert(($keepJson['authenticated'] ?? true) === false && ($keepJson['reason'] ?? '') === 'signed_out', 'Owner: csrf_keepalive reported authenticated=false, reason=signed_out');

$loginBanner = http_request('auth/login.php?reason=signed_out', $newJar('vl_banner_'));
test_assert($loginBanner['status'] === 200 && str_contains($loginBanner['body'], 'all devices were signed out'), 'Login page renders clear revocation notice banner');

// Admin role cross-device revocation
echo "\n3. Checking Admin role cross-device revocation...\n";
$adminPhoneJar = $newJar('vl_adm_ph_');
$adminPcJar    = $newJar('vl_adm_pc_');
http_request('auth/dev_login.php?as=admin', $adminPhoneJar, ['follow' => true]);
http_request('auth/dev_login.php?as=admin', $adminPcJar, ['follow' => true]);

$adminPcBefore = http_request('admin/dashboard/index.php', $adminPcJar);
test_assert($adminPcBefore['status'] === 200, 'Admin: PC Admin Dashboard accessible prior to sign-out-all');

http_request('auth/logout.php?all_devices=1', $adminPhoneJar);
$adminPcAfter = http_request('admin/dashboard/index.php', $adminPcJar);
test_assert(
    $adminPcAfter['status'] === 302 && str_contains($adminPcAfter['headers']['location'] ?? '', 'auth/login.php?reason=signed_out'),
    'Admin: PC Admin Dashboard invalidated on refresh after Phone sign-out-all'
);

// Profile page "Sign out other sessions" keeps current device signed in while revoking others
echo "\n4. Checking Profile 'Sign out other sessions' behavior...\n";
$profSelfJar  = $newJar('vl_prof_self_');
$profOtherJar = $newJar('vl_prof_other_');
http_request('auth/dev_login.php?as=owner', $profSelfJar, ['follow' => true]);
http_request('auth/dev_login.php?as=owner', $profOtherJar, ['follow' => true]);

$profGet = http_request('users/profile.php', $profSelfJar);
preg_match('/name="csrf_token"\s+value="([^"]+)"/', $profGet['body'], $csrfMatch);
$csrfToken = $csrfMatch[1] ?? '';
test_assert($csrfToken !== '', 'Extracted CSRF token from users/profile.php');

$profPost = http_request('users/profile.php', $profSelfJar, [
    'post' => [
        'csrf_token' => $csrfToken,
        'action'     => 'sign_out_other_sessions',
    ],
]);
test_assert($profPost['status'] === 302, 'Profile sign_out_other_sessions POST succeeded');

$selfAfter  = http_request('dashboard/index.php', $profSelfJar);
$otherAfter = http_request('dashboard/index.php', $profOtherJar);
test_assert($selfAfter['status'] === 200, 'Profile: Current browser stayed signed in (HTTP 200)');
test_assert(
    $otherAfter['status'] === 302 && str_contains($otherAfter['headers']['location'] ?? '', 'reason=signed_out'),
    'Profile: Other browser session invalidated on refresh (HTTP 302 -> login)'
);

foreach ($jars as $jar) {
    @unlink($jar);
}

echo "\n=== SUMMARY: {$passCount} passed, {$failCount} failed ===\n";
exit($failCount > 0 ? 1 : 0);
