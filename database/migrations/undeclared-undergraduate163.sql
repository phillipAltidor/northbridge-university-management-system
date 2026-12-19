-- Owner-approved student-selected undergraduate major support.
-- Apply once, after the accepted 162 schema; DDL auto-commits.
-- No existing row, foreign key, program identity or catalog binding is changed.
ALTER TABLE Student MODIFY major_ID INT NULL,
  ADD CONSTRAINT chk_student_graduate_parent163
  CHECK (student_Type <> 'Graduate' OR major_ID IS NOT NULL);
ALTER TABLE Undergraduate MODIFY dept_ID INT NULL;
-- Rollback only when no Student.major_ID or Undergraduate.dept_ID is NULL.
-- Never assign a placeholder or overwrite legitimate declarations to roll back.
