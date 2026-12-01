<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/layout.php';

start_secure_session();

$dbError = null;
$pdo = null;

try {
    $pdo = get_pdo();
    if (admin_count($pdo) > 0) {
        redirect_to('/admin/login.php');
    }
} catch (Throwable $e) {
    $dbError = 'Database connection failed: ' . $e->getMessage();
}

$errors = [];
$username = 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo instanceof PDO) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid security token. Please try again.';
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        if ($username === '' || preg_match('/^[a-zA-Z0-9_.-]{3,64}$/', $username) !== 1) {
            $errors[] = 'Username must be 3 to 64 characters (letters, numbers, _, ., -).';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }
        if ($password !== $confirm) {
            $errors[] = 'Passwords do not match.';
        }

        if (count($errors) === 0) {
            create_admin_account($pdo, $username, $password);
            attempt_admin_login($pdo, $username, $password);
            set_flash('success', 'Admin account created. Welcome to the Form Builder!');
            redirect_to('/admin/index.php');
        }
    }
}

render_header('Initial Admin Setup', true, '', true);
?>

<div class="card">
    <h1>Initial Admin Setup</h1>

    <?php if ($dbError !== null): ?>
        <div class="alert alert-error">
            <strong>Cannot connect to MySQL</strong>
            <div style="margin-top:0.35rem;"><?= e($dbError) ?></div>
            <div style="margin-top:0.6rem;">
                Create a <code>.env</code> file in the project root (copy <code>.env.example</code>) with your MySQL <code>DB_USER</code> and <code>DB_PASS</code>, and ensure <code>sql/schema.sql</code> has been imported.
            </div>
        </div>
    <?php else: ?>
        <p class="muted">Create the first administrator account to manage enquiry forms and view submissions.</p>

        <?php if (count($errors) > 0): ?>
            <div class="alert alert-error">
                <?php foreach ($errors as $err): ?>
                    <div><?= e($err) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" action="/admin/setup.php">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" value="<?= e($username) ?>" required>
            </div>
            <div class="form-group">
                <label for="password">Password (min 8 characters)</label>
                <input type="password" id="password" name="password" required>
            </div>
            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <input type="password" id="confirm_password" name="confirm_password" required>
            </div>
            <button type="submit" class="btn btn-primary">Create Admin Account</button>
        </form>
    <?php endif; ?>
</div>

<?php render_footer(); ?>
