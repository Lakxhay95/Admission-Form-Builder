<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/db.php';
require_once dirname(__DIR__, 2) . '/includes/form_service.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$config = app_config();
$expectedKey = $config['api']['key'];

$providedKey = $_SERVER['HTTP_X_API_KEY'] ?? '';
if ($providedKey === '' && isset($_SERVER['HTTP_AUTHORIZATION'])) {
    if (preg_match('/^Bearer\s+(.+)$/i', $_SERVER['HTTP_AUTHORIZATION'], $matches) === 1) {
        $providedKey = trim($matches[1]);
    }
}

if (!is_string($providedKey) || $providedKey === '' || !hash_equals($expectedKey, $providedKey)) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized: invalid or missing API key']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$date = trim((string)($_GET['date'] ?? date('Y-m-d')));
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid date format. Expected YYYY-MM-DD.']);
    exit;
}

$formId = isset($_GET['form_id']) && $_GET['form_id'] !== '' ? (int)$_GET['form_id'] : null;

try {
    $pdo = get_pdo();
    $summary = get_daily_leads_summary($pdo, $date, $formId);
    echo json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to fetch lead summary']);
}
