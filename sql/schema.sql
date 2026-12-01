-- Admission Enquiry Form Builder - MySQL Schema
-- Compatible with MySQL 8.0+ / MariaDB 10.4+

CREATE DATABASE IF NOT EXISTS admission_enquiry
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE admission_enquiry;

-- Admin users table
CREATE TABLE IF NOT EXISTS admins (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(64) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dynamic form definitions
CREATE TABLE IF NOT EXISTS forms (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    slug VARCHAR(120) NOT NULL UNIQUE,
    description TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fields belonging to each form
CREATE TABLE IF NOT EXISTS form_fields (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    form_id INT UNSIGNED NOT NULL,
    field_key VARCHAR(80) NOT NULL,
    label VARCHAR(150) NOT NULL,
    field_type ENUM('text', 'email', 'phone', 'dropdown', 'file') NOT NULL,
    placeholder VARCHAR(150) NULL,
    options_json JSON NULL,
    is_required TINYINT(1) NOT NULL DEFAULT 0,
    field_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_form_field_key (form_id, field_key),
    INDEX idx_form_order (form_id, field_order),
    CONSTRAINT fk_form_fields_form
        FOREIGN KEY (form_id) REFERENCES forms(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Student submissions
CREATE TABLE IF NOT EXISTS submissions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    form_id INT UNSIGNED NOT NULL,
    course_name VARCHAR(150) NULL,
    search_blob TEXT NULL,
    ip_address VARCHAR(45) NULL,
    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_submissions_form_date (form_id, submitted_at),
    INDEX idx_submissions_course (course_name),
    CONSTRAINT fk_submissions_form
        FOREIGN KEY (form_id) REFERENCES forms(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Individual submitted values (EAV per submission)
CREATE TABLE IF NOT EXISTS submission_values (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    submission_id INT UNSIGNED NOT NULL,
    field_id INT UNSIGNED NULL,
    field_key VARCHAR(80) NOT NULL,
    field_label VARCHAR(150) NOT NULL,
    field_type ENUM('text', 'email', 'phone', 'dropdown', 'file') NOT NULL,
    value_text TEXT NULL,
    file_original_name VARCHAR(255) NULL,
    file_stored_name VARCHAR(255) NULL,
    file_mime VARCHAR(100) NULL,
    file_size INT UNSIGNED NULL,
    INDEX idx_sub_values_submission (submission_id),
    INDEX idx_sub_values_key_val (field_key, value_text(100)),
    CONSTRAINT fk_submission_values_submission
        FOREIGN KEY (submission_id) REFERENCES submissions(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_submission_values_field
        FOREIGN KEY (field_id) REFERENCES form_fields(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Admin accounts can be created on first visit via /admin/login.php (redirects to /admin/setup.php when empty)
-- or via CLI: php bin/create_admin.php <username> <password>

-- Seed a default Admission Enquiry Form so the app works immediately
INSERT INTO forms (title, slug, description, is_active)
VALUES (
    'Undergraduate & Postgraduate Admission Enquiry 2026',
    'admission-enquiry-2026',
    'Submit your academic details and preferred programme. Our admissions counselor will reach out within 24 hours.',
    1
)
ON DUPLICATE KEY UPDATE title = VALUES(title);

SET @default_form_id = (SELECT id FROM forms WHERE slug = 'admission-enquiry-2026' LIMIT 1);

INSERT INTO form_fields (form_id, field_key, label, field_type, placeholder, options_json, is_required, field_order)
VALUES
    (@default_form_id, 'full_name', 'Full Name', 'text', 'e.g. Aarav Sharma', NULL, 1, 1),
    (@default_form_id, 'email', 'Email Address', 'email', 'e.g. aarav@example.com', NULL, 1, 2),
    (@default_form_id, 'phone', 'Phone Number', 'phone', 'e.g. +91 98765 43210', NULL, 1, 3),
    (@default_form_id, 'course', 'Preferred Course', 'dropdown', NULL, JSON_ARRAY('B.Tech Computer Science', 'B.Tech Data Science', 'BBA', 'MBA', 'MCA', 'B.Des'), 1, 4),
    (@default_form_id, 'marksheet', 'Latest Marksheet / Transcript (PDF/JPG/PNG)', 'file', NULL, NULL, 0, 5)
ON DUPLICATE KEY UPDATE label = VALUES(label);
