'use strict';

(() => {
    const root = document.querySelector('#dbm-app');
    if (!root) {
        return;
    }

    const csrfToken = root.dataset.csrf || '';
    const apiUrl = root.dataset.api || 'db_manager_api.php';
    const flashBox = document.querySelector('#dbm-flash');
    const progressWrap = document.querySelector('#dbm-progress-wrap');
    const progressBar = document.querySelector('#dbm-progress-bar');
    const progressLabel = document.querySelector('#dbm-progress-label');

    let currentPreviewToken = '';
    let currentPlans = [];

    const esc = (val) => String(val ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

    const formatBytes = (bytes) => {
        const num = Number(bytes) || 0;
        if (num < 1024) return `${num} B`;
        if (num < 1048576) return `${(num / 1024).toFixed(1)} KB`;
        return `${(num / 1048576).toFixed(2)} MB`;
    };

    const showAlert = (type, text) => {
        if (!flashBox) return;
        flashBox.innerHTML = `<div class="dbm-alert dbm-alert-${esc(type)}" role="status">${esc(text)}</div>`;
        flashBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    };

    const setProgress = (pct, label) => {
        if (!progressWrap || !progressBar || !progressLabel) return;
        if (pct === null) {
            progressWrap.classList.add('dbm-hidden');
            return;
        }
        progressWrap.classList.remove('dbm-hidden');
        progressBar.style.width = `${Math.max(0, Math.min(100, pct))}%`;
        progressLabel.textContent = label || '';
    };

    const apiFetch = async (action, options = {}) => {
        const { method = 'GET', body = null } = options;
        const url = method === 'GET' ? `${apiUrl}?action=${encodeURIComponent(action)}` : apiUrl;
        const headers = {};
        if (method === 'POST') {
            headers['X-CSRF-Token'] = csrfToken;
        }
        let finalBody = body;
        if (method === 'POST' && !(body instanceof FormData)) {
            const fd = new FormData();
            fd.append('action', action);
            fd.append('csrf_token', csrfToken);
            if (body && typeof body === 'object') {
                Object.entries(body).forEach(([k, v]) => fd.append(k, String(v)));
            }
            finalBody = fd;
        } else if (finalBody instanceof FormData) {
            if (!finalBody.has('action')) finalBody.append('action', action);
            if (!finalBody.has('csrf_token')) finalBody.append('csrf_token', csrfToken);
        }
        const resp = await fetch(url, { method, headers, body: finalBody, credentials: 'same-origin' });
        const json = await resp.json().catch(() => ({ ok: false, error: `Server returned HTTP ${resp.status}.` }));
        if (!resp.ok && !json.error) {
            json.error = `Request failed (HTTP ${resp.status}).`;
        }
        return json;
    };

    // Tab switching
    const tabs = Array.from(document.querySelectorAll('.dbm-tab'));
    const panels = Array.from(document.querySelectorAll('.dbm-tab-panel'));
    const activateTab = (name) => {
        tabs.forEach((t) => t.classList.toggle('is-active', t.dataset.tab === name));
        panels.forEach((p) => p.classList.toggle('is-active', p.dataset.panel === name));
    };
    tabs.forEach((t) => t.addEventListener('click', () => activateTab(t.dataset.tab)));

    const renderStatus = (data) => {
        const conn = data.diagnostics?.connection || {};
        const schema = data.diagnostics?.schema || {};
        const env = data.diagnostics?.environment || {};
        const lims = data.diagnostics?.limitations || [];

        const setText = (id, value) => {
            const el = document.getElementById(id);
            if (el) el.textContent = value;
        };

        setText('dbm-stat-status', conn.connected ? 'Connected' : 'Disconnected');
        const statusBadge = document.getElementById('dbm-stat-env');
        if (statusBadge) {
            statusBadge.textContent = `${conn.environment || 'unknown'} · ${conn.mysql_version || ''}`;
        }
        setText('dbm-stat-db', schema.database || '—');
        setText('dbm-stat-host', `${conn.host || ''}:${conn.port || 3306}`);
        setText('dbm-stat-tables', String(schema.total_tables ?? 0));
        setText('dbm-stat-cols', `${schema.total_columns ?? 0} total columns`);
        setText('dbm-stat-version', schema.schema_version || '—');
        setText('dbm-stat-expected', `Expected: ${schema.expected_version || ''}`);

        const missingSummary = document.getElementById('dbm-missing-summary');
        if (missingSummary) {
            const mt = schema.missing_tables || [];
            const mcCount = Number(schema.missing_columns_count || 0);
            if (schema.up_to_date && mt.length === 0 && mcCount === 0) {
                missingSummary.innerHTML = '<div class="dbm-alert dbm-alert-success">All core tables, columns, and schema version checks are up to date.</div>';
            } else {
                const parts = [];
                if (mt.length) parts.push(`<strong>Missing tables (${mt.length}):</strong> ${mt.map(esc).join(', ')}`);
                if (mcCount) {
                    const colList = Object.entries(schema.missing_columns || {})
                        .map(([tbl, cols]) => `${esc(tbl)} (${Object.keys(cols).map(esc).join(', ')})`).join('; ');
                    parts.push(`<strong>Missing columns (${mcCount}):</strong> ${colList}`);
                }
                if (schema.schema_version !== schema.expected_version) {
                    parts.push(`<strong>Version mismatch:</strong> ${esc(schema.schema_version)} → ${esc(schema.expected_version)}`);
                }
                missingSummary.innerHTML = `<div class="dbm-alert dbm-alert-warning">${parts.join('<br>')}</div>`;
            }
        }

        // Tables list
        const tablesBody = document.getElementById('dbm-tables-body');
        if (tablesBody) {
            const rows = data.tables || [];
            tablesBody.innerHTML = rows.length ? rows.map((t) => `
                <tr>
                    <td class="dbm-mono"><strong>${esc(t.name)}</strong></td>
                    <td><span class="dbm-badge ${t.is_core ? 'dbm-badge-info' : 'dbm-badge-secondary'}">${t.is_core ? 'Core' : 'Dynamic'}</span></td>
                    <td>${esc(t.engine)}</td>
                    <td>${Number(t.column_count)}</td>
                    <td>${Number(t.index_count)}</td>
                    <td>${Number(t.fk_count)}</td>
                    <td>${Number(t.estimated_rows)}</td>
                </tr>`).join('') : '<tr><td colspan="7" class="dbm-muted">No tables detected.</td></tr>';
        }

        // History
        const histBody = document.getElementById('dbm-history-body');
        if (histBody) {
            const hist = data.history || [];
            histBody.innerHTML = hist.length ? hist.map((m) => {
                const badgeClass = m.status === 'applied' ? 'dbm-badge-success' : (m.status === 'rolled_back' ? 'dbm-badge-warning' : 'dbm-badge-danger');
                const rollbackBtn = (Number(m.can_rollback) === 1 && m.status === 'applied')
                    ? `<button class="dbm-btn dbm-btn-sm dbm-btn-danger-outline" data-rollback="${Number(m.id)}">Safe Rollback</button>`
                    : '<span class="dbm-muted">—</span>';
                return `<tr>
                    <td>#${Number(m.id)}</td>
                    <td><span class="dbm-badge dbm-badge-secondary">${esc(m.source_type)}</span></td>
                    <td>${esc(m.source_name || '')}<br><span class="dbm-muted">${esc(m.summary)}</span>${m.error_message ? `<br><span class="dbm-badge dbm-badge-danger">${esc(m.error_message)}</span>` : ''}</td>
                    <td><span class="dbm-badge ${badgeClass}">${esc(m.status)}</span></td>
                    <td>+${Number(m.tables_created)}T / +${Number(m.columns_added)}C</td>
                    <td>${Number(m.duration_ms)} ms</td>
                    <td>${esc(m.executed_by_name)}<br><span class="dbm-muted">${esc(m.created_at)}</span></td>
                    <td>${rollbackBtn}</td>
                </tr>`;
            }).join('') : '<tr><td colspan="8" class="dbm-muted">No migrations recorded yet.</td></tr>';
            histBody.querySelectorAll('[data-rollback]').forEach((btn) => {
                btn.addEventListener('click', () => runRollback(Number(btn.dataset.rollback)));
            });
        }

        // Backups
        const backupBody = document.getElementById('dbm-backups-body');
        if (backupBody) {
            const backups = data.backups || [];
            backupBody.innerHTML = backups.length ? backups.map((b) => `
                <tr>
                    <td class="dbm-mono">${esc(b.file_name)}</td>
                    <td>${formatBytes(b.size)}</td>
                    <td>${esc(b.created_at)} UTC</td>
                    <td>
                        <a class="dbm-btn dbm-btn-sm dbm-btn-outline" href="${esc(apiUrl)}?action=download_backup&file=${encodeURIComponent(b.file_name)}">Download</a>
                        <button class="dbm-btn dbm-btn-sm dbm-btn-primary" data-restore="${esc(b.file_name)}">Restore</button>
                    </td>
                </tr>`).join('') : '<tr><td colspan="4" class="dbm-muted">No backups created yet.</td></tr>';
            backupBody.querySelectorAll('[data-restore]').forEach((btn) => {
                btn.addEventListener('click', () => runRestore(btn.dataset.restore));
            });
        }

        // Diagnostics
        const diagBox = document.getElementById('dbm-diagnostics-box');
        if (diagBox) {
            const perms = conn.permissions || {};
            const permBadges = ['select', 'insert', 'update', 'delete', 'create', 'alter', 'index', 'drop', 'create_database']
                .map((p) => `<li class="dbm-badge ${perms[p] ? 'dbm-badge-success' : 'dbm-badge-warning'}">${esc(p.toUpperCase())}: ${perms[p] ? 'Yes' : 'No'}</li>`).join('');
            const extBadges = Object.entries(env.extensions || {})
                .map(([k, v]) => `<li class="dbm-badge ${v ? 'dbm-badge-success' : 'dbm-badge-danger'}">${esc(k)}: ${v ? 'ON' : 'OFF'}</li>`).join('');
            const limHtml = lims.length
                ? `<div class="dbm-alert dbm-alert-warning" style="margin-top:1rem;"><strong>Detected limitations / notices:</strong><ul style="margin:0.4rem 0 0 1.2rem;">${lims.map((l) => `<li>${esc(l)}</li>`).join('')}</ul></div>`
                : '<div class="dbm-alert dbm-alert-success" style="margin-top:1rem;">No hosting limitations detected.</div>';

            diagBox.innerHTML = `
                <div class="dbm-grid-2">
                    <div>
                        <p><strong>PHP Version:</strong> ${esc(env.php_version)}</p>
                        <p><strong>MySQL / MariaDB:</strong> ${esc(conn.mysql_version)}</p>
                        <p><strong>Environment:</strong> ${esc(env.app_env)} (DB mode: ${esc(conn.environment)})</p>
                        <p><strong>Upload Max:</strong> ${esc(env.upload_max_filesize)} · <strong>POST Max:</strong> ${esc(env.post_max_size)}</p>
                        <p><strong>Memory Limit:</strong> ${esc(env.memory_limit)} · <strong>Max Execution:</strong> ${esc(env.max_execution_time)}s</p>
                        <p><strong>Backup Storage:</strong> <span class="dbm-badge ${env.backup_dir_writable ? 'dbm-badge-success' : 'dbm-badge-warning'}">${env.backup_dir_writable ? 'Writable' : 'Will create on demand'}</span></p>
                    </div>
                    <div>
                        <strong>Database Privileges</strong>
                        <ul class="dbm-chip-list">${permBadges}</ul>
                        <div style="margin-top:1rem;"><strong>PHP Extensions</strong></div>
                        <ul class="dbm-chip-list">${extBadges}</ul>
                    </div>
                </div>
                ${limHtml}
            `;
        }
    };

    const loadStatus = async () => {
        try {
            const data = await apiFetch('status');
            if (!data.ok) {
                showAlert('danger', data.error || 'Could not load database status.');
                return;
            }
            renderStatus(data);
        } catch (err) {
            showAlert('danger', `Network error loading database status: ${err.message}`);
        }
    };

    const btnRefresh = document.getElementById('dbm-btn-refresh');
    if (btnRefresh) {
        btnRefresh.addEventListener('click', () => loadStatus());
    }

    const btnPreviewSync = document.getElementById('dbm-btn-preview-sync');
    const syncPreviewBox = document.getElementById('dbm-sync-preview');
    if (btnPreviewSync && syncPreviewBox) {
        btnPreviewSync.addEventListener('click', async () => {
            setProgress(35, 'Analyzing current database schema...');
            const res = await apiFetch('preview_sync', { method: 'POST' });
            setProgress(null);
            if (!res.ok) {
                showAlert('danger', res.error || 'Preview failed.');
                return;
            }
            const p = res.preview;
            if (p.up_to_date) {
                syncPreviewBox.innerHTML = '<div class="dbm-alert dbm-alert-success">No changes needed — database schema matches expected version.</div>';
            } else {
                const sqlText = p.statements.map((s) => `${s.sql};`).join('\n\n');
                syncPreviewBox.innerHTML = `
                    <div class="dbm-alert dbm-alert-info">${Number(p.statement_count)} safe additive statement(s) ready to apply.</div>
                    <pre class="dbm-sql-pre">${esc(sqlText)}</pre>`;
            }
        });
    }

    const btnExecSync = document.getElementById('dbm-btn-exec-sync');
    if (btnExecSync) {
        btnExecSync.addEventListener('click', async () => {
            if (!window.confirm('Run automatic schema synchronization? Missing tables and columns will be added without deleting existing records.')) {
                return;
            }
            btnExecSync.disabled = true;
            setProgress(40, 'Creating safety backup & applying schema updates...');
            const res = await apiFetch('execute_sync', { method: 'POST' });
            btnExecSync.disabled = false;
            setProgress(100, 'Complete');
            setTimeout(() => setProgress(null), 900);
            if (!res.ok) {
                showAlert('danger', (res.result?.errors?.join(' | ')) || res.error || 'Sync failed.');
            } else {
                const r = res.result;
                showAlert('success', `Schema sync complete: +${r.tables_created} table(s), +${r.columns_added} column(s), ${r.executed_count} statement(s) applied in ${r.duration_ms} ms.`);
                if (syncPreviewBox) syncPreviewBox.innerHTML = '';
            }
            await loadStatus();
        });
    }

    // Scheme file upload preview
    const uploadForm = document.getElementById('dbm-upload-form');
    const previewContainer = document.getElementById('dbm-upload-preview');
    const renderUploadPreview = (plans) => {
        if (!previewContainer) return;
        let html = '';
        plans.forEach((plan, pIdx) => {
            const warnHtml = (plan.warnings || []).map((w) => `<div class="dbm-alert dbm-alert-warning">${esc(w)}</div>`).join('');
            if (plan.mode === 'sql') {
                const sqlText = (plan.statements || []).map((s) => `${s.sql};`).join('\n\n');
                const rejHtml = (plan.rejected || []).length
                    ? `<div class="dbm-alert dbm-alert-danger"><strong>Filtered disallowed SQL:</strong><br>${plan.rejected.map(esc).join('<br>')}</div>`
                    : '';
                html += `
                    <div class="dbm-card">
                        <div class="dbm-card-header"><h3>SQL Schema File: ${esc(plan.source_file)}</h3><span class="dbm-badge dbm-badge-info">${plan.statements.length} permitted statement(s)</span></div>
                        <div class="dbm-card-body">${warnHtml}${rejHtml}<pre class="dbm-sql-pre">${esc(sqlText)}</pre></div>
                    </div>`;
            } else {
                (plan.tables || []).forEach((t, tIdx) => {
                    const colRows = (t.columns || []).map((c, cIdx) => {
                        const statusBadge = c.exists
                            ? `<span class="dbm-badge dbm-badge-secondary">Exists (${esc(c.existing_type)})</span>`
                            : (c.is_primary ? '<span class="dbm-badge dbm-badge-info">Primary Key</span>' : '<span class="dbm-badge dbm-badge-success">New</span>');
                        const types = ['VARCHAR(50)', 'VARCHAR(100)', 'VARCHAR(150)', 'VARCHAR(200)', 'VARCHAR(255)', 'TEXT', 'LONGTEXT', 'INT', 'BIGINT', 'DECIMAL(10,2)', 'DECIMAL(12,4)', 'DATE', 'DATETIME', 'TINYINT(1)'];
                        if (c.type && !types.includes(c.type)) types.unshift(c.type);
                        const opts = types.map((tp) => `<option value="${esc(tp)}"${tp === c.type ? ' selected' : ''}>${esc(tp)}</option>`).join('');
                        return `<tr>
                            <td>${esc(c.source_header)}</td>
                            <td><input type="text" data-p="${pIdx}" data-t="${tIdx}" data-c="${cIdx}" data-field="name" value="${esc(c.name)}" ${c.exists ? 'disabled' : ''}></td>
                            <td><select data-p="${pIdx}" data-t="${tIdx}" data-c="${cIdx}" data-field="type" ${c.exists || c.is_primary ? 'disabled' : ''}>${opts}</select></td>
                            <td><input type="checkbox" data-p="${pIdx}" data-t="${tIdx}" data-c="${cIdx}" data-field="nullable" ${c.nullable ? 'checked' : ''} ${c.exists || c.is_primary ? 'disabled' : ''}></td>
                            <td><input type="checkbox" data-p="${pIdx}" data-t="${tIdx}" data-c="${cIdx}" data-field="index" ${c.suggest_index ? 'checked' : ''} ${c.exists || c.is_primary ? 'disabled' : ''}></td>
                            <td>${statusBadge}${c.is_empty ? ' <span class="dbm-badge dbm-badge-warning">Empty</span>' : ''}</td>
                        </tr>`;
                    }).join('');
                    const sqlText = (t.sql_preview || []).map((s) => `${s.sql};`).join('\n\n');
                    const sampleHeaders = (t.columns || []).map((c) => `<th>${esc(c.source_header)}</th>`).join('');
                    const sampleBody = (t.sample_rows || []).map((row) => `<tr>${(t.columns || []).map((c) => `<td>${esc(row[c.source_index] ?? '')}</td>`).join('')}</tr>`).join('');
                    html += `
                        <div class="dbm-card">
                            <div class="dbm-card-header">
                                <div>
                                    <h3>${esc(plan.source_file)} · Sheet: ${esc(t.source_name)}</h3>
                                    <label class="dbm-muted">Target table name: <input type="text" class="dbm-mono" data-table-override="${pIdx}:${tIdx}" value="${esc(t.table_name)}" style="padding:0.2rem 0.45rem;border:1px solid #ced4da;border-radius:5px;"></label>
                                </div>
                                <div>
                                    <span class="dbm-badge ${t.exists ? 'dbm-badge-warning' : 'dbm-badge-success'}">${t.exists ? 'Existing Table (Add Missing Columns)' : 'New Table'}</span>
                                    <span class="dbm-badge dbm-badge-info">${Number(t.row_count)} row(s)</span>
                                </div>
                            </div>
                            <div class="dbm-card-body">
                                ${warnHtml}
                                <div class="dbm-table-wrap">
                                    <table class="dbm-table">
                                        <thead><tr><th>File Header</th><th>MySQL Column</th><th>Detected Type</th><th>NULL</th><th>Index</th><th>Status</th></tr></thead>
                                        <tbody>${colRows}</tbody>
                                    </table>
                                </div>
                                ${sampleBody ? `<details style="margin-top:1rem;"><summary class="dbm-muted" style="cursor:pointer;">Sample rows preview (${t.sample_rows.length})</summary><div class="dbm-table-wrap" style="margin-top:0.5rem;"><table class="dbm-table"><thead><tr>${sampleHeaders}</tr></thead><tbody>${sampleBody}</tbody></table></div></details>` : ''}
                                <details style="margin-top:0.75rem;" open><summary class="dbm-muted" style="cursor:pointer;">Generated SQL Preview</summary><pre class="dbm-sql-pre">${esc(sqlText || '-- No new tables or columns to add (all columns already exist).')}</pre></details>
                            </div>
                        </div>`;
                });
            }
        });

        const hasTabular = plans.some((p) => p.mode === 'tabular' && (p.tables || []).some((t) => t.row_count > 0));
        html += `
            <div class="dbm-card">
                <div class="dbm-card-body">
                    ${hasTabular ? '<label class="dbm-checkbox-row"><input type="checkbox" id="dbm-import-rows"> Also import detected data rows using safe prepared statements (INSERT IGNORE — preserves existing rows)</label>' : ''}
                    <div style="display:flex;gap:0.6rem;flex-wrap:wrap;">
                        <button type="button" class="dbm-btn dbm-btn-success" id="dbm-btn-apply-upload">Approve &amp; Apply Schema Changes</button>
                        <button type="button" class="dbm-btn dbm-btn-outline" id="dbm-btn-cancel-upload">Cancel Preview</button>
                    </div>
                </div>
            </div>`;
        previewContainer.innerHTML = html;

        document.getElementById('dbm-btn-cancel-upload')?.addEventListener('click', () => {
            currentPreviewToken = '';
            currentPlans = [];
            previewContainer.innerHTML = '';
        });

        document.getElementById('dbm-btn-apply-upload')?.addEventListener('click', async () => {
            if (!window.confirm('Apply the previewed schema changes? Existing tables and records will be preserved.')) {
                return;
            }
            const overrides = {};
            previewContainer.querySelectorAll('[data-table-override]').forEach((input) => {
                const [pIdx, tIdx] = input.dataset.tableOverride.split(':');
                overrides[pIdx] = overrides[pIdx] || {};
                overrides[pIdx][tIdx] = overrides[pIdx][tIdx] || { columns: {} };
                overrides[pIdx][tIdx].table_name = input.value.trim();
            });
            previewContainer.querySelectorAll('[data-p][data-t][data-c][data-field]').forEach((el) => {
                const { p, t, c, field } = el.dataset;
                if (el.disabled) return;
                overrides[p] = overrides[p] || {};
                overrides[p][t] = overrides[p][t] || { columns: {} };
                overrides[p][t].columns[c] = overrides[p][t].columns[c] || {};
                overrides[p][t].columns[c][field] = el.type === 'checkbox' ? el.checked : el.value;
            });

            const importRows = document.getElementById('dbm-import-rows')?.checked ? '1' : '0';
            setProgress(45, 'Applying uploaded schema changes...');
            const res = await apiFetch('apply_upload', {
                method: 'POST',
                body: { preview_token: currentPreviewToken, import_rows: importRows, overrides_json: JSON.stringify(overrides) },
            });
            setProgress(100, 'Done');
            setTimeout(() => setProgress(null), 900);
            if (!res.ok) {
                showAlert('danger', (res.errors || []).join(' | ') || res.error || 'Applying schema changes failed.');
            } else {
                showAlert('success', `Schema changes applied successfully: ${res.summary}`);
                currentPreviewToken = '';
                currentPlans = [];
                previewContainer.innerHTML = '';
                if (uploadForm) uploadForm.reset();
            }
            await loadStatus();
        });
    };

    if (uploadForm) {
        uploadForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            const fd = new FormData(uploadForm);
            setProgress(30, 'Parsing uploaded scheme file(s) & inferring MySQL types...');
            const res = await apiFetch('upload_preview', { method: 'POST', body: fd });
            setProgress(null);
            if (!res.ok) {
                showAlert('danger', res.error || 'Could not analyze uploaded file.');
                return;
            }
            currentPreviewToken = res.preview_token;
            currentPlans = res.plans || [];
            renderUploadPreview(currentPlans);
            showAlert('info', 'Schema preview generated. Review and edit column names/types below before applying.');
        });
    }

    // Backups
    document.getElementById('dbm-btn-create-backup')?.addEventListener('click', async () => {
        setProgress(40, 'Creating SQL database backup...');
        const res = await apiFetch('create_backup', { method: 'POST' });
        setProgress(null);
        if (!res.ok) {
            showAlert('danger', res.error || 'Backup failed.');
            return;
        }
        showAlert('success', `Backup created: ${res.backup.file_name} (${formatBytes(res.backup.size)}, ${res.backup.rows} rows).`);
        await loadStatus();
    });

    const runRestore = async (fileName) => {
        if (!window.confirm(`Restore backup "${fileName}" non-destructively? A safety backup will be created first and existing rows will not be deleted.`)) {
            return;
        }
        setProgress(50, 'Restoring backup safely...');
        const res = await apiFetch('restore_backup', { method: 'POST', body: { file: fileName, confirm: '1' } });
        setProgress(null);
        if (!res.ok) {
            showAlert('danger', (res.result?.errors || []).join(' | ') || res.error || 'Restore failed.');
        } else {
            showAlert('success', `Restore completed (${res.result.executed} statements). Safety backup: ${res.result.safety_backup}`);
        }
        await loadStatus();
    };

    const runRollback = async (migrationId) => {
        if (!window.confirm(`Attempt safe rollback of migration #${migrationId}? Only empty tables/columns added by this migration will be removed.`)) {
            return;
        }
        setProgress(50, 'Running safe rollback...');
        const res = await apiFetch('rollback', { method: 'POST', body: { migration_id: String(migrationId) } });
        setProgress(null);
        if (!res.ok) {
            showAlert('danger', (res.result?.errors || []).join(' | ') || res.error || 'Rollback failed.');
        } else {
            const sk = (res.result.skipped || []).join(' ');
            showAlert('success', `${res.result.summary}${sk ? ' · ' + sk : ''}`);
        }
        await loadStatus();
    };

    // Data Transfer Bundle Import
    const importBundleForm = document.getElementById('dbm-bundle-import-form');
    if (importBundleForm) {
        importBundleForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!window.confirm('Import records from this JSON bundle? Only missing records are added (INSERT IGNORE); existing rows are preserved.')) {
                return;
            }
            const fd = new FormData(importBundleForm);
            setProgress(40, 'Importing data transfer bundle...');
            const res = await apiFetch('import_data_bundle', { method: 'POST', body: fd });
            setProgress(null);
            if (!res.ok) {
                showAlert('danger', (res.result?.errors || []).join(' | ') || res.error || 'Import failed.');
            } else {
                showAlert('success', `Data transfer complete: ${res.result.rows_imported} new record(s) imported.`);
                importBundleForm.reset();
            }
            await loadStatus();
        });
    }

    loadStatus();
})();
