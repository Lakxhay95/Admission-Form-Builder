<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';

const SUPPORTED_FIELD_TYPES = ['text', 'email', 'phone', 'dropdown', 'file'];

/**
 * Decodes options_json on a field row into a clean array of strings.
 */
function decode_field_options(?string $optionsJson): array
{
    if ($optionsJson === null || trim($optionsJson) === '') {
        return [];
    }
    $decoded = json_decode($optionsJson, true);
    if (!is_array($decoded)) {
        return [];
    }
    return array_values(array_filter(array_map(
        static fn($item): string => trim((string)$item),
        $decoded
    ), static fn(string $item): bool => $item !== ''));
}

/**
 * Fetches all forms with their field and submission counts.
 */
function list_forms(PDO $pdo): array
{
    $sql = '
        SELECT
            f.*,
            COUNT(DISTINCT ff.id) AS field_count,
            COUNT(DISTINCT s.id) AS submission_count
        FROM forms f
        LEFT JOIN form_fields ff ON ff.form_id = f.id
        LEFT JOIN submissions s ON s.form_id = f.id
        GROUP BY f.id
        ORDER BY f.is_active DESC, f.created_at DESC
    ';
    return $pdo->query($sql)->fetchAll();
}

/**
 * Fetches a single form by ID or slug, or the first active form if both are null.
 */
function find_form(PDO $pdo, ?int $id = null, ?string $slug = null, bool $activeOnly = false): ?array
{
    $conditions = [];
    $params = [];

    if ($id !== null && $id > 0) {
        $conditions[] = 'id = :id';
        $params[':id'] = $id;
    } elseif ($slug !== null && $slug !== '') {
        $conditions[] = 'slug = :slug';
        $params[':slug'] = $slug;
    }

    if ($activeOnly) {
        $conditions[] = 'is_active = 1';
    }

    $where = $conditions ? ('WHERE ' . implode(' AND ', $conditions)) : '';
    $sql = "SELECT * FROM forms {$where} ORDER BY is_active DESC, id ASC LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $form = $stmt->fetch();

    return $form ?: null;
}

/**
 * Fetches ordered fields for a given form ID.
 */
function get_form_fields(PDO $pdo, int $formId): array
{
    $stmt = $pdo->prepare(
        'SELECT * FROM form_fields WHERE form_id = :form_id ORDER BY field_order ASC, id ASC'
    );
    $stmt->execute([':form_id' => $formId]);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['options'] = decode_field_options($row['options_json'] ?? null);
    }
    unset($row);

    return $rows;
}

/**
 * Normalizes and validates raw form builder input before saving.
 * Returns ['errors' => string[], 'form' => array, 'fields' => array].
 */
function parse_builder_payload(array $post): array
{
    $errors = [];

    $title = trim((string)($post['title'] ?? ''));
    $rawSlug = trim((string)($post['slug'] ?? ''));
    $description = trim((string)($post['description'] ?? ''));
    $isActive = isset($post['is_active']) && $post['is_active'] === '1' ? 1 : 0;

    if ($title === '' || mb_strlen($title) > 150) {
        $errors[] = 'Form title is required and must be 150 characters or fewer.';
    }

    $slug = make_slug($rawSlug !== '' ? $rawSlug : $title, '-');
    if ($slug === '' || mb_strlen($slug) > 120) {
        $errors[] = 'Form slug must contain alphanumeric characters and be 120 characters or fewer.';
    }

    $labels = $post['field_label'] ?? [];
    $keys = $post['field_key'] ?? [];
    $types = $post['field_type'] ?? [];
    $placeholders = $post['field_placeholder'] ?? [];
    $optionsList = $post['field_options'] ?? [];
    $requiredFlags = $post['field_required'] ?? [];

    if (!is_array($labels) || count($labels) === 0) {
        $errors[] = 'Please add at least one field to the form.';
        return ['errors' => $errors, 'form' => [], 'fields' => []];
    }

    $fields = [];
    $seenKeys = [];

    foreach ($labels as $idx => $rawLabel) {
        $label = trim((string)$rawLabel);
        $type = trim((string)($types[$idx] ?? 'text'));
        $rawKey = trim((string)($keys[$idx] ?? ''));
        $placeholder = trim((string)($placeholders[$idx] ?? ''));
        $rawOptions = trim((string)($optionsList[$idx] ?? ''));
        $isRequired = isset($requiredFlags[$idx]) && (string)$requiredFlags[$idx] === '1' ? 1 : 0;

        if ($label === '') {
            $errors[] = 'Field #' . ($idx + 1) . ' is missing a label.';
            continue;
        }
        if (!in_array($type, SUPPORTED_FIELD_TYPES, true)) {
            $errors[] = 'Field "' . $label . '" has an unsupported type.';
            continue;
        }

        $fieldKey = make_slug($rawKey !== '' ? $rawKey : $label, '_');
        if ($fieldKey === '' || mb_strlen($fieldKey) > 80) {
            $errors[] = 'Field "' . $label . '" produced an invalid field key.';
            continue;
        }
        if (isset($seenKeys[$fieldKey])) {
            $errors[] = 'Duplicate field key "' . $fieldKey . '". Each field key must be unique.';
            continue;
        }
        $seenKeys[$fieldKey] = true;

        $options = [];
        if ($type === 'dropdown') {
            $parts = preg_split('/[\r\n,]+/', $rawOptions) ?: [];
            $options = array_values(array_unique(array_filter(
                array_map('trim', $parts),
                static fn(string $opt): bool => $opt !== ''
            )));
            if (count($options) === 0) {
                $errors[] = 'Dropdown field "' . $label . '" must define at least one option.';
                continue;
            }
        }

        $fields[] = [
            'field_key' => $fieldKey,
            'label' => mb_substr($label, 0, 150),
            'field_type' => $type,
            'placeholder' => $placeholder !== '' ? mb_substr($placeholder, 0, 150) : null,
            'options_json' => $type === 'dropdown' ? json_encode($options, JSON_UNESCAPED_UNICODE) : null,
            'is_required' => $isRequired,
            'field_order' => count($fields) + 1,
        ];
    }

    if (count($fields) === 0 && count($errors) === 0) {
        $errors[] = 'At least one valid field is required.';
    }

    return [
        'errors' => $errors,
        'form' => [
            'title' => $title,
            'slug' => $slug,
            'description' => $description !== '' ? $description : null,
            'is_active' => $isActive,
        ],
        'fields' => $fields,
    ];
}

/**
 * Creates or updates a form and synchronizes its field definitions in a transaction.
 */
function save_form_definition(PDO $pdo, ?int $formId, array $formData, array $fields): int
{
    $pdo->beginTransaction();
    try {
        if ($formId === null || $formId <= 0) {
            $stmt = $pdo->prepare(
                'INSERT INTO forms (title, slug, description, is_active) VALUES (:title, :slug, :description, :is_active)'
            );
            $stmt->execute([
                ':title' => $formData['title'],
                ':slug' => $formData['slug'],
                ':description' => $formData['description'],
                ':is_active' => $formData['is_active'],
            ]);
            $formId = (int)$pdo->lastInsertId();
        } else {
            $stmt = $pdo->prepare(
                'UPDATE forms SET title = :title, slug = :slug, description = :description, is_active = :is_active WHERE id = :id'
            );
            $stmt->execute([
                ':title' => $formData['title'],
                ':slug' => $formData['slug'],
                ':description' => $formData['description'],
                ':is_active' => $formData['is_active'],
                ':id' => $formId,
            ]);

            // Remove old fields that are no longer present only if they have no submissions,
            // or update existing ones cleanly by field_key to preserve submission_values integrity.
        }

        $existingStmt = $pdo->prepare('SELECT id, field_key FROM form_fields WHERE form_id = :form_id');
        $existingStmt->execute([':form_id' => $formId]);
        $existingByKey = [];
        foreach ($existingStmt->fetchAll() as $row) {
            $existingByKey[$row['field_key']] = (int)$row['id'];
        }

        $updateFieldStmt = $pdo->prepare(
            'UPDATE form_fields
             SET label = :label, field_type = :field_type, placeholder = :placeholder,
                 options_json = :options_json, is_required = :is_required, field_order = :field_order
             WHERE id = :id'
        );
        $insertFieldStmt = $pdo->prepare(
            'INSERT INTO form_fields
                (form_id, field_key, label, field_type, placeholder, options_json, is_required, field_order)
             VALUES
                (:form_id, :field_key, :label, :field_type, :placeholder, :options_json, :is_required, :field_order)'
        );

        $keptKeys = [];
        foreach ($fields as $field) {
            $key = $field['field_key'];
            $keptKeys[$key] = true;
            if (isset($existingByKey[$key])) {
                $updateFieldStmt->execute([
                    ':label' => $field['label'],
                    ':field_type' => $field['field_type'],
                    ':placeholder' => $field['placeholder'],
                    ':options_json' => $field['options_json'],
                    ':is_required' => $field['is_required'],
                    ':field_order' => $field['field_order'],
                    ':id' => $existingByKey[$key],
                ]);
            } else {
                $insertFieldStmt->execute([
                    ':form_id' => $formId,
                    ':field_key' => $key,
                    ':label' => $field['label'],
                    ':field_type' => $field['field_type'],
                    ':placeholder' => $field['placeholder'],
                    ':options_json' => $field['options_json'],
                    ':is_required' => $field['is_required'],
                    ':field_order' => $field['field_order'],
                ]);
            }
        }

        // Delete removed fields (cascades only if unused; if submissions reference them, keep or cascade via FK)
        $deleteStmt = $pdo->prepare('DELETE FROM form_fields WHERE id = :id');
        foreach ($existingByKey as $key => $existingId) {
            if (!isset($keptKeys[$key])) {
                $deleteStmt->execute([':id' => $existingId]);
            }
        }

        $pdo->commit();
        return $formId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Validates all submitted fields server-side according to their configured types.
 * Returns ['errors' => array<string, string>, 'values' => array<string, mixed>].
 */
function validate_submission_input(array $fields, array $post, array $files, array $uploadConfig): array
{
    $errors = [];
    $validated = [];

    foreach ($fields as $field) {
        $key = $field['field_key'];
        $label = $field['label'];
        $type = $field['field_type'];
        $required = (int)$field['is_required'] === 1;

        if ($type === 'file') {
            $file = $files[$key] ?? null;
            $uploadError = is_array($file) ? ($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;

            if ($uploadError === UPLOAD_ERR_NO_FILE) {
                if ($required) {
                    $errors[$key] = $label . ' is required.';
                } else {
                    $validated[$key] = null;
                }
                continue;
            }

            if ($uploadError !== UPLOAD_ERR_OK) {
                $errors[$key] = $label . ' failed to upload (error code ' . (int)$uploadError . ').';
                continue;
            }

            $size = (int)($file['size'] ?? 0);
            if ($size <= 0 || $size > $uploadConfig['max_bytes']) {
                $maxMb = round($uploadConfig['max_bytes'] / (1024 * 1024), 1);
                $errors[$key] = $label . ' must be between 1 byte and ' . $maxMb . ' MB.';
                continue;
            }

            $tmpPath = (string)($file['tmp_name'] ?? '');
            if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
                $errors[$key] = 'Invalid file upload for ' . $label . '.';
                continue;
            }

            $originalName = basename((string)($file['name'] ?? 'upload'));
            $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            if (!in_array($ext, $uploadConfig['allowed_extensions'], true)) {
                $errors[$key] = $label . ' must be one of: ' . implode(', ', $uploadConfig['allowed_extensions']) . '.';
                continue;
            }

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($tmpPath) ?: '';
            if (!isset($uploadConfig['allowed_mimes'][$mime])) {
                $errors[$key] = $label . ' has a disallowed file type (' . $mime . ').';
                continue;
            }

            $validated[$key] = [
                'tmp_name' => $tmpPath,
                'original_name' => mb_substr($originalName, 0, 255),
                'mime' => $mime,
                'size' => $size,
                'extension' => $uploadConfig['allowed_mimes'][$mime],
            ];
            continue;
        }

        $rawValue = $post[$key] ?? '';
        $value = is_string($rawValue) ? trim($rawValue) : '';

        if ($value === '') {
            if ($required) {
                $errors[$key] = $label . ' is required.';
            } else {
                $validated[$key] = '';
            }
            continue;
        }

        switch ($type) {
            case 'text':
                if (mb_strlen($value) > 500) {
                    $errors[$key] = $label . ' must be 500 characters or fewer.';
                } else {
                    $validated[$key] = $value;
                }
                break;

            case 'email':
                if (mb_strlen($value) > 254 || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                    $errors[$key] = 'Please enter a valid email address for ' . $label . '.';
                } else {
                    $validated[$key] = $value;
                }
                break;

            case 'phone':
                $digits = preg_replace('/\D+/', '', $value) ?? '';
                if (
                    preg_match('/^[0-9+\-\s().]{7,25}$/', $value) !== 1
                    || strlen($digits) < 7
                    || strlen($digits) > 15
                ) {
                    $errors[$key] = 'Please enter a valid phone number (7 to 15 digits) for ' . $label . '.';
                } else {
                    $validated[$key] = $value;
                }
                break;

            case 'dropdown':
                $options = $field['options'] ?? [];
                if (!in_array($value, $options, true)) {
                    $errors[$key] = 'Please select a valid option for ' . $label . '.';
                } else {
                    $validated[$key] = $value;
                }
                break;

            default:
                $errors[$key] = 'Unsupported field type.';
        }
    }

    return [
        'errors' => $errors,
        'values' => $validated,
    ];
}

/**
 * Determines the primary course value from a submission for reporting/filtering.
 */
function extract_course_name(array $fields, array $validatedValues): ?string
{
    foreach ($fields as $field) {
        $key = strtolower($field['field_key']);
        $label = strtolower($field['label']);
        if ($key === 'course' || str_contains($key, 'course') || str_contains($label, 'course')) {
            $val = $validatedValues[$field['field_key']] ?? null;
            if (is_string($val) && $val !== '') {
                return mb_substr($val, 0, 150);
            }
        }
    }

    foreach ($fields as $field) {
        if ($field['field_type'] === 'dropdown') {
            $val = $validatedValues[$field['field_key']] ?? null;
            if (is_string($val) && $val !== '') {
                return mb_substr($val, 0, 150);
            }
        }
    }

    return null;
}

/**
 * Moves validated uploaded files into storage and persists submission + values in a transaction.
 */
function persist_submission(
    PDO $pdo,
    int $formId,
    array $fields,
    array $validatedValues,
    array $uploadConfig,
    ?string $ipAddress
): int {
    $uploadDir = $uploadConfig['dir'];
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0750, true) && !is_dir($uploadDir)) {
        throw new RuntimeException('Unable to initialize upload storage directory.');
    }

    $movedFiles = [];
    $searchParts = [];

    foreach ($fields as $field) {
        $key = $field['field_key'];
        $val = $validatedValues[$key] ?? null;
        if ($field['field_type'] === 'file' && is_array($val)) {
            $storedName = bin2hex(random_bytes(16)) . '.' . $val['extension'];
            $destPath = $uploadDir . '/' . $storedName;
            if (!move_uploaded_file($val['tmp_name'], $destPath)) {
                // Cleanup previously moved files on failure
                foreach ($movedFiles as $moved) {
                    @unlink($moved['path']);
                }
                throw new RuntimeException('Failed to store uploaded file for ' . $field['label'] . '.');
            }
            $movedFiles[$key] = [
                'path' => $destPath,
                'stored_name' => $storedName,
                'original_name' => $val['original_name'],
                'mime' => $val['mime'],
                'size' => $val['size'],
            ];
            $searchParts[] = $val['original_name'];
        } elseif (is_string($val) && $val !== '') {
            $searchParts[] = $val;
        }
    }

    $courseName = extract_course_name($fields, $validatedValues);
    $searchBlob = implode(' | ', $searchParts);

    $pdo->beginTransaction();
    try {
        $subStmt = $pdo->prepare(
            'INSERT INTO submissions (form_id, course_name, search_blob, ip_address)
             VALUES (:form_id, :course_name, :search_blob, :ip_address)'
        );
        $subStmt->execute([
            ':form_id' => $formId,
            ':course_name' => $courseName,
            ':search_blob' => $searchBlob,
            ':ip_address' => $ipAddress !== null ? mb_substr($ipAddress, 0, 45) : null,
        ]);
        $submissionId = (int)$pdo->lastInsertId();

        $valStmt = $pdo->prepare(
            'INSERT INTO submission_values
                (submission_id, field_id, field_key, field_label, field_type, value_text,
                 file_original_name, file_stored_name, file_mime, file_size)
             VALUES
                (:submission_id, :field_id, :field_key, :field_label, :field_type, :value_text,
                 :file_original_name, :file_stored_name, :file_mime, :file_size)'
        );

        foreach ($fields as $field) {
            $key = $field['field_key'];
            $fileMeta = $movedFiles[$key] ?? null;
            $textVal = (!$fileMeta && isset($validatedValues[$key]) && is_string($validatedValues[$key]))
                ? $validatedValues[$key]
                : null;

            $valStmt->execute([
                ':submission_id' => $submissionId,
                ':field_id' => (int)$field['id'],
                ':field_key' => $key,
                ':field_label' => $field['label'],
                ':field_type' => $field['field_type'],
                ':value_text' => $textVal,
                ':file_original_name' => $fileMeta['original_name'] ?? null,
                ':file_stored_name' => $fileMeta['stored_name'] ?? null,
                ':file_mime' => $fileMeta['mime'] ?? null,
                ':file_size' => $fileMeta['size'] ?? null,
            ]);
        }

        $pdo->commit();
        return $submissionId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ($movedFiles as $moved) {
            @unlink($moved['path']);
        }
        throw $e;
    }
}

/**
 * Queries submissions with optional form filter, search text, date range, and pagination.
 * Returns ['rows' => array, 'total' => int, 'values_by_submission' => array].
 */
function query_submissions(
    PDO $pdo,
    ?int $formId = null,
    string $search = '',
    string $dateFrom = '',
    string $dateTo = '',
    ?int $limit = null,
    int $offset = 0
): array {
    $conditions = [];
    $params = [];

    if ($formId !== null && $formId > 0) {
        $conditions[] = 's.form_id = :form_id';
        $params[':form_id'] = $formId;
    }

    if ($search !== '') {
        $conditions[] = '(s.search_blob LIKE :search_blob OR s.course_name LIKE :search_course OR CAST(s.id AS CHAR) = :search_id)';
        $like = '%' . $search . '%';
        $params[':search_blob'] = $like;
        $params[':search_course'] = $like;
        $params[':search_id'] = $search;
    }

    if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) === 1) {
        $conditions[] = 's.submitted_at >= :date_from';
        $params[':date_from'] = $dateFrom . ' 00:00:00';
    }

    if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) === 1) {
        $conditions[] = 's.submitted_at <= :date_to';
        $params[':date_to'] = $dateTo . ' 23:59:59';
    }

    $where = $conditions ? ('WHERE ' . implode(' AND ', $conditions)) : '';

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM submissions s {$where}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $limitSql = '';
    if ($limit !== null) {
        $limitSql = ' LIMIT :limit OFFSET :offset';
    }

    $dataSql = "
        SELECT s.*, f.title AS form_title, f.slug AS form_slug
        FROM submissions s
        INNER JOIN forms f ON f.id = s.form_id
        {$where}
        ORDER BY s.submitted_at DESC, s.id DESC
        {$limitSql}
    ";

    $dataStmt = $pdo->prepare($dataSql);
    foreach ($params as $paramKey => $paramVal) {
        $dataStmt->bindValue($paramKey, $paramVal);
    }
    if ($limit !== null) {
        $dataStmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $dataStmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
    }
    $dataStmt->execute();
    $rows = $dataStmt->fetchAll();

    $valuesBySubmission = [];
    if (count($rows) > 0) {
        $ids = array_map(static fn(array $r): int => (int)$r['id'], $rows);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $valStmt = $pdo->prepare(
            "SELECT * FROM submission_values WHERE submission_id IN ({$placeholders}) ORDER BY id ASC"
        );
        $valStmt->execute($ids);
        foreach ($valStmt->fetchAll() as $valRow) {
            $subId = (int)$valRow['submission_id'];
            $valuesBySubmission[$subId][] = $valRow;
        }
    }

    return [
        'rows' => $rows,
        'total' => $total,
        'values_by_submission' => $valuesBySubmission,
    ];
}

/**
 * Returns daily lead counts per course for a given YYYY-MM-DD date.
 */
function get_daily_leads_summary(PDO $pdo, string $date, ?int $formId = null): array
{
    $conditions = ['DATE(s.submitted_at) = :target_date'];
    $params = [':target_date' => $date];

    if ($formId !== null && $formId > 0) {
        $conditions[] = 's.form_id = :form_id';
        $params[':form_id'] = $formId;
    }

    $where = implode(' AND ', $conditions);

    $stmt = $pdo->prepare("
        SELECT
            COALESCE(NULLIF(TRIM(s.course_name), ''), 'Unspecified') AS course,
            COUNT(*) AS lead_count
        FROM submissions s
        WHERE {$where}
        GROUP BY course
        ORDER BY lead_count DESC, course ASC
    ");
    $stmt->execute($params);
    $courses = $stmt->fetchAll();

    $totalLeads = 0;
    foreach ($courses as &$row) {
        $row['lead_count'] = (int)$row['lead_count'];
        $totalLeads += $row['lead_count'];
    }
    unset($row);

    return [
        'date' => $date,
        'total_leads' => $totalLeads,
        'courses' => $courses,
    ];
}
