<?php
declare(strict_types=1);
$gitIdentity = $depManager->getGitIdentity();
?>
<div class="dbm-card">
    <div class="dbm-card-header">
        <h2>Easy Direct Setup &amp; Login (No CMD Needed!)</h2>
        <span class="dbm-badge <?= $depIsLocal ? 'dbm-badge-success' : 'dbm-badge-warning' ?>"><?= $depIsLocal ? 'Local XAMPP Mode' : 'Disabled on Live Hosting' ?></span>
    </div>
    <div class="dbm-card-body">
        <div class="dep-bilingual"><strong>Hindi:</strong> CMD kholne ki koi zaroorat nahi hai! Neeche diye forms me apna Git, GitHub URL/Token, aur InfinityFree FTP login details daal kar seedhe yahin se setup, test, commit, push aur deploy kar sakte hain. GitHub token sirf ek baar push ke liye memory me use hota hai (kahin save nahi hota), aur FTP password private untracked <code>deploy.local.php</code> file me save hota hai.</div>

        <?php if (!$depIsLocal): ?>
            <div class="dbm-alert dbm-alert-warning">Security guard: Direct Git/FTP credential setup forms are only active on your local XAMPP machine, never on the live server.</div>
        <?php else: ?>

        <div class="dbm-grid-2">
            <!-- Step 1: Git & GitHub Setup Form -->
            <div class="dbm-card" style="margin-bottom:0;">
                <div class="dbm-card-header">
                    <h3>1. Git &amp; GitHub Connect</h3>
                    <span class="dbm-badge <?= $depGit['initialized'] ? 'dbm-badge-success' : 'dbm-badge-warning' ?>"><?= $depGit['initialized'] ? 'Git Ready' : 'Not Initialized' ?></span>
                </div>
                <div class="dbm-card-body">
                    <form id="dep-git-setup-form" autocomplete="off">
                        <label class="dep-field">
                            <strong>Git User Name</strong>
                            <input type="text" name="git_user_name" value="<?= e($gitIdentity['name']) ?>" maxlength="100" placeholder="e.g. Ajit Kumar" required>
                        </label>
                        <label class="dep-field">
                            <strong>Git Email</strong>
                            <input type="email" name="git_user_email" value="<?= e($gitIdentity['email']) ?>" maxlength="190" placeholder="you@example.com" required>
                        </label>
                        <label class="dep-field">
                            <strong>GitHub Repository URL</strong>
                            <input type="text" name="github_repo_url" value="<?= e($depGit['remote_url'] ?: $depCfg['github_repo_url']) ?>" placeholder="https://github.com/username/repository.git">
                        </label>
                        <label class="dep-field">
                            <strong>Production Branch</strong>
                            <input type="text" name="production_branch" value="<?= e($depGit['branch'] ?: $depCfg['production_branch']) ?>" maxlength="64" required>
                        </label>
                        <button type="submit" class="dbm-btn dbm-btn-primary">Initialize Git &amp; Save Repo</button>
                    </form>
                </div>
            </div>

            <!-- Step 2: One-Click Commit & Push (GitHub Token Login) -->
            <div class="dbm-card" style="margin-bottom:0;">
                <div class="dbm-card-header">
                    <h3>2. Commit &amp; Push to GitHub</h3>
                    <span class="dbm-badge <?= $depGit['remote_connected'] ? 'dbm-badge-success' : 'dbm-badge-secondary' ?>"><?= $depGit['remote_connected'] ? 'Origin Connected' : 'No Remote Yet' ?></span>
                </div>
                <div class="dbm-card-body">
                    <form id="dep-commit-push-form" autocomplete="off">
                        <label class="dep-field">
                            <strong>Commit Message</strong>
                            <input type="text" name="commit_message" value="Website update" maxlength="200" required>
                        </label>
                        <label class="dep-field">
                            <strong>Branch</strong>
                            <input type="text" name="branch" value="<?= e($depGit['branch'] ?: $depCfg['production_branch']) ?>" maxlength="64" required>
                        </label>
                        <label class="dep-field">
                            <strong>GitHub Personal Access Token (optional)</strong>
                            <input type="password" name="github_token" autocomplete="new-password" placeholder="ghp_... / github_pat_... (used once, never saved)">
                            <span class="dbm-muted">Leave blank if Windows Credential Manager or SSH is already logged in.</span>
                        </label>
                        <div style="display:flex;flex-wrap:wrap;gap:0.5rem;">
                            <button type="button" class="dbm-btn dbm-btn-outline" id="dep-btn-commit-only">Commit Only</button>
                            <button type="submit" class="dbm-btn dbm-btn-success">1-Click Commit, Backup &amp; Push</button>
                        </div>
                    </form>
                    <div id="dep-quick-git-out" style="margin-top:0.75rem;"></div>
                </div>
            </div>
        </div>

        <!-- Step 3: FTP Login & Live URL Config -->
        <div class="dbm-card" style="margin-top:1.25rem;margin-bottom:0;">
            <div class="dbm-card-header">
                <h3>3. FTP Login &amp; Live Website Settings</h3>
                <span class="dbm-badge <?= $depCfg['ftp_configured'] ? 'dbm-badge-success' : 'dbm-badge-warning' ?>" id="dep-ftp-status-badge"><?= $depCfg['ftp_configured'] ? 'Saved (' . e($depCfg['config_source']) . ')' : 'Not Configured' ?></span>
            </div>
            <div class="dbm-card-body">
                <form id="dep-ftp-config-form" autocomplete="off">
                    <div class="dbm-grid-2" style="margin-bottom:0;">
                        <label class="dep-field">
                            <strong>FTP Hostname</strong>
                            <input type="text" name="ftp_host" value="<?= e($depCfg['ftp_host']) ?>" placeholder="Enter FTP hostname (e.g. ftp.example.com)">
                        </label>
                        <label class="dep-field">
                            <strong>FTP Port &amp; Protocol</strong>
                            <div style="display:flex;gap:0.5rem;">
                                <input type="text" name="ftp_port" value="<?= ($depCfg['ftp_host'] !== '' || $depCfg['ftp_username'] !== '' || $depCfg['ftp_target_dir'] !== '') ? (int) $depCfg['ftp_port'] : '' ?>" placeholder="21" style="max-width:95px;">
                                <select name="ftp_protocol" style="flex:1;">
                                    <option value="ftps" <?= $depCfg['ftp_protocol'] === 'ftps' ? 'selected' : '' ?>>FTPS (Recommended TLS)</option>
                                    <option value="ftp" <?= $depCfg['ftp_protocol'] === 'ftp' ? 'selected' : '' ?>>FTP (Plain fallback)</option>
                                </select>
                            </div>
                        </label>
                        <label class="dep-field">
                            <strong>FTP Username</strong>
                            <input type="text" name="ftp_username" value="<?= e($depCfg['ftp_username']) ?>" placeholder="Enter FTP username">
                        </label>
                        <label class="dep-field">
                            <strong>FTP Password</strong>
                            <input type="password" name="ftp_password" autocomplete="new-password" placeholder="<?= $depCfg['ftp_password_configured'] ? 'Saved (enter new password to replace)' : 'Enter FTP password' ?>">
                        </label>
                        <label class="dep-field">
                            <strong>Remote Directory (Document Root)</strong>
                            <input type="text" name="ftp_target_dir" value="<?= e($depCfg['ftp_target_dir']) ?>" placeholder="/htdocs/ or /yourdomain.com/htdocs/">
                        </label>
                        <label class="dep-field">
                            <strong>Live Website URL (for Verification)</strong>
                            <input type="url" name="live_site_url" value="<?= e($depCfg['live_site_url']) ?>" placeholder="https://your-domain.com">
                        </label>
                    </div>
                    <label class="dbm-checkbox-row"><input type="checkbox" name="ftp_passive" value="1" <?= $depCfg['ftp_passive'] ? 'checked' : '' ?>> Use Passive Mode (recommended)</label>
                    <div style="display:flex;flex-wrap:wrap;gap:0.6rem;margin-top:0.5rem;">
                        <button type="submit" class="dbm-btn dbm-btn-primary">Save FTP &amp; Site Settings</button>
                        <button type="button" class="dbm-btn dbm-btn-outline" data-dep-action="test-ftp">Test FTP Connection</button>
                        <button type="button" class="dbm-btn dbm-btn-outline" data-dep-action="clear-ftp-config">Clear Saved Settings</button>
                        <a class="dbm-btn dbm-btn-outline" href="?page=deploy&amp;section=preview">Go to Preview &amp; Deploy →</a>
                    </div>
                </form>
                <div id="dep-ftp-result" style="margin-top:0.75rem;"></div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
