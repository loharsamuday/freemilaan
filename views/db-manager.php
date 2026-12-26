<?php
declare(strict_types=1);
require_admin();
require_once __DIR__ . '/../app/schema_manager.php';
$maxMb = (int) (DatabaseSchemaManager::schemeMaxBytes() / 1024 / 1024);
?>
<div class="dbm-wrap" id="dbm-app" data-csrf="<?= e(csrf_token()) ?>" data-api="db_manager_api.php">
    <section class="page-heading dbm-header">
        <div>
            <span class="eyebrow">Administrator · Database architecture</span>
            <h1>Database Schema &amp; Migration Manager</h1>
            <p>Automatic schema detection, safe local-to-online sync, scheme file uploads (CSV/Excel/SQL), backups, rollbacks, and diagnostics.</p>
        </div>
        <div class="dbm-header-actions">
            <a class="dbm-btn dbm-btn-outline" href="?page=admin">← Moderation panel</a>
            <button type="button" class="dbm-btn dbm-btn-outline" id="dbm-btn-refresh">Refresh status</button>
            <button type="button" class="dbm-btn dbm-btn-primary" id="dbm-btn-exec-sync">Auto Update Schema</button>
        </div>
    </section>

    <div id="dbm-flash"></div>
    <div id="dbm-progress-wrap" class="dbm-hidden">
        <div class="dbm-muted" id="dbm-progress-label">Working…</div>
        <div class="dbm-progress"><div class="dbm-progress-bar" id="dbm-progress-bar"></div></div>
    </div>

    <div class="dbm-grid-4">
        <article class="dbm-stat">
            <span class="dbm-stat-label">Connection Status</span>
            <span class="dbm-stat-value" id="dbm-stat-status">Checking…</span>
            <span class="dbm-stat-sub" id="dbm-stat-env">—</span>
        </article>
        <article class="dbm-stat">
            <span class="dbm-stat-label">Current Database</span>
            <span class="dbm-stat-value dbm-mono" id="dbm-stat-db">—</span>
            <span class="dbm-stat-sub" id="dbm-stat-host">—</span>
        </article>
        <article class="dbm-stat">
            <span class="dbm-stat-label">Total Tables</span>
            <span class="dbm-stat-value" id="dbm-stat-tables">—</span>
            <span class="dbm-stat-sub" id="dbm-stat-cols">—</span>
        </article>
        <article class="dbm-stat">
            <span class="dbm-stat-label">Schema Version</span>
            <span class="dbm-stat-value" id="dbm-stat-version">—</span>
            <span class="dbm-stat-sub" id="dbm-stat-expected">—</span>
        </article>
    </div>

    <div id="dbm-missing-summary"></div>

    <nav class="dbm-tabs" aria-label="Database manager sections">
        <button type="button" class="dbm-tab is-active" data-tab="overview">Schema &amp; Sync</button>
        <button type="button" class="dbm-tab" data-tab="upload">Scheme File Upload</button>
        <button type="button" class="dbm-tab" data-tab="history">Migration History</button>
        <button type="button" class="dbm-tab" data-tab="backup">Backup, Restore &amp; Transfer</button>
        <button type="button" class="dbm-tab" data-tab="diagnostics">Diagnostics &amp; Permissions</button>
    </nav>

    <section class="dbm-tab-panel is-active" data-panel="overview">
        <div class="dbm-card">
            <div class="dbm-card-header">
                <h2>Auto Schema Synchronization</h2>
                <button type="button" class="dbm-btn dbm-btn-sm dbm-btn-outline" id="dbm-btn-preview-sync">Preview SQL Changes</button>
            </div>
            <div class="dbm-card-body">
                <p class="dbm-muted">Detects missing core tables, columns, indexes, and foreign keys without ever dropping tables or deleting records. A safety backup is automatically created before altering existing tables.</p>
                <div id="dbm-sync-preview"></div>
            </div>
        </div>

        <div class="dbm-card">
            <div class="dbm-card-header"><h2>Detected Database Tables</h2></div>
            <div class="dbm-card-body">
                <div class="dbm-table-wrap">
                    <table class="dbm-table">
                        <thead><tr><th>Table Name</th><th>Type</th><th>Engine</th><th>Columns</th><th>Indexes</th><th>FKs</th><th>Est. Rows</th></tr></thead>
                        <tbody id="dbm-tables-body"><tr><td colspan="7" class="dbm-muted">Loading schema…</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <section class="dbm-tab-panel" data-panel="upload">
        <div class="dbm-card">
            <div class="dbm-card-header">
                <h2>Upload Scheme File (CSV, Excel, SQL)</h2>
                <span class="dbm-badge dbm-badge-info">Preview before applying</span>
            </div>
            <div class="dbm-card-body">
                <form id="dbm-upload-form" enctype="multipart/form-data">
                    <div class="dbm-upload-zone">
                        <strong>Select one or multiple Scheme Files (max <?= $maxMb ?> MB each)</strong>
                        <p class="dbm-muted">Supports <code>.csv</code>, <code>.tsv</code>, Excel <code>.xlsx</code> (multi-sheet supported), SpreadsheetML <code>.xml</code>, and restricted schema-only <code>.sql</code> files.<br>CSV/Excel uploads never execute arbitrary SQL — headers and data types are inferred safely.</p>
                        <input type="file" name="scheme_files[]" accept=".csv,.tsv,.txt,.xlsx,.xml,.sql" multiple required>
                        <button type="submit" class="dbm-btn dbm-btn-primary">Analyze &amp; Preview Schema</button>
                    </div>
                </form>
                <div id="dbm-upload-preview"></div>
            </div>
        </div>
    </section>

    <section class="dbm-tab-panel" data-panel="history">
        <div class="dbm-card">
            <div class="dbm-card-header"><h2>Database Migration History &amp; Rollback</h2></div>
            <div class="dbm-card-body">
                <p class="dbm-muted">Safe rollback only removes tables or columns created by that migration when they contain <strong>zero</strong> data rows, protecting existing records.</p>
                <div class="dbm-table-wrap">
                    <table class="dbm-table">
                        <thead><tr><th>ID</th><th>Source</th><th>Details</th><th>Status</th><th>Changes</th><th>Time</th><th>Actor</th><th>Action</th></tr></thead>
                        <tbody id="dbm-history-body"><tr><td colspan="8" class="dbm-muted">Loading history…</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <section class="dbm-tab-panel" data-panel="backup">
        <div class="dbm-grid-2">
            <div class="dbm-card">
                <div class="dbm-card-header">
                    <h2>Database Backups &amp; Safe Restore</h2>
                    <button type="button" class="dbm-btn dbm-btn-sm dbm-btn-primary" id="dbm-btn-create-backup">Create Backup Now</button>
                </div>
                <div class="dbm-card-body">
                    <p class="dbm-muted">Backups are saved privately outside the web root where supported (or in a <code>.htaccess</code>-protected folder). Restores use non-destructive <code>INSERT IGNORE</code> and take a safety backup first.</p>
                    <div class="dbm-table-wrap">
                        <table class="dbm-table">
                            <thead><tr><th>File</th><th>Size</th><th>Created</th><th>Actions</th></tr></thead>
                            <tbody id="dbm-backups-body"><tr><td colspan="4" class="dbm-muted">Loading backups…</td></tr></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="dbm-card">
                <div class="dbm-card-header"><h2>Local → Online Data Transfer</h2></div>
                <div class="dbm-card-body">
                    <p class="dbm-muted">Export records from XAMPP Localhost as a portable JSON bundle, then import them on your live hosting server after automatic schema creation — no direct remote MySQL access or phpMyAdmin required.</p>
                    <p><a class="dbm-btn dbm-btn-outline" href="db_manager_api.php?action=export_data_bundle">Export Data Bundle (.json)</a></p>
                    <hr style="border:0;border-top:1px solid #eceff1;margin:1rem 0;">
                    <form id="dbm-bundle-import-form" enctype="multipart/form-data">
                        <label class="dbm-muted" for="dbm-data-bundle"><strong>Import Data Bundle (.json)</strong></label>
                        <input id="dbm-data-bundle" type="file" name="data_bundle" accept=".json" required style="display:block;margin:0.5rem 0 0.75rem;">
                        <button type="submit" class="dbm-btn dbm-btn-success">Import Records Safely</button>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <section class="dbm-tab-panel" data-panel="diagnostics">
        <div class="dbm-card">
            <div class="dbm-card-header"><h2>Server Diagnostics, Privileges &amp; Hosting Limits</h2></div>
            <div class="dbm-card-body" id="dbm-diagnostics-box">
                <p class="dbm-muted">Loading diagnostics…</p>
            </div>
        </div>
    </section>
</div>
