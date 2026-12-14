-- Phone-based login support:
-- 1. Make email nullable so users can register strictly with phone numbers.
-- 2. Index phone for fast multi-school login lookups.
-- 3. Enforce unique (school_id, role, phone) at DB level while allowing same phone across different schools.
ALTER TABLE users
    MODIFY COLUMN email VARCHAR(191) NULL DEFAULT NULL,
    ADD INDEX idx_users_phone (phone),
    ADD INDEX idx_users_school_phone (school_id, phone),
    ADD UNIQUE KEY uq_users_school_role_phone (school_id, role, phone);
