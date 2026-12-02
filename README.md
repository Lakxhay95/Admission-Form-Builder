# Admission Enquiry Form Builder (PHP + MySQL + Python)

A lightweight, self-contained **Admission Enquiry Form Builder** where administrators define custom enquiry forms in MySQL, prospective students submit enquiries online with server-side validation and file uploads, admins search submissions and export CSVs, and a Python script summarizes daily leads per course.

## Features

- **Dynamic Admin Form Builder** ([public/admin/form_edit.php](public/admin/form_edit.php))
  - Create, edit, activate/disable, reorder, and delete forms stored in MySQL (`forms` and `form_fields`).
  - Supported field types: `text`, `email`, `phone`, `dropdown` (with configurable options), and `file` upload.
- **Public Enquiry Page** ([public/index.php](public/index.php))
  - Dynamically renders active forms from MySQL, with a form switcher when multiple forms are active.
  - Strict server-side validation in PHP ([includes/form_service.php](includes/form_service.php)): required checks, email validation (`FILTER_VALIDATE_EMAIL`), phone digit-length validation, dropdown option whitelist validation, and file upload MIME (`finfo`), extension, and size validation.
- **Security**
  - PDO prepared statements with `PDO::ATTR_EMULATE_PREPARES => false` across every query ([includes/db.php](includes/db.php)).
  - Per-session CSRF tokens verified with `hash_equals()` on all POST actions ([includes/security.php](includes/security.php)).
  - Hardened session cookies, `password_hash()`/`password_verify()` admin auth ([includes/auth.php](includes/auth.php)), authenticated file download handler ([public/admin/download.php](public/admin/download.php)), and CSV formula-injection neutralization (`csv_safe()`).
- **Submissions Search & CSV Export**
  - Filter by search query, form, and date range in [public/admin/submissions.php](public/admin/submissions.php).
  - Export filtered results as UTF-8 CSV via [public/admin/export_csv.php](public/admin/export_csv.php).
- **REST Endpoint & Python Daily Summary**
  - Authenticated JSON endpoint [public/api/leads_summary.php](public/api/leads_summary.php) returning daily lead counts per course.
  - Python CLI [scripts/daily_summary.py](scripts/daily_summary.py) (standard library only) that reads a CSV export or calls the REST endpoint, prints lead counts per course, and emails the daily summary via SMTP.

## Screenshots

### 1. Public Admission Enquiry Form
![Public Enquiry Form](docs/screenshots/01-public-form.png)

### 2. Admin Forms Dashboard & Today's Lead Counts
![Admin Dashboard](docs/screenshots/02-admin-dashboard.png)

### 3. Dynamic Form Builder
![Dynamic Form Builder](docs/screenshots/03-form-builder.png)

### 4. Submissions Search & CSV Export
![Submissions Search and CSV Export](docs/screenshots/04-submissions-search.png)

### 5. Python Daily Leads Summary CLI
![Python Daily Summary CLI](docs/screenshots/05-daily-summary-cli.png)

## Project Structure

```text
├── bin/
│   └── create_admin.php            # CLI helper to create admin users
├── config/
│   └── config.php                  # DB, upload, and API configuration
├── docs/
│   └── screenshots/                # README screenshots
├── includes/
│   ├── auth.php                    # Admin authentication helpers
│   ├── db.php                      # PDO connection and .env loader
│   ├── form_service.php            # Form CRUD, validation, search, summary queries
│   ├── layout.php                  # Shared HTML header/footer
│   └── security.php                # Sessions, CSRF, escaping, CSV safety
├── public/
│   ├── index.php                   # Public admission enquiry form
│   ├── assets/style.css            # Stylesheet
│   ├── api/leads_summary.php       # REST endpoint for daily course lead counts
│   └── admin/
│       ├── index.php               # Admin forms dashboard
│       ├── form_edit.php           # Dynamic form builder
│       ├── submissions.php         # Submissions list + search
│       ├── export_csv.php          # CSV export
│       ├── download.php            # Authenticated attachment download
│       ├── login.php               # Admin login
│       ├── setup.php               # First-run admin account creation
│       └── logout.php              # Admin logout
├── scripts/
│   ├── daily_summary.py            # Python daily lead summary & emailer
│   └── sample_submissions.csv      # Sample CSV for testing the Python script
├── sql/
│   └── schema.sql                  # MySQL schema + starter enquiry form
├── storage/uploads/                # Uploaded files (outside public web root)
└── tests/
    └── test_daily_summary.py       # Unit tests for daily_summary.py
```

## Setup Guide

### Prerequisites

- **PHP 8.1+** with `pdo_mysql`, `fileinfo`, and `mbstring` extensions
- **MySQL 8.0+** (or MariaDB 10.4+)
- **Python 3.10+** (uses Python standard library only; no `pip install` needed)

### Step 1: Clone the Repository

```bash
git clone https://github.com/Lakxhay95/Admission-Form-Builder.git
cd Admission-Form-Builder
```

### Step 2: Import the MySQL Schema

```bash
mysql -u root -p < sql/schema.sql
```

This creates the `admission_enquiry` database, tables, and a starter `"Undergraduate & Postgraduate Admission Enquiry 2026"` form.

### Step 3: Configure Database & API Key

Copy `.env.example` to `.env` and set your MySQL credentials (you can also override via environment variables or `config/config.local.php`):

```bash
cp .env.example .env
```

Edit `.env`:

```ini
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=admission_enquiry
DB_USER=root
DB_PASS=your_mysql_password
ENQUIRY_API_KEY=your-secret-api-key
```

### Step 4: Start the PHP Development Server

Serve from `public/` so `config/` and `storage/` remain outside the web root:

```bash
php -S 127.0.0.1:8080 -t public
```

### Step 5: Create Admin Account & Test Forms

1. Open `http://127.0.0.1:8080/admin/login.php` — on first run, you are redirected to `/admin/setup.php` to create your admin username and password (or run `php bin/create_admin.php admin MySecurePass1`).
2. Create or edit enquiry forms at `http://127.0.0.1:8080/admin/form_edit.php`.
3. Open `http://127.0.0.1:8080/` to submit test enquiries as a student.
4. Search submissions and click **Export CSV** at `http://127.0.0.1:8080/admin/submissions.php`.

### Step 6: Run the Python Daily Summary Script

**Mode A — Read an exported CSV (dry-run email preview or SMTP send):**

```bash
python3 scripts/daily_summary.py --csv scripts/sample_submissions.csv --date 2026-12-01 --dry-run --to admissions-head@example.edu
```

Send via SMTP:

```bash
python3 scripts/daily_summary.py \
  --csv /path/to/admission_enquiries.csv \
  --date 2026-12-01 \
  --send-email \
  --smtp-host smtp.example.com \
  --smtp-port 587 \
  --smtp-user mailer@example.com \
  --smtp-pass "$SMTP_PASS" \
  --from admissions@example.edu \
  --to dean@example.edu
```

**Mode B — Call the PHP REST Endpoint:**

```bash
python3 scripts/daily_summary.py \
  --api-url http://127.0.0.1:8080/api/leads_summary.php \
  --api-key your-secret-api-key \
  --date 2026-12-01
```

## Running Tests

```bash
python3 -m unittest discover -s tests -v
```
