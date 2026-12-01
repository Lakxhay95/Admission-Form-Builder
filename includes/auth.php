<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';

/**
 * Returns the number of configured admin accounts.
 */
function admin_count(PDO $pdo): int
{
    $stmt = $pdo->query('SELECT COUNT(*) FROM admins');
    return (int)$stmt->fetchColumn();
}

/**
 * Creates a new admin account with a bcrypt/Argon2 password hash.
 */
function create_admin_account(PDO $pdo, string $username, string $password): int
{
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare('INSERT INTO admins (username, password_hash) VALUES (:username, :hash)');
    $stmt->execute([
        ':username' => $username,
        ':hash' => $hash,
    ]);
    return (int)$pdo->lastInsertId();
}

/**
 * Attempts to authenticate an admin user.
 */
function attempt_admin_login(PDO $pdo, string $username, string $password): bool
{
    $stmt = $pdo->prepare('SELECT id, username, password_hash FROM admins WHERE username = :username LIMIT 1');
    $stmt->execute([':username' => $username]);
    $admin = $stmt->fetch();

    if (!$admin || !password_verify($password, $admin['password_hash'])) {
        return false;
    }

    start_secure_session();
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int)$admin['id'];
    $_SESSION['admin_username'] = $admin['username'];
    rotate_csrf_token();

    return true;
}

/**
 * Checks whether an admin is currently logged in.
 */
function is_admin_logged_in(): bool
{
    start_secure_session();
    return !empty($_SESSION['admin_id']);
}

/**
 * Enforces admin authentication for protected admin pages.
 */
function require_admin(): array
{
    start_secure_session();
    if (empty($_SESSION['admin_id'])) {
        redirect_to('/admin/login.php');
    }

    return [
        'id' => (int)$_SESSION['admin_id'],
        'username' => (string)($_SESSION['admin_username'] ?? 'admin'),
    ];
}

/**
 * Logs out the current admin user.
 */
function logout_admin(): void
{
    start_secure_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool)$params['secure'],
            (bool)$params['httponly']
        );
    }
    session_destroy();
}
