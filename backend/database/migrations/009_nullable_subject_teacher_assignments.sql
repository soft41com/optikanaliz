-- Allow assigning teachers to classes directly without requiring a specific subject,
-- while still supporting optional subject-specific assignments.
ALTER TABLE teachers_classes_subjects
    MODIFY COLUMN subject_id BIGINT UNSIGNED NULL DEFAULT NULL;
