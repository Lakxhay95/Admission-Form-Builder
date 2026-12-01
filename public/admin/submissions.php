<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/form_service.php';
require_once dirname(__DIR__, 2) . '/includes/layout.php';

require_admin();
$pdo = get_pdo();
$config = app_config();

$formId = isset($_GET['form_id']) && $_GET['form_id'] !== '' ? (int)$_GET['form_id'] : null;
$search = trim((string)($_GET['q'] ?? ''));
$dateFrom = trim((string)($_GET['date_from'] ?? ''));
$dateTo = trim((string)($_GET['date_to'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = (int)$config['app']['per_page'];
$offset = ($page - 1) * $perPage;

$forms = list_forms($pdo);
$result = query_submissions($pdo, $formId, $search, $dateFrom, $dateTo, $perPage, $offset);
$rows = $result['rows'];
$total = $result['total'];
$valuesBySubmission = $result['values_by_submission'];
$totalPages = max(1, (int)ceil($total / $perPage));

$exportParams = array_filter([
    'form_id' => $formId ? (string)$formId : '',
    'q' => $search,
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
], static fn(string $v): bool => $v !== '');
$exportUrl = '/admin/export_csv.php' . ($exportParams ? ('?' . http_build_query($exportParams)) : '');

render_header('Submissions', true, 'submissions');
?>

<div class="toolbar">
    <div>
        <h1 style="margin-bottom:0.2rem;">Enquiry Submissions</h1>
        <div class="muted"><?= (int)$total ?> matching submission(s)</div>
    </div>
    <a class="btn btn-primary" href="<?= e($exportUrl) ?>">Export CSV</a>
</div>

<div class="card">
    <form method="get" action="/admin/submissions.php" class="grid-filter">
        <div>
            <label for="q">Search (name, email, phone, course, ID)</label>
            <input type="text" id="q" name="q" value="<?= e($search) ?>" placeholder="Search submissions...">
        </div>
        <div>
            <label for="form_id">Form</label>
            <select id="form_id" name="form_id">
                <option value="">All Forms</option>
                <?php foreach ($forms as $f): ?>
                    <option value="<?= (int)$f['id'] ?>" <?= $formId === (int)$f['id'] ? 'selected' : '' ?>>
                        <?= e($f['title']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="date_from">From</label>
            <input type="date" id="date_from" name="date_from" value="<?= e($dateFrom) ?>">
        </div>
        <div>
            <label for="date_to">To</label>
            <input type="date" id="date_to" name="date_to" value="<?= e($dateTo) ?>">
        </div>
        <div style="display:flex; gap:0.4rem;">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="/admin/submissions.php" class="btn btn-secondary">Reset</a>
        </div>
    </form>
</div>

<div class="card">
    <?php if (count($rows) === 0): ?>
        <p class="muted">No submissions match your filters.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Submitted At</th>
                    <th>Form</th>
                    <th>Course</th>
                    <th>Details</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <?php $subValues = $valuesBySubmission[(int)$row['id']] ?? []; ?>
                    <tr>
                        <td>#<?= (int)$row['id'] ?></td>
                        <td><?= e($row['submitted_at']) ?></td>
                        <td><?= e($row['form_title']) ?></td>
                        <td><?= e($row['course_name'] ?: '—') ?></td>
                        <td>
                            <ul class="kv-list">
                                <?php foreach ($subValues as $val): ?>
                                    <li>
                                        <strong><?= e($val['field_label']) ?>:</strong>
                                        <?php if ($val['field_type'] === 'file'): ?>
                                            <?php if (!empty($val['file_stored_name'])): ?>
                                                <a href="/admin/download.php?value_id=<?= (int)$val['id'] ?>">
                                                    <?= e($val['file_original_name']) ?>
                                                </a>
                                            <?php else: ?>
                                                <span class="muted">No file</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <?= e($val['value_text'] !== null && $val['value_text'] !== '' ? $val['value_text'] : '—') ?>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                    <?php
                    $pageParams = array_merge($exportParams, ['page' => (string)$p]);
                    $pageUrl = '/admin/submissions.php?' . http_build_query($pageParams);
                    ?>
                    <a class="btn btn-sm <?= $p === $page ? 'btn-primary' : 'btn-secondary' ?>" href="<?= e($pageUrl) ?>">
                        <?= $p ?>
                    </a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php render_footer(); ?>
