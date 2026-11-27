(function () {
    const Api = window.DashboardApi;
    const Theme = window.DashboardTheme;
    const Render = window.DashboardRender;
    const Modal = window.DashboardModal;
    const ws = window.OpsControl.workspace || {};
    const isHq = !!(ws.isHq || window.OpsControl?.auth?.isHq);

    let appState = {
        maintenance: window.OpsControl.initialState?.maintenance || [],
        licences: window.OpsControl.initialState?.licences || [],
        rcsa: (window.OpsControl.initialState?.rcsa || []).filter((row) => row.branch === ws.branch),
    };
    let dashboardOptions = window.OpsControl.initialOptions || {};
    const RCSA_STATUSES = ['YES', 'NO', 'N/A', 'N/E'];

    function showToast(msg) {
        const toast = document.getElementById('toast');
        const toastMsg = document.getElementById('toastMessage');
        if (!toast || !toastMsg) return;
        toastMsg.textContent = msg;
        toast.classList.remove('translate-y-20', 'opacity-0', 'pointer-events-none');
        setTimeout(() => toast.classList.add('translate-y-20', 'opacity-0', 'pointer-events-none'), 3000);
    }

    function markSaved(message = 'All changes saved') {
        const hint = document.getElementById('workspaceSaveHint');
        if (hint) {
            const time = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
            hint.innerHTML = `<i class="fa-solid fa-check mr-1"></i>Saved · ${time}`;
            hint.classList.remove('text-slate-500');
            hint.classList.add('text-emerald-700', 'dark:text-emerald-400');
        }
        showToast(message);
    }

    async function saveWorkspace() {
        const btn = document.getElementById('workspaceSaveBtn');
        if (btn) {
            btn.disabled = true;
            btn.classList.add('opacity-70');
        }
        try {
            const result = await Api.loadState();
            const rows = (result.state?.rcsa || []).filter((row) => row.branch === ws.branch);
            appState.rcsa = rows;
            if (result.options) dashboardOptions = result.options;
            renderApp();
            markSaved('All changes are saved.');
            setTimeout(() => {
                window.location.href = `${window.OpsControl.routes.dashboard}?tab=rcsa`;
            }, 450);
        } catch (error) {
            if (btn) {
                btn.disabled = false;
                btn.classList.remove('opacity-70');
            }
            throw error;
        }
    }

    function syncSubmitVisibility() {
        const submitBtn = document.getElementById('workspaceSubmitBtn');
        if (!submitBtn) return;
        const allowed = !!ws.canSubmit && (ws.phase === 'submit' || ws.checklist?.phase === 'submit');
        submitBtn.classList.toggle('hidden', !allowed);
        submitBtn.disabled = !allowed;
        submitBtn.dataset.canSubmit = allowed ? '1' : '0';
    }

    function fillSelect(selectId, values, firstLabel, selectedValue = null) {
        const select = document.getElementById(selectId);
        if (!select) return;
        const current = selectedValue ?? select.value;
        const options = [`<option value="ALL">${Render.escapeHtml(firstLabel)}</option>`];
        values.forEach((value) => {
            options.push(`<option value="${Render.escapeHtml(value)}">${Render.escapeHtml(value)}</option>`);
        });
        select.innerHTML = options.join('');
        if ([...select.options].some((option) => option.value === current)) {
            select.value = current;
        }
    }

    function setupWorkspaceFilters() {
        const categories = dashboardOptions.rcsaCategories || dashboardOptions.categories || [];
        fillSelect('categoryFilter', categories, 'All Categories');
        fillSelect('statusFilter', RCSA_STATUSES, 'All Statuses');

        if (isHq) {
            const branches = dashboardOptions.branches || [];
            fillSelect('branchFilter', branches, 'Select branch', ws.branch);
            const branchFilter = document.getElementById('branchFilter');
            if (branchFilter) {
                branchFilter.value = ws.branch;
                branchFilter.addEventListener('change', () => {
                    const next = branchFilter.value;
                    if (!next || next === 'ALL' || next === ws.branch) {
                        branchFilter.value = ws.branch;
                        return;
                    }
                    window.location.href = `/rcsa/workspace/${ws.periodId}?branch=${encodeURIComponent(next)}`;
                });
            }
        }

        ['searchInput', 'categoryFilter', 'statusFilter', 'completenessFilter', 'targetFilter'].forEach((id) => {
            const element = document.getElementById(id);
            if (!element || element.dataset.filterBound) return;
            element.addEventListener('input', renderApp);
            element.addEventListener('change', renderApp);
            element.dataset.filterBound = '1';
        });

        document.getElementById('workspaceClearFilters')?.addEventListener('click', () => {
            const search = document.getElementById('searchInput');
            if (search) search.value = '';
            ['categoryFilter', 'statusFilter', 'completenessFilter', 'targetFilter'].forEach((id) => {
                const el = document.getElementById(id);
                if (el) el.value = 'ALL';
            });
            if (isHq) {
                const branchFilter = document.getElementById('branchFilter');
                if (branchFilter) branchFilter.value = ws.branch;
            }
            renderApp();
        });
    }

    function isBlank(value) {
        return !value || String(value).trim() === '' || String(value).trim() === '-';
    }

    function parseTargetDate(value) {
        if (isBlank(value)) return null;
        const date = new Date(`${value}T00:00:00`);
        return Number.isNaN(date.getTime()) ? null : date;
    }

    function matchesCompleteness(item, completeness) {
        if (completeness === 'ALL') return true;
        const missingRemarks = isBlank(item.remarks);
        const missingAction = isBlank(item.actionPlan);
        const missingTarget = isBlank(item.targetDate);

        switch (completeness) {
            case 'needs_attention':
                return item.status === 'NO' || item.status === 'N/E';
            case 'missing_remarks':
                return missingRemarks;
            case 'missing_action':
                return missingAction;
            case 'missing_target':
                return missingTarget;
            case 'incomplete':
                return (item.status === 'NO' || item.status === 'N/E')
                    && (missingRemarks || missingAction || missingTarget);
            default:
                return true;
        }
    }

    function matchesTarget(item, target) {
        if (target === 'ALL') return true;
        const date = parseTargetDate(item.targetDate);
        const now = new Date();
        now.setHours(0, 0, 0, 0);

        switch (target) {
            case 'has_date':
                return !!date;
            case 'no_date':
                return !date;
            case 'overdue':
                return !!date && date < now;
            case 'this_month':
                return !!date
                    && date.getFullYear() === now.getFullYear()
                    && date.getMonth() === now.getMonth();
            default:
                return true;
        }
    }

    function renderApp() {
        const search = (document.getElementById('searchInput')?.value || '').toLowerCase().trim();
        const category = document.getElementById('categoryFilter')?.value || 'ALL';
        const status = document.getElementById('statusFilter')?.value || 'ALL';
        const completeness = document.getElementById('completenessFilter')?.value || 'ALL';
        const target = document.getElementById('targetFilter')?.value || 'ALL';

        const data = appState.rcsa.filter((item) => {
            if (item.branch !== ws.branch) return false;

            const haystack = [
                item.item,
                item.remarks,
                item.actionPlan,
                item.category,
                item.targetDate,
            ].filter(Boolean).join(' ').toLowerCase();
            const textMatch = !search || haystack.includes(search);
            const catMatch = category === 'ALL' || item.category === category;
            const statusMatch = status === 'ALL' || item.status === status;

            return textMatch
                && catMatch
                && statusMatch
                && matchesCompleteness(item, completeness)
                && matchesTarget(item, target);
        });

        Render.renderRcsaTable(data, true, { hideBranch: !isHq, allowDelete: isHq });
    }

    function upsert(record) {
        const index = appState.rcsa.findIndex((row) => Number(row.id) === Number(record.id));
        if (index >= 0) appState.rcsa[index] = record;
        else appState.rcsa.unshift(record);
    }

    async function submitWorkspace() {
        const phase = ws.phase || ws.checklist?.phase;
        if (!ws.canSubmit || phase !== 'submit') {
            const opens = ws.checklist?.submitOpensLabel || ws.checklist?.period?.submitOpensLabel || 'the 1st of next month';
            throw new Error(`Submit opens ${opens}. Keep preparing and use Save until then.`);
        }
        const ok = await window.DashboardConfirm.submit(
            `Submit the ${ws.checklist?.period?.label || 'monthly'} RCSA report for ${ws.branch}?`,
            'Submit monthly report'
        );
        if (!ok) return;
        const response = await fetch(`${window.OpsControl.routes.reportPeriods}/${ws.periodId}/submit`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': window.OpsControl.csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ branch: ws.branch, submittedBy: 'Branch User' }),
        });
        const payload = await response.json();
        if (!response.ok) throw new Error(payload.message || 'Submit failed.');
        showToast('Submitted.');
        setTimeout(() => {
            window.location.href = `${window.OpsControl.routes.dashboard}?tab=rcsa`;
        }, 600);
    }

    window.addEventListener('DOMContentLoaded', () => {
        Theme.initTheme();
        setupWorkspaceFilters();

        document.querySelectorAll('[data-action="open-add"]').forEach((btn) => {
            btn.addEventListener('click', () => Modal.openAddModal('rcsa', dashboardOptions, ws.branch));
        });
        document.querySelectorAll('[data-action="close-modal"]').forEach((btn) => {
            btn.addEventListener('click', () => Modal.closeModal());
        });
        Modal.bindDestinationEvents(() => dashboardOptions, () => ws.branch);

        document.getElementById('unifiedForm')?.addEventListener('submit', async (event) => {
            event.preventDefault();
            try {
                const collected = Modal.collectFormPayload();
                collected.payload.branch = ws.branch;
                collected.module = 'rcsa';
                if (collected.itemId) {
                    const result = await Api.updateRecord('rcsa', collected.itemId, collected.payload);
                    upsert(result.record);
                    markSaved('Updated and saved.');
                } else {
                    const result = await Api.createRecord('rcsa', collected.payload);
                    upsert(result.record);
                    if (result.record?.approvalStatus === 'pending') {
                        markSaved('Submitted for Head Office approval.');
                    } else {
                        markSaved('Saved.');
                    }
                }
                Modal.closeModal();
                renderApp();
            } catch (error) {
                showToast(error.message || 'Save failed.');
            }
        });

        document.addEventListener('change', async (event) => {
            const target = event.target;
            if (target?.matches('[data-inline-status="rcsa"]')) {
                Render.applyRcsaStatusColor(target, target.value);
                try {
                    const result = await Api.updateStatus('rcsa', target.dataset.id, target.value);
                    upsert(result.record);
                    renderApp();
                    markSaved(`Saved · ${target.value}`);
                } catch (error) {
                    showToast(error.message || 'Update failed.');
                }
            }
            if (target?.id === 'rcsaStatus') {
                Render.applyRcsaStatusColor(target, target.value);
            }
        });

        document.addEventListener('click', async (event) => {
            const editBtn = event.target.closest('[data-edit="rcsa"]');
            if (editBtn) {
                Modal.openEditModal('rcsa', editBtn.dataset.id, appState, dashboardOptions, ws.branch);
                return;
            }
            const deleteBtn = event.target.closest('[data-delete="rcsa"]');
            if (deleteBtn) {
                const ok = await window.DashboardConfirm.danger(
                    'This RCSA item will be removed permanently.',
                    'Delete record'
                );
                if (!ok) return;
                try {
                    await Api.deleteRecord('rcsa', deleteBtn.dataset.id);
                    appState.rcsa = appState.rcsa.filter((row) => Number(row.id) !== Number(deleteBtn.dataset.id));
                    renderApp();
                    showToast('Deleted.');
                } catch (error) {
                    showToast(error.message || 'Delete failed.');
                }
            }
        });

        document.getElementById('workspaceSaveBtn')?.addEventListener('click', async () => {
            try {
                await saveWorkspace();
            } catch (error) {
                showToast(error.message || 'Save failed.');
            }
        });

        document.getElementById('workspaceSubmitBtn')?.addEventListener('click', async () => {
            try {
                await submitWorkspace();
            } catch (error) {
                showToast(error.message || 'Submit failed.');
            }
        });

        syncSubmitVisibility();
        renderApp();
    });
})();
