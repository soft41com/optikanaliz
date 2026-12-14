CREATE TABLE IF NOT EXISTS school_sms_settings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id BIGINT UNSIGNED NOT NULL,
    provider ENUM('mock', 'netgsm', 'vatansms', 'iletimerkezi', 'verimor') NOT NULL DEFAULT 'mock',
    sender_header VARCHAR(64) NULL,
    credentials_enc TEXT NULL,
    extra_json JSON NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_tested_at TIMESTAMP NULL DEFAULT NULL,
    last_test_status VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_school_sms_school (school_id),
    CONSTRAINT fk_school_sms_school FOREIGN KEY (school_id) REFERENCES schools(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
