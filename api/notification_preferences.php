<?php
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../middleware/auth.php';
require_once __DIR__ . '/../models/Setting.php';
require_auth();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); echo json_encode(['success'=>false]); exit; }
try { csrf_verify(); } catch (Throwable $e) { http_response_code(403); echo json_encode(['success'=>false,'error'=>'Security token expired.']); exit; }
$ownerId = current_owner_id() ?: (int)($_SESSION['user_id'] ?? 0);
$key = (string)($_POST['key'] ?? '');
$value = (string)($_POST['value'] ?? '');
$allowed = ['inapp_notif_enabled','notif_sound_enabled','notif_sound_critical'];
if ($ownerId <= 0 || !in_array($key, $allowed, true) || !in_array($value, ['0','1'], true)) { http_response_code(400); echo json_encode(['success'=>false,'error'=>'Invalid preference.']); exit; }
(new Setting())->saveOwnerNotifications($ownerId, [$key => $value]);
echo json_encode(['success'=>true,'key'=>$key,'value'=>$value]);
