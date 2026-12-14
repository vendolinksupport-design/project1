(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        const card = document.getElementById('offPeakAdvisor');
        if (!card) return;

        const body = document.getElementById('offPeakBody');
        const stateBadge = document.getElementById('offPeakState');
        const refreshButton = document.getElementById('offPeakRefresh');
        const dismissButton = document.getElementById('offPeakDismiss');
        const endpoint = card.dataset.apiUrl;
        const csrfToken = card.dataset.csrfToken;
        let currentResponse = null;
        let busy = false;

        const stateLabels = {
            off_peak: 'Off-peak detected',
            declining: 'Demand is declining',
            busy: 'Above usual activity',
            steady: 'Near normal activity',
            learning: 'Learning baseline',
            no_machine: 'No machine',
            error: 'Unavailable'
        };

        function escapeText(value) {
            return String(value == null ? '' : value);
        }

        function currency(value) {
            return new Intl.NumberFormat(undefined, { style: 'currency', currency: 'PHP', minimumFractionDigits: 2 }).format(Number(value) || 0);
        }

        function setState(state) {
            const safeState = Object.prototype.hasOwnProperty.call(stateLabels, state) ? state : 'steady';
            stateBadge.className = 'offpeak-state is-' + safeState.replace(/[^a-z_-]/g, '');
            stateBadge.textContent = stateLabels[safeState];
        }

        function createMetric(label, value, note) {
            const box = document.createElement('div');
            box.className = 'offpeak-metric';
            const labelEl = document.createElement('span');
            labelEl.className = 'offpeak-metric-label';
            labelEl.textContent = label;
            const valueEl = document.createElement('strong');
            valueEl.className = 'offpeak-metric-value';
            valueEl.textContent = value;
            box.append(labelEl, valueEl);
            if (note) {
                const noteEl = document.createElement('span');
                noteEl.className = 'offpeak-metric-note';
                noteEl.textContent = note;
                box.appendChild(noteEl);
            }
            return box;
        }

        function showLoading(label) {
            body.replaceChildren();
            const loading = document.createElement('div');
            loading.className = 'offpeak-loading';
            const spinner = document.createElement('span');
            spinner.className = 'spinner-border spinner-border-sm text-info';
            spinner.setAttribute('role', 'status');
            spinner.setAttribute('aria-hidden', 'true');
            const text = document.createElement('span');
            text.textContent = label;
            loading.append(spinner, text);
            body.appendChild(loading);
            stateBadge.className = 'offpeak-state is-loading';
            stateBadge.textContent = 'Loading';
        }

        function showError(message) {
            currentResponse = null;
            setState('error');
            body.replaceChildren();
            const notice = document.createElement('div');
            notice.className = 'offpeak-notice is-warn';
            notice.textContent = message || 'Off-peak data is temporarily unavailable. Try again shortly.';
            body.appendChild(notice);
            dismissButton.hidden = true;
        }

        function dismissedKey(response) {
            const owner = card.dataset.ownerId || 'owner';
            const machine = response.machine ? response.machine.id : 'none';
            return 'vendo_offpeak_dismissed_' + owner + '_' + machine + '_' + response.insight_id;
        }

        function isDismissed(key) {
            try { return localStorage.getItem(key) === '1'; } catch (_) { return false; }
        }

        function render(response) {
            currentResponse = response;
            const state = response.state || 'steady';
            setState(state);
            body.replaceChildren();

            if (response.machine) {
                const summary = document.createElement('div');
                summary.className = 'offpeak-summary';
                const identity = document.createElement('div');
                identity.className = 'offpeak-machine';
                identity.textContent = escapeText(response.machine.name) + ' · ' + escapeText(response.machine.code);
                const machineMeta = document.createElement('small');
                machineMeta.textContent = response.machine.maintenance_locked ? 'Under maintenance' : (response.machine.online ? 'Controller online' : 'Controller offline');
                identity.appendChild(machineMeta);
                const live = document.createElement('span');
                live.className = 'offpeak-live';
                const liveIcon = document.createElement('i');
                liveIcon.className = 'bi bi-circle-fill me-1 ' + (response.machine.online ? 'text-success' : 'text-secondary');
                liveIcon.setAttribute('aria-hidden', 'true');
                live.append(liveIcon, document.createTextNode(response.metrics && response.metrics.evaluated_at ? new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(response.metrics.evaluated_at)) : 'Live metrics'));
                summary.append(identity, live);
                body.appendChild(summary);
            }

            if (!response.metrics) {
                const notice = document.createElement('div');
                notice.className = 'offpeak-notice';
                notice.textContent = escapeText(response.message);
                body.appendChild(notice);
                dismissButton.hidden = true;
                return;
            }

            const metrics = response.metrics;
            const index = metrics.activity_vs_baseline;
            const baselineNote = index == null ? 'No active comparable baseline' : Math.round(index * 100) + '% of comparable activity';
            const recentTrend = metrics.weekly_revenue_change_percent;
            const trendNote = recentTrend == null ? 'Not enough previous-week revenue' : ((recentTrend > 0 ? '+' : '') + recentTrend + '% vs prior 7 days');
            const metricGrid = document.createElement('div');
            metricGrid.className = 'offpeak-metrics';
            metricGrid.append(
                createMetric('Last 2 hours', String(metrics.window_transactions) + ' vends', currency(metrics.window_revenue)),
                createMetric('Comparable window', String(metrics.comparable_window_average_transactions) + ' avg vends', baselineNote),
                createMetric('Last 7 days', currency(metrics.last_7_days_revenue), trendNote),
                createMetric('Runtime', Math.round((metrics.last_7_days_runtime_seconds || 0) / 60) + ' min', String(metrics.last_7_days_transactions) + ' completed vends')
            );
            body.appendChild(metricGrid);

            const suggestions = Array.isArray(response.suggestions) ? response.suggestions : [];
            const key = dismissedKey(response);
            const dismissed = isDismissed(key);
            dismissButton.hidden = suggestions.length === 0 || dismissed;

            const notice = document.createElement('div');
            notice.className = 'offpeak-notice' + (state === 'off_peak' || state === 'declining' ? ' is-warn' : '');
            notice.textContent = escapeText(response.message || stateLabels[state] || 'Current machine activity recorded.');
            body.appendChild(notice);

            if (dismissed) {
                const dismissedNote = document.createElement('p');
                dismissedNote.className = 'text-muted small mt-2 mb-0';
                dismissedNote.textContent = 'Suggestions dismissed for this data snapshot. Regenerate to request a fresh set.';
                body.appendChild(dismissedNote);
                return;
            }

            if (!suggestions.length) {
                if (state === 'off_peak' || state === 'declining') {
                    const unavailable = document.createElement('p');
                    unavailable.className = 'text-muted small mt-2 mb-0';
                    unavailable.textContent = response.ai_unavailable ? 'Configure Gemini to generate machine-specific promotional ideas.' : 'The recommendation service did not return suggestions. Regenerate to retry.';
                    body.appendChild(unavailable);
                }
                return;
            }

            const list = document.createElement('div');
            list.className = 'offpeak-suggestions';
            suggestions.forEach(function (suggestion) {
                const article = document.createElement('article');
                article.className = 'offpeak-suggestion';
                const title = document.createElement('h3');
                title.textContent = escapeText(suggestion.title);
                const concept = document.createElement('p');
                concept.textContent = escapeText(suggestion.concept);
                article.append(title, concept);
                if (suggestion.grounding) {
                    const grounding = document.createElement('p');
                    grounding.className = 'offpeak-grounding';
                    grounding.textContent = escapeText(suggestion.grounding);
                    article.appendChild(grounding);
                }
                const actions = document.createElement('div');
                actions.className = 'offpeak-actions';
                (Array.isArray(suggestion.actions) ? suggestion.actions : []).forEach(function (action) {
                    if (!action.href) return;
                    const link = document.createElement('a');
                    link.className = 'btn btn-sm btn-outline-info';
                    link.href = action.href;
                    link.textContent = escapeText(action.label || 'Open VendoLink');
                    actions.appendChild(link);
                });
                if (actions.childElementCount) article.appendChild(actions);
                list.appendChild(article);
            });
            body.appendChild(list);
        }

        async function load(force) {
            if (busy) return;
            busy = true;
            refreshButton.disabled = true;
            const oldHtml = refreshButton.innerHTML;
            refreshButton.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>' + (force ? 'Generating…' : 'Loading…');
            showLoading(force ? 'Refreshing live metrics and asking VendoAI for new ideas…' : 'Comparing recent activity with this machine’s history…');
            try {
                const request = force
                    ? fetch(endpoint, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-CSRF-Token': csrfToken },
                        body: new URLSearchParams({ feature: 'off_peak', action: 'refresh' }).toString()
                    })
                    : fetch(endpoint, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } });
                const response = await request;
                const payload = await response.json();
                if (!response.ok || !payload.success) throw new Error(payload.message || 'Could not load off-peak data.');
                render(payload);
            } catch (error) {
                showError(error && error.message ? error.message : 'Off-peak data is temporarily unavailable. Try again shortly.');
            } finally {
                busy = false;
                refreshButton.disabled = false;
                refreshButton.innerHTML = oldHtml;
            }
        }

        refreshButton.addEventListener('click', function () {
            if (currentResponse && currentResponse.machine) {
                try { localStorage.removeItem(dismissedKey(currentResponse)); } catch (_) {}
            }
            load(true);
        });

        dismissButton.addEventListener('click', function () {
            if (!currentResponse || !Array.isArray(currentResponse.suggestions) || !currentResponse.suggestions.length) return;
            try { localStorage.setItem(dismissedKey(currentResponse), '1'); } catch (_) {}
            render(currentResponse);
        });

        load(false);
    });
})();
