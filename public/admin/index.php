<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/form_service.php';
require_once dirname(__DIR__, 2) . '/includes/layout.php';

require_admin();
$pdo = get_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid CSRF token.');
        redirect_to('/admin/index.php');
    }

    $targetId = (int)($_POST['form_id'] ?? 0);
    if ($_POST['action'] === 'toggle_active' && $targetId > 0) {
        $stmt = $pdo->prepare('UPDATE forms SET is_active = 1 - is_active WHERE id = :id');
        $stmt->execute([':id' => $targetId]);
        set_flash('success', 'Form status updated.');
        redirect_to('/admin/index.php');
    }

    if ($_POST['action'] === 'delete_form' && $targetId > 0) {
        $stmt = $pdo->prepare('DELETE FROM forms WHERE id = :id');
        $stmt->execute([':id' => $targetId]);
        set_flash('success', 'Form deleted.');
        redirect_to('/admin/index.php');
    }
}

$forms = list_forms($pdo);
$todaySummary = get_daily_leads_summary($pdo, date('Y-m-d'));

render_header('Admin - Enquiry Forms', true, 'forms');
?>

<div class="toolbar">
    <div>
        <h1 style="margin-bottom: 0.2rem;">Enquiry Forms</h1>
        <div class="muted">Today's leads (<?= e($todaySummary['date']) ?>): <strong><?= (int)$todaySummary['total_leads'] ?></strong></div>
    </div>
    <div style="display: flex; gap: 0.5rem;">
        <a class="btn btn-secondary" href="/admin/submissions.php">View All Submissions</a>
        <a class="btn btn-primary" href="/admin/form_edit.php">+ Create New Form</a>
    </div>
</div>

<?php if (count($todaySummary['courses']) > 0): ?>
    <div class="card">
        <h3>Today's Leads per Course</h3>
        <div style="display: flex; gap: 0.6rem; flex-wrap: wrap;">
            <?php foreach ($todaySummary['courses'] as $courseRow): ?>
                <span class="badge badge-active">
                    <?= e($courseRow['course']) ?>: <?= (int)$courseRow['lead_count'] ?>
                </span>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <?php if (count($forms) === 0): ?>
        <p class="muted">No forms created yet. Click <strong>+ Create New Form</strong> to build your first admission enquiry form.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Form Title</th>
                    <th>Slug</th>
                    <th>Fields</th>
                    <th>Submissions</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($forms as $f): ?>
                    <tr>
                        <td>
                            <strong><?= e($f['title']) ?></strong>
                            <?php if (!empty($f['description'])): ?>
                                <div class="muted" style="font-size: 0.82rem;"><?= e($f['description']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><code><?= e($f['slug']) ?></code></td>
                        <td><?= (int)$f['field_count'] ?></td>
                        <td>
                            <a href="/admin/submissions.php?form_id=<?= (int)$f['id'] ?>">
                                <?= (int)$f['submission_count'] ?> view
                            </a>
                        </td>
                        <td>
                            <?php if ((int)$f['is_active'] === 1): ?>
                                <span class="badge badge-active">Active</span>
                            <?php else: ?>
                                <span class="badge badge-inactive">Inactive</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="display: flex; gap: 0.4rem; flex-wrap: wrap;">
                                <a class="btn btn-secondary btn-sm" href="/?slug=<?= e(urlencode($f['slug'])) ?>" target="_blank">Open</a>
                                <a class="btn btn-secondary btn-sm" href="/admin/form_edit.php?id=<?= (int)$f['id'] ?>">Edit</a>
                                <form method="post" action="/admin/index.php" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_active">
                                    <input type="hidden" name="form_id" value="<?= (int)$f['id'] ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm">
                                        <?= (int)$f['is_active'] === 1 ? 'Disable' : 'Activate' ?>
                                    </button>
                                </form>
                                <form method="post" action="/admin/index.php" style="display:inline;" onsubmit="return confirm('Delete this form and all of its submissions?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_form">
                                    <input type="hidden" name="form_id" value="<?= (int)$f['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php render_footer(); ?>
