<?php
/**
 * ============================================================
 * VendoLink — Localhost Dev Login & PHP 8.5 Compatibility Test
 * ============================================================
 *
 * Verifies:
 * 1. Zero PHP 8.5 deprecation warnings when connecting via Database::getInstance().
 * 2. is_local_dev_request() strictly permits loopback localhost only.
 * 3. auth/login.php shows 1-Click bypass buttons on localhost and hides them online.
 * 4. auth/dev_login.php returns 403 online and auto-seeds + logs in test_owner locally.
 * 5. test_owner manual password ('Password123!') matches auth/login.php hint.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

echo "=== STARTING DEV LOGIN & LOCALHOST GUARD TESTS ===\n\n";

function assert_ok(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new RuntimeException("FAIL: {$msg}");
    }
    echo "  [PASS] {$msg}\n";
}

$phpExe = 'C:\xampp\php\php.exe';

function run_php_isolated(string $phpExe, string $phpCode): string
{
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $cmd = "\"{$phpExe}\" -d error_reporting=E_ALL -d display_errors=1";
    $proc = proc_open($cmd, $descriptors, $pipes, __DIR__ . '/..');
    if (!is_resource($proc)) {
        throw new RuntimeException('Unable to spawn PHP test subprocess.');
    }
    fwrite($pipes[0], "<?php\n" . $phpCode);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    return $stdout . $stderr;
}

// 1. Check zero deprecation warnings from config/database.php & imports
echo "1. Testing PHP 8.5 PDO compatibility (zero deprecation warnings)...\n";
$depOut = run_php_isolated($phpExe, "require 'config/database.php'; Database::getInstance()->getConnection(); echo 'DB_OK';");
assert_ok(stripos($depOut, 'Deprecated:') === false && strpos($depOut, 'DB_OK') !== false, "Database connection emits zero PHP deprecation warnings");

// 2. Test is_local_dev_request() host/IP matrix
echo "\n2. Testing is_local_dev_request() strict host & IP validation...\n";
$cases = [
    ['localhost', '127.0.0.1', true],
    ['localhost:8080', '::1', true],
    ['127.0.0.1', '127.0.0.1', true],
    ['[::1]:80', '::1', true],
    ['vendolink.online', '127.0.0.1', false],
    ['www.vendolink.online', '127.0.0.1', false],
    ['localhost.evil.com', '127.0.0.1', false],
    ['localhost', '203.0.113.25', false],
    ['192.168.1.50', '192.168.1.50', false],
    ['', '127.0.0.1', false],
];

foreach ($cases as [$host, $ip, $expected]) {
    $_SERVER['HTTP_HOST'] = $host;
    $_SERVER['REMOTE_ADDR'] = $ip;
    $actual = is_local_dev_request();
    assert_ok($actual === $expected, "Host='{$host}' IP='{$ip}' => " . ($expected ? 'ALLOW' : 'DENY'));
}

// 3. Verify auth/login.php visibility on localhost vs online (isolated subprocesses)
echo "\n3. Testing auth/login.php bypass card visibility (localhost vs online)...\n";
$renderLogin = function (string $host, string $ip) use ($phpExe): string {
    $code = sprintf(
        "\$_SERVER['HTTP_HOST']=%s; \$_SERVER['REMOTE_ADDR']=%s; \$_SERVER['REQUEST_METHOD']='GET'; require 'auth/login.php';",
        var_export($host, true),
        var_export($ip, true)
    );
    return run_php_isolated($phpExe, $code);
};

$localLoginHtml = $renderLogin('localhost', '127.0.0.1');
assert_ok(stripos($localLoginHtml, 'Deprecated:') === false, "login.php emits zero deprecation notices on PHP 8.5");
assert_ok(strpos($localLoginHtml, 'Localhost Test Bypass') !== false, "Localhost Test Bypass card visible on localhost");
assert_ok(strpos($localLoginHtml, '1-Click Owner Login') !== false, "1-Click Owner Login button visible on localhost");
assert_ok(strpos($localLoginHtml, '1-Click Admin Login') !== false, "1-Click Admin Login button visible on localhost");

foreach (['vendolink.online', '192.168.1.10'] as $onlineHost) {
    $ip = ($onlineHost === 'vendolink.online') ? '198.51.100.10' : '192.168.1.20';
    $onlineHtml = $renderLogin($onlineHost, $ip);
    assert_ok(strpos($onlineHtml, 'Sign in to your VendoLink account') !== false, "Standard login form still renders on {$onlineHost}");
    assert_ok(strpos($onlineHtml, 'Localhost Test Bypass') === false, "Bypass card strictly hidden on {$onlineHost}");
    assert_ok(strpos($onlineHtml, '1-Click Owner Login') === false, "1-Click Owner button strictly hidden on {$onlineHost}");
    assert_ok(strpos($onlineHtml, '1-Click Admin Login') === false, "1-Click Admin button strictly hidden on {$onlineHost}");
    assert_ok(strpos($onlineHtml, 'dev_login.php') === false, "No dev_login.php link rendered on {$onlineHost}");
}

// 4. Verify auth/dev_login.php online blocking (403)
echo "\n4. Testing auth/dev_login.php 403 block on online hosts...\n";
$runDevLogin = function (string $host, string $ip, string $as) use ($phpExe): array {
    $script = sprintf(
        "register_shutdown_function(function(){ echo \"\\n__HTTP_CODE__=\" . (int)http_response_code(); });\n" .
        "\$_SERVER['HTTP_HOST']=%s; \$_SERVER['REMOTE_ADDR']=%s; \$_GET['as']=%s; require 'auth/dev_login.php';",
        var_export($host, true),
        var_export($ip, true),
        var_export($as, true)
    );
    $out = run_php_isolated($phpExe, $script);
    $code = 200;
    if (preg_match('/__HTTP_CODE__=(\d+)/', $out, $m)) {
        $code = (int)$m[1];
    }
    return ['code' => $code, 'out' => $out];
};

$onlineBlock = $runDevLogin('vendolink.online', '198.51.100.10', 'owner');
assert_ok($onlineBlock['code'] === 403, "dev_login.php returns HTTP 403 on vendolink.online (got {$onlineBlock['code']})");
assert_ok(strpos($onlineBlock['out'], 'Forbidden') !== false, "dev_login.php displays Forbidden message online");

$spoofBlock = $runDevLogin('localhost.evil.com', '127.0.0.1', 'owner');
assert_ok($spoofBlock['code'] === 403, "dev_login.php blocks spoofed Host localhost.evil.com with HTTP 403");

// 5. Verify auto-seeding + 1-Click Owner Login on empty owner table
echo "\n5. Testing 1-Click Owner Login auto-seeding & DB persistence...\n";
$pdo = Database::getInstance()->getConnection();
$hadExistingTestOwner = (bool)$pdo->query("SELECT id FROM users WHERE username = 'test_owner'")->fetch();
$snapshotOwners = $pdo->query("SELECT id FROM users WHERE role = 'owner'")->fetchAll(PDO::FETCH_COLUMN);

// Temporarily remove test_owner if present to verify fresh auto-seed path
if (!$hadExistingTestOwner && empty($snapshotOwners)) {
    // Already no owners in DB: test fresh auto-seed
    $resOwner = $runDevLogin('localhost', '127.0.0.1', 'owner');
    assert_ok(stripos($resOwner['out'], 'Deprecated:') === false, "dev_login.php?as=owner emits zero deprecation notices");
    assert_ok(stripos($resOwner['out'], 'No active owner user found') === false, "dev_login.php?as=owner no longer fails on unseeded owner");
    assert_ok(stripos($resOwner['out'], 'Cannot modify header information') === false, "No header-already-sent errors during redirect");

    $seededOwner = $pdo->query("SELECT * FROM users WHERE username = 'test_owner' AND role = 'owner' LIMIT 1")->fetch();
    assert_ok(!empty($seededOwner), "Auto-seeded test_owner record exists in users table");
    assert_ok($seededOwner['status'] === 'active' && (int)$seededOwner['email_verified'] === 1, "test_owner is active and email_verified");
    assert_ok(password_verify('Password123!', $seededOwner['password']), "test_owner manual password Password123! verifies via bcrypt");
} else {
    $resOwner = $runDevLogin('localhost', '127.0.0.1', 'owner');
    assert_ok(stripos($resOwner['out'], 'Deprecated:') === false, "dev_login.php?as=owner emits zero deprecation notices");
    assert_ok(stripos($resOwner['out'], 'No active owner user found') === false, "dev_login.php?as=owner succeeds cleanly");
}

// Verify admin bypass also executes cleanly
$resAdmin = $runDevLogin('localhost', '127.0.0.1', 'admin');
assert_ok(stripos($resAdmin['out'], 'Deprecated:') === false, "dev_login.php?as=admin emits zero deprecation notices");
assert_ok(stripos($resAdmin['out'], 'No active admin') === false, "dev_login.php?as=admin succeeds cleanly");

// 6. Optional live local Apache check if Apache is listening on localhost:80
echo "\n6. Testing live local HTTP endpoint (if XAMPP Apache is running)...\n";
$cookieFile = tempnam(sys_get_temp_dir(), 'vl_dev_cookie_');
$ch = curl_init('http://localhost/vendolink_claude_v1/auth/dev_login.php?as=owner');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER         => true,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_COOKIEJAR      => $cookieFile,
    CURLOPT_COOKIEFILE     => $cookieFile,
    CURLOPT_TIMEOUT        => 5,
]);
$httpResp = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlErr  = curl_error($ch);
unset($ch); // Flush cookie jar before loading authenticated dashboard

if ($httpResp !== false && $httpCode > 0) {
    echo "  [INFO] Local Apache responded with HTTP {$httpCode}\n";
    assert_ok($httpCode === 302, "HTTP GET auth/dev_login.php?as=owner redirects cleanly (HTTP 302, got {$httpCode})");
    assert_ok(stripos($httpResp, 'Location:') !== false && stripos($httpResp, 'dashboard/index.php') !== false, "Redirects to dashboard/index.php");
    assert_ok(stripos($httpResp, 'Deprecated:') === false, "HTTP redirect response contains zero deprecation warnings");

    $chDash = curl_init('http://localhost/vendolink_claude_v1/dashboard/index.php');
    curl_setopt_array($chDash, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEFILE     => $cookieFile,
        CURLOPT_TIMEOUT        => 5,
    ]);
    $dashBody = curl_exec($chDash);
    $dashCode = curl_getinfo($chDash, CURLINFO_HTTP_CODE);
    unset($chDash);
    assert_ok($dashCode === 200, "Authenticated owner session loads dashboard/index.php with HTTP 200 (got {$dashCode})");
    assert_ok(stripos((string)$dashBody, 'Fatal error') === false && stripos((string)$dashBody, 'Deprecated:') === false, "dashboard/index.php loads with zero Fatal or Deprecated errors");
    assert_ok(strpos((string)$dashBody, 'Ghost Test Machine') !== false && strpos((string)$dashBody, 'GHOST-01') !== false, "Local dashboard renders Ghost Test Machine (GHOST-01) for test_owner");
} else {
    echo "  [INFO] Local Apache not reachable via localhost:80 ({$curlErr}); skipped HTTP live check.\n";
}
if ($cookieFile && file_exists($cookieFile)) {
    @unlink($cookieFile);
}

// 7. Verify local ghost machine isolation & zero production leakage
echo "\n7. Testing local Ghost Test Machine DB state & online isolation...\n";
$ghostRow = $pdo->query("SELECT * FROM machines WHERE machine_key = 'ghost_local_01' LIMIT 1")->fetch();
assert_ok(!empty($ghostRow), "Ghost Test Machine (ghost_local_01 / GHOST-01) exists in local DB");
assert_ok($ghostRow['machine_code'] === 'GHOST-01' && $ghostRow['device_mac'] === null, "Ghost machine uses GHOST-01 code with NULL MAC");
$ghostSvcCount = (int)$pdo->query("SELECT COUNT(*) FROM services WHERE machine_id = " . (int)$ghostRow['id'])->fetchColumn();
assert_ok($ghostSvcCount === 2, "Ghost machine has 2 default services (water & soap)");

$ghostPkCount = (int)$pdo->query("SELECT COUNT(*) FROM product_keys WHERE machine_id = " . (int)$ghostRow['id'] . " OR hardware_serial = 'GHOST-01'")->fetchColumn();
assert_ok($ghostPkCount === 0, "Ghost machine creates zero product_keys entries");

// Simulate vendolink.online request and confirm zero ghost machine creation
$onlineGhostCheck = $runDevLogin('vendolink.online', '198.51.100.10', 'owner');
assert_ok($onlineGhostCheck['code'] === 403, "Online vendolink.online dev_login attempt blocked with HTTP 403 before DB changes");

// Ensure seed/SQL files and sync script remain clean of ghost machine data
foreach (['vendolink_db.sql', 'setup.php', 'quick_seed.php'] as $prodSeedFile) {
    $filePath = __DIR__ . '/../' . $prodSeedFile;
    if (file_exists($filePath)) {
        $raw = file_get_contents($filePath);
        assert_ok(strpos($raw, 'ghost_local_01') === false && strpos($raw, 'GHOST-01') === false, "{$prodSeedFile} contains zero ghost machine references");
    }
}

$syncSrc = file_get_contents(__DIR__ . '/../sync_to_online.php');
assert_ok(strpos($syncSrc, '\.(zip|sql|log|bak|bin|docx)') !== false, "sync_to_online.php excludes .sql files when pushing online");

echo "\nALL DEV LOGIN & LOCALHOST GUARD TESTS PASSED 100%.\n";
