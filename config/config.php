<?php
declare(strict_types=1);

/**
 * Application configuration.
 * Values may be overridden with environment variables in production.
 */
return [
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: '3306',
        'name' => getenv('DB_NAME') ?: 'admission_enquiry',
        'user' => getenv('DB_USER') ?: 'root',
        'pass' => getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
        'charset' => 'utf8mb4',
    ],
    'upload' => [
        'dir' => dirname(__DIR__) . '/storage/uploads',
        'max_bytes' => 5 * 1024 * 1024, // 5 MB
        'allowed_extensions' => ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'],
        'allowed_mimes' => [
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        ],
    ],
    'api' => [
        // Change this in production via ENQUIRY_API_KEY environment variable
        'key' => getenv('ENQUIRY_API_KEY') ?: 'dev-enquiry-api-key-change-me',
    ],
    'app' => [
        'name' => 'Admission Enquiry Form Builder',
        'per_page' => 20,
    ],
];
