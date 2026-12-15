<?php

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../models/Maintenance.php';

class MaintenanceController
{
    public function handle(): void
    {
        csrf_verify();
        $action = $_POST['action'] ?? '';
        $maintenance = new Maintenance();
        $ownerId = current_owner_id();

        try {
            if ($action === 'add') {
                $this->add($maintenance);
                flash('success', 'Maintenance reminder created.');
            } elseif ($action === 'edit') {
                $itemId = filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT);
                if (!$itemId) throw new InvalidArgumentException('Maintenance item not found.');
                $this->edit($maintenance, $itemId);
                flash('success', 'Maintenance reminder updated.');
            } elseif ($action === 'delete') {
                $itemId = filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT);
                if (!$itemId) throw new InvalidArgumentException('Maintenance item not found.');
                $maintenance->delete($itemId, $ownerId);
                flash('success', 'Maintenance reminder deleted.');
            } elseif ($action === 'toggle') {
                $itemId = filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT);
                if (!$itemId) throw new InvalidArgumentException('Maintenance item not found.');
                $maintenance->setEnabled($itemId, ($_POST['enabled'] ?? '') === '1', $ownerId);
                flash('success', 'Maintenance reminder updated.');
            } elseif ($action === 'complete') {
                $itemId = filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT);
                if (!$itemId) throw new InvalidArgumentException('Maintenance item not found.');
                $maintenance->complete($itemId, current_user()['id'] ?? null, trim($_POST['notes'] ?? ''), $ownerId);
                flash('success', 'Maintenance completed and reminder reset. Machine operation resumed.');
            } elseif ($action === 'simulate_due') {
                if (!is_local_dev_request()) {
                    http_response_code(403);
                    echo '403 Forbidden — Simulate Due is available on localhost only.';
                    exit;
                }
                $itemId = filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT);
                if (!$itemId) throw new InvalidArgumentException('Maintenance item not found.');
                $maintenance->simulateDue($itemId, $ownerId);
                flash('warning', 'Simulated due state applied (local test). The machine is now locked until marked completed.');
            } else {
                throw new InvalidArgumentException('Invalid maintenance action.');
            }
            log_activity('MAINTENANCE_UPDATED', 'Updated a machine maintenance reminder.');
        } catch (InvalidArgumentException $e) {
            flash('danger', $e->getMessage());
        } catch (Throwable $e) {
            error_log('[VendoLink][Maintenance] ' . $e->getMessage());
            flash('danger', 'Could not save the maintenance change.');
        }
        $pageParam = filter_input(INPUT_POST, 'page', FILTER_VALIDATE_INT);
        $redirectUrl = 'dashboard/maintenance.php';
        if ($action !== 'add' && $pageParam && $pageParam > 1) {
            $redirectUrl .= '?page=' . $pageParam;
        }
        redirect($redirectUrl);
    }

    /**
     * Validate reminder fields and resolve last_completed_at from optional due_date override.
     *
     * @return array<string, mixed>
     */
    private function extractValidatedPayload(): array
    {
        $name = trim($_POST['name'] ?? '');
        $type = $_POST['reminder_type'] ?? '';
        $date = trim($_POST['last_completed_date'] ?? '');
        if ($date === '') {
            $date = date('Y-m-d');
        }
        $dueDateInput   = trim($_POST['due_date'] ?? '');
        $serviceId      = filter_var($_POST['service_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $calendarValue  = filter_var($_POST['calendar_interval_value'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $calendarUnit   = $_POST['calendar_interval_unit'] ?? null;
        $runtimeMinutes = filter_var($_POST['runtime_interval_minutes'] ?? null, FILTER_VALIDATE_INT) ?: null;

        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            throw new InvalidArgumentException('Enter a maintenance name from 2 to 120 characters.');
        }
        if (!in_array($type, ['calendar', 'runtime', 'both'], true)) {
            throw new InvalidArgumentException('Choose a valid reminder type.');
        }

        $hasCalendar = in_array($type, ['calendar', 'both'], true);
        $hasRuntime  = in_array($type, ['runtime', 'both'], true);

        if ($hasCalendar && (!$calendarValue || $calendarValue < 1 || !in_array($calendarUnit, ['days', 'weeks', 'months', 'years'], true))) {
            throw new InvalidArgumentException('Set a valid calendar interval (at least 1).');
        }
        if ($hasRuntime && (!$runtimeMinutes || $runtimeMinutes < 1)) {
            throw new InvalidArgumentException('Set a runtime interval in minutes (at least 1).');
        }

        if ($hasCalendar && $dueDateInput !== '') {
            $dueObj = DateTime::createFromFormat('Y-m-d', $dueDateInput);
            if (!$dueObj || $dueObj->format('Y-m-d') !== $dueDateInput) {
                throw new InvalidArgumentException('Choose a valid due date.');
            }
            $lastDate = (clone $dueObj)->modify("-{$calendarValue} {$calendarUnit}");
        } else {
            $lastDate = DateTime::createFromFormat('Y-m-d', $date);
            if (!$lastDate || $lastDate->format('Y-m-d') !== $date) {
                throw new InvalidArgumentException('Choose a valid last maintenance date.');
            }
        }

        return [
            'name'                     => $name,
            'type'                     => $type,
            'service_id'               => $serviceId,
            'disable_machine_when_due' => isset($_POST['disable_machine_when_due']) ? 1 : 0,
            'last_completed'           => $lastDate->format('Y-m-d 00:00:00'),
            'calendar_value'           => $hasCalendar ? $calendarValue : null,
            'calendar_unit'            => $hasCalendar ? $calendarUnit : null,
            'runtime_interval'         => $hasRuntime ? $runtimeMinutes * 60 : null,
        ];
    }

    private function add(Maintenance $maintenance): void
    {
        $payload = $this->extractValidatedPayload();
        $ownerId = current_owner_id();
        $machineId = filter_var($_POST['machine_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;

        if ($machineId <= 0 && !empty($payload['service_id'])) {
            $machineId = (int) (Database::getInstance()->query(
                'SELECT machine_id FROM services WHERE id = :id LIMIT 1',
                [':id' => (int) $payload['service_id']]
            )->fetchColumn() ?: 0);
        }
        if ($machineId <= 0) {
            $machineId = (int) (current_selected_machine_id($ownerId) ?? 0);
        }

        // Enforce maximum 50 active reminders per machine
        $activeCount = $maintenance->countActive($ownerId);
        if ($activeCount >= Maintenance::MAX_ACTIVE_REMINDERS) {
            throw new InvalidArgumentException(
                'Maximum active reminder limit reached (' . Maintenance::MAX_ACTIVE_REMINDERS . ' active reminders per machine). Please delete or disable an existing reminder before adding a new one.'
            );
        }

        $payload['machine_id'] = $machineId;
        $payload['enabled'] = isset($_POST['is_enabled']) ? (int)!empty($_POST['is_enabled']) : 1;

        $maintenance->add($payload, $ownerId);
    }

    private function edit(Maintenance $maintenance, int $itemId): void
    {
        $payload = $this->extractValidatedPayload();
        $payload['enabled'] = isset($_POST['is_enabled']) ? 1 : 0;

        $maintenance->edit($itemId, $payload, current_owner_id());
    }
}
