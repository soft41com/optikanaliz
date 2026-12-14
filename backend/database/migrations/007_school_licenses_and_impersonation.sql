ALTER TABLE schools
    ADD COLUMN license_starts_at DATE NULL AFTER is_active,
    ADD COLUMN license_expires_at DATE NULL AFTER license_starts_at,
    ADD COLUMN license_plan VARCHAR(50) NOT NULL DEFAULT 'standard' AFTER license_expires_at,
    ADD INDEX idx_schools_license (is_active, license_expires_at);

UPDATE schools
SET license_starts_at = COALESCE(license_starts_at, CURDATE()),
    license_expires_at = COALESCE(license_expires_at, DATE_ADD(CURDATE(), INTERVAL 1 YEAR))
WHERE license_expires_at IS NULL;

ALTER TABLE refresh_tokens
    ADD COLUMN impersonated_by BIGINT UNSIGNED NULL AFTER user_id,
    ADD INDEX idx_refresh_tokens_impersonated_by (impersonated_by),
    ADD CONSTRAINT fk_refresh_tokens_impersonated_by
        FOREIGN KEY (impersonated_by) REFERENCES users(id) ON DELETE SET NULL;
