<?php
declare(strict_types=1);
$cmdBlock = static function (string $cmd): string {
    return '<div class="dep-cmd-block"><code>' . e($cmd) . '</code><button type="button" class="dep-copy-btn" data-copy="' . e($cmd) . '">Copy</button></div>';
};
?>
<div class="dbm-card">
    <div class="dbm-card-header">
        <h2>Page 2: Git Setup Guide (Windows CMD)</h2>
        <div style="display:flex;gap:0.5rem;align-items:center;">
            <a class="dbm-btn dbm-btn-success dbm-btn-sm" href="?page=deploy&amp;section=quick-setup">★ Easy Setup Form (No CMD)</a>
            <span class="dbm-badge <?= $depGit['available'] ? 'dbm-badge-success' : 'dbm-badge-warning' ?>"><?= $depGit['available'] ? 'Git detected on PC' : 'Check Git install' ?></span>
        </div>
    </div>
    <div class="dbm-card-body">
        <div class="dep-bilingual"><strong>Hindi:</strong> Sabhi commands Windows Command Prompt (CMD) me copy karke chalayein. Git setup ek baar hi karna hota hai.</div>

        <h3>Step 1: Install &amp; Verify Git on Windows</h3>
        <p class="dbm-muted">Download from <a href="https://git-scm.com/download/win" target="_blank" rel="noopener noreferrer">git-scm.com/download/win</a> (keep default options). Then verify in CMD:</p>
        <?= $cmdBlock('git --version') ?>

        <h3>Step 2: Configure Git Username &amp; Email</h3>
        <?= $cmdBlock('git config --global user.name "Your Name"') ?>
        <?= $cmdBlock('git config --global user.email "your-email@example.com"') ?>

        <h3>Step 3: Open XAMPP Project Directory &amp; Initialize Git</h3>
        <?= $cmdBlock('cd /d ' . $depManager->getProjectRoot()) ?>
        <?= $cmdBlock('git init') ?>

        <h3>Step 4: Create GitHub Repository &amp; First Commit</h3>
        <p class="dbm-muted">Create an empty repository on GitHub (Private recommended, do <strong>not</strong> check README/.gitignore since they already exist). Then commit locally:</p>
        <?= $cmdBlock('git add .') ?>
        <?= $cmdBlock('git commit -m "Initial project setup"') ?>
        <?= $cmdBlock('git branch -M main') ?>

        <h3>Step 5: Connect Local Git to GitHub &amp; Push</h3>
        <?= $cmdBlock('git remote add origin YOUR_GITHUB_REPOSITORY_URL') ?>
        <?= $cmdBlock('git push -u origin main') ?>

        <h3>Step 6: Create Development &amp; Production Branches (Recommended)</h3>
        <p class="dbm-muted">Develop safely on <code>develop</code>; merge into <code>main</code> only when ready to deploy to InfinityFree.</p>
        <?= $cmdBlock('git checkout -b develop') ?>
        <?= $cmdBlock('git push -u origin develop') ?>
        <p class="dbm-muted">When ready to release:</p>
        <?= $cmdBlock('git checkout main') ?>
        <?= $cmdBlock('git merge develop') ?>
        <?= $cmdBlock('git push origin main') ?>

        <h3>Step 7: Everyday Commands (Status, Commit, Push, Pull, Reset)</h3>
        <?= $cmdBlock('git status') ?>
        <?= $cmdBlock('git add .') ?>
        <?= $cmdBlock('git commit -m "Website update"') ?>
        <?= $cmdBlock('git push origin main') ?>
        <?= $cmdBlock('git pull origin main') ?>
        <p class="dbm-muted">Undo staged file safely (keeps your edits):</p>
        <?= $cmdBlock('git reset HEAD path\to\file.php') ?>
        <p class="dbm-muted">Undo last local commit safely (keeps all files modified):</p>
        <?= $cmdBlock('git reset --soft HEAD~1') ?>
    </div>
</div>
