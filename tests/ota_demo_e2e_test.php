<?php
/**
 * ============================================================
 * VendoLink — End-to-End OTA Demo & Binary Verification Test
 * ============================================================
 *
 * Verifies the complete OTA demonstration workflow:
 * 1. Compiled v3.5.0 baseline & v3.6.0 presentation .bin artifacts:
 *    - Exist, < 4MB, valid ESP32 0xE9 magic header
 *    - Contain expected version strings, Maintenance Lock, and coin_event Live Sync
 *    - Distinct SHA-256 digests so upgrade is unmistakable
 * 2. SystemReset::restoreDefaultOtaReleases() restores v3.5.0 (latest) + v3.6.0 (demo update).
 * 3. Full HTTP OTA lifecycle via api/machine/heartbeat.php on localhost:
 *    - Targets isolated test machine running v3.5.0
 *    - Heartbeat returns ota_update.available = true with download_url
 *    - Downloading download_url over HTTP returns 200 and exact .bin SHA-256
 *    - Post-reboot heartbeat reporting 3.6.0 closes active deployment as completed (100%)
 *
 * Restores initial DB/uploads state cleanly upon completion.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/AdminDashboard.php';
require_once __DIR__ . '/../models/SystemReset.php';

function assertTrue(bool $cond, string $message): void
{
    if (!$cond) {
        throw new RuntimeException('[FAIL] ' . $message);
    }
    echo "  [PASS] {$message}\n";
}

function httpPostJson(string $url, array $payload, array $headers = []): array
{
    $ch = curl_init($url);
    $hdrs = array_merge(['Content-Type: application/json'], $headers);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => $hdrs,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    unset($ch);
    if ($body === false) {
        throw new RuntimeException("HTTP POST error for {$url}: {$err}");
    }
    $decoded = json_decode($body, true);
    return ['code' => $code, 'raw' => $body, 'json' => is_array($decoded) ? $decoded : null];
}

function httpGetRaw(string $url): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    unset($ch);
    if ($body === false) {
        throw new RuntimeException("HTTP GET error for {$url}: {$err}");
    }
    return ['code' => $code, 'body' => $body];
}

echo "=== STARTING END-TO-END OTA DEMO VERIFICATION ===\n\n";

$baseBinPath = ROOT_PATH . '/esp32/build/v3.5.0/via_ota/vendolink_esp32_v3.5.0.bin';
$demoBinPath = ROOT_PATH . '/esp32/test/v3.6.0/vendolink_esp32_presentation_v3.6.0.bin';

// 1. Verify Binary Artifacts
echo "1. Validating compiled ESP32 firmware binaries...\n";
foreach ([
    ['label' => 'v3.5.0 baseline',     'path' => $baseBinPath, 'ver' => '3.5.0'],
    ['label' => 'v3.6.0 presentation', 'path' => $demoBinPath, 'ver' => '3.6.0'],
] as $spec) {
    assertTrue(is_file($spec['path']), "{$spec['label']} binary exists");
    $bytes = file_get_contents($spec['path']);
    $size  = strlen($bytes);
    assertTrue($size >= 500000 && $size <= 4194304, "{$spec['label']} size valid (" . number_format($size) . " bytes)");
    assertTrue(ord($bytes[0]) === 0xE9, "{$spec['label']} has valid ESP32 0xE9 image header");
    assertTrue(strpos($bytes, $spec['ver']) !== false, "{$spec['label']} embeds FIRMWARE_VERSION {$spec['ver']}");
    assertTrue(strpos($bytes, 'UNDER MAINTENANCE') !== false, "{$spec['label']} includes Maintenance Lock enforcement");
    assertTrue(strpos($bytes, 'coin_event.php') !== false, "{$spec['label']} includes Live Sync coin_event telemetry");
}
assertTrue(
    hash_file('sha256', $baseBinPath) !== hash_file('sha256', $demoBinPath),
    "v3.5.0 and v3.6.0 binaries have distinct SHA-256 digests"
);

// Snapshot DB OTA tables & temporary test uploads to leave environment spotless afterward
$db  = Database::getInstance();
$pdo = $db->getConnection();
$dashModel   = new AdminDashboard();
$resetModel  = new SystemReset();

$uploadDir     = ROOT_PATH . '/uploads/firmware';
$tempUpload350 = $uploadDir . '/vendolink_esp32_v3.5.0.bin';
$tempUpload360 = $uploadDir . '/vendolink_esp32_presentation_v3.6.0.bin';
$hadUpload350  = is_file($tempUpload350);
$hadUpload360  = is_file($tempUpload360);

$origReleases    = $pdo->query("SELECT * FROM ota_releases ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
$origDeployments = $pdo->query("SELECT * FROM ota_deployments ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);

$testMachineCode = 'TEST-OTA-DEMO-01';
$pdo->exec("DELETE FROM service_transactions WHERE machine_id IN (SELECT id FROM machines WHERE machine_code = '{$testMachineCode}')");
$pdo->exec("DELETE FROM services WHERE machine_id IN (SELECT id FROM machines WHERE machine_code = '{$testMachineCode}')");
$pdo->exec("DELETE FROM machines WHERE machine_code = '{$testMachineCode}'");

try {
    // 2. Verify SystemReset baseline OTA release seeding
    echo "\n2. Testing SystemReset::restoreDefaultOtaReleases()...\n";
    $resetModel->restoreDefaultOtaReleases(true);
    $releases = $dashModel->getOtaReleases();
    $found350 = null;
    $found360 = null;
    foreach ($releases as $rel) {
        if (strpos($rel['version'], '3.5.0') !== false) $found350 = $rel;
        if (strpos($rel['version'], '3.6.0') !== false) $found360 = $rel;
    }
    assertTrue($found350 !== null && (int)$found350['is_latest'] === 1, "Reset marks v3.5.0 as default Latest Build (is_latest = 1)");
    assertTrue($found360 !== null && (int)$found360['is_latest'] === 0, "Reset preserves v3.6.0 as Presentation Update Build (is_latest = 0)");
    assertTrue(is_file($tempUpload350) && is_file($tempUpload360), "Reset synced both .bin artifacts to uploads/firmware/");

    // 3. Provision isolated test machine at v3.5.0 and dispatch v3.6.0 deployment
    echo "\n3. Dispatching v3.6.0 OTA deployment to isolated test machine (v3.5.0)...\n";
    $testToken = 'tok_ota_demo_' . bin2hex(random_bytes(8));
    $pdo->prepare(
        "INSERT INTO machines (machine_code, name, machine_key, api_token, device_mac, registration_status, firmware_version, status, created_at)
         VALUES (:code, 'OTA Demo Test Unit', 'key_ota_demo_01', :tok, 'AA:BB:CC:DD:EE:60', 'registered', '3.5.0', 'online', NOW())"
    )->execute([':code' => $testMachineCode, ':tok' => $testToken]);
    $testMachineId = (int)$pdo->lastInsertId();

    $depId = $dashModel->createOtaDeployment((int)$found360['id'], 'machine', $testMachineId);
    assertTrue($depId > 0, "Created active OTA deployment #{$depId} targeting test machine #{$testMachineId}");

    $activeBefore = $dashModel->getActiveOtaDeployments();
    $matchedBefore = array_values(array_filter($activeBefore, fn($d) => (int)$d['id'] === $depId));
    assertTrue(count($matchedBefore) === 1 && (int)$matchedBefore[0]['progress_pct'] === 0, "Active deployment starts at 0% progress (Awaiting Signal)");

    // 4. Simulate pre-update ESP32 heartbeat (v3.5.0)
    echo "\n4. Simulating ESP32 v3.5.0 heartbeat against localhost API...\n";
    $localBaseUrl = 'http://localhost/vendolink_claude_v1';
    $hb1 = httpPostJson($localBaseUrl . '/api/machine/heartbeat.php', [
        'machine_key'      => 'key_ota_demo_01',
        'firmware_version' => '3.5.0',
        'wifi_rssi'        => -48,
        'ip_address'       => '192.168.1.99',
    ], ['X-Machine-Token: ' . $testToken]);

    assertTrue($hb1['code'] === 200 && !empty($hb1['json']['success']), "Heartbeat v3.5.0 accepted with HTTP 200");
    $ota = $hb1['json']['ota_update'] ?? null;
    assertTrue(is_array($ota) && !empty($ota['available']), "Heartbeat response advertises ota_update.available = true");
    assertTrue(($ota['target_version'] ?? '') === 'v3.6.0', "ota_update.target_version equals v3.6.0");

    // Verify HTTP download of .bin over localhost Apache
    $dlUrl = (string)($ota['download_url'] ?? '');
    assertTrue(strpos($dlUrl, 'vendolink_esp32_presentation_v3.6.0.bin') !== false, "download_url targets presentation v3.6.0 binary");
    $dl = httpGetRaw($dlUrl);
    assertTrue($dl['code'] === 200, "OTA binary download returned HTTP 200 ({$dlUrl})");
    assertTrue(
        hash('sha256', $dl['body']) === hash_file('sha256', $demoBinPath),
        "Downloaded OTA binary matches esp32/test/v3.6.0/vendolink_esp32_presentation_v3.6.0.bin SHA-256"
    );

    // 5. Simulate post-OTA reboot heartbeat reporting 3.6.0
    echo "\n5. Simulating post-OTA reboot heartbeat (firmware_version = 3.6.0)...\n";
    $hb2 = httpPostJson($localBaseUrl . '/api/machine/heartbeat.php', [
        'machine_key'      => 'key_ota_demo_01',
        'firmware_version' => '3.6.0',
        'wifi_rssi'        => -47,
        'ip_address'       => '192.168.1.99',
    ], ['X-Machine-Token: ' . $testToken]);

    assertTrue($hb2['code'] === 200 && ($hb2['json']['firmware_version'] ?? '') === '3.6.0', "Post-reboot heartbeat reports firmware_version 3.6.0");
    assertTrue(($hb2['json']['ota_update'] ?? null) === null, "Post-reboot heartbeat receives ota_update = null (no repeat flash)");

    $activeAfter = $dashModel->getActiveOtaDeployments();
    $stillActive = array_values(array_filter($activeAfter, fn($d) => (int)$d['id'] === $depId));
    assertTrue(count($stillActive) === 0, "Deployment #{$depId} automatically left Active Deployments");

    $history = $dashModel->getOtaDeploymentHistory(10, 0, 'completed');
    $matchedHist = array_values(array_filter($history, fn($d) => (int)$d['id'] === $depId));
    assertTrue(count($matchedHist) === 1 && $matchedHist[0]['status'] === 'completed', "Deployment #{$depId} recorded in Completed Deployment History");

    echo "\nALL END-TO-END OTA DEMO VERIFICATION CHECKS PASSED 100%!\n";
} finally {
    // Cleanup temporary machine & restore prior ota_releases / ota_deployments / upload state
    $pdo->exec("DELETE FROM ota_deployments");
    $pdo->exec("DELETE FROM ota_releases");
    $pdo->exec("DELETE FROM service_transactions WHERE machine_id IN (SELECT id FROM machines WHERE machine_code = '{$testMachineCode}')");
    $pdo->exec("DELETE FROM services WHERE machine_id IN (SELECT id FROM machines WHERE machine_code = '{$testMachineCode}')");
    $pdo->exec("DELETE FROM machines WHERE machine_code = '{$testMachineCode}'");

    if (!empty($origReleases)) {
        $insRel = $pdo->prepare(
            "INSERT INTO ota_releases (id, version, filename, filesize, changelog, is_latest, created_at)
             VALUES (:id, :version, :filename, :filesize, :changelog, :is_latest, :created_at)"
        );
        foreach ($origReleases as $r) {
            $insRel->execute([
                ':id'         => $r['id'],
                ':version'    => $r['version'],
                ':filename'   => $r['filename'],
                ':filesize'   => $r['filesize'],
                ':changelog'  => $r['changelog'],
                ':is_latest'  => $r['is_latest'],
                ':created_at' => $r['created_at'],
            ]);
        }
    }

    if (!empty($origDeployments)) {
        $insDep = $pdo->prepare(
            "INSERT INTO ota_deployments (id, release_id, target_type, target_id, status, created_at, updated_at)
             VALUES (:id, :release_id, :target_type, :target_id, :status, :created_at, :updated_at)"
        );
        foreach ($origDeployments as $d) {
            $insDep->execute([
                ':id'          => $d['id'],
                ':release_id'  => $d['release_id'],
                ':target_type' => $d['target_type'],
                ':target_id'   => $d['target_id'],
                ':status'      => $d['status'],
                ':created_at'  => $d['created_at'],
                ':updated_at'  => $d['updated_at'],
            ]);
        }
    }

    if (!$hadUpload350 && is_file($tempUpload350)) {
        @unlink($tempUpload350);
    }
    if (!$hadUpload360 && is_file($tempUpload360)) {
        @unlink($tempUpload360);
    }
}
