-- Barangay Document Request System schema (MySQL / MariaDB, utf8mb4)
-- Fresh installs: import this file. Existing installs: see docs/MIGRATION.md.

CREATE TABLE IF NOT EXISTS staff (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'staff',
    status ENUM('active', 'disabled') NOT NULL DEFAULT 'active',
    session_version INT UNSIGNED NOT NULL DEFAULT 1,
    must_change_password TINYINT(1) NOT NULL DEFAULT 0,
    last_login_at DATETIME DEFAULT NULL,
    password_changed_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_staff_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_number VARCHAR(32) DEFAULT NULL,
    first_name VARCHAR(100) NOT NULL,
    middle_name VARCHAR(100) NOT NULL DEFAULT '',
    last_name VARCHAR(100) NOT NULL,
    sex VARCHAR(10) NOT NULL DEFAULT '',
    birthdate DATE DEFAULT NULL,
    address VARCHAR(255) NOT NULL,
    document_type VARCHAR(30) NOT NULL,
    purpose VARCHAR(100) NOT NULL,
    details VARCHAR(255) NOT NULL DEFAULT '',
    consent_given_at DATETIME DEFAULT NULL,
    privacy_notice_version VARCHAR(20) NOT NULL DEFAULT '',
    source VARCHAR(20) NOT NULL DEFAULT 'online',
    guardian_name VARCHAR(100) NOT NULL DEFAULT '',
    guardian_relationship VARCHAR(50) NOT NULL DEFAULT '',
    guardian_contact VARCHAR(50) NOT NULL DEFAULT '',
    guardian_consent_at DATETIME DEFAULT NULL,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    remarks VARCHAR(255) NOT NULL DEFAULT '',
    processed_by VARCHAR(50) NOT NULL DEFAULT '',
    processed_at DATETIME DEFAULT NULL,
    verification_code CHAR(64) DEFAULT NULL,
    captain_signatory VARCHAR(120) NOT NULL DEFAULT '',
    captain_signature_file VARCHAR(120) NOT NULL DEFAULT '',
    cert_document_hash CHAR(64) DEFAULT NULL,
    verification_expires_at DATE DEFAULT NULL,
    verification_revoked_at DATETIME DEFAULT NULL,
    verification_revoked_reason VARCHAR(255) NOT NULL DEFAULT '',
    fee_amount DECIMAL(10,2) DEFAULT NULL,
    fee_exempt TINYINT(1) NOT NULL DEFAULT 0,
    exemption_code VARCHAR(40) NOT NULL DEFAULT '',
    or_number VARCHAR(40) NOT NULL DEFAULT '',
    released_at DATETIME DEFAULT NULL,
    released_by VARCHAR(50) NOT NULL DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_requests_number (request_number),
    UNIQUE KEY uq_requests_verification (verification_code),
    KEY idx_requests_status (status),
    KEY idx_requests_type (document_type),
    KEY idx_requests_created (created_at),
    KEY idx_requests_or_number (or_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS office_status (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    status VARCHAR(20) NOT NULL DEFAULT 'open',
    note VARCHAR(255) NOT NULL DEFAULT '',
    updated_by VARCHAR(50) NOT NULL DEFAULT '',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    staff_id INT UNSIGNED NOT NULL,
    username VARCHAR(50) NOT NULL,
    action VARCHAR(100) NOT NULL,
    request_number VARCHAR(32) NOT NULL DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    prev_hash CHAR(64) NOT NULL DEFAULT '',
    entry_hash CHAR(64) NOT NULL DEFAULT '',
    KEY idx_logs_created (created_at),
    KEY idx_logs_staff (staff_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rate_limits (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bucket VARCHAR(30) NOT NULL,
    hit_key VARCHAR(40) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY lookup (bucket, hit_key, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS barangay_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(60) NOT NULL,
    setting_value TEXT NOT NULL,
    updated_by VARCHAR(50) NOT NULL DEFAULT '',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_settings_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS verification_tombstones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code CHAR(64) NOT NULL,
    request_number VARCHAR(32) NOT NULL DEFAULT '',
    document_type VARCHAR(30) NOT NULL DEFAULT '',
    issued_at DATETIME DEFAULT NULL,
    expires_at DATE DEFAULT NULL,
    masked_name VARCHAR(120) NOT NULL DEFAULT '',
    status VARCHAR(20) NOT NULL DEFAULT 'valid',
    revoked_at DATETIME DEFAULT NULL,
    revoked_reason VARCHAR(255) NOT NULL DEFAULT '',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tombstones_code (code),
    KEY idx_tombstones_issued (issued_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS certificate_edits (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id INT UNSIGNED NOT NULL,
    edited_by VARCHAR(50) NOT NULL DEFAULT '',
    edited_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    reason VARCHAR(255) NOT NULL DEFAULT '',
    old_values TEXT NOT NULL,
    new_values TEXT NOT NULL,
    old_verification_code CHAR(64) DEFAULT NULL,
    new_verification_code CHAR(64) DEFAULT NULL,
    KEY idx_certificate_edits_request (request_id),
    KEY idx_certificate_edits_edited_at (edited_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
