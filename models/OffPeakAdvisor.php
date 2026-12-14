<?php
/** Grounded off-peak detection and VendoAI recommendations for one owner machine. */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/AiAssistant.php';

class OffPeakAdvisor
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getInstance()->getConnection();
    }

    public function analyze(?int $ownerId, ?int $requestedMachineId = null, bool $refresh = false): array
    {
        $machine = $this->findMachine($ownerId, $requestedMachineId);
        if (!$machine) {
            return [
                'success' => true,
                'state' => 'no_machine',
                'message' => 'Connect or claim a machine to start measuring off-peak activity.',
                'machine' => null,
                'metrics' => null,
                'suggestions' => [],
                'insight_id' => 'no-machine',
            ];
        }

        $machineId = (int)$machine['id'];
        $services = $this->fetchServices($machineId);
        $hourlyRows = $this->fetchHourlyUsage($machineId);
        $recent = $this->fetchRecentUsage($machineId);
        $trend = $this->fetchWeeklyTrend($machineId);
        $metrics = $this->buildMetrics($machine, $services, $hourlyRows, $recent, $trend);
        $hashMetrics = $metrics;
        unset($hashMetrics['evaluated_at']);
        $contextHash = hash('sha256', json_encode([$machineId, $hashMetrics], JSON_UNESCAPED_SLASHES));
        $insightId = substr($contextHash, 0, 24);
        $sessionKey = 'off_peak_suggestions_' . (int)$ownerId . '_' . $machineId;

        if (!$refresh && isset($_SESSION[$sessionKey])
            && ($_SESSION[$sessionKey]['context_hash'] ?? '') === $contextHash
            && (time() - (int)($_SESSION[$sessionKey]['saved_at'] ?? 0)) < 1800) {
            $cached = $_SESSION[$sessionKey]['response'];
            $cached['metrics'] = $metrics;
            $cached['insight_id'] = $insightId;
            return $cached;
        }

        $response = [
            'success' => true,
            'state' => $metrics['state'],
            'message' => $this->stateMessage($metrics['state']),
            'machine' => [
                'id' => $machineId,
                'name' => (string)$machine['name'],
                'code' => (string)$machine['machine_code'],
                'online' => !empty($machine['last_seen']) && (time() - strtotime($machine['last_seen'])) <= 120,
                'maintenance_locked' => (bool)$machine['maintenance_locked'],
            ],
            'metrics' => $metrics,
            'suggestions' => [],
            'source' => 'grounded_telemetry',
            'insight_id' => $insightId,
            'generated_at' => date(DATE_ATOM),
        ];

        if (in_array($metrics['state'], ['off_peak', 'declining'], true)) {
            $apiKey = getenv('GEMINI_API_KEY') ?: ((defined('GEMINI_API_KEY') && GEMINI_API_KEY !== '') ? GEMINI_API_KEY : '');
            if ($apiKey !== '') {
                $response['suggestions'] = $this->generateSuggestions($machine, $services, $metrics, $apiKey);
                $response['source'] = empty($response['suggestions']) ? 'grounded_telemetry' : 'gemini';
            } else {
                $response['message'] = 'Off-peak activity detected. AI suggestions are unavailable because the Gemini API is not configured.';
                $response['ai_unavailable'] = true;
            }
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION[$sessionKey] = [
                'context_hash' => $contextHash,
                'saved_at' => time(),
                'response' => $response,
            ];
        }
        return $response;
    }

    private function findMachine(?int $ownerId, ?int $machineId): ?array
    {
        $ownerSql = '';
        $params = [':machine_id' => $machineId ?: 0];
        if ($ownerId !== null && $ownerId > 0) {
            $ownerSql = ' AND (m.owner_id = :owner_id OR m.id IN (
                SELECT m2.id FROM machines m2 JOIN product_keys pk
                  ON (pk.hardware_serial = m2.machine_code OR pk.hardware_serial = m2.machine_key)
                WHERE pk.owner_id = :owner_id2
            ))';
            $params[':owner_id'] = $ownerId;
            $params[':owner_id2'] = $ownerId;
        }
        if ($machineId && $machineId > 0) {
            $stmt = $this->pdo->prepare("SELECT m.id, m.name, m.machine_code, m.created_at, m.last_seen, m.maintenance_locked FROM machines m WHERE m.id = :machine_id{$ownerSql} LIMIT 1");
            $stmt->execute($params);
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        $ownerWhere = '';
        $listParams = [];
        if ($ownerId !== null && $ownerId > 0) {
            $ownerWhere = 'WHERE (m.owner_id = :owner_id OR m.id IN (
                SELECT m2.id FROM machines m2 JOIN product_keys pk
                  ON (pk.hardware_serial = m2.machine_code OR pk.hardware_serial = m2.machine_key)
                WHERE pk.owner_id = :owner_id2
            ))';
            $listParams = [':owner_id' => $ownerId, ':owner_id2' => $ownerId];
        }
        $stmt = $this->pdo->prepare("SELECT m.id, m.name, m.machine_code, m.created_at, m.last_seen, m.maintenance_locked FROM machines m {$ownerWhere} ORDER BY m.id ASC LIMIT 1");
        $stmt->execute($listParams);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function fetchServices(int $machineId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, service_key, name, coin_value, service_seconds, is_enabled
             FROM services WHERE machine_id = :machine_id ORDER BY service_key, id'
        );
        $stmt->execute([':machine_id' => $machineId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function fetchHourlyUsage(int $machineId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT DATE(st.created_at) AS usage_date, HOUR(st.created_at) AS usage_hour,
                    COUNT(*) AS transactions, COALESCE(SUM(st.amount), 0) AS revenue,
                    COALESCE(SUM(COALESCE(NULLIF(st.actual_runtime_seconds, 0), st.runtime_generated_seconds)), 0) AS runtime_seconds
             FROM service_transactions st
             WHERE st.machine_id = :machine_id AND st.status = 'completed'
               AND st.created_at >= DATE_SUB(NOW(), INTERVAL 56 DAY)
             GROUP BY DATE(st.created_at), HOUR(st.created_at)"
        );
        $stmt->execute([':machine_id' => $machineId]);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[$row['usage_date']][(int)$row['usage_hour']] = [
                'transactions' => (int)$row['transactions'],
                'revenue' => (float)$row['revenue'],
                'runtime_seconds' => (int)$row['runtime_seconds'],
            ];
        }
        return $map;
    }

    private function fetchRecentUsage(int $machineId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS transactions, COALESCE(SUM(st.amount), 0) AS revenue,
                    COALESCE(SUM(COALESCE(NULLIF(st.actual_runtime_seconds, 0), st.runtime_generated_seconds)), 0) AS runtime_seconds
             FROM service_transactions st
             WHERE st.machine_id = :machine_id AND st.status = 'completed'
               AND st.created_at >= DATE_SUB(NOW(), INTERVAL 2 HOUR)"
        );
        $stmt->execute([':machine_id' => $machineId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'transactions' => (int)($row['transactions'] ?? 0),
            'revenue' => (float)($row['revenue'] ?? 0),
            'runtime_seconds' => (int)($row['runtime_seconds'] ?? 0),
        ];
    }

    private function fetchWeeklyTrend(int $machineId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN st.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN st.amount ELSE 0 END), 0) AS recent_revenue,
                COALESCE(SUM(CASE WHEN st.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END), 0) AS recent_transactions,
                COALESCE(SUM(CASE WHEN st.created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY) AND st.created_at < DATE_SUB(NOW(), INTERVAL 7 DAY) THEN st.amount ELSE 0 END), 0) AS previous_revenue,
                COALESCE(SUM(CASE WHEN st.created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY) AND st.created_at < DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END), 0) AS previous_transactions,
                COALESCE(SUM(CASE WHEN st.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN COALESCE(NULLIF(st.actual_runtime_seconds, 0), st.runtime_generated_seconds) ELSE 0 END), 0) AS recent_runtime_seconds,
                COALESCE(SUM(CASE WHEN st.created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY) AND st.created_at < DATE_SUB(NOW(), INTERVAL 7 DAY) THEN COALESCE(NULLIF(st.actual_runtime_seconds, 0), st.runtime_generated_seconds) ELSE 0 END), 0) AS previous_runtime_seconds
             FROM service_transactions st
             WHERE st.machine_id = :machine_id AND st.status = 'completed'
               AND st.created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)"
        );
        $stmt->execute([':machine_id' => $machineId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function buildMetrics(array $machine, array $services, array $hours, array $recent, array $trend): array
    {
        $now = new DateTimeImmutable('now');
        $today = $now->format('Y-m-d');
        $currentHour = (int)$now->format('G');
        $windowHours = [$currentHour, ($currentHour + 23) % 24];
        $baseline = ['transactions' => 0, 'revenue' => 0.0, 'runtime_seconds' => 0];
        $samples = 0;
        $machineCreated = new DateTimeImmutable($machine['created_at']);

        for ($daysAgo = 1; $daysAgo <= 56; $daysAgo++) {
            $day = $now->modify('-' . $daysAgo . ' days');
            if ($day < $machineCreated || (int)$day->format('w') !== (int)$now->format('w')) continue;
            $date = $day->format('Y-m-d');
            $samples++;
            foreach ($windowHours as $hour) {
                $cell = $hours[$date][$hour] ?? null;
                if (!$cell) continue;
                $baseline['transactions'] += $cell['transactions'];
                $baseline['revenue'] += $cell['revenue'];
                $baseline['runtime_seconds'] += $cell['runtime_seconds'];
            }
        }
        if ($samples > 0) {
            foreach ($baseline as $key => $value) $baseline[$key] = $value / $samples;
        }

        $recentIndex = $baseline['transactions'] > 0
            ? round($recent['transactions'] / $baseline['transactions'], 2)
            : null;
        $previousRevenue = (float)($trend['previous_revenue'] ?? 0);
        $recentRevenue = (float)($trend['recent_revenue'] ?? 0);
        $weeklyChange = $previousRevenue > 0
            ? round((($recentRevenue - $previousRevenue) / $previousRevenue) * 100, 1)
            : null;

        if ($samples < 3) {
            $state = 'learning';
        } elseif ($previousRevenue > 0 && $weeklyChange <= -25) {
            $state = 'declining';
        } elseif ($baseline['transactions'] >= 0.5 && $recent['transactions'] <= ($baseline['transactions'] * 0.5)) {
            $state = 'off_peak';
        } elseif ($baseline['transactions'] >= 0.5 && $recent['transactions'] >= ($baseline['transactions'] * 1.25)) {
            $state = 'busy';
        } else {
            $state = 'steady';
        }

        $serviceConfig = array_map(static fn(array $service): array => [
            'name' => (string)$service['name'],
            'service_key' => (string)$service['service_key'],
            'enabled' => (bool)$service['is_enabled'],
            'coin_value' => (float)$service['coin_value'],
            'service_seconds' => (int)$service['service_seconds'],
        ], $services);

        return [
            'state' => $state,
            'window_minutes' => 120,
            'window_transactions' => $recent['transactions'],
            'window_revenue' => round($recent['revenue'], 2),
            'window_runtime_seconds' => $recent['runtime_seconds'],
            'comparable_window_average_transactions' => round($baseline['transactions'], 2),
            'comparable_window_average_revenue' => round($baseline['revenue'], 2),
            'comparable_window_average_runtime_seconds' => (int)round($baseline['runtime_seconds']),
            'activity_vs_baseline' => $recentIndex,
            'comparable_days' => $samples,
            'last_7_days_revenue' => round($recentRevenue, 2),
            'previous_7_days_revenue' => round($previousRevenue, 2),
            'last_7_days_transactions' => (int)($trend['recent_transactions'] ?? 0),
            'previous_7_days_transactions' => (int)($trend['previous_transactions'] ?? 0),
            'last_7_days_runtime_seconds' => (int)($trend['recent_runtime_seconds'] ?? 0),
            'previous_7_days_runtime_seconds' => (int)($trend['previous_runtime_seconds'] ?? 0),
            'weekly_revenue_change_percent' => $weeklyChange,
            'services' => $serviceConfig,
            'evaluated_at' => $now->format(DATE_ATOM),
        ];
    }

    private function stateMessage(string $state): string
    {
        return match ($state) {
            'learning' => 'Collecting comparable usage history before labeling this period.',
            'off_peak' => 'Current activity is below the machine’s comparable historical window.',
            'declining' => 'Revenue is lower than the previous seven-day period.',
            'busy' => 'Current activity is above the usual comparable window.',
            default => 'Activity is close to this machine’s recent baseline.',
        };
    }

    private function generateSuggestions(array $machine, array $services, array $metrics, string $apiKey): array
    {
        $machineId = (int)$machine['id'];
        $availableActions = [
            'sales_analytics' => BASE_URL . '/dashboard/sales.php?switch_machine=' . $machineId,
            'machine_settings' => BASE_URL . '/dashboard/machines.php?switch_machine=' . $machineId . '#unifiedHardwareForm',
            'service_reminders' => BASE_URL . '/dashboard/maintenance.php?switch_machine=' . $machineId,
        ];
        $prompt = "You are VendoAI, generating owner-specific off-peak promotion ideas from verified machine telemetry. Return only valid JSON with this shape: {\"suggestions\":[{\"title\":string,\"concept\":string,\"grounding\":string,\"actions\":[{\"label\":string,\"action_key\":string}]}]}. Generate up to 3 useful ideas, not boilerplate. Do not reuse templates or invent sales, prices, discounts, schedules, features, or outcomes. Use only the supplied context. Give owner steps grounded in observed usage and configured services. Do not claim a promotion has been activated; the available system only supports reviewing analytics, machine settings, and service reminders. Each action_key must be one of: sales_analytics, machine_settings, service_reminders. No URLs, markdown, or extra keys.\n\nVerified context:\n" . json_encode([
            'machine' => [
                'id' => $machineId,
                'name' => $machine['name'],
                'code' => $machine['machine_code'],
                'online' => !empty($machine['last_seen']) && (time() - strtotime($machine['last_seen'])) <= 120,
                'maintenance_locked' => (bool)$machine['maintenance_locked'],
            ],
            'off_peak_metrics' => $metrics,
            'configured_services' => $services,
            'available_system_actions' => array_keys($availableActions),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $result = (new AiAssistant())->queryGeminiCustomPrompt($prompt, $apiKey);
        if (empty($result['text'])) return [];
        $text = trim($result['text']);
        $text = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text);
        $parsed = json_decode($text, true);
        if (!is_array($parsed) || !is_array($parsed['suggestions'] ?? null)) return [];

        $suggestions = [];
        foreach (array_slice($parsed['suggestions'], 0, 3) as $suggestion) {
            if (!is_array($suggestion)) continue;
            $title = trim((string)($suggestion['title'] ?? ''));
            $concept = trim((string)($suggestion['concept'] ?? ''));
            $grounding = trim((string)($suggestion['grounding'] ?? ''));
            if ($title === '' || $concept === '') continue;
            $actions = [];
            foreach (array_slice((array)($suggestion['actions'] ?? []), 0, 2) as $action) {
                $key = (string)($action['action_key'] ?? '');
                if (!isset($availableActions[$key])) continue;
                $label = trim((string)($action['label'] ?? 'Open related VendoLink data'));
                $actions[] = ['label' => mb_substr($label, 0, 64), 'href' => $availableActions[$key]];
            }
            $suggestions[] = [
                'title' => mb_substr($title, 0, 100),
                'concept' => mb_substr($concept, 0, 500),
                'grounding' => mb_substr($grounding, 0, 400),
                'actions' => $actions,
            ];
        }
        return $suggestions;
    }
}
