-- Northbridge owner policy 2026-11-26: departments may await leadership assignment.
-- Apply after the existing schema/163/165 migrations; no original values change.
-- Existing chair_ID -> Faculty foreign key and all indexes remain in place.
ALTER TABLE Department
  MODIFY chair_ID INT NULL,
  MODIFY dept_Manager VARCHAR(100) NULL;
-- Reverse only after resolving every NULL value legitimately; never insert placeholders.
