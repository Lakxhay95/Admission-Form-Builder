<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/auth.php';

require_admin();
$pdo = get_pdo();
$config = app_config();

$valueId = isset($_GET['value_id']) ? (int)$_GET['value_id'] : 0;
if ($valueId <= 0) {
    http_response_code(400);
    exit('Invalid file request.');
}

$stmt = $pdo->prepare(
    'SELECT file_original_name, file_stored_name, file_mime
     FROM submission_values
     WHERE id = :id AND field_type = "file"
     LIMIT 1'
);
$stmt->execute([':id' => $valueId]);
$fileRow = $stmt->fetch();

if (!$fileRow || empty($fileRow['file_stored_name'])) {
    http_response_code(404);
    exit('File not found.');
}

$storedName = basename((string)$fileRow['file_stored_name']);
$fullPath = $config['upload']['dir'] . '/' . $storedName;

if (!is_file($fullPath)) {
    http_response_code(404);
    exit('File missing on disk.');
}

$downloadName = str_replace(['"', "\r", "\n"], '', basename((string)($fileRow['file_original_name'] ?: $storedName)));
$mime = $fileRow['file_mime'] ?: 'application/octet-stream';

header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('Content-Length: ' . (string)filesize($fullPath));
header('X-Content-Type-Options: nosniff');

readfile($fullPath);
exit;
