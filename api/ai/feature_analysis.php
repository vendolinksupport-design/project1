<?php
/**
 * ============================================================
 * VendoLink — VendoAI Feature Analysis API Endpoint
 * ============================================================
 *
 * Protected AJAX route.
 * Receives feature key ('sales', 'maintenance', 'refill'),
 * queries AiAssistant model (securely querying Google Gemini or
 * deterministic grounded telemetry), and returns structured JSON.
 *
 * @package VendoLink
 * @version 3.0
 */

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
}

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../models/AiAssistant.php';
require_once __DIR__ . '/../../models/OffPeakAdvisor.php';

// Must be logged in
require_role([ROLE_ADMIN, ROLE_OWNER]);

$inputRaw = file_get_contents('php://input');
$data = json_decode($inputRaw, true) ?? [];
$feature = trim($_POST['feature'] ?? $data['feature'] ?? $_GET['feature'] ?? 'refill');

if (!in_array($feature, ['sales', 'maintenance', 'refill', 'off_peak'], true)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid VendoAI feature.'
    ]);
    exit;
}

$ownerId = current_owner_id();
$action = trim($_POST['action'] ?? $_GET['action'] ?? 'load');
if ($feature === 'off_peak') {
    if ($action === 'refresh') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Use POST to regenerate suggestions.']);
            exit;
        }
        csrf_verify();
    }
    $requestedMachineId = filter_var($_POST['machine_id'] ?? $_GET['machine_id'] ?? null, FILTER_VALIDATE_INT) ?: current_selected_machine_id($ownerId);
    try {
        $response = (new OffPeakAdvisor())->analyze($ownerId, $requestedMachineId, $action === 'refresh');
    } catch (Throwable $e) {
        error_log('[VendoLink][OffPeak] ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Off-peak data is temporarily unavailable. Please refresh and try again.']);
        exit;
    }
    echo json_encode($response, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$ai = new AiAssistant();
$response = $ai->getFeatureAnalysis($feature, $ownerId);

echo json_encode($response);
