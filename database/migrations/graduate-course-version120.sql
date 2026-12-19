-- Isolated approved target only. Preserve all existing finite boundaries and version rows.
ALTER TABLE NB_GraduateCourseVersion
 DROP CHECK nb_graduatecourseversion_chk_1,
 MODIFY last_Term INT NULL DEFAULT NULL,
 ADD CONSTRAINT nb_graduatecourseversion_chk_1 CHECK (credits>0 AND (last_Term IS NULL OR first_Term<=last_Term));
-- Rollback only if SELECT COUNT(*) WHERE last_Term IS NULL is zero.
-- Never fabricate an end date or delete a populated approved version to reverse this migration.
