<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/auth.php';

/**
 * Renders the page header and navigation bar.
 */
function render_header(string $title, bool $isAdminArea = false, string $activeNav = '', bool $narrow = false): void
{
    $flash = pop_flash();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?></title>
    <link rel="stylesheet" href="/assets/style.css">
</head>
<body>
<header class="topbar">
    <a class="brand" href="<?= $isAdminArea ? '/admin/index.php' : '/' ?>">
        Admission Enquiry Builder
    </a>
    <nav class="nav-links">
        <?php if ($isAdminArea): ?>
            <?php if (is_admin_logged_in()): ?>
                <a href="/admin/index.php" class="<?= $activeNav === 'forms' ? 'active' : '' ?>">Forms</a>
                <a href="/admin/form_edit.php" class="<?= $activeNav === 'new_form' ? 'active' : '' ?>">+ New Form</a>
                <a href="/admin/submissions.php" class="<?= $activeNav === 'submissions' ? 'active' : '' ?>">Submissions</a>
                <a href="/" target="_blank">Public Form</a>
                <a href="/admin/logout.php">Logout (<?= e($_SESSION['admin_username'] ?? 'admin') ?>)</a>
            <?php else: ?>
                <a href="/">Public Form</a>
            <?php endif; ?>
        <?php else: ?>
            <a href="/" class="<?= $activeNav === 'public' ? 'active' : '' ?>">Enquiry Form</a>
            <a href="/admin/index.php">Admin</a>
        <?php endif; ?>
    </nav>
</header>
<main class="container <?= $narrow ? 'narrow' : '' ?>">
    <?php if ($flash): ?>
        <div class="alert <?= $flash['type'] === 'error' ? 'alert-error' : 'alert-success' ?>">
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>
    <?php
}

/**
 * Renders the closing page tags.
 */
function render_footer(): void
{
    ?>
</main>
</body>
</html>
    <?php
}
