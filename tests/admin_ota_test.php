<?php
/**
 * ============================================================
 * VendoLink — Admin OTA Wireless Firmware Center Verification Test
 * ============================================================
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/AdminDashboard.php';

echo "=== STARTING ADMIN OTA FIRMWARE CENTER TESTS ===\n\n";

$dashboardModel = new AdminDashboard();

// 1. Fetch all OTA releases
echo "1. Testing getOtaReleases()...\n";
$releases = $dashboardModel->getOtaReleases();
if (!is_array($releases)) {
    throw new RuntimeException("getOtaReleases() failed to return an array!");
}
echo "✅ Retrieved " . count($releases) . " firmware release build(s).\n\n";

// 2. Test createOtaRelease
echo "2. Testing createOtaRelease()...\n";
$db = Database::getInstance();
$origLatestIds = $db->query("SELECT id FROM ota_releases WHERE is_latest = 1")->fetchAll(PDO::FETCH_COLUMN);
$db->query("DELETE FROM ota_releases WHERE version = 'v2.3.0-test'");
$testVer = 'v2.3.0-test';
$createSuccess = $dashboardModel->createOtaRelease($testVer, 'vendolink_esp32_v2.3.0_test.bin', 1070000, 'Test release');
if (!$createSuccess) {
    throw new RuntimeException("createOtaRelease() failed!");
}

// 3. Test deleteOtaRelease
echo "3. Testing deleteOtaRelease()...\n";
$db = Database::getInstance();
$newTestRel = $db->query("SELECT id FROM ota_releases WHERE version = 'v2.3.0-test'")->fetch();
if ($newTestRel) {
    $delOk = $dashboardModel->deleteOtaRelease((int)$newTestRel['id']);
    if (!$delOk) {
        throw new RuntimeException("deleteOtaRelease() failed!");
    }
    echo "✅ deleteOtaRelease() successfully deleted release #{$newTestRel['id']}.\n\n";
} else {
    // Clean up fallback
    $db->query("DELETE FROM ota_releases WHERE version = 'v2.3.0-test'");
}
if (!empty($origLatestIds)) {
    $db->query("UPDATE ota_releases SET is_latest = 0");
    $inIds = implode(',', array_map('intval', $origLatestIds));
    $db->query("UPDATE ota_releases SET is_latest = 1 WHERE id IN ({$inIds})");
}

// 4. Verify compiled presentation & base firmware artifacts exist
echo "4. Verifying ESP32 base (v3.5.0) & presentation demo (v3.6.0) binaries...\n";
$binArtifacts = [
    'v3.5.0 base' => ROOT_PATH . '/esp32/build/v3.5.0/via_ota/vendolink_esp32_v3.5.0.bin',
    'v3.6.0 demo' => ROOT_PATH . '/esp32/test/v3.6.0/vendolink_esp32_presentation_v3.6.0.bin',
];
foreach ($binArtifacts as $label => $binPath) {
    if (!is_file($binPath)) {
        throw new RuntimeException("Missing {$label} firmware binary at: {$binPath}");
    }
    $size = filesize($binPath);
    if ($size < 500000 || $size > 4194304) {
        throw new RuntimeException("Invalid binary size for {$label}: {$size} bytes");
    }
    $magic = ord(file_get_contents($binPath, false, null, 0, 1));
    if ($magic !== 0xE9) {
        throw new RuntimeException(sprintf("Invalid ESP32 image magic byte for %s: 0x%02X", $label, $magic));
    }
    echo "[PASS] Verified {$label} binary (" . number_format($size) . " bytes, magic 0xE9).\n";
}

echo "\nALL ADMIN OTA FIRMWARE CENTER TESTS PASSED 100% SUCCESSFULLY!\n";
