-- Remove obsolete platform-level sms_quota column from schools table;
-- each school now uses and manages its own SMS provider subscription.
ALTER TABLE schools DROP COLUMN sms_quota;
