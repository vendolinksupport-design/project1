<?php
/**
 * ============================================================
 * VendoLink — Dashboard Stat Cards & Management Overview
 * ============================================================
 *
 * Layout (Canva wireframe):
 * 1. Maintenance Status          — full width
 * 2. Top KPI Summary             — 4 equal columns
 * 3. Today's Sales Overview      — full width
 * 4. Service Performance         — 2 equal columns
 *    + Machine & Controller Status
 * 5. Recent Transactions         — full width
 * 6. Recent System & Business Activity — full width
 *
 * @package VendoLink
 * @version 1.1
 */
?>

<?php
// Dynamic machine profile and service metadata
$activeMachType = $machineInfo['machine_type'] ?? 'carwash';
$allMachineMetrics = $allMachineMetrics ?? [];

// Dynamic Service 1 metadata (Relay 1 / water key)
$s1RawName = $waterService['name'] ?? 'Water Service';
$s1Title   = preg_replace('/\s+Service$/i', '', $s1RawName);
$s1Icon    = 'bi-droplet-fill';
if ($activeMachType === 'air_blower' || stripos($s1Title, 'Air') !== false) {
    $s1Icon = 'bi-speedometer2';
}

// Dynamic Service 2 metadata (Relay 2 / soap key)
$s2RawName = $soapService['name'] ?? 'Soap Service';
$s2Title   = preg_replace('/\s+Service$/i', '', $s2RawName);
$s2Icon    = 'bi-stars';
if ($activeMachType === 'air_blower' || stripos($s2Title, 'Blower') !== false) {
    $s2Icon = 'bi-wind';
}
?>

<!-- ============================================================
     0. Low Tank Alert Banners (Water / Soap Floaters)
     ============================================================ -->
<div id="dashboardTankAlerts">
<?php
if (!empty($machineInfo) && $activeMachType === 'carwash') {
    $machineAlerts = (new Machine())->getMachineAlerts($machineInfo, $maintItems ?? []);
    foreach ($machineAlerts as $alert):
        if (strpos($alert['title'], 'Tank') !== false):
?>
<div class="alert alert-warning border-warning bg-warning bg-opacity-10 text-warning d-flex align-items-center justify-content-between p-3 mb-4 rounded-3" style="border: 1px solid rgba(245, 158, 11, 0.3);">
    <div class="d-flex align-items-center">
        <i class="bi <?= e($alert['icon']) ?> fs-3 me-3"></i>
        <div>
            <strong class="d-block text-warning mb-0 fs-6"><?= e($alert['title']) ?></strong>
            <span class="small text-light"><?= e($alert['message']) ?></span>
        </div>
    </div>
    <a href="<?= BASE_URL ?>/dashboard/machines.php" class="btn btn-sm btn-warning fw-bold text-dark ms-3">
        <i class="bi bi-gear-fill me-1"></i>Check Hardware
    </a>
</div>

<?php
        endif;
    endforeach;
}
?>
</div>

<!-- ============================================================
     1. Maintenance — Compact Status Card
     ============================================================ -->
<?php
$dueItems = [];
foreach ($maintItems as $mItem) {
    if (in_array($mItem['status'], ['soon', 'due', 'overdue'], true)) {
        $dueItems[] = $mItem;
    }
}
$hasDue = !empty($dueItems);
$dueCount = count($dueItems);
$totalMaintCount = count($maintItems);
?>
<div class="report-section-card mb-4 p-3" id="dashboardMaintBanner">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-3">
            <div id="dashMaintIconWrap" class="stat-card-icon rounded-circle d-flex align-items-center justify-content-center"
                 style="width: 42px; height: 42px; background: <?= $hasDue ? 'rgba(234, 179, 8, 0.15)' : 'rgba(34, 197, 94, 0.15)' ?>; color: <?= $hasDue ? '#eab308' : '#22c55e' ?>;">
                <i id="dashMaintIcon" class="bi <?= $hasDue ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill' ?> fs-5"></i>
            </div>
            <div>
                <div class="d-flex align-items-center gap-2">
                    <h6 id="dashMaintHeading" class="mb-0 fw-bold <?= $hasDue ? 'text-warning' : 'text-success' ?>">
                        <?= $hasDue ? 'Maintenance due' : 'No maintenance due' ?>
                    </h6>
                    <span id="dashMaintBadge" class="badge <?= $hasDue ? 'bg-warning-subtle text-warning border border-warning' : 'bg-success-subtle text-success border border-success' ?>" style="font-size: 0.72rem;">
                        <?= $hasDue ? ($dueCount . ' pending reminder' . ($dueCount === 1 ? '' : 's')) : ($totalMaintCount . ' active reminder' . ($totalMaintCount === 1 ? '' : 's')) ?>
                    </span>
                </div>
                <div id="dashMaintSubtext" class="text-muted small mt-0.5">
                    <?php if ($hasDue): ?>
                        <?= implode(', ', array_map(fn($it) => e($it['name']), array_slice($dueItems, 0, 3))) ?><?= count($dueItems) > 3 ? '...' : '' ?>
                    <?php else: ?>
                        All equipment servicing is up to date.
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div>
            <a id="dashMaintBtn" href="<?= BASE_URL ?>/dashboard/maintenance.php" class="btn btn-sm <?= $hasDue ? 'btn-warning text-dark fw-semibold' : 'btn-outline-primary' ?>">
                <i class="bi bi-wrench-adjustable me-1"></i><?= term('view_maintenance', 'View Maintenance') ?>
            </a>
        </div>
    </div>
</div>

<!-- ============================================================
     2. Top KPI Summary Cards (4 Interactive Button Cards Directing to Specific Panels)
     ============================================================ -->
<div class="row g-2 g-md-3 mb-4">

    <!-- Card 1 — Today's Revenue -->
    <div class="col-6 col-xl-3">
        <a href="<?= BASE_URL ?>/dashboard/sales.php?date_from=<?= $today ?>&date_to=<?= $today ?>" class="admin-stat-card text-decoration-none" title="<?= term('view_sales', 'View Sales') ?>">
            <div>
                <div class="admin-stat-label"><?= (!empty($allMachineMetrics) && count($allMachineMetrics) > 1) ? "Total Today's Revenue" : "Today's Revenue" ?></div>
                <div class="admin-stat-value text-white" id="kpiTodayRevenue">₱<?= number_format($todayStats['total_revenue'], 2) ?></div>
                <div class="admin-stat-secondary text-success">
                    <i class="bi bi-calendar-event me-1"></i><?= (!empty($allMachineMetrics) && count($allMachineMetrics) > 1) ? count($allMachineMetrics) . ' Machines Total' : term('todays_sales', "Today's Sales") ?>
                </div>
            </div>
            <div class="admin-stat-icon" style="background: rgba(34, 197, 94, 0.12); border: 1px solid rgba(34, 197, 94, 0.25); color: #34d399;">
                <i class="bi bi-cash-stack"></i>
            </div>
        </a>
    </div>

    <!-- Card 2 — Today's Transactions -->
    <div class="col-6 col-xl-3">
        <a href="<?= BASE_URL ?>/dashboard/sales.php" class="admin-stat-card text-decoration-none" title="<?= term('view_history', 'View History') ?>">
            <div>
                <div class="admin-stat-label">Today's Transactions</div>
                <div class="admin-stat-value text-white" id="kpiTodayTxCount"><?= number_format($todayStats['total_transactions']) ?></div>
                <div class="admin-stat-secondary">
                    <span class="text-info"><i class="bi bi-receipt me-1"></i>Completed</span>
                    <span class="text-slate-500 mx-1">&bull;</span>
                    <span class="text-slate-400" id="kpiTodayAvg">Avg. ₱<?= number_format($todayStats['avg_transaction_value'], 2) ?></span>
                </div>
            </div>
            <div class="admin-stat-icon" style="background: rgba(14, 165, 233, 0.12); border: 1px solid rgba(14, 165, 233, 0.25); color: #38bdf8;">
                <i class="bi bi-receipt-cutoff"></i>
            </div>
        </a>
    </div>

    <!-- Card 3 — Water Sales -->
    <div class="col-6 col-xl-3">
        <a href="<?= BASE_URL ?>/dashboard/sales.php?service=water" class="admin-stat-card text-decoration-none" title="<?= e($s1Title) ?> Sales">
            <div>
                <div class="admin-stat-label"><?= e($s1Title) ?> Sales</div>
                <div class="admin-stat-value text-white" id="kpiWaterRevenue">₱<?= number_format($todayStats['water_revenue'], 2) ?></div>
                <div class="admin-stat-secondary">
                    <span style="color: #38bdf8;"><i class="bi <?= $s1Icon ?> me-1"></i><span id="kpiWaterShare"><?= $todayStats['water_share'] ?>% Share</span></span>
                    <span class="text-slate-500 mx-1">&bull;</span>
                    <span class="text-slate-400" id="kpiWaterCount"><?= number_format($todayStats['water_count']) ?> txns</span>
                </div>
            </div>
            <div class="admin-stat-icon" style="background: rgba(56, 189, 248, 0.12); border: 1px solid rgba(56, 189, 248, 0.25); color: #38bdf8;">
                <i class="bi <?= $s1Icon ?>"></i>
            </div>
        </a>
    </div>

    <!-- Card 4 — Soap Sales -->
    <div class="col-6 col-xl-3">
        <a href="<?= BASE_URL ?>/dashboard/sales.php?service=soap" class="admin-stat-card text-decoration-none" title="<?= e($s2Title) ?> Sales">
            <div>
                <div class="admin-stat-label"><?= e($s2Title) ?> Sales</div>
                <div class="admin-stat-value text-white" id="kpiSoapRevenue">₱<?= number_format($todayStats['soap_revenue'], 2) ?></div>
                <div class="admin-stat-secondary">
                    <span class="text-warning"><i class="bi <?= $s2Icon ?> me-1"></i><span id="kpiSoapShare"><?= $todayStats['soap_share'] ?>% Share</span></span>
                    <span class="text-slate-500 mx-1">&bull;</span>
                    <span class="text-slate-400" id="kpiSoapCount"><?= number_format($todayStats['soap_count']) ?> txns</span>
                </div>
            </div>
            <div class="admin-stat-icon" style="background: rgba(245, 158, 11, 0.12); border: 1px solid rgba(245, 158, 11, 0.25); color: #fbbf24;">
                <i class="bi <?= $s2Icon ?>"></i>
            </div>
        </a>
    </div>

</div>

<!-- ============================================================
     2.1 Machine Group Financial Breakdown (Multi-Machine Group)
     ============================================================ -->
<?php if (!empty($allMachineMetrics) && count($allMachineMetrics) > 1): ?>
<div class="report-section-card mb-4 p-3 rounded-3" style="border: 1px solid rgba(56, 189, 248, 0.2); background: rgba(15, 23, 42, 0.75);">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3 pb-2" style="border-bottom: 1px solid var(--vl-border);">
        <div class="d-flex align-items-center gap-2">
            <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 36px; height: 36px; background: rgba(56, 189, 248, 0.15); color: #38bdf8;">
                <i class="bi bi-hdd-stack-fill fs-6"></i>
            </div>
            <div>
                <h6 class="mb-0 fw-bold text-white d-flex align-items-center gap-2 flex-wrap">
                    Connected Machines Financial Breakdown (Today)
                    <span class="badge bg-info-subtle text-info border border-info border-opacity-25 rounded-pill" style="font-size: 0.7rem;">
                        <?= count($allMachineMetrics) ?> Machines &bull; Total ₱<?= number_format($todayStats['total_revenue'], 2) ?>
                    </span>
                </h6>
                <span class="text-muted small">Individual earnings from each vending unit contributing to your main total.</span>
            </div>
        </div>
        <div>
            <a href="<?= BASE_URL ?>/dashboard/sales.php" class="btn btn-sm btn-outline-info text-nowrap">
                <i class="bi bi-funnel me-1"></i>Filter In Sales <i class="bi bi-arrow-right ms-1"></i>
            </a>
        </div>
    </div>

    <div class="row g-3">
        <?php foreach ($allMachineMetrics as $fItem): 
            $fRev = (float)$fItem['period_revenue'];
            $fTx  = (int)$fItem['period_transactions'];
            $fShare = ($todayStats['total_revenue'] > 0) ? round(($fRev / $todayStats['total_revenue']) * 100, 1) : 0;
            $fActive = ($machineInfo && (int)$machineInfo['id'] === (int)$fItem['id']);
            $fStat = $fItem['status'] ?? 'offline';
            $fDot = ($fStat === 'online') ? 'status-online' : 'status-offline';
        ?>
        <div class="col-12 col-md-6 col-xl-<?= count($allMachineMetrics) <= 2 ? '6' : (count($allMachineMetrics) <= 3 ? '4' : '3') ?>">
            <div class="p-3 rounded-3 h-100 d-flex flex-column justify-content-between position-relative" 
                 style="background: rgba(15, 23, 42, 0.6); border: 1px solid <?= $fActive ? 'rgba(56, 189, 248, 0.45)' : 'var(--vl-border)' ?>; <?= $fActive ? 'box-shadow: 0 0 15px rgba(56, 189, 248, 0.12);' : '' ?>">
                
                <div>
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <div class="d-flex align-items-center gap-2 min-w-0">
                            <span class="status-dot <?= $fDot ?>"></span>
                            <strong class="text-white text-truncate" style="font-size: 0.92rem;"><?= e($fItem['name']) ?></strong>
                            <?php if ($fActive): ?>
                                <span class="badge bg-primary-subtle text-primary border border-primary border-opacity-25" style="font-size: 0.65rem;">Active</span>
                            <?php endif; ?>
                        </div>
                        <span class="badge bg-dark border border-secondary text-muted font-monospace" style="font-size: 0.7rem;">
                            <?= e($fItem['machine_code'] ?: 'Unit') ?>
                        </span>
                    </div>

                    <div class="d-flex align-items-baseline justify-content-between my-2">
                        <div>
                            <span class="text-muted small d-block" style="font-size: 0.72rem;">Today's Revenue</span>
                            <h4 class="mb-0 fw-bold <?= $fRev > 0 ? 'text-success' : 'text-light' ?>">
                                ₱<?= number_format($fRev, 2) ?>
                            </h4>
                        </div>
                        <div class="text-end">
                            <span class="badge bg-success-subtle text-success border border-success border-opacity-25" style="font-size: 0.75rem;">
                                <?= $fTx ?> tx
                            </span>
                            <span class="text-muted small d-block mt-0.5" style="font-size: 0.7rem;"><?= $fShare ?>% of total</span>
                        </div>
                    </div>

                    <div class="progress bg-dark mb-3" style="height: 5px;">
                        <div class="progress-bar bg-success" role="progressbar" style="width: <?= $fShare ?>%;" aria-valuenow="<?= $fShare ?>" aria-valuemin="0" aria-valuemax="100"></div>
                    </div>
                </div>

                <div class="d-flex align-items-center justify-content-between pt-2 border-top border-secondary border-opacity-25 mt-auto">
                    <a href="<?= BASE_URL ?>/dashboard/sales.php?machine=<?= (int)$fItem['id'] ?>" class="btn btn-sm btn-link text-decoration-none text-info p-0" style="font-size: 0.75rem;">
                        <i class="bi bi-graph-up me-1"></i>View Machine Sales
                    </a>
                    <?php if (!$fActive): ?>
                    <a href="<?= BASE_URL ?>/dashboard/switch_machine.php?id=<?= (int)$fItem['id'] ?>&return_to=<?= urlencode(BASE_URL . '/dashboard/index.php') ?>" 
                       class="btn btn-sm btn-outline-secondary py-0.5 px-2 text-light" style="font-size: 0.72rem;">
                        Switch Context
                    </a>
                    <?php else: ?>
                    <span class="text-muted small" style="font-size: 0.72rem;">Selected in Topnav</span>
                    <?php endif; ?>
                </div>

            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- ============================================================
     3.5 VendoAI Insights — Smart Predictions & Daily Tips
     ============================================================ -->
<?php if (isset($aiInsights) && is_array($aiInsights)): 
    $currentHour  = (int) date('G');
    $isNight      = ($currentHour < 6 || $currentHour >= 18);
    $weatherIcon  = $isNight ? 'bi-moon-stars-fill' : 'bi-sun-fill';
    $weatherColor = $isNight ? '#93c5fd' : '#f59e0b';
    $weatherText  = $isNight ? 'Clear 27°C' : 'Sunny 32°C';
    $tipsList     = !empty($aiInsights['priority_tips']) ? $aiInsights['priority_tips'] : [];
?>
<div class="report-section-card vendoai-card mb-4 p-3 p-md-4" id="vendoAiInsightsWidget">
    
    <!-- Top Header -->
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3 pb-2 border-bottom border-secondary border-opacity-10">
        <div>
            <h4 class="mb-1 fw-bold text-white fs-5 d-flex align-items-center gap-2">
                <span class="vendoai-robot-badge"><i class="bi bi-robot text-primary"></i></span>
                <?= term('vendoai_insights', 'VendoAI Insights') ?>
            </h4>
            <span class="text-muted small">Smart predictions &amp; daily tips by Google Gemini 3.8</span>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge vendoai-weather-badge">
                <i class="bi <?= $weatherIcon ?> me-1" style="color: <?= $weatherColor ?>;"></i> <?= $weatherText ?>
            </span>
        </div>
    </div>

    <!-- 4 Hero Metric Cards (2x2 on Mobile, 4x1 on Desktop) -->
    <div class="row g-3 mb-3">
        <!-- Card 1: Monthly Sales -->
        <div class="col-6 col-xl-3">
            <div class="vendoai-metric-box h-100">
                <div class="d-flex align-items-center gap-2 mb-1.5">
                    <i class="bi bi-graph-up-arrow" style="color: #22c55e;"></i>
                    <span class="vendoai-metric-label"><?= term('estimated_monthly_sales', 'Estimated Monthly Sales') ?></span>
                </div>
                <?php if (empty($aiInsights['has_sales'])): ?>
                    <div class="vendoai-metric-value text-success">
                        ₱0.00
                    </div>
                    <div class="vendoai-metric-subtext">
                        ● Standby &bull; Awaiting initial vend
                    </div>
                    <div class="vendoai-metric-footer">
                        <span class="badge bg-secondary-subtle text-light border border-secondary border-opacity-25" style="font-size: 0.7rem;">Standby Mode</span>
                    </div>
                <?php else: ?>
                    <div class="vendoai-metric-value text-success">
                        ₱<?= number_format((float)($aiInsights['predicted_monthly_rev'] ?? 0), 2) ?>
                    </div>
                    <div class="vendoai-metric-subtext">
                        <span class="text-success fw-semibold"><i class="bi bi-arrow-up-short"></i>Growing</span> &bull; ₱<?= number_format((float)($aiInsights['avg_daily_revenue'] ?? 0), 2) ?>/day
                    </div>
                    <div class="vendoai-metric-footer">
                        <span class="badge bg-success-subtle text-success border border-success border-opacity-25" style="font-size: 0.7rem;">Normal Track</span>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Card 2: Water Supply -->
        <div class="col-6 col-xl-3">
            <div class="vendoai-metric-box h-100">
                <div class="d-flex align-items-center gap-2 mb-1.5">
                    <i class="bi bi-droplet-half" style="color: #38bdf8;"></i>
                    <span class="vendoai-metric-label"><?= term('water_refill_estimate', 'Water Refill Estimate') ?></span>
                </div>
                <?php if (!empty($aiInsights['water_tank_low'])): ?>
                    <div class="vendoai-metric-value text-danger">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>10L Reserve
                    </div>
                    <div class="vendoai-metric-subtext text-danger">
                        <i class="bi bi-exclamation-circle-fill me-1"></i>Check Water Supply &bull; ~<?= (int)($aiInsights['water_reserve_washes'] ?? 10) ?> washes left
                    </div>
                    <div class="vendoai-metric-footer">
                        <span class="badge bg-danger-subtle text-danger border border-danger border-opacity-25" style="font-size: 0.7rem;">Supply Alert</span>
                    </div>
                <?php else: ?>
                    <div class="vendoai-metric-value" style="color: #38bdf8;">
                        Auto-Supply
                    </div>
                    <div class="vendoai-metric-subtext">
                        ● Auto-Valve Active &bull; 100L Drum
                    </div>
                    <div class="vendoai-metric-footer">
                        <span class="badge bg-info-subtle text-info border border-info border-opacity-25" style="font-size: 0.7rem;">Auto-Supply OK</span>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Card 3: Soap Supply -->
        <div class="col-6 col-xl-3">
            <div class="vendoai-metric-box h-100" id="soapRefillCard" data-owner-id="<?= (int)$ownerId ?>">
                <div class="d-flex align-items-center justify-content-between gap-2 mb-1.5">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-funnel-fill" style="color: #c084fc;"></i>
                        <span class="vendoai-metric-label"><?= term('soap_refill_estimate', 'Soap Refill Estimate') ?></span>
                    </div>
                    <button type="button" class="soap-settings-toggle" id="soapSettingsToggle"
                            aria-expanded="false" aria-controls="soapSettingsPanel" aria-label="Edit soap tank estimate"
                            title="Edit tank capacity and wash rate">
                        <i class="bi bi-pencil-square" aria-hidden="true"></i>
                    </button>
                </div>

                <form id="soapSettingsPanel" class="soap-settings-panel d-none" novalidate>
                    <label for="soapCapacityPreset" class="form-label">Tank capacity</label>
                    <select id="soapCapacityPreset" class="form-select form-select-sm">
                        <option value="20">20 L</option>
                        <option value="40">40 L</option>
                        <option value="60">60 L</option>
                        <option value="100">100 L</option>
                        <option value="custom">Custom</option>
                    </select>
                    <div id="soapCustomCapacityWrap" class="mt-2 d-none">
                        <label for="soapCustomCapacity" class="form-label">Custom capacity (L)</label>
                        <input id="soapCustomCapacity" class="form-control form-control-sm" type="number" min="0.1" max="10000" step="0.1" inputmode="decimal">
                    </div>
                    <div class="mt-2">
                        <label for="soapMlPerWash" class="form-label">Soap per wash (mL)</label>
                        <input id="soapMlPerWash" class="form-control form-control-sm" type="number" min="1" max="100000" step="1" inputmode="numeric">
                    </div>
                    <div class="soap-settings-error small mt-2" id="soapSettingsError" role="alert" aria-live="polite"></div>
                    <div class="d-flex justify-content-end gap-2 mt-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="soapSettingsCancel">Cancel</button>
                        <button type="submit" class="btn btn-sm btn-primary">Save</button>
                    </div>
                </form>

                <?php if (!empty($aiInsights['soap_tank_low'])): ?>
                    <div class="vendoai-metric-value text-warning" id="soapTankValue" data-view="low">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i><span data-soap-capacity-value>2L</span> Reserve
                    </div>
                    <div class="vendoai-metric-subtext text-warning">
                        <i class="bi bi-exclamation-circle-fill me-1"></i>Refill Soon &bull; ~<?= (int)($aiInsights['soap_reserve_washes'] ?? 20) ?> washes left
                    </div>
                <?php elseif (empty($aiInsights['has_sales'])): ?>
                    <div class="vendoai-metric-value" style="color: #c084fc;" id="soapTankValue" data-view="standby">
                        <span data-soap-capacity-value>20L</span> Full
                    </div>
                    <div class="vendoai-metric-subtext" id="soapTankSubtext">
                        <span data-soap-total-washes>~<?= number_format((int)($aiInsights['soap_total_washes'] ?? 200)) ?></span> washes ready &bull; Standby
                    </div>
                <?php else: ?>
                    <div class="vendoai-metric-value" style="color: #c084fc;" id="soapTankValue" data-view="forecast">
                        ~<?= (int)($aiInsights['days_until_soap_refill'] ?? 0) ?> Day(s)
                    </div>
                    <div class="vendoai-metric-subtext">
                        <span class="text-muted" aria-hidden="true">&bull;</span> <?= number_format((int)($aiInsights['soap_cycles_left'] ?? 0)) ?> washes left
                    </div>
                <?php endif; ?>

                <?php if (!empty($aiInsights['soap_tank_low']) || !empty($aiInsights['has_sales'])): ?>
                    <div class="soap-full-tank-estimate small" id="soapFullTankEstimate">
                        Full tank: ~<span data-soap-total-washes><?= number_format((int)($aiInsights['soap_total_washes'] ?? 200)) ?></span> washes
                    </div>
                <?php endif; ?>
                <div class="vendoai-metric-footer">
                    <?php if (!empty($aiInsights['soap_tank_low'])): ?>
                        <span class="badge bg-warning-subtle text-warning border border-warning border-opacity-25" id="soapReserveBadge" style="font-size: 0.7rem;">10% Reserve Triggered</span>
                    <?php else: ?>
                        <span class="badge bg-info-subtle text-info border border-info border-opacity-25" id="soapReserveBadge" style="font-size: 0.7rem;">10% Reserve Armed</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <!-- Card 4: Peak Usage Window -->
        <div class="col-6 col-xl-3">
            <div class="vendoai-metric-box h-100">
                <div class="d-flex align-items-center gap-2 mb-1.5">
                    <i class="bi bi-clock-history" style="color: #38bdf8;"></i>
                    <span class="vendoai-metric-label"><?= term('peak_usage_time', 'Peak Usage Time') ?></span>
                </div>
                <?php if (empty($aiInsights['has_sales']) || ((int)($aiInsights['total_tx'] ?? 0) < 5)): ?>
                    <div class="vendoai-metric-value text-white" style="font-size: 1.15rem;">
                        Calibrating...
                    </div>
                    <div class="vendoai-metric-subtext">
                        ● AI learning traffic patterns
                    </div>
                    <div class="vendoai-metric-footer">
                        <span class="badge bg-primary-subtle text-primary border border-primary border-opacity-25" style="font-size: 0.7rem;">Needs 5+ Vends</span>
                    </div>
                <?php else: ?>
                    <div class="vendoai-metric-value text-white">
                        <?= e($aiInsights['peak_hour']) ?>
                    </div>
                    <div class="vendoai-metric-subtext">
                        ● Highest customer traffic window
                    </div>
                    <div class="vendoai-metric-footer">
                        <span class="badge bg-primary-subtle text-primary border border-primary border-opacity-25" style="font-size: 0.7rem;">Peak Window</span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Priority Action Slider [ < 1 of 3 > ] -->
    <div class="vendoai-priority-card p-3 rounded-3 mt-2">
        <div class="d-flex align-items-center justify-content-between flex-nowrap gap-2 mb-2">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <i class="bi bi-lightbulb-fill text-warning fs-5 flex-shrink-0"></i>
                <span class="fw-bold text-white fs-6 text-truncate">VendoAI Priority Action</span>
            </div>
            <div class="d-flex align-items-center gap-1 flex-shrink-0" style="white-space: nowrap;">
                <button type="button" class="btn btn-sm btn-outline-secondary py-0.5 px-2 text-light" id="vendoaiTipPrev" title="Previous tip" style="font-size: 0.75rem;">
                    <i class="bi bi-chevron-left"></i>
                </button>
                <span class="text-muted small fw-semibold px-1 text-nowrap" id="vendoaiTipCounter" style="font-size: 0.75rem; white-space: nowrap; min-width: 44px; text-align: center; display: inline-block;">1 of <?= count($tipsList) ?: 3 ?></span>
                <button type="button" class="btn btn-sm btn-outline-secondary py-0.5 px-2 text-light" id="vendoaiTipNext" title="Next tip" style="font-size: 0.75rem;">
                    <i class="bi bi-chevron-right"></i>
                </button>
                <button type="button" class="btn btn-sm btn-outline-info py-0.5 px-2 ms-1" id="vendoaiHistoryOpen" aria-haspopup="dialog" aria-controls="vendoaiHistoryModal" style="font-size: 0.75rem;">
                    <i class="bi bi-clock-history me-1" aria-hidden="true"></i>History
                </button>
            </div>
        </div>

        <div id="vendoaiTipsContainer">
            <?php foreach ($tipsList as $idx => $tip): ?>
            <div class="vendoai-tip-slide <?= $idx === 0 ? '' : 'd-none' ?>" data-index="<?= $idx ?>" data-category="<?= e($tip['category']) ?>" data-icon="<?= e($tip['icon'] ?? '💡') ?>" data-timestamp="<?= e($tip['timestamp'] ?? date(DATE_ATOM)) ?>">
                <p class="text-light mb-2" style="font-size: 0.9rem; line-height: 1.5;">
                    <?= e($tip['text']) ?>
                </p>
                <div class="text-muted small d-flex align-items-center gap-2 flex-wrap" style="font-size: 0.75rem;">
                    <span><i class="bi bi-tag me-1 text-info"></i>Category: <strong class="text-info"><?= e($tip['category']) ?></strong></span>
                    <span>&bull;</span>
                    <span>Updated: <?= e($tip['updated']) ?> (Next check in 3 hrs)</span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="vendoai-history-backdrop" id="vendoaiHistoryModal" role="dialog" aria-modal="true" aria-labelledby="vendoaiHistoryTitle" aria-hidden="true" hidden>
        <section class="vendoai-history-dialog">
            <header class="vendoai-history-header">
                <div><h2 id="vendoaiHistoryTitle"><i class="bi bi-clock-history text-info me-2" aria-hidden="true"></i>VendoAI Insight History</h2><p class="mb-0">Saved priority actions, newest first.</p></div>
                <button type="button" class="vendoai-history-close" id="vendoaiHistoryClose" aria-label="Close history"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
            </header>
            <div class="vendoai-history-toolbar">
                <label class="visually-hidden" for="vendoaiHistoryFilter">Filter by category</label>
                <select id="vendoaiHistoryFilter" class="form-select form-select-sm"><option value="all">All categories</option></select>
                <button type="button" class="btn btn-sm btn-outline-danger" id="vendoaiHistoryClear">Clear History</button>
            </div>
            <div class="vendoai-history-list" id="vendoaiHistoryList" tabindex="0" aria-live="polite"></div>
        </section>
    </div>

</div>

<script>
(function() {
    document.addEventListener('DOMContentLoaded', function() {
        const prevBtn = document.getElementById('vendoaiTipPrev');
        const nextBtn = document.getElementById('vendoaiTipNext');
        const counter = document.getElementById('vendoaiTipCounter');
        const slides = document.querySelectorAll('.vendoai-tip-slide');
        
        if (!slides.length || !prevBtn || !nextBtn) return;
        
        let currentIdx = 0;
        const total = slides.length;

        const historyKey = 'vendolink_vendoai_priority_history_v1';
        const historyModal = document.getElementById('vendoaiHistoryModal');
        const historyList = document.getElementById('vendoaiHistoryList');
        const historyFilter = document.getElementById('vendoaiHistoryFilter');
        const historyOpen = document.getElementById('vendoaiHistoryOpen');
        const historyClose = document.getElementById('vendoaiHistoryClose');
        const historyClear = document.getElementById('vendoaiHistoryClear');
        let lastFocusedElement = null;

        function readHistory() {
            try {
                const records = JSON.parse(localStorage.getItem(historyKey) || '[]');
                return Array.isArray(records) ? records : [];
            } catch (_) { return []; }
        }

        function saveCurrentInsights() {
            try {
                const records = readHistory();
                const known = new Set(records.map(item => item.key));
                slides.forEach(slide => {
                    const text = slide.querySelector('p')?.textContent.trim() || '';
                    const category = slide.dataset.category || 'General';
                    const timestamp = slide.dataset.timestamp || new Date().toISOString();
                    const icon = slide.dataset.icon || '💡';
                    const key = [category, text, timestamp].join('|');
                    if (!text || known.has(key)) return;
                    records.push({ key, text, category, timestamp, icon });
                    known.add(key);
                });
                records.sort((a, b) => new Date(b.timestamp) - new Date(a.timestamp));
                localStorage.setItem(historyKey, JSON.stringify(records.slice(0, 250)));
            } catch (_) { /* History stays optional if browser storage is unavailable. */ }
        }

        function renderHistory() {
            if (!historyList || !historyFilter) return;
            const records = readHistory();
            const selected = historyFilter.value || 'all';
            const categories = [...new Set(records.map(item => item.category))].sort();
            historyFilter.innerHTML = '<option value="all">All categories</option>';
            categories.forEach(category => {
                const option = document.createElement('option');
                option.value = category;
                option.textContent = category;
                historyFilter.appendChild(option);
            });
            historyFilter.value = categories.includes(selected) ? selected : 'all';
            const visible = records.filter(item => historyFilter.value === 'all' || item.category === historyFilter.value);
            historyList.replaceChildren();
            if (!visible.length) {
                const empty = document.createElement('div');
                empty.className = 'vendoai-history-empty';
                empty.textContent = records.length ? 'No insights in this category yet.' : 'New VendoAI insights will appear here automatically.';
                historyList.appendChild(empty);
                return;
            }
            visible.forEach(item => {
                const article = document.createElement('article');
                article.className = 'vendoai-history-item';
                const meta = document.createElement('div');
                meta.className = 'vendoai-history-meta';
                const when = document.createElement('time');
                when.dateTime = item.timestamp;
                const parsed = new Date(item.timestamp);
                when.textContent = Number.isNaN(parsed.getTime()) ? item.timestamp : new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(parsed);
                const category = document.createElement('span');
                category.className = 'vendoai-history-category';
                category.textContent = item.category;
                meta.append(when, category);
                const body = document.createElement('p');
                body.className = 'mb-0';
                body.textContent = `${item.icon || '💡'} ${item.text}`;
                article.append(meta, body);
                historyList.appendChild(article);
            });
        }

        function closeHistory() {
            if (!historyModal || historyModal.hidden) return;
            historyModal.hidden = true;
            historyModal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('vendoai-history-open');
            if (lastFocusedElement) lastFocusedElement.focus();
        }

        saveCurrentInsights();
        historyOpen?.addEventListener('click', function() {
            lastFocusedElement = document.activeElement;
            renderHistory();
            historyModal.hidden = false;
            historyModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('vendoai-history-open');
            historyClose?.focus();
        });
        historyClose?.addEventListener('click', closeHistory);
        historyModal?.addEventListener('click', event => { if (event.target === historyModal) closeHistory(); });
        historyFilter?.addEventListener('change', renderHistory);
        historyClear?.addEventListener('click', function() {
            if (!readHistory().length || !window.confirm('Clear all saved VendoAI insight history?')) return;
            try { localStorage.removeItem(historyKey); } catch (_) {}
            renderHistory();
        });
        document.addEventListener('keydown', event => { if (event.key === 'Escape') closeHistory(); });

        function showSlide(idx) {
            slides.forEach((slide, i) => {
                if (i === idx) {
                    slide.classList.remove('d-none');
                } else {
                    slide.classList.add('d-none');
                }
            });
            if (counter) {
                counter.textContent = (idx + 1) + ' of ' + total;
            }
        }

        prevBtn.addEventListener('click', function() {
            currentIdx = (currentIdx - 1 + total) % total;
            showSlide(currentIdx);
        });

        nextBtn.addEventListener('click', function() {
            currentIdx = (currentIdx + 1) % total;
            showSlide(currentIdx);
        });
    });
})();
</script>
<?php endif; ?>

<!-- Dynamic API-grounded off-peak advisor -->
<section class="offpeak-card mb-4" id="offPeakAdvisor"
         data-api-url="<?= e(BASE_URL) ?>/api/ai/feature_analysis.php?feature=off_peak"
         data-owner-id="<?= (int)$ownerId ?>"
         data-csrf-token="<?= e(csrf_token()) ?>"
         aria-labelledby="offPeakTitle">
    <div class="offpeak-header">
        <div class="d-flex align-items-center gap-3 min-w-0">
            <span class="offpeak-icon"><i class="bi bi-moon-stars-fill" aria-hidden="true"></i></span>
            <div class="min-w-0">
                <h2 id="offPeakTitle">Off-Peak Suggestions</h2>
                <p>Usage-based ideas for your selected machine</p>
            </div>
        </div>
        <div class="offpeak-controls">
            <span class="offpeak-state is-loading" id="offPeakState">Loading</span>
            <button type="button" class="btn btn-sm btn-outline-info" id="offPeakRefresh"><i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Regenerate</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="offPeakDismiss" title="Dismiss suggestions for this data snapshot" aria-label="Dismiss suggestions" hidden><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
    </div>
    <div class="offpeak-body" id="offPeakBody" aria-live="polite">
        <div class="offpeak-loading"><span class="spinner-border spinner-border-sm text-info" role="status" aria-hidden="true"></span><span>Comparing recent activity with this machine’s history…</span></div>
    </div>
</section>

<!-- ============================================================
     4. Service Performance (Hidden for now) + Machine & Controller Status
     ============================================================ -->
<?php if (false): /* Service Performance (Hidden for now) */ ?>
<div class="vl-panel-grid mb-4">
    <div class="vl-panel-col">
        <div class="report-section-card h-100">
            <div class="breakdown-header">
                <div>
                    <h5 class="panel-title mb-1">
                        <i class="bi bi-pie-chart me-2 text-primary-vl"></i>Service Performance (Today)
                    </h5>
                    <p class="text-muted small mb-0">
                        Comparison of customer utilization between Water and Soap services.
                    </p>
                </div>
                <span class="vl-badge-machine font-monospace" id="perfTxBadge">
                    <?= number_format($todayStats['total_transactions']) ?> Tx
                </span>
            </div>

            <!-- Water Performance -->
            <div class="p-3 mb-3 rounded" style="background: rgba(15,23,42,.6); border: 1px solid rgba(56,189,248,.2);">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div class="d-flex align-items-center gap-2">
                        <div class="stat-card-icon" style="background: rgba(56,189,248,.15); color: #38bdf8; width: 32px; height: 32px; font-size: 1rem;">
                            <i class="bi bi-droplet-fill"></i>
                        </div>
                        <div>
                            <strong class="text-light">Water Service</strong>
                            <span class="text-muted small ms-1">&bull; Current Rate: ₱<?= number_format((float)$waterService['coin_value'], 2) ?> / <?= Transaction::formatDuration((int)$waterService['service_seconds']) ?></span>
                        </div>
                    </div>
                    <span class="badge bg-info-subtle text-info border border-info" id="perfWaterShare">
                        <?= $todayStats['water_share'] ?>% of Sales
                    </span>
                </div>
                <div class="d-flex justify-content-between text-light small mb-2">
                    <span>Revenue: <strong class="text-info" id="perfWaterRev">₱<?= number_format($todayStats['water_revenue'], 2) ?></strong></span>
                    <span>Volume: <strong id="perfWaterVol"><?= number_format($todayStats['water_count']) ?> tx</strong></span>
                    <span>Purchased: <strong id="perfWaterTime"><?= e($todayStats['water_purchased_label']) ?></strong></span>
                </div>
                <div class="progress bg-dark" style="height: 6px;">
                    <div class="progress-bar bg-info" role="progressbar" id="perfWaterBar"
                         style="width: <?= $todayStats['water_share'] ?>%;"
                         aria-valuenow="<?= $todayStats['water_share'] ?>" aria-valuemin="0" aria-valuemax="100"></div>
                </div>
            </div>

            <!-- Soap Performance -->
            <div class="p-3 rounded" style="background: rgba(15,23,42,.6); border: 1px solid rgba(234,179,8,.2);">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div class="d-flex align-items-center gap-2">
                        <div class="stat-card-icon d-flex align-items-center justify-content-center" style="background: rgba(234,179,8,.15); color: #eab308; width: 32px; height: 32px; font-size: 1rem; border-radius: 8px;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="9.5" cy="14.5" r="5.5" fill="rgba(234, 179, 8, 0.25)" stroke="#eab308" stroke-width="1.8"/>
                                <path d="M8 12.5a2 2 0 0 1 2.2-1.2" stroke="#ffffff" stroke-width="1.5" stroke-linecap="round"/>
                                <circle cx="16.5" cy="8.5" r="4" fill="rgba(234, 179, 8, 0.25)" stroke="#eab308" stroke-width="1.8"/>
                                <circle cx="6" cy="6" r="2.5" fill="rgba(234, 179, 8, 0.2)" stroke="#eab308" stroke-width="1.5"/>
                            </svg>
                        </div>
                        <div>
                            <strong class="text-light">Soap Service</strong>
                            <span class="text-muted small ms-1">&bull; Current Rate: ₱<?= number_format((float)$soapService['coin_value'], 2) ?> / <?= Transaction::formatDuration((int)$soapService['service_seconds']) ?></span>
                        </div>
                    </div>
                    <span class="badge bg-warning-subtle text-warning border border-warning" id="perfSoapShare">
                        <?= $todayStats['soap_share'] ?>% of Sales
                    </span>
                </div>
                <div class="d-flex justify-content-between text-light small mb-2">
                    <span>Revenue: <strong class="text-warning" id="perfSoapRev">₱<?= number_format($todayStats['soap_revenue'], 2) ?></strong></span>
                    <span>Volume: <strong id="perfSoapVol"><?= number_format($todayStats['soap_count']) ?> tx</strong></span>
                    <span>Purchased: <strong id="perfSoapTime"><?= e($todayStats['soap_purchased_label']) ?></strong></span>
                </div>
                <div class="progress bg-dark" style="height: 6px;">
                    <div class="progress-bar bg-warning" role="progressbar" id="perfSoapBar"
                         style="width: <?= $todayStats['soap_share'] ?>%;"
                         aria-valuenow="<?= $todayStats['soap_share'] ?>" aria-valuemin="0" aria-valuemax="100"></div>
                </div>
            </div>
        </div>
    </div>

</div>
<?php endif; ?>

<!-- Machine & Controller Status -->
<div class="report-section-card mb-4 d-flex flex-column" id="machineCircuitRackCard">
    <!-- Header: Controller Breadcrumb & Live IP Badge -->
    <div class="breakdown-header d-flex justify-content-between align-items-center flex-wrap gap-2 pb-3 mb-3 border-bottom border-secondary border-opacity-25">
        <div class="d-flex align-items-center gap-2.5">
            <div id="rackChipIcon" class="p-2 rounded-3 d-flex align-items-center justify-content-center text-info" style="background: rgba(14,165,233,.12); border: 1px solid rgba(14,165,233,.25);">
                <i class="bi bi-motherboard fs-5"></i>
            </div>
            <div>
                <div class="d-flex align-items-center gap-2">
                    <h5 class="panel-title mb-0 fw-bold text-white"><?= e(!empty($machineInfo['name']) && !in_array(strtolower(trim($machineInfo['name'])), ['controller rack unit', 'primary unit 01', 'primary unit', 'unit 01'], true) ? $machineInfo['name'] : 'Car Wash Controller') ?></h5>
                    <span class="badge bg-dark text-slate-300 border border-secondary border-opacity-25 font-monospace" style="font-size: 0.7rem;">VendoCore</span>
                </div>
                <span class="text-muted small font-monospace d-block mt-0.5">ESP32-WROOM-32 &bull; <?= e($machineInfo['machine_code'] ?? 'Unit 01') ?></span>
            </div>
        </div>
        <div id="rackControllerBadge" class="d-flex align-items-center">
            <?php
            $mStatus = $machineInfo['calculated_status'] ?? 'offline';
            $cardMaintModel = $maintenanceModel ?? new Maintenance();
            $cardLockDetails = !empty($machineInfo['id']) ? $cardMaintModel->getLockDetails((int)$machineInfo['id']) : ['locked' => false, 'primary_reason' => null];
            $cardMaintLocked = $cardLockDetails['locked'];
            $cardMaintReason = $cardLockDetails['primary_reason'];
            ?>
            <?php if ($cardMaintLocked): ?>
                <span class="badge font-monospace" style="background: rgba(245,158,11,.15); border: 1px solid rgba(245,158,11,.4); color: #fbbf24;">
                    <i class="bi bi-tools me-1"></i>Under Maintenance<?= $cardMaintReason ? ' &bull; Needs ' . e($cardMaintReason) : '' ?>
                </span>
            <?php elseif ($mStatus === 'online'): ?>
                <span class="badge font-monospace" style="background: rgba(16,185,129,.15); border: 1px solid rgba(16,185,129,.35); color: #34d399;">
                    <i class="bi bi-circle-fill me-1" style="font-size: 6px; color: #10b981;"></i>Online &bull; <?= e($machineInfo['ip_address'] ?? '192.168.x.x') ?>
                </span>
            <?php else: ?>
                <span class="badge font-monospace" style="background: rgba(15,23,42,.8); border: 1px solid rgba(148,163,184,.3); color: #94a3b8;">
                    <i class="bi bi-circle-fill me-1" style="font-size: 6px; color: #64748b;"></i>Offline &bull; Disconnected
                </span>
            <?php endif; ?>
        </div>
    </div>

    <!-- Dual Outlet Cards: Side-by-side Outlet 1 & Outlet 2 -->
    <div class="row g-2 mb-3">
        <!-- Outlet 1 Card (GPIO 25) -->
        <div class="col-6">
            <div id="rackCardOutlet1" class="p-3 rounded-3" style="background: rgba(15,23,42,.6); border: 1px solid rgba(56,189,248,.25); transition: all 0.3s ease; <?= $mStatus !== 'online' ? 'opacity: 0.55;' : '' ?>">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <div class="d-flex align-items-center gap-1.5 text-light fw-semibold small">
                        <span id="rackDotOutlet1" class="rounded-circle d-inline-block" style="width: 8px; height: 8px; background: <?= $mStatus === 'online' ? '#38bdf8' : '#64748b' ?>;"></span>
                        <span>Outlet 1</span>
                    </div>
                    <span class="badge font-monospace" style="background: rgba(6,182,212,.15); border: 1px solid rgba(6,182,212,.35); color: #22d3ee; font-size: 0.7rem;">
                        <i class="bi bi-plug-fill me-0.5"></i>GPIO 25 &bull; Outlet 1
                    </span>
                </div>
                <div class="d-flex justify-content-between align-items-center pt-2 border-top border-secondary border-opacity-10">
                    <span class="text-muted small">Power State:</span>
                    <div id="rackStateOutlet1">
                        <?php if ($mStatus === 'online'): ?>
                            <span class="font-monospace text-slate-300 small">STANDBY (IDLE)</span>
                        <?php else: ?>
                            <span class="font-monospace text-muted small">DE-ENERGIZED (OFF)</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Outlet 2 Card (GPIO 33) -->
        <div class="col-6">
            <div id="rackCardOutlet2" class="p-3 rounded-3" style="background: rgba(15,23,42,.6); border: 1px solid rgba(245,158,11,.25); transition: all 0.3s ease; <?= $mStatus !== 'online' ? 'opacity: 0.55;' : '' ?>">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <div class="d-flex align-items-center gap-1.5 text-light fw-semibold small">
                        <span id="rackDotOutlet2" class="rounded-circle d-inline-block" style="width: 8px; height: 8px; background: <?= $mStatus === 'online' ? '#fbbf24' : '#64748b' ?>;"></span>
                        <span>Outlet 2</span>
                    </div>
                    <span class="badge font-monospace" style="background: rgba(245,158,11,.15); border: 1px solid rgba(245,158,11,.35); color: #fbbf24; font-size: 0.7rem;">
                        <i class="bi bi-plug-fill me-0.5"></i>GPIO 33 &bull; Outlet 2
                    </span>
                </div>
                <div class="d-flex justify-content-between align-items-center pt-2 border-top border-secondary border-opacity-10">
                    <span class="text-muted small">Power State:</span>
                    <div id="rackStateOutlet2">
                        <?php if ($mStatus === 'online'): ?>
                            <span class="font-monospace text-slate-300 small">STANDBY (IDLE)</span>
                        <?php else: ?>
                            <span class="font-monospace text-muted small">DE-ENERGIZED (OFF)</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Integrated Coin Validator Strip -->
    <?php
    $waterSvc        = $servicesByKey['water'] ?? null;
    $soapSvc         = $servicesByKey['soap'] ?? null;
    $waterEnabled    = !$cardMaintLocked && !empty($waterSvc['is_enabled']);
    $soapEnabled     = !$cardMaintLocked && !empty($soapSvc['is_enabled']);
    $waterTankLow    = !empty($machineInfo['water_tank_low']);
    if ($cardMaintLocked) {
        $coinSlotOn  = false;
    } elseif ($activeMachType === 'carwash') {
        $coinSlotOn  = ($mStatus === 'online') && $waterEnabled && !$waterTankLow;
    } else {
        $coinSlotOn  = ($mStatus === 'online') && ($waterEnabled || $soapEnabled);
    }
    ?>
    <div id="rackCoinCard" class="mb-3 p-3 rounded-3 d-flex align-items-center justify-content-between" style="background: rgba(15,23,42,.6); border: 1px solid var(--vl-border); <?= $mStatus !== 'online' ? 'opacity: 0.6;' : '' ?>">
        <div class="d-flex align-items-center gap-2.5">
            <i id="rackCoinIcon" class="bi bi-cash-coin fs-5" style="color: <?= ($mStatus === 'online' && $coinSlotOn) ? '#22c55e' : ($cardMaintLocked ? '#ef4444' : '#64748b') ?>;"></i>
            <div>
                <span class="text-light small fw-medium">Coin Validator Line &bull; GPIO 14</span>
                <p id="rackCoinSubtext" class="text-muted font-monospace mb-0" style="font-size: 0.72rem;">
                    <?php if ($mStatus === 'online'): ?>
                        <?php if ($cardMaintLocked): ?>
                            Under maintenance: Needs <?= e($cardMaintReason ?: 'service') ?>
                        <?php else: ?>
                            <?= $coinSlotOn ? 'HW-482 relay closed &bull; 12V coin acceptance active' : '12V supply cut off' ?>
                        <?php endif; ?>
                    <?php else: ?>
                        No controller heartbeat &bull; 12V coin power disconnected
                    <?php endif; ?>
                </p>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
            <?php $liveCreditNow = (float) ($machineInfo['live_credit'] ?? 0); ?>
            <span id="rackLiveCreditBadge" class="badge font-monospace <?= $liveCreditNow > 0 ? '' : 'd-none' ?>" style="background: rgba(56,189,248,.16); border: 1px solid rgba(56,189,248,.4); color: #38bdf8;">
                Credit: ₱<?= number_format($liveCreditNow, 2) ?>
            </span>
            <span id="rackCoinBadge" class="badge font-monospace" style="background: <?= ($mStatus === 'online' && $coinSlotOn) ? 'rgba(34,197,94,.15)' : ($cardMaintLocked ? 'rgba(239,68,68,.15)' : 'rgba(15,23,42,.8)') ?>; border: 1px solid <?= ($mStatus === 'online' && $coinSlotOn) ? 'rgba(34,197,94,.4)' : ($cardMaintLocked ? 'rgba(239,68,68,.4)' : 'rgba(148,163,184,.3)') ?>; color: <?= ($mStatus === 'online' && $coinSlotOn) ? '#22c55e' : ($cardMaintLocked ? '#ef4444' : '#94a3b8') ?>;">
                <?= $mStatus !== 'online' ? 'OFF' : ($coinSlotOn ? '12V Powered' : 'Disabled') ?>
            </span>
        </div>
    </div>

    <!-- Footer Strip: Today's Hardware Runtime & Action Button -->
    <div class="mt-auto pt-2 d-flex justify-content-between align-items-center flex-wrap gap-2" style="border-top: 1px solid var(--vl-border);">
        <div class="d-flex align-items-center gap-2">
            <i class="bi bi-clock-history text-muted"></i>
            <span class="text-muted small">Today's Hardware Runtime:</span>
            <strong id="rackRuntimeText" class="font-monospace text-white small">
                <?= $mStatus === 'online' ? ($todayStats['formatted_runtime'] ?? '0m 00s') : 'Unavailable (Awaiting ESP32)' ?>
            </strong>
        </div>
        <a href="<?= BASE_URL ?>/dashboard/machines.php" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-gear me-1"></i><?= term('view_machine', 'View Machine') ?>
        </a>
    </div>
</div>

<!-- Real-time Poller for Dashboard Machine Status -->
<script>
(function() {
    function money(val) {
        return '₱' + Number(val || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function esc(str) {
        var d = document.createElement('div');
        d.textContent = str == null ? '' : String(str);
        return d.innerHTML;
    }

    function applyRackTelemetry(data) {
        if (!data) return;
        var ctrlBadge = document.getElementById('rackControllerBadge');
        var chipIcon = document.getElementById('rackChipIcon');
        var o1Card = document.getElementById('rackCardOutlet1');
        var o1Dot = document.getElementById('rackDotOutlet1');
        var o1State = document.getElementById('rackStateOutlet1');
        var o2Card = document.getElementById('rackCardOutlet2');
        var o2Dot = document.getElementById('rackDotOutlet2');
        var o2State = document.getElementById('rackStateOutlet2');
        var coinCard = document.getElementById('rackCoinCard');
        var coinIcon = document.getElementById('rackCoinIcon');
        var coinSubtext = document.getElementById('rackCoinSubtext');
        var coinBadge = document.getElementById('rackCoinBadge');
        var creditBadge = document.getElementById('rackLiveCreditBadge');
        var runtimeText = document.getElementById('rackRuntimeText');

        if (creditBadge) {
            var creditNum = Number(data.live_credit || 0);
            if (creditNum > 0) {
                creditBadge.textContent = 'Credit: ' + money(creditNum);
                creditBadge.classList.remove('d-none');
            } else {
                creditBadge.classList.add('d-none');
            }
        }

        if (!data.is_connected) {
            if (chipIcon) chipIcon.style.color = '#64748b';
            if (ctrlBadge) ctrlBadge.innerHTML = '<span class="badge font-monospace" style="background: rgba(15,23,42,.8); border: 1px solid rgba(148,163,184,.3); color: #94a3b8;"><i class="bi bi-circle-fill me-1" style="font-size: 6px; color: #64748b;"></i>Offline &bull; Disconnected</span>';
            if (o1Card) o1Card.style.opacity = '0.55';
            if (o1Dot) o1Dot.style.background = '#64748b';
            if (o1State) o1State.innerHTML = '<span class="font-monospace text-muted small">DE-ENERGIZED (OFF)</span>';
            if (o2Card) o2Card.style.opacity = '0.55';
            if (o2Dot) o2Dot.style.background = '#64748b';
            if (o2State) o2State.innerHTML = '<span class="font-monospace text-muted small">DE-ENERGIZED (OFF)</span>';
            if (coinCard) coinCard.style.opacity = '0.6';
            if (coinIcon) coinIcon.style.color = '#64748b';
            if (coinSubtext) coinSubtext.textContent = 'No controller heartbeat \u2022 12V coin power disconnected';
            if (coinBadge) {
                coinBadge.style = 'background: rgba(15,23,42,.8); border: 1px solid rgba(148,163,184,.3); color: #94a3b8;';
                coinBadge.textContent = 'OFF';
            }
            if (runtimeText) runtimeText.textContent = 'Unavailable (Awaiting ESP32)';
            return;
        }

        if (chipIcon) chipIcon.style.color = data.maintenance_locked ? '#fbbf24' : '#38bdf8';
        if (data.maintenance_locked) {
            var safeReason = esc(data.maintenance_reason || '');
            if (ctrlBadge) ctrlBadge.innerHTML = '<span class="badge font-monospace" style="background: rgba(245,158,11,.15); border: 1px solid rgba(245,158,11,.4); color: #fbbf24;"><i class="bi bi-tools me-1"></i>Under Maintenance' + (safeReason ? ' &bull; Needs ' + safeReason : '') + '</span>';
        } else if (data.is_dispensing) {
            if (ctrlBadge) ctrlBadge.innerHTML = '<span class="badge font-monospace" style="background: rgba(6,182,212,.15); border: 1px solid rgba(6,182,212,.4); color: #22d3ee;"><i class="bi bi-circle-fill me-1" style="font-size: 6px; color: #06b6d4;"></i>Dispensing Active</span>';
        } else {
            if (ctrlBadge) ctrlBadge.innerHTML = '<span class="badge font-monospace" style="background: rgba(16,185,129,.15); border: 1px solid rgba(16,185,129,.35); color: #34d399;"><i class="bi bi-circle-fill me-1" style="font-size: 6px; color: #10b981;"></i>Online &bull; ' + esc(data.ip_address || '192.168.x.x') + '</span>';
        }

        if (o1Card) o1Card.style.opacity = '1';
        if (data.outlet1 && data.outlet1.is_running) {
            if (o1Dot) o1Dot.style.background = '#22d3ee';
            if (o1State) o1State.innerHTML = '<span class="font-monospace text-info fw-bold small"><i class="bi bi-activity me-1"></i>RUNNING ' + esc(data.outlet1.remaining_clock) + '</span>';
        } else {
            if (o1Dot) o1Dot.style.background = '#38bdf8';
            if (o1State) o1State.innerHTML = '<span class="font-monospace text-slate-300 small">STANDBY (IDLE)</span>';
        }

        if (o2Card) o2Card.style.opacity = '1';
        if (data.outlet2 && data.outlet2.is_running) {
            if (o2Dot) o2Dot.style.background = '#fbbf24';
            if (o2State) o2State.innerHTML = '<span class="font-monospace text-warning fw-bold small"><i class="bi bi-activity me-1"></i>RUNNING ' + esc(data.outlet2.remaining_clock) + '</span>';
        } else {
            if (o2Dot) o2Dot.style.background = '#fbbf24';
            if (o2State) o2State.innerHTML = '<span class="font-monospace text-slate-300 small">STANDBY (IDLE)</span>';
        }

        if (coinCard) coinCard.style.opacity = '1';
        if (data.coin_slot && data.coin_slot.powered) {
            if (coinIcon) coinIcon.style.color = '#22c55e';
            if (coinSubtext) coinSubtext.textContent = data.coin_slot.subtext;
            if (coinBadge) {
                coinBadge.style = 'background: rgba(34,197,94,.15); border: 1px solid rgba(34,197,94,.4); color: #22c55e;';
                coinBadge.textContent = '12V Powered';
            }
        } else {
            if (coinIcon) coinIcon.style.color = '#ef4444';
            if (coinSubtext) coinSubtext.textContent = (data.coin_slot && data.coin_slot.subtext) ? data.coin_slot.subtext : '12V supply cut off';
            if (coinBadge) {
                coinBadge.style = 'background: rgba(239,68,68,.15); border: 1px solid rgba(239,68,68,.4); color: #ef4444;';
                coinBadge.textContent = 'Disabled';
            }
        }

        if (runtimeText && data.runtime) {
            runtimeText.textContent = data.runtime.today_formatted;
        }
    }

    function applyDashboardLiveSync(payload) {
        if (!payload) return;
        applyRackTelemetry(payload.active_machine);
        if (payload.scope !== 'dashboard' || !payload.data) return;
        var d = payload.data;

        if (d.today_stats) {
            var s = d.today_stats;
            var el;
            if ((el = document.getElementById('kpiTodayRevenue'))) el.textContent = money(s.total_revenue);
            if ((el = document.getElementById('kpiTodayTxCount'))) el.textContent = Number(s.total_transactions || 0).toLocaleString();
            if ((el = document.getElementById('kpiTodayAvg'))) el.textContent = 'Avg. ' + money(s.avg_transaction_value);
            if ((el = document.getElementById('kpiWaterRevenue'))) el.textContent = money(s.water_revenue);
            if ((el = document.getElementById('kpiWaterShare'))) el.textContent = (s.water_share || 0) + '% Share';
            if ((el = document.getElementById('kpiWaterCount'))) el.textContent = Number(s.water_count || 0).toLocaleString() + ' txns';
            if ((el = document.getElementById('kpiSoapRevenue'))) el.textContent = money(s.soap_revenue);
            if ((el = document.getElementById('kpiSoapShare'))) el.textContent = (s.soap_share || 0) + '% Share';
            if ((el = document.getElementById('kpiSoapCount'))) el.textContent = Number(s.soap_count || 0).toLocaleString() + ' txns';

            if ((el = document.getElementById('perfTxBadge'))) el.textContent = Number(s.total_transactions || 0).toLocaleString() + ' Tx';
            if ((el = document.getElementById('perfWaterRev'))) el.textContent = money(s.water_revenue);
            if ((el = document.getElementById('perfWaterVol'))) el.textContent = Number(s.water_count || 0).toLocaleString() + ' tx';
            if ((el = document.getElementById('perfWaterTime')) && s.water_purchased_label) el.textContent = s.water_purchased_label;
            if ((el = document.getElementById('perfWaterShare'))) el.textContent = (s.water_share || 0) + '% of Sales';
            if ((el = document.getElementById('perfWaterBar'))) el.style.width = (s.water_share || 0) + '%';

            if ((el = document.getElementById('perfSoapRev'))) el.textContent = money(s.soap_revenue);
            if ((el = document.getElementById('perfSoapVol'))) el.textContent = Number(s.soap_count || 0).toLocaleString() + ' tx';
            if ((el = document.getElementById('perfSoapTime')) && s.soap_purchased_label) el.textContent = s.soap_purchased_label;
            if ((el = document.getElementById('perfSoapShare'))) el.textContent = (s.soap_share || 0) + '% of Sales';
            if ((el = document.getElementById('perfSoapBar'))) el.style.width = (s.soap_share || 0) + '%';
        }

        if (d.maintenance_banner) {
            var mb = d.maintenance_banner;
            var iconWrap = document.getElementById('dashMaintIconWrap');
            var iconEl = document.getElementById('dashMaintIcon');
            var headEl = document.getElementById('dashMaintHeading');
            var badgeEl = document.getElementById('dashMaintBadge');
            var subEl = document.getElementById('dashMaintSubtext');
            var btnEl = document.getElementById('dashMaintBtn');
            if (iconWrap && iconEl && headEl && badgeEl && subEl && btnEl) {
                iconWrap.style.background = mb.has_due ? 'rgba(234, 179, 8, 0.15)' : 'rgba(34, 197, 94, 0.15)';
                iconWrap.style.color = mb.has_due ? '#eab308' : '#22c55e';
                iconEl.className = 'bi ' + (mb.has_due ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill') + ' fs-5';
                headEl.className = 'mb-0 fw-bold ' + (mb.has_due ? 'text-warning' : 'text-success');
                headEl.textContent = mb.has_due ? 'Maintenance due' : 'No maintenance due';
                badgeEl.className = 'badge ' + (mb.has_due ? 'bg-warning-subtle text-warning border border-warning' : 'bg-success-subtle text-success border border-success');
                badgeEl.textContent = mb.has_due
                    ? (mb.due_count + ' pending reminder' + (mb.due_count === 1 ? '' : 's'))
                    : (mb.total_count + ' active reminder' + (mb.total_count === 1 ? '' : 's'));
                subEl.textContent = mb.has_due
                    ? ((mb.due_preview || []).join(', ') + (mb.has_more ? '...' : ''))
                    : 'All equipment servicing is up to date.';
                btnEl.className = 'btn btn-sm ' + (mb.has_due ? 'btn-warning text-dark fw-semibold' : 'btn-outline-primary');
            }
        }

        if (Array.isArray(d.tank_alerts)) {
            var tankWrap = document.getElementById('dashboardTankAlerts');
            if (tankWrap) {
                var tankHtml = '';
                d.tank_alerts.forEach(function(a) {
                    tankHtml += '<div class="alert alert-warning border-warning bg-warning bg-opacity-10 text-warning d-flex align-items-center justify-content-between p-3 mb-4 rounded-3" style="border: 1px solid rgba(245, 158, 11, 0.3);">' +
                        '<div class="d-flex align-items-center"><i class="bi ' + esc(a.icon || 'bi-droplet-half') + ' fs-3 me-3"></i>' +
                        '<div><strong class="d-block text-warning mb-0 fs-6">' + esc(a.title) + '</strong><span class="small text-light">' + esc(a.message) + '</span></div></div>' +
                        '<a href="<?= BASE_URL ?>/dashboard/machines.php" class="btn btn-sm btn-warning fw-bold text-dark ms-3"><i class="bi bi-gear-fill me-1"></i>Check Hardware</a></div>';
                });
                tankWrap.innerHTML = tankHtml;
            }
        }

        if (d.today_chart && window.VendoLink && window.VendoLink.dashboardTodayChart) {
            var chart = window.VendoLink.dashboardTodayChart;
            if (Array.isArray(d.today_chart.labels)) chart.data.labels = d.today_chart.labels;
            if (Array.isArray(d.today_chart.water_data)) chart.data.datasets[0].data = d.today_chart.water_data;
            if (Array.isArray(d.today_chart.soap_data)) chart.data.datasets[1].data = d.today_chart.soap_data;
            chart.update('none');
        }

        if (Array.isArray(d.recent_transactions)) {
            var txWrap = document.getElementById('dashboardRecentTxWrap');
            if (txWrap) {
                if (d.recent_transactions.length === 0) {
                    txWrap.innerHTML = '<div class="activity-empty py-3"><i class="bi bi-receipt" style="font-size: 1.8rem; color: var(--vl-text-muted);"></i><p class="text-muted mt-2 mb-0 small">No transactions recorded yet.</p></div>';
                } else {
                    var rowsHtml = '';
                    d.recent_transactions.slice(0, 5).forEach(function(tx) {
                        var icon = tx.service_key === 'water' ? 'bi-droplet-fill text-info' : 'bi-stars text-warning';
                        rowsHtml += '<tr style="border-bottom: 1px solid rgba(255,255,255,.04); font-size: .84rem;">' +
                            '<td class="ps-2"><span class="tx-id text-white fw-bold">' + esc(tx.formatted_id) + '</span></td>' +
                            '<td><div class="d-flex align-items-center gap-1.5"><i class="bi ' + icon + '"></i><span class="text-light fw-medium">' + esc(tx.service_name) + '</span></div></td>' +
                            '<td><strong class="text-success">' + esc(tx.amount_formatted) + '</strong></td>' +
                            '<td><span class="text-light fw-medium"><i class="bi bi-clock-history me-1 text-primary-vl"></i>' + esc(tx.purchased_time_label) + '</span></td>' +
                            '<td><span class="tx-badge tx-badge-' + esc(tx.status) + '">' + esc(tx.status_label) + '</span></td>' +
                            '<td class="pe-2 text-end"><div class="text-light fw-medium small">' + esc(tx.formatted_time) + '</div><div class="text-muted" style="font-size: .72rem;">' + esc(tx.time_ago) + '</div></td>' +
                            '</tr>';
                    });
                    txWrap.innerHTML = '<div class="table-responsive"><table class="table table-dark table-hover align-middle mb-0" style="--bs-table-bg: transparent;"><thead><tr style="border-bottom: 1px solid var(--vl-border); color: var(--vl-text-muted); font-size: .75rem; text-transform: uppercase; letter-spacing: .06em;"><th class="ps-2">ID</th><th>Service</th><th>Amount</th><th>Purchased Time</th><th>Status</th><th class="pe-2 text-end">Time</th></tr></thead><tbody id="dashboardRecentTxBody">' + rowsHtml + '</tbody></table></div>';
                }
            }
        }
    }

    document.addEventListener('vendolink:live-sync', function(e) {
        applyDashboardLiveSync(e.detail);
    });
})();
</script>

<!-- ============================================================
     5. Transaction Records — Full Width (5-Item Quick Preview)
     ============================================================ -->
<div class="report-section-card dashboard-recent-tx-card mb-4">
    <div class="breakdown-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="me-auto">
            <h5 class="panel-title mb-1 text-white">
                <i class="bi bi-receipt me-2 text-primary-vl"></i>Transaction Records
            </h5>
            <p class="text-muted small mb-0">
                Latest coin-operated service purchases logged in system.
            </p>
        </div>
        <a href="<?= BASE_URL ?>/dashboard/archive.php" class="btn btn-sm btn-outline-primary text-nowrap d-inline-flex align-items-center">
            <?= term('view_more', 'View More') ?>
        </a>
    </div>

    <?php
    $previewTxs = array_slice($recentTxs ?? [], 0, 5);
    ?>

    <div id="dashboardRecentTxWrap">
    <?php if (empty($previewTxs)): ?>
    <div class="activity-empty py-3">
        <i class="bi bi-receipt" style="font-size: 1.8rem; color: var(--vl-text-muted);"></i>
        <p class="text-muted mt-2 mb-0 small">No transactions recorded yet.</p>
    </div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table table-dark table-hover align-middle mb-0" style="--bs-table-bg: transparent;">
            <thead>
                <tr style="border-bottom: 1px solid var(--vl-border); color: var(--vl-text-muted); font-size: .75rem; text-transform: uppercase; letter-spacing: .06em;">
                    <th class="ps-2">ID</th>
                    <th>Service</th>
                    <th>Amount</th>
                    <th>Purchased Time</th>
                    <th>Status</th>
                    <th class="pe-2 text-end">Time</th>
                </tr>
            </thead>
            <tbody id="dashboardRecentTxBody">
                <?php foreach ($previewTxs as $tx):
                    $txSvcName = !empty($tx['service_name']) ? preg_replace('/\s+Service$/i', '', $tx['service_name']) : '';
                    if (empty($txSvcName)) {
                        $txSvcName = match (strtolower($tx['service_key'] ?? '')) {
                            'water' => 'Water',
                            'soap'  => 'Soap',
                            default => 'Service',
                        };
                    }
                    $isWater = ($tx['service_key'] === 'water');
                    $txIcon = 'bi-stars text-warning';
                    if (stripos($txSvcName, 'Air') !== false) {
                        $txIcon = 'bi-speedometer2 text-info';
                    } elseif (stripos($txSvcName, 'Blower') !== false) {
                        $txIcon = 'bi-wind text-warning';
                    } elseif ($isWater) {
                        $txIcon = 'bi-droplet-fill text-info';
                    }
                    $serviceDisplayName = $txSvcName;
                    $statusLabel = match (strtolower($tx['status'] ?? '')) {
                        'completed'   => 'Completed',
                        'incomplete'  => 'Incomplete',
                        'interrupted' => 'Interrupted',
                        'failed'      => 'Unsuccessful',
                        'active'      => 'Active',
                        'pending'     => 'Pending',
                        'cancelled'   => 'Cancelled',
                        default       => ucfirst(strtolower($tx['status'] ?? '')),
                    };
                ?>
                <tr style="border-bottom: 1px solid rgba(255,255,255,.04); font-size: .84rem;">
                    <td class="ps-2">
                        <span class="tx-id text-white fw-bold"><?= e($tx['formatted_id']) ?></span>
                    </td>
                    <td>
                        <div class="d-flex align-items-center gap-1.5">
                            <i class="bi <?= $txIcon ?>"></i>
                            <span class="text-light fw-medium"><?= e($serviceDisplayName) ?></span>
                        </div>
                    </td>
                    <td>
                        <strong class="text-success"><?= e($tx['amount_formatted']) ?></strong>
                    </td>
                    <td>
                        <span class="text-light fw-medium">
                            <i class="bi bi-clock-history me-1 text-primary-vl"></i><?= e($tx['purchased_time_label']) ?>
                        </span>
                    </td>
                    <td>
                        <span class="tx-badge tx-badge-<?= e($tx['status']) ?>">
                            <?= e($statusLabel) ?>
                        </span>
                    </td>
                    <td class="pe-2 text-end">
                        <div class="text-light fw-medium small"><?= format_date($tx['created_at'], 'M j, Y, g:i A') ?></div>
                        <div class="text-muted" style="font-size: .72rem;"><?= time_ago($tx['created_at']) ?></div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
    </div>
</div>

<script>
(function() {
    const card = document.getElementById('soapRefillCard');
    if (!card) return;

    const panel = document.getElementById('soapSettingsPanel');
    const toggle = document.getElementById('soapSettingsToggle');
    const cancel = document.getElementById('soapSettingsCancel');
    const preset = document.getElementById('soapCapacityPreset');
    const customWrap = document.getElementById('soapCustomCapacityWrap');
    const customCapacity = document.getElementById('soapCustomCapacity');
    const mlInput = document.getElementById('soapMlPerWash');
    const error = document.getElementById('soapSettingsError');
    const capacityLabels = card.querySelectorAll('[data-soap-capacity-value]');
    const washLabels = card.querySelectorAll('[data-soap-total-washes]');
    const value = document.getElementById('soapTankValue');
    const badge = document.getElementById('soapReserveBadge');
    const presets = [20, 40, 60, 100];
    const storageKey = 'vendolink.soapEstimate.owner.' + (card.dataset.ownerId || 'default');
    let settings = { capacityLiters: 20, mlPerWash: 100 };

    function cleanNumber(number) {
        return new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 }).format(number);
    }

    function closePanel() {
        panel.classList.add('d-none');
        toggle.setAttribute('aria-expanded', 'false');
        error.textContent = '';
    }

    function loadSettings() {
        try {
            const saved = JSON.parse(localStorage.getItem(storageKey) || 'null');
            if (saved && Number.isFinite(Number(saved.capacityLiters)) && Number(saved.capacityLiters) > 0 &&
                Number.isFinite(Number(saved.mlPerWash)) && Number(saved.mlPerWash) > 0) {
                settings = { capacityLiters: Number(saved.capacityLiters), mlPerWash: Number(saved.mlPerWash) };
            }
        } catch (e) {
            // Keep the defaults if browser storage is unavailable or invalid.
        }
    }

    function fillForm() {
        const isPreset = presets.includes(settings.capacityLiters);
        preset.value = isPreset ? String(settings.capacityLiters) : 'custom';
        customWrap.classList.toggle('d-none', isPreset);
        customCapacity.value = settings.capacityLiters;
        mlInput.value = settings.mlPerWash;
    }

    function render() {
        const reserveLiters = settings.capacityLiters * 0.1;
        const totalWashes = Math.floor((settings.capacityLiters * 1000) / settings.mlPerWash);
        const capacityText = cleanNumber(settings.capacityLiters) + 'L';
        capacityLabels.forEach(function(label) {
            label.textContent = value && value.dataset.view === 'low'
                ? cleanNumber(reserveLiters) + 'L'
                : capacityText;
        });
        washLabels.forEach(function(label) { label.textContent = cleanNumber(totalWashes); });
        if (badge) {
            const reserveText = cleanNumber(reserveLiters) + 'L';
            badge.textContent = (value && value.dataset.view === 'low' ? '10% Reserve Triggered' : '10% Reserve Armed') + ' - ' + reserveText;
        }
    }

    preset.addEventListener('change', function() {
        const isCustom = preset.value === 'custom';
        customWrap.classList.toggle('d-none', !isCustom);
        if (isCustom) customCapacity.focus();
    });

    toggle.addEventListener('click', function() {
        const opening = panel.classList.contains('d-none');
        if (opening) fillForm();
        panel.classList.toggle('d-none', !opening);
        toggle.setAttribute('aria-expanded', String(opening));
        error.textContent = '';
        if (opening) preset.focus();
    });

    cancel.addEventListener('click', closePanel);

    panel.addEventListener('submit', function(event) {
        event.preventDefault();
        const capacity = preset.value === 'custom' ? Number(customCapacity.value) : Number(preset.value);
        const mlPerWash = Number(mlInput.value);
        if (!Number.isFinite(capacity) || capacity < 0.1 || capacity > 10000) {
            error.textContent = 'Enter a tank capacity from 0.1 to 10,000 liters.';
            return;
        }
        if (!Number.isInteger(mlPerWash) || mlPerWash < 1 || mlPerWash > 100000) {
            error.textContent = 'Enter soap per wash from 1 to 100,000 mL.';
            return;
        }

        settings = { capacityLiters: capacity, mlPerWash: mlPerWash };
        try {
            localStorage.setItem(storageKey, JSON.stringify(settings));
        } catch (e) {
            // The values still apply for this page session if storage is blocked.
        }
        render();
        closePanel();
    });

    loadSettings();
    render();
})();
</script>
