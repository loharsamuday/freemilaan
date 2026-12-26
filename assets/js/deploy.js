'use strict';

(() => {
    const root = document.querySelector('#dep-app');
    const apiUrl = root?.dataset.api || 'deploy_api.php';
    const csrfToken = root?.dataset.csrf || '';
    const flash = document.querySelector('#dep-flash');

    const esc = (v) => String(v ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

    const showAlert = (type, msg) => {
        if (!flash) return;
        flash.innerHTML = `<div class="dbm-alert dbm-alert-${esc(type)}" role="status">${esc(msg)}</div>`;
        flash.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    };

    const callApi = async (action, opts = {}) => {
        const { method = 'GET', body = {} } = opts;
        let url = apiUrl;
        let fetchOpts = { method, credentials: 'same-origin' };
        if (method === 'GET') {
            url = `${apiUrl}?action=${encodeURIComponent(action)}`;
        } else {
            const fd = new FormData();
            fd.append('action', action);
            fd.append('csrf_token', csrfToken);
            Object.entries(body).forEach(([k, v]) => fd.append(k, String(v)));
            fetchOpts.headers = { 'X-CSRF-Token': csrfToken };
            fetchOpts.body = fd;
        }
        const res = await fetch(url, fetchOpts);
        return res.json().catch(() => ({ ok: false, error: `Server returned HTTP ${res.status}` }));
    };

    // Copy command buttons (works on localhost HTTP too via fallback)
    document.querySelectorAll('.dep-copy-btn').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const text = btn.dataset.copy || btn.parentElement?.querySelector('code')?.textContent?.trim() || '';
            try {
                if (navigator.clipboard && window.isSecureContext) {
                    await navigator.clipboard.writeText(text);
                } else {
                    const ta = document.createElement('textarea');
                    ta.value = text;
                    document.body.appendChild(ta);
                    ta.select();
                    document.execCommand('copy');
                    document.body.removeChild(ta);
                }
                const orig = btn.textContent;
                btn.textContent = 'Copied!';
                setTimeout(() => { btn.textContent = orig; }, 1400);
            } catch {
                showAlert('warning', 'Copy failed — select and copy manually.');
            }
        });
    });

    // Test FTP connection (uses live form values when on the FTP setup form)
    document.querySelectorAll('[data-dep-action="test-ftp"]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            btn.disabled = true;
            const out = document.getElementById('dep-ftp-result');
            if (out) out.innerHTML = '<div class="dbm-alert dbm-alert-info">Testing FTP/FTPS connection…</div>';
            const ftpForm = document.getElementById('dep-ftp-config-form');
            let body = {};
            if (ftpForm) {
                const fd = new FormData(ftpForm);
                body = {
                    ftp_host: fd.get('ftp_host') ?? '',
                    ftp_port: fd.get('ftp_port') ?? '',
                    ftp_protocol: fd.get('ftp_protocol') ?? 'ftps',
                    ftp_username: fd.get('ftp_username') ?? '',
                    ftp_password: fd.get('ftp_password') ?? '',
                    ftp_target_dir: fd.get('ftp_target_dir') ?? '',
                    ftp_passive: ftpForm.querySelector('input[name="ftp_passive"]')?.checked ? '1' : '0',
                };
            }
            const res = await callApi('test_ftp', { method: 'POST', body });
            btn.disabled = false;
            const ftp = res.ftp || {};
            if (out) {
                const cls = ftp.connected ? 'success' : (ftp.configured ? 'danger' : 'warning');
                const extra = ftp.connected
                    ? `<br><strong>Protocol:</strong> ${esc(ftp.protocol)} · <strong>FTP Root:</strong> <code>${esc(ftp.root_dir)}</code> · <strong>Target:</strong> <code>${esc(ftp.target_dir)}</code>` +
                      (ftp.sample_entries?.length ? `<br><strong>Remote entries:</strong> ${ftp.sample_entries.map(esc).join(', ')}` : '')
                    : '';
                out.innerHTML = `<div class="dbm-alert dbm-alert-${cls}">${esc(ftp.message || res.error || 'Unknown error')}${extra}</div>`;
            } else {
                showAlert(ftp.connected ? 'success' : 'warning', ftp.message || res.error || 'Check FTP configuration.');
            }
        });
    });

    // Clear saved FTP & live site settings
    document.querySelectorAll('[data-dep-action="clear-ftp-config"]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            if (!window.confirm('Clear all saved FTP and live website settings so you can enter fresh values?')) {
                return;
            }
            btn.disabled = true;
            const res = await callApi('clear_deploy_config', { method: 'POST' });
            btn.disabled = false;
            if (!res.ok) {
                showAlert('danger', res.error || 'Could not clear saved FTP settings.');
                return;
            }
            showAlert('success', 'Saved FTP and live site settings cleared.');
            setTimeout(() => window.location.reload(), 600);
        });
    });

    // Create release backup
    document.querySelectorAll('[data-dep-action="create-backup"]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            btn.disabled = true;
            const res = await callApi('create_backup', { method: 'POST' });
            btn.disabled = false;
            if (!res.ok) {
                showAlert('danger', res.error || 'Release backup failed.');
                return;
            }
            showAlert('success', `Release backup created: ${res.backup.file_name} (${res.backup.files} files).`);
            setTimeout(() => window.location.reload(), 900);
        });
    });

    // Git push to origin/main
    document.querySelectorAll('[data-dep-action="git-push"]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const branch = btn.dataset.branch || 'main';
            if (!window.confirm(`Push committed branch "${branch}" to GitHub (origin)? This triggers GitHub Actions deployment if configured.`)) {
                return;
            }
            btn.disabled = true;
            const res = await callApi('git_push', { method: 'POST', body: { branch } });
            btn.disabled = false;
            const out = document.getElementById('dep-auto-output');
            if (out) {
                out.innerHTML = `<pre class="dbm-sql-pre">${esc(res.result?.output || res.error || '')}</pre>`;
            }
            showAlert(res.ok ? 'success' : 'danger', res.ok ? 'Code pushed to GitHub successfully!' : (res.error || 'git push failed.'));
        });
    });

    // Deploy via FTP (from preview page or dashboard)
    const deployBtn = document.getElementById('dep-btn-deploy-now');
    if (deployBtn) {
        deployBtn.addEventListener('click', async () => {
            const allowDel = document.getElementById('dep-allow-delete')?.checked ? '1' : '0';
            const allowUncomm = document.getElementById('dep-allow-uncommitted')?.checked ? '1' : '0';
            const msg = allowDel === '1'
                ? 'Deploy updated files AND DELETE removed remote files on InfinityFree? A local release backup will be created first.'
                : 'Deploy all added/modified non-excluded files to InfinityFree via FTP/FTPS? Existing remote files will not be deleted.';
            if (!window.confirm(msg)) {
                return;
            }
            deployBtn.disabled = true;
            showAlert('info', 'Creating local release backup and uploading changed files via FTP/FTPS…');
            const res = await callApi('deploy_now', {
                method: 'POST',
                body: { confirm: '1', allow_delete: allowDel, allow_uncommitted: allowUncomm },
            });
            deployBtn.disabled = false;
            if (!res.ok) {
                showAlert('danger', res.error || res.result?.summary || 'Deployment failed.');
                return;
            }
            showAlert('success', res.result.summary + (res.result.backup_file ? ` · Backup: ${res.result.backup_file}` : ''));
        });
    }

    // Rollback from backup archive
    document.querySelectorAll('[data-dep-rollback]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const file = btn.dataset.depRollback;
            const pushFtp = btn.dataset.ftp === '1';
            const target = pushFtp ? 'LIVE InfinityFree FTP server' : 'LOCAL XAMPP project';
            if (!window.confirm(`Rollback "${file}" to ${target}?`)) {
                return;
            }
            btn.disabled = true;
            const res = await callApi('rollback', { method: 'POST', body: { backup_file: file, upload_to_ftp: pushFtp ? '1' : '0' } });
            btn.disabled = false;
            showAlert(res.ok ? 'success' : 'danger', res.result?.summary || res.error || 'Rollback failed.');
        });
    });

    // Local tests runner
    const runLocalBtn = document.getElementById('dep-btn-run-local-tests');
    const localOut = document.getElementById('dep-local-tests-body');
    if (runLocalBtn && localOut) {
        const renderLocal = (checks) => {
            localOut.innerHTML = checks.map((c) => {
                const cls = c.status === 'PASS' ? 'dep-status-pass' : (c.status === 'FAIL' ? 'dep-status-fail' : 'dep-status-warning');
                return `<tr><td><strong>${esc(c.name)}</strong></td><td><span class="dbm-badge ${cls}">${esc(c.status)}</span></td><td>${esc(c.detail)}</td></tr>`;
            }).join('');
        };
        runLocalBtn.addEventListener('click', async () => {
            runLocalBtn.disabled = true;
            const res = await callApi('local_tests');
            runLocalBtn.disabled = false;
            if (!res.ok) {
                showAlert('danger', res.error || 'Could not run local checks.');
                return;
            }
            renderLocal(res.report.checks || []);
            showAlert('info', 'Local diagnostics completed.');
        });
    }

    // Easy Setup (No CMD): Git init & configure form
    const gitSetupForm = document.getElementById('dep-git-setup-form');
    if (gitSetupForm) {
        gitSetupForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = gitSetupForm.querySelector('button[type="submit"]');
            if (btn) btn.disabled = true;
            const data = Object.fromEntries(new FormData(gitSetupForm).entries());
            const res = await callApi('git_setup', { method: 'POST', body: data });
            if (btn) btn.disabled = false;
            if (!res.ok) {
                showAlert('danger', res.error || 'Git setup failed.');
                return;
            }
            showAlert('success', (res.result?.steps || []).join(' '));
            setTimeout(() => window.location.reload(), 1000);
        });
    }

    // Easy Setup (No CMD): Commit only & 1-click Commit + Backup + Push
    const commitPushForm = document.getElementById('dep-commit-push-form');
    const quickGitOut = document.getElementById('dep-quick-git-out');
    document.getElementById('dep-btn-commit-only')?.addEventListener('click', async (e) => {
        if (!commitPushForm) return;
        const btn = e.currentTarget;
        btn.disabled = true;
        const msg = commitPushForm.querySelector('input[name="commit_message"]')?.value?.trim() || 'Website update';
        const res = await callApi('git_commit', { method: 'POST', body: { commit_message: msg } });
        btn.disabled = false;
        showAlert(res.ok ? 'success' : 'danger', res.result?.message || res.error || 'Commit failed.');
    });
    if (commitPushForm) {
        commitPushForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = commitPushForm.querySelector('button[type="submit"]');
            if (btn) btn.disabled = true;
            const data = Object.fromEntries(new FormData(commitPushForm).entries());
            const tokenInput = commitPushForm.querySelector('input[name="github_token"]');
            showAlert('info', 'Committing changes, creating release backup, and pushing to GitHub…');
            const res = await callApi('git_commit_push', { method: 'POST', body: data });
            if (btn) btn.disabled = false;
            if (tokenInput) tokenInput.value = '';
            if (quickGitOut && res.result?.push?.output) {
                quickGitOut.innerHTML = `<pre class="dbm-sql-pre">${esc(res.result.push.output)}</pre>`;
            }
            if (!res.ok) {
                showAlert('danger', res.error || res.result?.push?.output || 'Commit & push failed.');
                return;
            }
            showAlert('success', `${res.result.commit.message} Pushed to GitHub successfully!`);
        });
    }

    // Easy Setup (No CMD): Save InfinityFree FTP & live site config
    const ftpCfgForm = document.getElementById('dep-ftp-config-form');
    if (ftpCfgForm) {
        ftpCfgForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = ftpCfgForm.querySelector('button[type="submit"]');
            if (btn) btn.disabled = true;
            const fd = new FormData(ftpCfgForm);
            const data = Object.fromEntries(fd.entries());
            data.ftp_passive = ftpCfgForm.querySelector('input[name="ftp_passive"]')?.checked ? '1' : '0';
            const res = await callApi('save_deploy_config', { method: 'POST', body: data });
            if (btn) btn.disabled = false;
            const pwInput = ftpCfgForm.querySelector('input[name="ftp_password"]');
            if (pwInput) {
                pwInput.value = '';
                pwInput.placeholder = res.result?.config?.ftp_password_configured
                    ? 'Saved (enter new password to replace)'
                    : 'Enter FTP password';
            }
            const statusBadge = document.getElementById('dep-ftp-status-badge');
            if (statusBadge && res.result?.config) {
                const configured = !!res.result.config.ftp_configured;
                statusBadge.className = `dbm-badge ${configured ? 'dbm-badge-success' : 'dbm-badge-warning'}`;
                statusBadge.textContent = configured ? `Saved (${res.result.config_source})` : 'Not Configured';
            }
            if (!res.ok) {
                showAlert('danger', res.error || 'Could not save FTP settings.');
                return;
            }
            showAlert('success', `Saved securely to ${res.result.config_source}. You can now click Test FTP Connection.`);
        });
    }

    // Live site verification runner
    const verifyForm = document.getElementById('dep-verify-form');
    const verifyBody = document.getElementById('dep-verify-body');
    if (verifyForm && verifyBody) {
        verifyForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const url = verifyForm.querySelector('input[name="site_url"]')?.value?.trim() || '';
            const btn = verifyForm.querySelector('button[type="submit"]');
            if (btn) btn.disabled = true;
            showAlert('info', `Running real HTTP checks against ${url}…`);
            const res = await callApi('verify_site', { method: 'POST', body: { site_url: url } });
            if (btn) btn.disabled = false;
            if (!res.report?.tests) {
                showAlert('danger', res.error || 'Verification failed.');
                return;
            }
            verifyBody.innerHTML = res.report.tests.map((t) => {
                const cls = t.status === 'PASS' ? 'dep-status-pass' : (t.status === 'FAIL' ? 'dep-status-fail' : 'dep-status-warning');
                return `<tr><td><strong>${esc(t.name)}</strong></td><td><span class="dbm-badge ${cls}">${esc(t.status)}</span></td><td>${esc(t.detail)}</td></tr>`;
            }).join('');
            showAlert(res.ok ? 'success' : 'warning', res.report.summary);
        });
    }
})();
