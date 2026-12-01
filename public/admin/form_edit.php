<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/form_service.php';
require_once dirname(__DIR__, 2) . '/includes/layout.php';

require_admin();
$pdo = get_pdo();

$formId = isset($_GET['id']) ? (int)$_GET['id'] : null;
$existingForm = null;
$formFields = [];

if ($formId !== null && $formId > 0) {
    $existingForm = find_form($pdo, $formId);
    if (!$existingForm) {
        set_flash('error', 'Form not found.');
        redirect_to('/admin/index.php');
    }
    $formFields = get_form_fields($pdo, $formId);
} else {
    // Sensible starter fields for a new admission enquiry form
    $formFields = [
        [
            'label' => 'Full Name',
            'field_key' => 'full_name',
            'field_type' => 'text',
            'placeholder' => 'Enter your full name',
            'options' => [],
            'is_required' => 1,
        ],
        [
            'label' => 'Email Address',
            'field_key' => 'email',
            'field_type' => 'email',
            'placeholder' => 'you@example.com',
            'options' => [],
            'is_required' => 1,
        ],
        [
            'label' => 'Phone Number',
            'field_key' => 'phone',
            'field_type' => 'phone',
            'placeholder' => '+91 98765 43210',
            'options' => [],
            'is_required' => 1,
        ],
        [
            'label' => 'Course',
            'field_key' => 'course',
            'field_type' => 'dropdown',
            'placeholder' => '',
            'options' => ['B.Tech Computer Science', 'BBA', 'MBA', 'MCA'],
            'is_required' => 1,
        ],
    ];
}

$titleVal = $existingForm['title'] ?? '';
$slugVal = $existingForm['slug'] ?? '';
$descVal = $existingForm['description'] ?? '';
$isActiveVal = isset($existingForm['is_active']) ? (int)$existingForm['is_active'] : 1;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid CSRF token. Please refresh and try again.';
    } else {
        $parsed = parse_builder_payload($_POST);
        $errors = $parsed['errors'];

        $titleVal = trim((string)($_POST['title'] ?? ''));
        $slugVal = trim((string)($_POST['slug'] ?? ''));
        $descVal = trim((string)($_POST['description'] ?? ''));
        $isActiveVal = isset($_POST['is_active']) && $_POST['is_active'] === '1' ? 1 : 0;

        // Rebuild submitted fields in case validation fails so user doesn't lose edits
        $rebuilt = [];
        $labels = $_POST['field_label'] ?? [];
        $keys = $_POST['field_key'] ?? [];
        $types = $_POST['field_type'] ?? [];
        $placeholders = $_POST['field_placeholder'] ?? [];
        $optionsList = $_POST['field_options'] ?? [];
        $requiredFlags = $_POST['field_required'] ?? [];
        if (is_array($labels)) {
            foreach ($labels as $idx => $lbl) {
                $optsRaw = (string)($optionsList[$idx] ?? '');
                $rebuilt[] = [
                    'label' => (string)$lbl,
                    'field_key' => (string)($keys[$idx] ?? ''),
                    'field_type' => (string)($types[$idx] ?? 'text'),
                    'placeholder' => (string)($placeholders[$idx] ?? ''),
                    'options' => array_filter(array_map('trim', preg_split('/[\r\n,]+/', $optsRaw) ?: [])),
                    'is_required' => isset($requiredFlags[$idx]) && (string)$requiredFlags[$idx] === '1' ? 1 : 0,
                ];
            }
            $formFields = $rebuilt;
        }

        if (count($errors) === 0) {
            try {
                $savedId = save_form_definition($pdo, $formId, $parsed['form'], $parsed['fields']);
                set_flash('success', 'Form definition saved successfully.');
                redirect_to('/admin/form_edit.php?id=' . $savedId);
            } catch (PDOException $e) {
                if ((int)$e->getCode() === 23000) {
                    $errors[] = 'A form with that slug already exists. Please choose a different slug.';
                } else {
                    $errors[] = 'Failed to save form definition: ' . $e->getMessage();
                }
            }
        }
    }
}

render_header(
    $formId ? 'Edit Form' : 'Create Admission Enquiry Form',
    true,
    $formId ? 'forms' : 'new_form'
);
?>

<div class="toolbar">
    <h1><?= $formId ? 'Edit Form Definition' : 'Create Admission Enquiry Form' ?></h1>
    <div style="display:flex; gap:0.5rem;">
        <?php if ($existingForm): ?>
            <a class="btn btn-secondary" href="/?slug=<?= e(urlencode($existingForm['slug'])) ?>" target="_blank">Preview Public Form</a>
        <?php endif; ?>
        <a class="btn btn-secondary" href="/admin/index.php">Back to Forms</a>
    </div>
</div>

<?php if (count($errors) > 0): ?>
    <div class="alert alert-error">
        <?php foreach ($errors as $err): ?>
            <div><?= e($err) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<form method="post" action="/admin/form_edit.php<?= $formId ? ('?id=' . $formId) : '' ?>" id="builderForm">
    <?= csrf_field() ?>

    <div class="card">
        <h2>Form Details</h2>
        <div class="grid-2">
            <div class="form-group">
                <label for="title">Form Title <span class="required-mark">*</span></label>
                <input type="text" id="title" name="title" value="<?= e($titleVal) ?>" placeholder="e.g. Admission Enquiry 2026" required>
            </div>
            <div class="form-group">
                <label for="slug">URL Slug (auto-generated if blank)</label>
                <input type="text" id="slug" name="slug" value="<?= e($slugVal) ?>" placeholder="admission-enquiry-2026">
            </div>
        </div>
        <div class="form-group">
            <label for="description">Description</label>
            <textarea id="description" name="description" rows="2" placeholder="Instructions shown to prospective students"><?= e($descVal) ?></textarea>
        </div>
        <label class="checkbox-inline">
            <input type="checkbox" name="is_active" value="1" <?= $isActiveVal === 1 ? 'checked' : '' ?>>
            Active (visible to students on the public page)
        </label>
    </div>

    <div class="card">
        <div class="toolbar">
            <h2 style="margin:0;">Form Fields</h2>
            <button type="button" class="btn btn-secondary" id="addFieldBtn">+ Add Field</button>
        </div>
        <p class="muted">Supported types: Text, Email, Phone, Dropdown (comma or newline separated options), and File Upload.</p>

        <div id="fieldsContainer">
            <?php foreach ($formFields as $idx => $field): ?>
                <?php
                $ftype = $field['field_type'] ?? 'text';
                $optsText = implode(', ', $field['options'] ?? []);
                ?>
                <div class="field-builder-row" data-index="<?= (int)$idx ?>">
                    <div class="field-builder-head">
                        <strong class="field-number">Field #<?= (int)$idx + 1 ?></strong>
                        <div style="display:flex; gap:0.4rem;">
                            <button type="button" class="btn btn-secondary btn-sm move-up-btn">Up</button>
                            <button type="button" class="btn btn-secondary btn-sm move-down-btn">Down</button>
                            <button type="button" class="btn btn-danger btn-sm remove-field-btn">Remove</button>
                        </div>
                    </div>
                    <div class="grid-2">
                        <div class="form-group">
                            <label>Label <span class="required-mark">*</span></label>
                            <input type="text" name="field_label[<?= (int)$idx ?>]" value="<?= e($field['label'] ?? '') ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Field Key (optional)</label>
                            <input type="text" name="field_key[<?= (int)$idx ?>]" value="<?= e($field['field_key'] ?? '') ?>" placeholder="auto_from_label">
                        </div>
                        <div class="form-group">
                            <label>Field Type</label>
                            <select name="field_type[<?= (int)$idx ?>]" class="field-type-select">
                                <?php foreach (SUPPORTED_FIELD_TYPES as $t): ?>
                                    <option value="<?= e($t) ?>" <?= $ftype === $t ? 'selected' : '' ?>><?= e(ucfirst($t)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group placeholder-group" style="<?= ($ftype === 'dropdown' || $ftype === 'file') ? 'display:none;' : '' ?>">
                            <label>Placeholder</label>
                            <input type="text" name="field_placeholder[<?= (int)$idx ?>]" value="<?= e($field['placeholder'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="form-group options-group" style="<?= $ftype === 'dropdown' ? '' : 'display:none;' ?>">
                        <label>Dropdown Options (comma or newline separated)</label>
                        <textarea name="field_options[<?= (int)$idx ?>]" rows="2" placeholder="B.Tech CS, BBA, MBA"><?= e($optsText) ?></textarea>
                    </div>
                    <label class="checkbox-inline">
                        <input type="checkbox" name="field_required[<?= (int)$idx ?>]" value="1" <?= (int)($field['is_required'] ?? 0) === 1 ? 'checked' : '' ?>>
                        Required field
                    </label>
                </div>
            <?php endforeach; ?>
        </div>

        <div style="margin-top: 1.2rem;">
            <button type="submit" class="btn btn-primary">Save Form Definition</button>
        </div>
    </div>
</form>

<script>
(function () {
    const container = document.getElementById('fieldsContainer');
    const addBtn = document.getElementById('addFieldBtn');

    function reindexFields() {
        const rows = container.querySelectorAll('.field-builder-row');
        rows.forEach((row, idx) => {
            row.dataset.index = String(idx);
            const numEl = row.querySelector('.field-number');
            if (numEl) numEl.textContent = 'Field #' + (idx + 1);

            row.querySelectorAll('[name]').forEach((el) => {
                el.name = el.name.replace(/\[\d+\]$/, '[' + idx + ']');
            });
        });
    }

    function syncTypeVisibility(row) {
        const typeSelect = row.querySelector('.field-type-select');
        const optionsGroup = row.querySelector('.options-group');
        const placeholderGroup = row.querySelector('.placeholder-group');
        const val = typeSelect.value;
        optionsGroup.style.display = val === 'dropdown' ? '' : 'none';
        placeholderGroup.style.display = (val === 'dropdown' || val === 'file') ? 'none' : '';
    }

    function attachRowEvents(row) {
        row.querySelector('.field-type-select').addEventListener('change', () => syncTypeVisibility(row));
        row.querySelector('.remove-field-btn').addEventListener('click', () => {
            if (container.querySelectorAll('.field-builder-row').length <= 1) {
                alert('A form must have at least one field.');
                return;
            }
            row.remove();
            reindexFields();
        });
        row.querySelector('.move-up-btn').addEventListener('click', () => {
            const prev = row.previousElementSibling;
            if (prev) {
                container.insertBefore(row, prev);
                reindexFields();
            }
        });
        row.querySelector('.move-down-btn').addEventListener('click', () => {
            const next = row.nextElementSibling;
            if (next) {
                container.insertBefore(next, row);
                reindexFields();
            }
        });
    }

    container.querySelectorAll('.field-builder-row').forEach(attachRowEvents);

    addBtn.addEventListener('click', () => {
        const idx = container.querySelectorAll('.field-builder-row').length;
        const row = document.createElement('div');
        row.className = 'field-builder-row';
        row.dataset.index = String(idx);
        row.innerHTML = `
            <div class="field-builder-head">
                <strong class="field-number">Field #${idx + 1}</strong>
                <div style="display:flex; gap:0.4rem;">
                    <button type="button" class="btn btn-secondary btn-sm move-up-btn">Up</button>
                    <button type="button" class="btn btn-secondary btn-sm move-down-btn">Down</button>
                    <button type="button" class="btn btn-danger btn-sm remove-field-btn">Remove</button>
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label>Label <span class="required-mark">*</span></label>
                    <input type="text" name="field_label[${idx}]" required>
                </div>
                <div class="form-group">
                    <label>Field Key (optional)</label>
                    <input type="text" name="field_key[${idx}]" placeholder="auto_from_label">
                </div>
                <div class="form-group">
                    <label>Field Type</label>
                    <select name="field_type[${idx}]" class="field-type-select">
                        <option value="text">Text</option>
                        <option value="email">Email</option>
                        <option value="phone">Phone</option>
                        <option value="dropdown">Dropdown</option>
                        <option value="file">File</option>
                    </select>
                </div>
                <div class="form-group placeholder-group">
                    <label>Placeholder</label>
                    <input type="text" name="field_placeholder[${idx}]">
                </div>
            </div>
            <div class="form-group options-group" style="display:none;">
                <label>Dropdown Options (comma or newline separated)</label>
                <textarea name="field_options[${idx}]" rows="2" placeholder="Option 1, Option 2"></textarea>
            </div>
            <label class="checkbox-inline">
                <input type="checkbox" name="field_required[${idx}]" value="1">
                Required field
            </label>
        `;
        container.appendChild(row);
        attachRowEvents(row);
    });
})();
</script>

<?php render_footer(); ?>
