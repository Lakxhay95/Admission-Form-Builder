<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/form_service.php';

require_admin();
$pdo = get_pdo();

$formId = isset($_GET['form_id']) && $_GET['form_id'] !== '' ? (int)$_GET['form_id'] : null;
$search = trim((string)($_GET['q'] ?? ''));
$dateFrom = trim((string)($_GET['date_from'] ?? ''));
$dateTo = trim((string)($_GET['date_to'] ?? ''));

$result = query_submissions($pdo, $formId, $search, $dateFrom, $dateTo, null, 0);
$rows = $result['rows'];
$valuesBySubmission = $result['values_by_submission'];

// Collect union of all field keys/labels in order so CSV columns stay consistent
$dynamicColumns = [];
foreach ($rows as $row) {
    $subId = (int)$row['id'];
    foreach ($valuesBySubmission[$subId] ?? [] as $val) {
        $key = $val['field_key'];
        if (!isset($dynamicColumns[$key])) {
            $dynamicColumns[$key] = $val['field_label'];
        }
    }
}

$filename = 'admission_enquiries_' . date('Y-m-d_His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('X-Content-Type-Options: nosniff');

$out = fopen('php://output', 'wb');
if ($out === false) {
    http_response_code(500);
    exit('Unable to open output stream.');
}

// UTF-8 BOM for Excel compatibility
fwrite($out, "\xEF\xBB\xBF");

$headers = ['submission_id', 'submitted_at', 'form_title', 'course'];
foreach ($dynamicColumns as $fieldKey => $fieldLabel) {
    $headers[] = $fieldKey;
}
fputcsv($out, $headers);

foreach ($rows as $row) {
    $subId = (int)$row['id'];
    $byKey = [];
    foreach ($valuesBySubmission[$subId] ?? [] as $val) {
        $byKey[$val['field_key']] = $val['field_type'] === 'file'
            ? (string)($val['file_original_name'] ?? '')
            : (string)($val['value_text'] ?? '');
    }

    $csvRow = [
        (string)$subId,
        csv_safe((string)$row['submitted_at']),
        csv_safe((string)$row['form_title']),
        csv_safe((string)($row['course_name'] ?? '')),
    ];

    foreach (array_keys($dynamicColumns) as $fieldKey) {
        $csvRow[] = csv_safe($byKey[$fieldKey] ?? '');
    }

    fputcsv($out, $csvRow);
}

fclose($out);
exit;
