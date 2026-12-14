(() => {
    'use strict';

    document.addEventListener('DOMContentLoaded', () => {
        const modal = document.getElementById('recordCashModal');
        const form = document.getElementById('recordCashCollectionForm');
        if (!modal || !form) return;

        const machineSelect = modal.querySelector('select[name="machine_id"]');
        const machineHidden = modal.querySelector('input[name="machine_id"]');
        const cashInput = document.getElementById('modalCashInput');
        const notesInput = document.getElementById('modalNotesInput');
        const notesRequired = document.getElementById('modalNotesRequired');
        const saveButton = document.getElementById('modalSaveBtn');
        const collectAllButton = document.getElementById('modalCollectAll');
        const collectAllLabel = document.getElementById('modalCollectAllLabel');
        const collectAllAmount = document.getElementById('modalCollectAllAmount');
        const cashError = document.getElementById('modalCashError');
        const banner = document.getElementById('modalValidationBanner');
        const bannerIcon = document.getElementById('modalBannerIcon');
        const bannerText = document.getElementById('modalBannerText');
        const statExpected = document.getElementById('modalStatExpected');
        const statEntered = document.getElementById('modalStatEntered');
        const statDiff = document.getElementById('modalStatDiff');
        const statDiffSub = document.getElementById('modalStatDiffSub');
        const balanceUrl = form.dataset.balanceUrl;

        let expectedCents = 0;
        let maxCollectCents = 0;
        let balanceReady = false;
        let fetchFailed = false;
        let submitting = false;
        let requestSequence = 0;
        let lastAcceptedValue = '';
        let lockedBalanceMessage = 'No machine balance is available to collect.';

        const money = cents => '₱' + (cents / 100).toLocaleString('en-PH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });

        function machineId() {
            return Number.parseInt(machineSelect ? machineSelect.value : (machineHidden ? machineHidden.value : '0'), 10) || 0;
        }

        function setBanner(kind, message) {
            const styles = {
                info: ['alert-info', 'rgba(6, 182, 212, 0.12)', '#22d3ee', 'bi-info-circle-fill text-info'],
                success: ['alert-success', 'rgba(16, 185, 129, 0.15)', '#34d399', 'bi-check-circle-fill text-success'],
                warning: ['alert-warning', 'rgba(245, 158, 11, 0.15)', '#fbbf24', 'bi-exclamation-triangle-fill text-warning'],
                danger: ['alert-danger', 'rgba(239, 68, 68, 0.15)', '#f87171', 'bi-exclamation-triangle-fill text-danger']
            }[kind];
            banner.className = 'alert ' + styles[0] + ' py-2 px-3 small mb-3 d-flex align-items-center gap-2 border-0';
            banner.style.background = styles[1];
            banner.style.color = styles[2];
            bannerIcon.className = 'bi ' + styles[3] + ' flex-shrink-0';
            bannerText.textContent = message;
        }

        function parsedAmountCents() {
            const raw = cashInput.value.trim();
            if (!/^\d+$/.test(raw)) return null;
            const amount = Number(raw);
            if (!Number.isSafeInteger(amount) || amount <= 0 || amount % 5 !== 0) return null;
            const cents = amount * 100;
            return cents <= maxCollectCents ? cents : null;
        }

        // A prefix is valid if it is already an allowed amount or appending digits can
        // still produce a positive multiple of ₱5 no greater than the machine balance.
        function canCompleteAmount(prefix) {
            if (prefix === '') return true;
            if (!/^\d+$/.test(prefix) || !balanceReady || fetchFailed || maxCollectCents < 500) return false;
            const value = Number(prefix);
            const maxPesos = Math.floor(maxCollectCents / 100);
            if (!Number.isSafeInteger(value)) return false;
            if (value > 0 && value <= maxPesos && value % 5 === 0) return true;
            if (value === 0) return maxPesos >= 5; // permits an intermediate leading zero, e.g. 05
            return value * 10 <= maxPesos; // appending 0 creates the next denomination-compatible prefix
        }

        function candidateWithInsertion(data) {
            const start = cashInput.selectionStart ?? cashInput.value.length;
            const end = cashInput.selectionEnd ?? start;
            return cashInput.value.slice(0, start) + data + cashInput.value.slice(end);
        }

        function blockedEntryMessage(candidate) {
            const numeric = Number(candidate);
            if (/^\d+$/.test(candidate) && Number.isFinite(numeric) && numeric * 100 > expectedCents) {
                return 'Cannot exceed machine balance (' + money(expectedCents) + ').';
            }
            return 'That entry cannot form a valid ₱5 increment within the machine balance.';
        }

        function resetAmountsForLockedBalance(message) {
            expectedCents = 0;
            maxCollectCents = 0;
            balanceReady = false;
            fetchFailed = true;
            cashInput.value = '';
            lastAcceptedValue = '';
            cashInput.disabled = true;
            cashInput.setCustomValidity('');
            collectAllAmount.textContent = money(0);
            collectAllButton.disabled = true;
            saveButton.disabled = true;
            statEntered.textContent = money(0);
            statDiff.textContent = money(0);
            statDiff.className = 'font-monospace fw-bold fs-6 text-slate-400';
            statDiffSub.textContent = 'waiting for count';
            statDiffSub.className = 'small text-muted d-block';
            notesRequired.classList.add('d-none');
            cashError.textContent = message;
            lockedBalanceMessage = message;
            setBanner('danger', message);
        }

        function evaluate() {
            const enteredCents = parsedAmountCents();
            cashError.textContent = '';
            cashInput.setCustomValidity('');

            if (enteredCents === null) {
                cashError.textContent = cashInput.disabled
                    ? lockedBalanceMessage
                    : (cashInput.value.trim() === ''
                        ? 'Please enter an amount in ₱5 increments.'
                        : 'Enter a whole-peso amount in ₱5 increments, up to ' + money(maxCollectCents) + '.');
                cashInput.setCustomValidity(cashInput.disabled ? '' : cashError.textContent);
                statEntered.textContent = money(0);
                statDiff.textContent = money(0);
                statDiff.className = 'font-monospace fw-bold fs-6 text-slate-400';
                statDiffSub.textContent = cashInput.value.trim() !== '' && canCompleteAmount(cashInput.value.trim())
                    ? 'continue typing to complete a ₱5 multiple'
                    : 'waiting for count';
                statDiffSub.className = 'small text-muted d-block';
                notesRequired.classList.add('d-none');
                setBanner(cashInput.disabled ? 'danger' : 'info', cashInput.disabled
                    ? lockedBalanceMessage
                    : (cashInput.value.trim() !== '' && canCompleteAmount(cashInput.value.trim())
                        ? 'Continue typing a valid ₱5 or ₱10 coin total.'
                        : 'Enter a positive whole-peso amount in ₱5 increments.'));
                saveButton.disabled = true;
                return;
            }

            statEntered.textContent = money(enteredCents);
            if (!balanceReady || fetchFailed) {
                saveButton.disabled = true;
                return;
            }

            const difference = enteredCents - expectedCents;
            collectAllButton.disabled = maxCollectCents <= 0;
            notesRequired.classList.toggle('d-none', difference >= 0);

            if (difference === 0) {
                statDiff.textContent = '₱0.00';
                statDiff.className = 'font-monospace fw-bold fs-6 text-success';
                statDiffSub.textContent = 'Perfect match';
                statDiffSub.className = 'small text-success d-block';
                setBanner('success', 'Counts match exactly.');
            } else if (difference < 0) {
                const shortage = Math.abs(difference);
                statDiff.textContent = '-' + money(shortage);
                statDiff.className = 'font-monospace fw-bold fs-6 text-warning';
                statDiffSub.textContent = 'Shortage / Missing';
                statDiffSub.className = 'small text-warning d-block';
                setBanner('warning', 'Shortage of ' + money(shortage) + '. Please explain in Notes if change was left inside.');
            } else {
                statDiff.textContent = '+' + money(difference);
                statDiff.className = 'font-monospace fw-bold fs-6 text-warning';
                statDiffSub.textContent = 'Surplus / Over-collect';
                statDiffSub.className = 'small text-warning d-block';
                setBanner('danger', 'Collected amount exceeds the machine total by ' + money(difference) + '. Surplus collections are blocked; check the count and machine records.');
            }

            const notesValid = difference >= 0 || notesInput.value.trim().length > 0;
            const amountAllowed = enteredCents > 0 && enteredCents <= maxCollectCents && expectedCents > 0;
            saveButton.disabled = submitting || !amountAllowed || !notesValid;
            cashError.textContent = difference > 0
                ? 'Cannot exceed machine total (' + money(expectedCents) + ').'
                : (difference < 0 && !notesValid ? 'Please explain the shortage in Notes before saving.' : '');
            if (cashError.textContent) cashInput.setCustomValidity(cashError.textContent);
        }

        async function fetchBalance() {
            const id = machineId();
            const sequence = ++requestSequence;
            expectedCents = 0;
            maxCollectCents = 0;
            balanceReady = false;
            fetchFailed = false;
            lockedBalanceMessage = 'Loading the machine balance…';
            cashInput.value = '';
            lastAcceptedValue = '';
            cashInput.disabled = true;
            cashInput.setCustomValidity('');
            saveButton.disabled = true;
            collectAllButton.disabled = true;
            collectAllAmount.textContent = money(0);
            statEntered.textContent = money(0);
            statDiff.textContent = money(0);
            statDiffSub.textContent = 'waiting for count';
            statExpected.innerHTML = '<span class="spinner-border spinner-border-sm text-info" role="status" aria-label="Loading balance"></span>';
            setBanner('info', 'Loading the current machine balance…');
            if (id <= 0) {
                statExpected.textContent = 'Unavailable';
                resetAmountsForLockedBalance('No machine balance is available to collect.');
                return;
            }

            try {
                const response = await fetch(balanceUrl + '?machine_id=' + encodeURIComponent(id), {
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin'
                });
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.error || 'Could not load machine balance.');
                if (sequence !== requestSequence) return;
                if (result.expected_balance === null || result.expected_balance === undefined || result.expected_balance === '') {
                    throw new Error('Machine balance is unavailable.');
                }
                const rawBalance = Number(result.expected_balance);
                if (!Number.isFinite(rawBalance) || rawBalance < 0) throw new Error('Machine balance is unavailable.');
                expectedCents = Math.round(rawBalance * 100);
                maxCollectCents = Math.floor(expectedCents / 500) * 500;
                balanceReady = true;
                statExpected.textContent = money(expectedCents);
                collectAllAmount.textContent = money(maxCollectCents);
                if (collectAllLabel) collectAllLabel.textContent = maxCollectCents === expectedCents ? 'Collect All: ' : 'Max valid amount: ';
                if (expectedCents <= 0) {
                    resetAmountsForLockedBalance('No cash is available in this machine to collect.');
                    statExpected.textContent = money(0);
                    return;
                }
                if (maxCollectCents < 500) {
                    resetAmountsForLockedBalance('Machine balance is below the minimum accepted ₱5 coin amount.');
                    statExpected.textContent = money(expectedCents);
                    return;
                }
                fetchFailed = false;
                cashInput.disabled = false;
                collectAllButton.disabled = false;
                evaluate();
            } catch (error) {
                if (sequence !== requestSequence) return;
                statExpected.textContent = 'Error';
                resetAmountsForLockedBalance('Could not load the machine balance. No cash can be collected until it is available.');
                statExpected.textContent = 'Unavailable';
            }
        }

        cashInput.addEventListener('beforeinput', event => {
            if (event.inputType.startsWith('delete') || event.data === null) return;
            if (!balanceReady || fetchFailed || cashInput.disabled) {
                event.preventDefault();
                return;
            }
            if (!/^[0-9]+$/.test(event.data) || !canCompleteAmount(candidateWithInsertion(event.data))) {
                event.preventDefault();
                cashError.textContent = blockedEntryMessage(candidateWithInsertion(event.data));
            }
        });
        cashInput.addEventListener('keydown', event => {
            if (event.ctrlKey || event.metaKey || event.altKey || event.key.length !== 1) return;
            if (!/[0-9]/.test(event.key) || !canCompleteAmount(candidateWithInsertion(event.key))) {
                event.preventDefault();
                cashError.textContent = blockedEntryMessage(candidateWithInsertion(event.key));
            }
        });
        cashInput.addEventListener('input', () => {
            const current = cashInput.value.trim();
            if (!canCompleteAmount(current)) cashInput.value = lastAcceptedValue;
            else lastAcceptedValue = current;
            evaluate();
        });
        cashInput.addEventListener('paste', event => {
            const pasted = (event.clipboardData || window.clipboardData).getData('text').trim();
            if (!canCompleteAmount(candidateWithInsertion(pasted))) {
                event.preventDefault();
                cashError.textContent = blockedEntryMessage(candidateWithInsertion(pasted));
            }
        });
        notesInput.addEventListener('input', evaluate);
        collectAllButton.addEventListener('click', () => {
            if (!balanceReady || maxCollectCents <= 0) return;
            cashInput.value = String(maxCollectCents / 100);
            lastAcceptedValue = cashInput.value;
            evaluate();
            cashInput.focus();
        });
        if (machineSelect) machineSelect.addEventListener('change', () => {
            cashInput.value = '';
            notesInput.value = '';
            evaluate();
            fetchBalance();
        });
        modal.addEventListener('shown.bs.modal', () => {
            fetchBalance();
            cashInput.focus();
        });
        form.addEventListener('submit', event => {
            evaluate();
            if (saveButton.disabled || !form.reportValidity()) {
                event.preventDefault();
                return;
            }
            if (submitting) {
                event.preventDefault();
                return;
            }
            submitting = true;
            saveButton.disabled = true;
            saveButton.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span><span>Saving…</span>';
        });
    });
})();
