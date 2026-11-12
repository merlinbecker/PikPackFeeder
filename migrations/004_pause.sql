-- Spec 006: Rahmen pausieren (UTC)
ALTER TABLE frames ADD COLUMN paused_until DATETIME(3) NULL AFTER expected_next_at;
