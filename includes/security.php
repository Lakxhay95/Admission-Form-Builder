<?php
declare(strict_types=1);

/**
 * Starts a hardened PHP session if not already active.
 */
function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) === '443');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

/**
 * Escapes output for safe HTML rendering.
 */
function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Returns the per-session CSRF token, generating one if missing.
 */
function csrf_token(): string
{
    start_secure_session();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Renders a hidden CSRF form field.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Verifies the submitted CSRF token in constant time.
 */
function verify_csrf_token(?string $submitted): bool
{
    start_secure_session();
    $expected = $_SESSION['csrf_token'] ?? '';
    if (!is_string($submitted) || $expected === '' || $submitted === '') {
        return false;
    }
    return hash_equals($expected, $submitted);
}

/**
 * Rotates the CSRF token (e.g., after login or critical form submission).
 */
function rotate_csrf_token(): void
{
    start_secure_session();
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Neutralizes spreadsheet formula injection in CSV cell values.
 */
function csv_safe(?string $value): string
{
    $str = (string)$value;
    if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str) === 1) {
        return "'" . $str;
    }
    return $str;
}

/**
 * Converts a string to a URL-safe slug or field key.
 */
function make_slug(string $input, string $separator = '-'): string
{
    $normalized = strtolower(trim($input));
    $normalized = preg_replace('/[^a-z0-9]+/', $separator, $normalized) ?? '';
    return trim($normalized, $separator);
}

/**
 * Stores a one-time flash message in the session.
 */
function set_flash(string $type, string $message): void
{
    start_secure_session();
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/**
 * Retrieves and clears the one-time flash message.
 */
function pop_flash(): ?array
{
    start_secure_session();
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

/**
 * Sends a redirect response and terminates execution.
 */
function redirect_to(string $location): never
{
    header('Location: ' . $location);
    exit;
}
