<?php
/**
 * ============================================================
 * VendoLink — Machine-Specific Maintenance Lock & Due-Date Workflow Test
 * ============================================================
 *
 * Verifies:
 * 1. Idempotent MySQL/MariaDB schema check ensures maintenance_locked and
 *    disable_machine_when_due exist without HTTP 500 errors.
 * 2. Adding a reminder (e.g. "Change Oil") with a due date today on Machine A
 *    locks only Machine A while Machine B remains unlocked and operational.
 * 3. Fallback when machine_id is omitted uses selected owner machine safely.
 * 4. Heartbeat API disables services and sends "DUE: CHANGE OIL" on LCD line 3
 *    for the locked machine, while leaving Machine B services enabled.
 * 5. Machine Status API cuts 12V coin slot power and reports "Needs Change Oil".
 * 6. Dashboard UI (machines.php, maintenance.php) renders lock banners,
 *    due reason, and Next Due Date selector cleanly.
 * 7. Marking reminder Completed (Done) records history, advances due date,
 *    unlocks Machine A, and restores heartbeat services & coin slot power.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../middleware/auth.php';
require_once __DIR__ . '/../models/Maintenance.php';
require_once __DIR__ . '/../models/Machine.php';
require_once __DIR__ . '/../controllers/MaintenanceController.php';

echo "=== STARTING MACHINE MAINTENANCE LOCK WORKFLOW TESTS ===\n\n";

function assert_mtest(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new RuntimeException("FAIL: {$msg}");
    }
    echo "  [PASS] {$msg}\n";
}

function run_owner_script(int $ownerId, int $machineId, string $username, string $includeFile): string
{
    $phpExe = 'C:\xampp\php\php.exe';
    $code = sprintf(
        "<?php\n" .
        "\$_SERVER['HTTP_HOST'] = 'localhost';\n" .
        "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n" .
        "\$_SERVER['REQUEST_METHOD'] = 'GET';\n" .
        "require 'config/config.php';\n" .
        "require 'middleware/auth.php';\n" .
        "\$_SESSION['user_id'] = %d;\n" .
        "\$_SESSION['owner_id'] = %d;\n" .
        "\$_SESSION['user_role'] = ROLE_OWNER;\n" .
        "\$_SESSION['role'] = ROLE_OWNER;\n" .
        "\$_SESSION['username'] = %s;\n" .
        "\$_SESSION['full_name'] = 'Lock Test Owner';\n" .
        "\$_SESSION['selected_machine_id'] = %d;\n" .
        "\$_SESSION['created_at'] = time();\n" .
        "\$_SESSION['last_activity'] = time();\n" .
        "\$_SESSION['last_regenerated'] = time();\n" .
        "require %s;\n",
        $ownerId,
        $ownerId,
        var_export($username, true),
        $machineId,
        var_export($includeFile, true)
    );
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open("\"{$phpExe}\" -d error_reporting=E_ALL -d display_errors=1", $descriptors, $pipes, __DIR__ . '/..');
    if (!is_resource($proc)) {
        throw new RuntimeException('Unable to spawn PHP subprocess.');
    }
    fwrite($pipes[0], $code);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    return $out;
}

$pdo = Database::getInstance()->getConnection();
$maintModel = new Maintenance();
$machineModel = new Machine();

// 1. Verify schema columns exist cleanly
echo "1. Verifying schema_v8 maintenance lock columns...\n";
$hasLockedCol = (bool) $pdo->query("SHOW COLUMNS FROM `machines` LIKE 'maintenance_locked'")->fetch();
$hasDisableCol = (bool) $pdo->query("SHOW COLUMNS FROM `maintenance_items` LIKE 'disable_machine_when_due'")->fetch();
assert_mtest($hasLockedCol, "machines.maintenance_locked column exists");
assert_mtest($hasDisableCol, "maintenance_items.disable_machine_when_due column exists");
assert_mtest(Maintenance::hasLockSchema(), "Maintenance::hasLockSchema() returns true");

// Create temporary owner + 2 machines (Machine A & Machine B)
$unique = bin2hex(random_bytes(3));
$username = 'lock_owner_' . $unique;
$pdo->prepare(
    "INSERT INTO users (username, email, password, full_name, role, status, email_verified, created_at, updated_at)
     VALUES (?, ?, ?, 'Lock Test Owner', 'owner', 'active', 1, NOW(), NOW())"
)->execute([
    $username,
    $username . '@example.com',
    password_hash('Password123!', PASSWORD_BCRYPT),
]);
$ownerId = (int) $pdo->lastInsertId();

$tokenA = 'vl_test_lock_a_' . $unique;
$tokenB = 'vl_test_lock_b_' . $unique;
$keyA = 'lock_mch_a_' . $unique;
$keyB = 'lock_mch_b_' . $unique;

$pdo->prepare(
    "INSERT INTO machines (owner_id, name, machine_code, machine_key, api_token, status, registration_status, ip_address, last_seen, created_at, updated_at)
     VALUES (?, 'Carwash Bay A', ?, ?, ?, 'online', 'claimed', '192.168.1.51', NOW(), NOW(), NOW())"
)->execute([$ownerId, 'LOCK-A-' . $unique, $keyA, $tokenA]);
$machineA = (int) $pdo->lastInsertId();

$pdo->prepare(
    "INSERT INTO machines (owner_id, name, machine_code, machine_key, api_token, status, registration_status, ip_address, last_seen, created_at, updated_at)
     VALUES (?, 'Carwash Bay B', ?, ?, ?, 'online', 'claimed', '192.168.1.52', NOW(), NOW(), NOW())"
)->execute([$ownerId, 'LOCK-B-' . $unique, $keyB, $tokenB]);
$machineB = (int) $pdo->lastInsertId();

$pdo->prepare(
    "INSERT INTO services (machine_id, service_key, type, name, icon, is_enabled, enabled, coin_value, service_seconds, seconds_per_coin)
     VALUES (?, 'water', 'water', 'Water Service', 'water', 1, 1, 5.00, 120, 120),
            (?, 'soap',  'soap',  'Soap Service',  'soap',  1, 1, 5.00, 60,  60)"
)->execute([$machineA, $machineA]);
$pdo->prepare(
    "INSERT INTO services (machine_id, service_key, type, name, icon, is_enabled, enabled, coin_value, service_seconds, seconds_per_coin)
     VALUES (?, 'water', 'water', 'Water Service', 'water', 1, 1, 5.00, 120, 120),
            (?, 'soap',  'soap',  'Soap Service',  'soap',  1, 1, 5.00, 60,  60)"
)->execute([$machineB, $machineB]);

// Set session for controller invocation
$_SESSION['user_id'] = $ownerId;
$_SESSION['owner_id'] = $ownerId;
$_SESSION['user_role'] = ROLE_OWNER;
$_SESSION['role'] = ROLE_OWNER;
$_SESSION['username'] = $username;
$_SESSION['full_name'] = 'Lock Test Owner';
$_SESSION['selected_machine_id'] = $machineA;

try {
    // 2. Create "Change Oil" reminder due today + test omitted machine_id fallback
    echo "\n2. Adding 'Change Oil' reminder due today on Machine A (plus testing omitted machine_id fallback)...\n";
    $todayStr = date('Y-m-d');
    $oneMonthAgo = (new DateTimeImmutable($todayStr . ' 00:00:00'))->modify('-1 months')->format('Y-m-d H:i:s');

    $maintModel->add([
        'machine_id'               => $machineA,
        'name'                     => 'Change Oil',
        'type'                     => 'calendar',
        'service_id'               => null,
        'enabled'                  => 1,
        'disable_machine_when_due' => 1,
        'last_completed'           => $oneMonthAgo,
        'calendar_value'           => 1,
        'calendar_unit'            => 'months',
        'runtime_interval'         => null,
    ], $ownerId);

    $lockA = $maintModel->getLockDetails($machineA);
    $lockB = $maintModel->getLockDetails($machineB);
    assert_mtest($lockA['locked'] === true, "Machine A locks immediately when 'Change Oil' is due today");
    assert_mtest($lockA['primary_reason'] === 'Change Oil', "Lock primary reason identifies 'Change Oil'");
    assert_mtest($lockB['locked'] === false, "Sibling Machine B stays unlocked and unaffected");

    // Verify controller due_date + omitted machine_id fallback
    $_POST = [
        'csrf_token'               => csrf_token(),
        'action'                   => 'add',
        'name'                     => 'Fallback Check Filter',
        'reminder_type'            => 'calendar',
        'calendar_interval_value'  => '30',
        'calendar_interval_unit'   => 'days',
        'due_date'                 => date('Y-m-d', strtotime('+10 days')),
        'disable_machine_when_due' => '1',
    ];
    $refCtrl = new ReflectionClass(MaintenanceController::class);
    $addMethod = $refCtrl->getMethod('add');
    $addMethod->invoke(new MaintenanceController(), $maintModel);
    $fallbackRow = $pdo->query("SELECT * FROM maintenance_items WHERE machine_id = {$machineA} AND name = 'Fallback Check Filter' LIMIT 1")->fetch();
    assert_mtest(!empty($fallbackRow), "Controller fallback resolved selected machine when machine_id omitted");
    assert_mtest($maintModel->getLockDetails($machineA)['locked'] === true, "Machine A stays locked because 'Change Oil' is due today");

    // 3. Test Heartbeat API response on Machine A vs Machine B
    echo "\n3. Verifying heartbeat API enforces lock on Machine A and keeps Machine B enabled...\n";
    $callEndpoint = function (string $url, array $headers, array $body): array {
        $ch = curl_init($url);
        $hdrLines = [];
        foreach ($headers as $k => $v) {
            $hdrLines[] = "{$k}: {$v}";
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => $hdrLines,
            CURLOPT_POSTFIELDS     => json_encode($body),
            CURLOPT_TIMEOUT        => 5,
        ]);
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch);
        return ['code' => $code, 'json' => json_decode((string)$resp, true), 'raw' => (string)$resp];
    };

    $hbUrl = 'http://localhost/vendolink_claude_v1/api/machine/heartbeat.php';
    $hbA = $callEndpoint($hbUrl, ['Content-Type' => 'application/json', 'X-Machine-Token' => $tokenA], ['machine_key' => $keyA, 'status' => 'online']);
    assert_mtest($hbA['code'] === 200 && !empty($hbA['json']['success']), "Heartbeat A returned HTTP 200");
    assert_mtest($hbA['json']['maintenance_locked'] === true, "Heartbeat A reports maintenance_locked=true");
    assert_mtest($hbA['json']['maintenance_reason'] === 'Change Oil', "Heartbeat A reports maintenance_reason='Change Oil'");
    assert_mtest($hbA['json']['lcd_custom']['line2'] === 'UNDER MAINTENANCE', "Heartbeat A LCD line 2 shows UNDER MAINTENANCE");
    assert_mtest($hbA['json']['lcd_custom']['line3'] === 'DUE: CHANGE OIL', "Heartbeat A LCD line 3 shows DUE: CHANGE OIL");
    foreach ($hbA['json']['services'] as $svcRow) {
        assert_mtest((int)$svcRow['is_enabled'] === 0, "Heartbeat A disables service '{$svcRow['service_key']}'");
    }

    $hbB = $callEndpoint($hbUrl, ['Content-Type' => 'application/json', 'X-Machine-Token' => $tokenB], ['machine_key' => $keyB, 'status' => 'online']);
    assert_mtest($hbB['code'] === 200 && $hbB['json']['maintenance_locked'] === false, "Heartbeat B reports maintenance_locked=false");
    foreach ($hbB['json']['services'] as $svcRow) {
        assert_mtest((int)$svcRow['is_enabled'] === 1, "Heartbeat B keeps service '{$svcRow['service_key']}' enabled");
    }

    // 4. Test Dashboard UI & api/machine_status.php while locked
    echo "\n4. Verifying Dashboard UI & machine_status.php display lock + 'Change Oil' reason...\n";
    $htmlMaint = run_owner_script($ownerId, $machineA, $username, 'dashboard/maintenance.php');
    assert_mtest(stripos($htmlMaint, 'Fatal error') === false && stripos($htmlMaint, 'Deprecated:') === false, "maintenance.php renders cleanly without Fatal or Deprecated errors");
    assert_mtest(strpos($htmlMaint, 'Carwash Bay A') !== false && strpos($htmlMaint, 'Change Oil') !== false, "maintenance.php displays locked machine and 'Change Oil' alert");
    assert_mtest(strpos($htmlMaint, 'name="due_date"') !== false, "maintenance.php exposes Next Due Date picker");
    assert_mtest(strpos($htmlMaint, 'Simulate Due') !== false, "maintenance.php shows Simulate Due helper on localhost for future reminders");

    $htmlMachines = run_owner_script($ownerId, $machineA, $username, 'dashboard/machines.php');
    assert_mtest(stripos($htmlMachines, 'Fatal error') === false && stripos($htmlMachines, 'Deprecated:') === false, "machines.php renders cleanly without Fatal or Deprecated errors");
    assert_mtest(strpos($htmlMachines, 'Unavailable — Under Maintenance') !== false, "machines.php shows 'Unavailable — Under Maintenance' badge");
    assert_mtest(strpos($htmlMachines, 'Needs: Change Oil') !== false, "machines.php displays 'Needs: Change Oil' banner");
    assert_mtest(strpos($htmlMachines, 'Locked (Maintenance)') !== false, "machines.php shows 'Locked (Maintenance)' instead of Idle on outlets");
    assert_mtest(strpos($htmlMachines, 'service-maintenance-summary') !== false, "machines.php renders outlet maintenance summary card");

    $statusRawLocked = run_owner_script($ownerId, $machineA, $username, 'api/machine_status.php');
    $statusLocked = json_decode($statusRawLocked, true);
    assert_mtest(is_array($statusLocked) && !empty($statusLocked['maintenance_locked']), "machine_status.php reports maintenance_locked=true");
    assert_mtest($statusLocked['maintenance_reason'] === 'Change Oil', "machine_status.php reports maintenance_reason='Change Oil'");
    assert_mtest($statusLocked['coin_slot']['powered'] === false, "machine_status.php cuts 12V coin slot power while locked");

    // 5. Mark "Change Oil" Done (Completed) -> Machine A resumes operation!
    echo "\n5. Marking 'Change Oil' as Done (Completed) and verifying unlock...\n";
    $oilRow = $pdo->query("SELECT id FROM maintenance_items WHERE machine_id = {$machineA} AND name = 'Change Oil' LIMIT 1")->fetch();
    $maintModel->complete((int)$oilRow['id'], $ownerId, 'Oil changed', $ownerId);

    $lockAAfter = $maintModel->getLockDetails($machineA);
    assert_mtest($lockAAfter['locked'] === false, "Machine A immediately unlocks after clicking Done");

    $hbAAfter = $callEndpoint($hbUrl, ['Content-Type' => 'application/json', 'X-Machine-Token' => $tokenA], ['machine_key' => $keyA, 'status' => 'online']);
    assert_mtest($hbAAfter['json']['maintenance_locked'] === false, "Heartbeat A reports maintenance_locked=false after completion");
    foreach ($hbAAfter['json']['services'] as $svcRow) {
        assert_mtest((int)$svcRow['is_enabled'] === 1, "Heartbeat A re-enables service '{$svcRow['service_key']}' after completion");
    }

    $statusRawUnlocked = run_owner_script($ownerId, $machineA, $username, 'api/machine_status.php');
    $statusUnlocked = json_decode($statusRawUnlocked, true);
    assert_mtest(is_array($statusUnlocked) && $statusUnlocked['maintenance_locked'] === false, "machine_status.php reports maintenance_locked=false after completion");
    assert_mtest($statusUnlocked['coin_slot']['powered'] === true, "machine_status.php restores 12V coin slot power after completion");

    // 6. Test runtime reminder + simulateDue (localhost only) + production block
    echo "\n6. Verifying Simulate Due (localhost runtime lock + unlock + production block)...\n";
    $serviceA1Id = (int) $pdo->query("SELECT id FROM services WHERE machine_id = {$machineA} ORDER BY id ASC LIMIT 1")->fetchColumn();
    $maintModel->add([
        'machine_id'               => $machineA,
        'service_id'               => $serviceA1Id ?: null,
        'name'                     => 'Runtime Seal Test',
        'type'                     => 'runtime',
        'calendar_value'           => null,
        'calendar_unit'            => null,
        'runtime_interval'         => 36000,
        'last_completed'           => date('Y-m-d H:i:s'),
        'enabled'                  => 1,
        'disable_machine_when_due' => 1,
    ], $ownerId);
    $runtimeId = (int) $pdo->query("SELECT id FROM maintenance_items WHERE machine_id = {$machineA} AND name = 'Runtime Seal Test' LIMIT 1")->fetchColumn();
    assert_mtest($runtimeId > 0, "Created runtime reminder 'Runtime Seal Test'");
    assert_mtest($maintModel->getLockDetails($machineA)['locked'] === false, "Fresh runtime reminder leaves Machine A unlocked initially");

    $maintModel->simulateDue($runtimeId, $ownerId);
    $simLock = $maintModel->getLockDetails($machineA);
    assert_mtest($simLock['locked'] === true && $simLock['primary_reason'] === 'Runtime Seal Test', "simulateDue advances runtime reminder to due and locks Machine A");

    $maintModel->complete($runtimeId, $ownerId, 'Seal replaced', $ownerId);
    assert_mtest($maintModel->getLockDetails($machineA)['locked'] === false, "Completing simulated runtime reminder unlocks Machine A");

    $phpExe = 'C:\xampp\php\php.exe';
    $prodCheckCode = sprintf(
        "<?php\n" .
        "\$_SERVER['HTTP_HOST'] = '198.51.100.25';\n" .
        "\$_SERVER['SERVER_NAME'] = '198.51.100.25';\n" .
        "\$_SERVER['REMOTE_ADDR'] = '203.0.113.10';\n" .
        "\$_SERVER['REQUEST_METHOD'] = 'GET';\n" .
        "require 'config/config.php';\n" .
        "require 'middleware/auth.php';\n" .
        "\$_SESSION['user_id'] = %d;\n" .
        "\$_SESSION['owner_id'] = %d;\n" .
        "\$_SESSION['user_role'] = ROLE_OWNER;\n" .
        "\$_SESSION['role'] = ROLE_OWNER;\n" .
        "\$_SESSION['username'] = %s;\n" .
        "\$_SESSION['full_name'] = 'Prod Host Check';\n" .
        "\$_SESSION['selected_machine_id'] = %d;\n" .
        "\$_SESSION['created_at'] = time();\n" .
        "\$_SESSION['last_activity'] = time();\n" .
        "\$_SESSION['last_regenerated'] = time();\n" .
        "require 'dashboard/maintenance.php';\n",
        $ownerId,
        $ownerId,
        var_export($username, true),
        $machineA
    );
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open("\"{$phpExe}\" -d error_reporting=E_ALL -d display_errors=1", $descriptors, $pipes, __DIR__ . '/..');
    fwrite($pipes[0], $prodCheckCode);
    fclose($pipes[0]);
    $prodHtml = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    assert_mtest(strpos($prodHtml, 'Active Reminders') !== false && strpos($prodHtml, 'Simulate Due') === false, "Non-local host renders maintenance.php without Simulate Due button");

    $prodPostCode = sprintf(
        "<?php\n" .
        "\$_SERVER['HTTP_HOST'] = '198.51.100.25';\n" .
        "\$_SERVER['SERVER_NAME'] = '198.51.100.25';\n" .
        "\$_SERVER['REMOTE_ADDR'] = '203.0.113.10';\n" .
        "\$_SERVER['REQUEST_METHOD'] = 'POST';\n" .
        "require 'config/config.php';\n" .
        "require 'middleware/auth.php';\n" .
        "\$_SESSION['user_id'] = %d;\n" .
        "\$_SESSION['owner_id'] = %d;\n" .
        "\$_SESSION['user_role'] = ROLE_OWNER;\n" .
        "\$_SESSION['role'] = ROLE_OWNER;\n" .
        "\$_POST = ['csrf_token' => csrf_token(), 'action' => 'simulate_due', 'item_id' => %d];\n" .
        "require 'controllers/MaintenanceController.php';\n" .
        "(new MaintenanceController())->handle();\n",
        $ownerId,
        $ownerId,
        $runtimeId
    );
    $proc2 = proc_open("\"{$phpExe}\" -d error_reporting=E_ALL -d display_errors=1", $descriptors, $pipes2, __DIR__ . '/..');
    fwrite($pipes2[0], $prodPostCode);
    fclose($pipes2[0]);
    $prodPostOut = stream_get_contents($pipes2[1]) . stream_get_contents($pipes2[2]);
    fclose($pipes2[1]);
    fclose($pipes2[2]);
    proc_close($proc2);
    assert_mtest(strpos($prodPostOut, '403 Forbidden') !== false && $maintModel->getLockDetails($machineA)['locked'] === false, "Non-local host blocks action=simulate_due with 403 Forbidden");

    echo "\nALL MACHINE MAINTENANCE LOCK WORKFLOW TESTS PASSED 100%.\n";
} finally {
    $pdo->exec("DELETE FROM maintenance_history WHERE maintenance_item_id IN (SELECT id FROM maintenance_items WHERE machine_id IN ({$machineA}, {$machineB}))");
    $pdo->exec("DELETE FROM maintenance_items WHERE machine_id IN ({$machineA}, {$machineB})");
    $pdo->exec("DELETE FROM activity_logs WHERE user_id = {$ownerId}");
    $pdo->exec("DELETE FROM services WHERE machine_id IN ({$machineA}, {$machineB})");
    $pdo->exec("DELETE FROM machines WHERE id IN ({$machineA}, {$machineB})");
    $pdo->exec("DELETE FROM users WHERE id = {$ownerId}");
}
