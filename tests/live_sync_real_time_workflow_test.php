<?php
/**
 * ============================================================
 * VendoLink — Live Sync, Real-Time Coin Event & Notification Accuracy Test
 * ============================================================
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../middleware/auth.php';
require_once __DIR__ . '/../models/Machine.php';
require_once __DIR__ . '/../models/Maintenance.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../models/AiAssistant.php';

echo "=== STARTING LIVE SYNC & NOTIFICATION ACCURACY TESTS ===\n\n";

function assert_ltest(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new RuntimeException("FAIL: {$msg}");
    }
    echo "  [PASS] {$msg}\n";
}

function call_json_post(string $url, array $headers, array $body): array
{
    $ch = curl_init($url);
    $hdrs = [];
    foreach ($headers as $k => $v) {
        $hdrs[] = "{$k}: {$v}";
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => $hdrs,
        CURLOPT_POSTFIELDS     => json_encode($body),
        CURLOPT_TIMEOUT        => 10,
    ]);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    unset($ch);
    return ['code' => $code, 'json' => json_decode((string)$raw, true), 'raw' => (string)$raw];
}

function run_auth_php_get(int $ownerId, int $machineId, string $username, string $includeFile, array $getParams = []): string
{
    $phpExe = 'C:\xampp\php\php.exe';
    $code = sprintf(
        "<?php\n" .
        "\$_SERVER['HTTP_HOST'] = 'localhost';\n" .
        "\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';\n" .
        "\$_SERVER['REQUEST_METHOD'] = 'GET';\n" .
        "\$_GET = %s;\n" .
        "require 'config/config.php';\n" .
        "require 'middleware/auth.php';\n" .
        "\$_SESSION['user_id'] = %d;\n" .
        "\$_SESSION['owner_id'] = %d;\n" .
        "\$_SESSION['user_role'] = ROLE_OWNER;\n" .
        "\$_SESSION['role'] = ROLE_OWNER;\n" .
        "\$_SESSION['username'] = %s;\n" .
        "\$_SESSION['full_name'] = 'Live Sync Owner';\n" .
        "\$_SESSION['selected_machine_id'] = %d;\n" .
        "\$_SESSION['created_at'] = time();\n" .
        "\$_SESSION['last_activity'] = time();\n" .
        "\$_SESSION['last_regenerated'] = time();\n" .
        "require %s;\n",
        var_export($getParams, true),
        $ownerId,
        $ownerId,
        var_export($username, true),
        $machineId,
        var_export($includeFile, true)
    );
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open("\"{$phpExe}\" -d error_reporting=E_ALL -d display_errors=1", $descriptors, $pipes, __DIR__ . '/..');
    fwrite($pipes[0], $code);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    if (stripos($stderr, 'Fatal error') !== false || stripos($stderr, 'Warning:') !== false) {
        return $stderr . "\n" . $stdout;
    }
    return $stdout;
}

$pdo = Database::getInstance()->getConnection();
$uid = bin2hex(random_bytes(3));
$username = 'live_owner_' . $uid;
$ownerId = 0;
$machineId = 0;

try {
    // 0. Check unauthenticated guard on api/live_sync.php
    $chUnauth = curl_init('http://localhost/vendolink_claude_v1/api/live_sync.php');
    curl_setopt_array($chUnauth, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
    $unauthRaw = curl_exec($chUnauth);
    $unauthCode = curl_getinfo($chUnauth, CURLINFO_HTTP_CODE);
    unset($chUnauth);
    assert_ltest($unauthCode === 401, "Unauthenticated live_sync.php returns HTTP 401 (got {$unauthCode})");

    $pdo->prepare(
        "INSERT INTO users (username, email, password, full_name, role, status, email_verified, created_at, updated_at)
         VALUES (?, ?, ?, 'Live Sync Test Owner', 'owner', 'active', 1, NOW(), NOW())"
    )->execute([$username, $username . '@example.local', password_hash('Password123!', PASSWORD_BCRYPT)]);
    $ownerId = (int)$pdo->lastInsertId();

    $mKey = 'live_m_' . $uid;
    $mToken = 'vl_live_tok_' . $uid;
    $pdo->prepare(
        "INSERT INTO machines (owner_id, name, machine_code, machine_key, api_token, status, registration_status, ip_address, last_seen, created_at, updated_at)
         VALUES (?, 'VendoBox Live Unit', ?, ?, ?, 'online', 'claimed', '192.168.1.77', NOW(), NOW(), NOW())"
    )->execute([$ownerId, 'LIVE-' . strtoupper($uid), $mKey, $mToken]);
    $machineId = (int)$pdo->lastInsertId();

    $pdo->prepare(
        "INSERT INTO services (machine_id, service_key, type, name, icon, is_enabled, enabled, coin_value, service_seconds, seconds_per_coin)
         VALUES (?, 'water', 'water', 'Water Service', 'water', 1, 1, 5.00, 120, 120),
                (?, 'soap',  'soap',  'Soap Service',  'soap',  1, 1, 5.00, 60,  60)"
    )->execute([$machineId, $machineId]);

    // 1. Verify AiAssistant does NOT flood notifications
    echo "1. Verifying VendoAI tip generation does not spam notifications bell...\n";
    $_SESSION['user_id'] = $ownerId;
    $_SESSION['owner_id'] = $ownerId;
    $_SESSION['user_role'] = ROLE_OWNER;
    $aiModel = new AiAssistant();
    $aiModel->generateInsights($ownerId);
    $notifCountAfterAi = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = {$ownerId}")->fetchColumn();
    assert_ltest($notifCountAfterAi === 0, "AiAssistant::generateInsights() creates zero bell notification spam (got {$notifCountAfterAi})");

    // 2. Baseline live_sync snapshot (with init=1)
    $baselineJson = json_decode(run_auth_php_get($ownerId, $machineId, $username, 'api/live_sync.php', ['scope' => 'dashboard', 'init' => '1']), true);
    assert_ltest(is_array($baselineJson) && !empty($baselineJson['success']), "Baseline api/live_sync.php?scope=dashboard&init=1 succeeded");
    assert_ltest(empty($baselineJson['notif']['new_items']) && empty($baselineJson['events']['coin_events']), "Init poll suppresses backlog toasts properly");
    $baseNotifId = (int)$baselineJson['notif']['latest_id'];
    $baseTxId    = (int)$baselineJson['events']['latest_tx_id'];
    $baseCoinSeq = (int)$baselineJson['events']['latest_coin_seq'];

    // 3. Test invalid token rejected & valid coin_event accepted
    echo "\n2. Testing real-time ESP32 coin insertion telemetry (coin_event.php -> live_sync.php)...\n";
    $coinEvtUrl = 'http://localhost/vendolink_claude_v1/api/machine/coin_event.php';
    $badEvt = call_json_post($coinEvtUrl, ['Content-Type' => 'application/json', 'X-Machine-Token' => 'wrong_tok'], [
        'machine_key' => $mKey,
        'amount'      => 5.00,
    ]);
    assert_ltest($badEvt['code'] === 401, "coin_event.php rejects invalid X-Machine-Token with 401");

    $goodEvt = call_json_post($coinEvtUrl, ['Content-Type' => 'application/json', 'X-Machine-Token' => $mToken], [
        'machine_key'    => $mKey,
        'amount'         => 5.00,
        'current_credit' => 5.00,
    ]);
    assert_ltest($goodEvt['code'] === 200 && !empty($goodEvt['json']['success']), "coin_event.php accepted PHP 5.00 coin drop");
    assert_ltest((float)$goodEvt['json']['live_credit'] === 5.0, "live_credit updated to PHP 5.00");

    $syncAfterCoin = json_decode(run_auth_php_get($ownerId, $machineId, $username, 'api/live_sync.php', [
        'scope'          => 'dashboard',
        'since_notif_id' => $baseNotifId,
        'since_tx_id'    => $baseTxId,
        'since_coin_seq' => $baseCoinSeq,
    ]), true);
    assert_ltest(count($syncAfterCoin['events']['coin_events'] ?? []) === 1, "live_sync.php returns real-time coin_events delta");
    assert_ltest((float)$syncAfterCoin['active_machine']['live_credit'] === 5.0, "live_sync.php reports active_machine.live_credit = 5.00");
    assert_ltest((float)$syncAfterCoin['data']['today_stats']['total_revenue'] === 0.0, "Revenue stays 0.00 until wash completes (no double-counting)");
    assert_ltest((int)$syncAfterCoin['notif']['unread_count'] === 0, "Coin drop does not bloat critical notification bell");
    $coinSeqAfterDrop = (int)$syncAfterCoin['events']['latest_coin_seq'];

    // 4. Complete a wash transaction via api/machine/coin.php -> live_credit settles & sale appears in live_sync
    echo "\n3. Testing completed sale sync (coin.php -> live_sync.php KPI + chart + recent tx)...\n";
    $coinSaleUrl = 'http://localhost/vendolink_claude_v1/api/machine/coin.php';
    $saleResp = call_json_post($coinSaleUrl, ['Content-Type' => 'application/json', 'X-Machine-Token' => $mToken], [
        'machine_key'           => $mKey,
        'service_key'           => 'water',
        'amount'                => 5.00,
        'remaining_credit'      => 0.00,
        'client_transaction_id' => 'live_tx_' . $uid,
    ]);
    assert_ltest($saleResp['code'] === 200 && !empty($saleResp['json']['success']), "coin.php recorded completed wash sale");

    $syncAfterSale = json_decode(run_auth_php_get($ownerId, $machineId, $username, 'api/live_sync.php', [
        'scope'          => 'dashboard',
        'since_notif_id' => $baseNotifId,
        'since_tx_id'    => $baseTxId,
        'since_coin_seq' => $coinSeqAfterDrop,
    ]), true);
    assert_ltest(count($syncAfterSale['events']['new_transactions'] ?? []) === 1, "live_sync.php emits new_transactions delta for live toast");
    assert_ltest((float)$syncAfterSale['data']['today_stats']['total_revenue'] === 5.0, "Dashboard today_stats updates live to PHP 5.00");
    assert_ltest((float)$syncAfterSale['active_machine']['live_credit'] === 0.0, "live_credit settles back to PHP 0.00 cleanly after wash");
    assert_ltest(!empty($syncAfterSale['data']['recent_transactions']), "Recent transactions snapshot populated immediately");

    // 5. Offline Transition + Maintenance Lock Notification Accuracy
    echo "\n4. Testing Controller Offline & Maintenance Lock accurate bell notifications...\n";
    $pdo->exec("UPDATE machines SET last_seen = DATE_SUB(NOW(), INTERVAL 10 MINUTE), status = 'online' WHERE id = {$machineId}");
    $syncAfterOffline = json_decode(run_auth_php_get($ownerId, $machineId, $username, 'api/live_sync.php', [
        'scope'          => 'dashboard',
        'since_notif_id' => $baseNotifId,
        'since_tx_id'    => (int)$syncAfterSale['events']['latest_tx_id'],
        'since_coin_seq' => $coinSeqAfterDrop,
    ]), true);
    assert_ltest(!empty($syncAfterOffline['notif']['new_items']), "Even when initial since_notif_id was 0, offline alert returns cleanly after init");
    $offlineRows = $pdo->query("SELECT * FROM notifications WHERE user_id = {$ownerId} AND title = 'Controller Offline'")->fetchAll();
    assert_ltest(count($offlineRows) === 1, "Offline transition created exactly 1 'Controller Offline' notification");

    // Polling again immediately must NOT create a duplicate offline alert
    run_auth_php_get($ownerId, $machineId, $username, 'api/live_sync.php', ['scope' => 'global']);
    $offlineRows2 = $pdo->query("SELECT * FROM notifications WHERE user_id = {$ownerId} AND title = 'Controller Offline'")->fetchAll();
    assert_ltest(count($offlineRows2) === 1, "Subsequent polls do not duplicate 'Controller Offline' notification");

    // Disable email send during remaining lock test cleanly via owner row check or verify lock alert
    $maintModel = new Maintenance();
    $maintModel->add([
        'machine_id'               => $machineId,
        'service_id'               => null,
        'name'                     => 'Filter Swap',
        'type'                     => 'calendar',
        'calendar_value'           => 30,
        'calendar_unit'            => 'days',
        'runtime_interval'         => null,
        'last_completed'           => (new DateTimeImmutable('today 00:00:00'))->modify('-30 days')->format('Y-m-d H:i:s'),
        'enabled'                  => 1,
        'disable_machine_when_due' => 1,
    ], $ownerId);
    $maintModel->getLockDetails($machineId);
    $maintNotifs = $pdo->query("SELECT * FROM notifications WHERE user_id = {$ownerId} AND category = 'maintenance'")->fetchAll();
    assert_ltest(count($maintNotifs) === 1 && str_contains($maintNotifs[0]['title'], 'Filter Swap'), "Fresh maintenance lock created 1 maintenance bell notification");

    $notifIdBeforeLast = (int)$offlineRows[0]['id'];
    $syncGlobalWithNotif = json_decode(run_auth_php_get($ownerId, $machineId, $username, 'api/live_sync.php', [
        'scope'          => 'sales',
        'since_notif_id' => $notifIdBeforeLast,
    ]), true);
    assert_ltest(!empty($syncGlobalWithNotif['notif']['new_items']), "Non-alerts scope (sales) receives new_items delta for global toast");

    // 6. Verify Dashboard, Sales, Machines, Maintenance UI render LiveSync cleanly
    echo "\n5. Verifying UI integration across rendered owner pages...\n";
    foreach (['dashboard/index.php', 'dashboard/sales.php', 'dashboard/machines.php', 'dashboard/maintenance.php'] as $pageFile) {
        $html = run_auth_php_get($ownerId, $machineId, $username, $pageFile);
        assert_ltest(stripos($html, 'Fatal error') === false && stripos($html, 'Warning:') === false, "{$pageFile} renders with zero PHP errors/warnings");
        assert_ltest(strpos($html, 'topnavLiveSyncBtn') !== false, "{$pageFile} renders Live Sync header button");
        assert_ltest(strpos($html, 'vendolink:live-sync') !== false, "{$pageFile} subscribes to vendolink:live-sync events");
    }

    echo "\nALL LIVE SYNC & NOTIFICATION ACCURACY TESTS PASSED 100%.\n";
} finally {
    if ($machineId > 0) {
        $pdo->exec("DELETE FROM service_transactions WHERE machine_id = {$machineId}");
        $pdo->exec("DELETE FROM maintenance_history WHERE maintenance_item_id IN (SELECT id FROM maintenance_items WHERE machine_id = {$machineId})");
        $pdo->exec("DELETE FROM maintenance_items WHERE machine_id = {$machineId}");
        $pdo->exec("DELETE FROM services WHERE machine_id = {$machineId}");
        $pdo->exec("DELETE FROM machines WHERE id = {$machineId}");
    }
    if ($ownerId > 0) {
        $pdo->exec("DELETE FROM notifications WHERE user_id = {$ownerId}");
        $pdo->exec("DELETE FROM activity_logs WHERE user_id = {$ownerId}");
        $pdo->exec("DELETE FROM users WHERE id = {$ownerId}");
    }
}
