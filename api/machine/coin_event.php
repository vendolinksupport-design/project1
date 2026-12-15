<?php
/**
 * ============================================================
 * VendoLink — Real-Time ESP32 Coin Insertion Event Endpoint
 * ============================================================
 *
 * Receives immediate coin-drop telemetry from the ESP32 controller
 * when a customer inserts coins into the 12V coin acceptor.
 * Updates live_credit and coin_event_seq without double-counting
 * completed sales revenue before service selection/completion.
 *
 * @package VendoLink IoT
 * @version 1.0
 */

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../models/Machine.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed. Only POST requests accepted.']);
    exit;
}

$rawInput = file_get_contents('php://input');
$data     = json_decode($rawInput, true);
if (!is_array($data)) {
    $data = $_POST;
}

$machineKey    = trim((string)($data['machine_key'] ?? ''));
$amount        = filter_var($data['amount'] ?? 0, FILTER_VALIDATE_FLOAT);
$currentCredit = filter_var($data['current_credit'] ?? ($data['live_credit'] ?? null), FILTER_VALIDATE_FLOAT);

$headers     = function_exists('getallheaders') ? getallheaders() : [];
$headerToken = $headers['X-Machine-Token'] ?? $headers['x-machine-token'] ?? '';
$token       = !empty($headerToken) ? trim($headerToken) : trim((string)($data['api_token'] ?? ''));

if ($machineKey === '' || $amount === false || $amount <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Valid machine_key and positive coin amount are required.']);
    exit;
}

$machineModel = new Machine();
$machine      = $machineModel->findByKey($machineKey);
if (!$machine) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => "Machine identity '{$machineKey}' not found."]);
    exit;
}

if (empty($token) || !$machineModel->verifyApiToken($machineKey, $token)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Invalid or missing machine authentication token.']);
    exit;
}

try {
    $creditValue = ($currentCredit !== false && $currentCredit >= 0) ? (float)$currentCredit : null;
    $result = $machineModel->recordCoinInsertion($machineKey, (float)$amount, $creditValue);

    http_response_code(200);
    echo json_encode($result, JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('[VendoLink][CoinEvent] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to record live coin insertion event.']);
}
