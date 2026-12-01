<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/layout.php';

start_secure_session();

if (is_admin_logged_in()) {
    redirect_to('/admin/index.php');
}

$dbError = null;
$pdo = null;

try {
    $pdo = get_pdo();
    if (admin_count($pdo) === 0) {
        redirect_to('/admin/setup.php');
    }
} catch (Throwable $e) {
    $dbError = 'Database connection failed: ' . $e->getMessage();
}

$error = null;
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo instanceof PDO) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid or expired security token. Please refresh and try again.';
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if ($username === '' || $password === '' || !attempt_admin_login($pdo, $username, $password)) {
            $error = 'Invalid username or password.';
        } else {
            redirect_to('/admin/index.php');
        }
    }
}

render_header('Admin Login', true, '', true);
?>

<div class="card">
    <h1>Admin Login</h1>

    <?php if ($dbError !== null): ?>
        <div class="alert alert-error">
            <strong>Cannot connect to MySQL</strong>
            <div style="margin-top:0.35rem;"><?= e($dbError) ?></div>
            <div style="margin-top:0.6rem;">
                Create a <code>.env</code> file in the project root (copy <code>.env.example</code>) with your MySQL <code>DB_USER</code> and <code>DB_PASS</code>, or start PHP with:<br>
                <code>DB_PASS=your_mysql_password php -S 127.0.0.1:8080 -t public</code>
            </div>
        </div>
    <?php else: ?>
        <p class="muted">Sign in to create admission enquiry forms, search submissions, and export CSVs.</p>

        <?php if ($error !== null): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" action="/admin/login.php">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" value="<?= e($username) ?>" required autofocus>
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>
            </div>
            <button type="submit" class="btn btn-primary">Sign In</button>
        </form>
    <?php endif; ?>
</div>

<?php render_footer(); ?>
