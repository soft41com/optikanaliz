-- Convert outcomes into a global, fixed (static) curriculum catalog grouped by exam_type (LGS, TYT, AYT, KPSS) -> subject_name -> unit_name -> outcomes.
-- Also add KPSS to exams.exam_type enum for full consistency.

ALTER TABLE exams
    MODIFY COLUMN exam_type ENUM('LGS', 'TYT', 'AYT', 'KPSS', 'deneme', 'yazili', 'quiz', 'ozel') NOT NULL DEFAULT 'deneme';

ALTER TABLE outcomes
    DROP FOREIGN KEY fk_outcomes_school,
    DROP FOREIGN KEY fk_outcomes_subject;

ALTER TABLE outcomes
    DROP INDEX uq_outcomes_school_code,
    DROP INDEX idx_outcomes_subject_grade,
    MODIFY COLUMN school_id BIGINT UNSIGNED NULL DEFAULT NULL,
    MODIFY COLUMN subject_id BIGINT UNSIGNED NULL DEFAULT NULL,
    MODIFY COLUMN grade TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN exam_type VARCHAR(20) NOT NULL DEFAULT 'TYT' AFTER id,
    ADD COLUMN subject_name VARCHAR(120) NOT NULL DEFAULT '' AFTER subject_id,
    ADD COLUMN unit_name VARCHAR(180) NULL DEFAULT NULL AFTER subject_name,
    ADD COLUMN sort_order INT UNSIGNED NOT NULL DEFAULT 0 AFTER title,
    ADD COLUMN is_system TINYINT(1) NOT NULL DEFAULT 1 AFTER sort_order,
    ADD UNIQUE KEY uq_outcomes_code (code),
    ADD INDEX idx_outcomes_exam_subject (exam_type, subject_name, sort_order);

ALTER TABLE outcomes
    ADD CONSTRAINT fk_outcomes_school_opt FOREIGN KEY (school_id) REFERENCES schools(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_outcomes_subject_opt FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE SET NULL;
