<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/security.php';
require_once dirname(__DIR__) . '/includes/form_service.php';
require_once dirname(__DIR__) . '/includes/layout.php';

start_secure_session();

$config = app_config();
$dbError = null;
$form = null;
$fields = [];
$activeForms = [];

try {
    $pdo = get_pdo();
    $requestedSlug = isset($_GET['slug']) ? trim((string)$_GET['slug']) : null;
    $requestedId = isset($_GET['id']) ? (int)$_GET['id'] : null;

    $form = find_form(
        $pdo,
        $requestedId ?: null,
        $requestedSlug !== '' ? $requestedSlug : null,
        true
    );

    if ($form) {
        $fields = get_form_fields($pdo, (int)$form['id']);
    }

    $activeFormsStmt = $pdo->query('SELECT id, title, slug FROM forms WHERE is_active = 1 ORDER BY id ASC');
    $activeForms = $activeFormsStmt->fetchAll();
} catch (Throwable $e) {
    $dbError = 'Database connection unavailable. Please verify MySQL configuration and schema import.';
}

$errors = [];
$oldValues = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $form !== null && $dbError === null) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors['_form'] = 'Invalid or expired security token. Please refresh and submit again.';
    } else {
        $validation = validate_submission_input($fields, $_POST, $_FILES, $config['upload']);
        $errors = $validation['errors'];

        foreach ($fields as $field) {
            $key = $field['field_key'];
            if ($field['field_type'] !== 'file') {
                $oldValues[$key] = trim((string)($_POST[$key] ?? ''));
            }
        }

        if (count($errors) === 0) {
            try {
                $submissionId = persist_submission(
                    $pdo,
                    (int)$form['id'],
                    $fields,
                    $validation['values'],
                    $config['upload'],
                    $_SERVER['REMOTE_ADDR'] ?? null
                );
                rotate_csrf_token();
                set_flash(
                    'success',
                    'Thank you! Your admission enquiry has been submitted (Reference #' . $submissionId . ').'
                );
                redirect_to('/?slug=' . urlencode($form['slug']));
            } catch (Throwable $e) {
                $errors['_form'] = 'Unable to save your submission right now. Please try again.';
            }
        }
    }
}

render_header($form ? $form['title'] : 'Admission Enquiry', false, 'public', true);
?>

<?php if ($dbError !== null): ?>
    <div class="card">
        <h2>Service Notice</h2>
        <div class="alert alert-error"><?= e($dbError) ?></div>
    </div>
<?php elseif ($form === null): ?>
    <div class="card">
        <h2>No Active Enquiry Form</h2>
        <p class="muted">No active admission enquiry form is published yet. Administrators can create or activate one in the <a href="/admin/index.php">Admin Panel</a>.</p>
    </div>
<?php else: ?>
    <?php if (count($activeForms) > 1): ?>
        <div class="card" style="padding: 0.9rem 1.2rem;">
            <span class="muted">Available Forms:</span>
            <?php foreach ($activeForms as $idx => $af): ?>
                <?= $idx > 0 ? ' · ' : ' ' ?>
                <a href="/?slug=<?= e(urlencode($af['slug'])) ?>"
                   style="<?= (int)$af['id'] === (int)$form['id'] ? 'font-weight:700;' : '' ?>">
                    <?= e($af['title']) ?>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <h1><?= e($form['title']) ?></h1>
        <?php if (!empty($form['description'])): ?>
            <p class="muted"><?= e($form['description']) ?></p>
        <?php endif; ?>

        <?php if (!empty($errors['_form'])): ?>
            <div class="alert alert-error"><?= e($errors['_form']) ?></div>
        <?php elseif (count($errors) > 0): ?>
            <div class="alert alert-error">Please review the highlighted fields below and try again.</div>
        <?php endif; ?>

        <form method="post" action="/?slug=<?= e(urlencode($form['slug'])) ?>" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>

            <?php foreach ($fields as $field): ?>
                <?php
                $key = $field['field_key'];
                $type = $field['field_type'];
                $required = (int)$field['is_required'] === 1;
                $old = $oldValues[$key] ?? '';
                $err = $errors[$key] ?? null;
                $inputId = 'field_' . $key;
                ?>
                <div class="form-group">
                    <label for="<?= e($inputId) ?>">
                        <?= e($field['label']) ?>
                        <?php if ($required): ?>
                            <span class="required-mark" aria-hidden="true">*</span>
                        <?php endif; ?>
                    </label>

                    <?php if ($type === 'dropdown'): ?>
                        <select id="<?= e($inputId) ?>" name="<?= e($key) ?>" <?= $required ? 'required' : '' ?>>
                            <option value="">-- Select <?= e($field['label']) ?> --</option>
                            <?php foreach ($field['options'] as $option): ?>
                                <option value="<?= e($option) ?>" <?= $old === $option ? 'selected' : '' ?>>
                                    <?= e($option) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php elseif ($type === 'file'): ?>
                        <input
                            type="file"
                            id="<?= e($inputId) ?>"
                            name="<?= e($key) ?>"
                            accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                            <?= $required ? 'required' : '' ?>
                        >
                        <div class="muted" style="font-size: 0.8rem; margin-top: 0.25rem;">
                            Allowed: PDF, JPG, PNG, DOC, DOCX (max 5 MB)
                        </div>
                    <?php else: ?>
                        <?php
                        $htmlType = match ($type) {
                            'email' => 'email',
                            'phone' => 'tel',
                            default => 'text',
                        };
                        ?>
                        <input
                            type="<?= e($htmlType) ?>"
                            id="<?= e($inputId) ?>"
                            name="<?= e($key) ?>"
                            value="<?= e($old) ?>"
                            placeholder="<?= e($field['placeholder'] ?? '') ?>"
                            <?= $required ? 'required' : '' ?>
                        >
                    <?php endif; ?>

                    <?php if ($err !== null): ?>
                        <div class="field-error"><?= e($err) ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>

            <button type="submit" class="btn btn-primary">Submit Enquiry</button>
        </form>
    </div>
<?php endif; ?>

<?php render_footer(); ?>
