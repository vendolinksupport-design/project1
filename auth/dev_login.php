<?php
/**
 * ============================================================
 * VendoLink — Localhost Developer Instant Login Bypass
 * ============================================================
 *
 * STRICTLY restricted to local development / localhost.
 * Allows 1-click testing bypass into Owner or Admin accounts
 * without manual password entry during local development.
 *
 * @package VendoLink
 * @version 1.0
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../middleware/auth.php';

// Strict security check: Localhost ONLY (never accessible online / on production)
if (!is_local_dev_request()) {
    http_response_code(403);
    die('Forbidden: Dev login is strictly restricted to local development environments.');
}

if (session_status() === PHP_SESSION_NONE) {
    session_name(SESSION_NAME);
    session_start();
}

/**
 * Resolve an active local dev user for the given role, auto-creating a
 * verified local dev account if none is seeded yet.
 */
function resolve_or_seed_local_dev_user(PDO $db, string $requestedRole): array
{
    $roleProfiles = [
        'administrator' => [
            'username'  => 'admin',
            'email'     => 'admin@vendolink.local',
            'full_name' => 'System Administrator',
            'role'      => 'administrator',
            'password'  => 'Password123!',
        ],
        'owner' => [
            'username'  => 'test_owner',
            'email'     => 'test_owner@vendolink.local',
            'full_name' => 'Test Owner',
            'role'      => 'owner',
            'password'  => 'Password123!',
        ],
    ];

    $targetRole = ($requestedRole === 'admin' || $requestedRole === 'administrator')
        ? 'administrator'
        : 'owner';
    $profile = $roleProfiles[$targetRole];

    $stmt = $db->prepare(
        'SELECT * FROM users WHERE role = :role AND status = "active" ORDER BY (username = :pref) DESC, id ASC LIMIT 1'
    );
    $stmt->execute([':role' => $targetRole, ':pref' => $profile['username']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user) {
        return $user;
    }

    // Activate matching local test account if it already exists in an inactive state
    $stmtExisting = $db->prepare('SELECT * FROM users WHERE username = :u AND role = :role LIMIT 1');
    $stmtExisting->execute([':u' => $profile['username'], ':role' => $targetRole]);
    $existing = $stmtExisting->fetch(PDO::FETCH_ASSOC);
    if ($existing) {
        $db->prepare(
            'UPDATE users SET status = "active", email_verified = 1, login_attempts = 0, locked_until = NULL, updated_at = NOW() WHERE id = :id'
        )->execute([':id' => (int)$existing['id']]);
        $refetch = $db->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $refetch->execute([':id' => (int)$existing['id']]);
        return $refetch->fetch(PDO::FETCH_ASSOC);
    }

    $username = $profile['username'];
    $email    = $profile['email'];
    $chk = $db->prepare('SELECT id FROM users WHERE username = :u OR email = :e LIMIT 1');
    $chk->execute([':u' => $username, ':e' => $email]);
    if ($chk->fetch()) {
        $suffix = substr(bin2hex(random_bytes(3)), 0, 6);
        $username = $profile['username'] . '_' . $suffix;
        $email    = $username . '@vendolink.local';
    }

    $hash = password_hash($profile['password'], PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
    $ins = $db->prepare(
        'INSERT INTO users (username, email, password, full_name, role, status, email_verified, created_at, updated_at)
         VALUES (:u, :e, :p, :f, :r, "active", 1, NOW(), NOW())'
    );
    $ins->execute([
        ':u' => $username,
        ':e' => $email,
        ':p' => $hash,
        ':f' => $profile['full_name'],
        ':r' => $targetRole,
    ]);

    $refetch = $db->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
    $refetch->execute([':id' => (int)$db->lastInsertId()]);
    return $refetch->fetch(PDO::FETCH_ASSOC);
}

/**
 * Provision a virtual ghost test machine for local dev owner accounts
 * so local dashboards work without physical hardware or production data.
 * Guarded strictly by is_local_dev_request() and APP_ENV === 'development'.
 */
function ensure_local_ghost_machine(PDO $db, int $ownerId): void
{
    if (!is_local_dev_request() || !defined('APP_ENV') || APP_ENV !== 'development' || $ownerId <= 0) {
        return;
    }

    $ownTx = !$db->inTransaction();
    if ($ownTx) {
        $db->beginTransaction();
    }

    try {
        $stmtGhost = $db->prepare(
            'SELECT id, owner_id FROM machines WHERE machine_key = :k OR machine_code = :c LIMIT 1 FOR UPDATE'
        );
        $stmtGhost->execute([':k' => 'ghost_local_01', ':c' => 'GHOST-01']);
        $ghost = $stmtGhost->fetch(PDO::FETCH_ASSOC);

        $stmtCount = $db->prepare('SELECT COUNT(*) FROM machines WHERE owner_id = :oid');
        $stmtCount->execute([':oid' => $ownerId]);
        $ownedCount = (int)$stmtCount->fetchColumn();

        $ghostId = 0;

        if ($ghost) {
            if ((int)$ghost['owner_id'] === $ownerId) {
                $ghostId = (int)$ghost['id'];
                $db->prepare(
                    'UPDATE machines SET status = "online", last_seen = NOW(), updated_at = NOW() WHERE id = :id'
                )->execute([':id' => $ghostId]);
            } elseif (empty($ghost['owner_id']) && $ownedCount === 0) {
                $ghostId = (int)$ghost['id'];
                $db->prepare(
                    'UPDATE machines SET owner_id = :oid, registration_status = "claimed", status = "online", last_seen = NOW(), updated_at = NOW() WHERE id = :id'
                )->execute([':oid' => $ownerId, ':id' => $ghostId]);
            }
        } elseif ($ownedCount === 0) {
            $insM = $db->prepare(
                'INSERT INTO machines (
                    owner_id, name, machine_code, machine_key, device_mac, api_token,
                    status, registration_status, ip_address, firmware_version, location,
                    last_seen, created_at, updated_at
                ) VALUES (
                    :oid, :name, :code, :mkey, NULL, :token,
                    "online", "claimed", "127.0.0.1", "3.0.0-dev", "Local Dev Sandbox",
                    NOW(), NOW(), NOW()
                )'
            );
            $insM->execute([
                ':oid'   => $ownerId,
                ':name'  => 'Ghost Test Machine',
                ':code'  => 'GHOST-01',
                ':mkey'  => 'ghost_local_01',
                ':token' => 'vl_dev_ghost_' . bin2hex(random_bytes(8)),
            ]);
            $ghostId = (int)$db->lastInsertId();
        }

        if ($ghostId > 0) {
            $svcCheck = $db->prepare('SELECT COUNT(*) FROM services WHERE machine_id = :mid');
            $svcCheck->execute([':mid' => $ghostId]);
            if ((int)$svcCheck->fetchColumn() === 0) {
                $insSvc = $db->prepare(
                    'INSERT INTO services (
                        machine_id, service_key, type, name, icon,
                        is_enabled, enabled, coin_value, service_seconds, seconds_per_coin, output_channel
                    ) VALUES
                        (?, "water", "water", "Water Service", "water", 1, 1, 5.00, 120, 120, "gpio_25"),
                        (?, "soap",  "soap",  "Soap Service",  "soap",  1, 1, 5.00, 60,  60,  "gpio_33")'
                );
                $insSvc->execute([$ghostId, $ghostId]);
            }
        }

        if ($ownTx && $db->inTransaction()) {
            $db->commit();
        }
    } catch (Throwable $e) {
        if ($ownTx && $db->inTransaction()) {
            $db->rollBack();
        }
        error_log('[VendoLink][DevLogin] Ghost machine setup skipped: ' . $e->getMessage());
    }
}

$role = strtolower(trim($_GET['as'] ?? 'owner'));
$db = Database::getInstance()->getConnection();
$user = resolve_or_seed_local_dev_user($db, $role);

if ($user['role'] === 'owner') {
    ensure_local_ghost_machine($db, (int)$user['id']);
}

// Log in via session
populate_session($user);
log_activity('DEV_AUTO_LOGIN', "Local developer instant login as {$user['username']} ({$user['role']}).", (int)$user['id']);

flash('success', "Logged in automatically as <strong>" . htmlspecialchars($user['username']) . "</strong> (" . ucfirst($user['role']) . ").");

if ($user['role'] === 'administrator') {
    redirect('admin/dashboard/index.php');
} else {
    redirect('dashboard/index.php');
}
