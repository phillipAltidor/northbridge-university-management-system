-- Review template only. Substitute an explicitly approved candidate schema and runtime principal.
-- Apply after program-amendments100.sql. Never apply against a protected baseline.
GRANT SELECT,
 INSERT (event_ID, amendment_ID, revision, action, major_ID, minor_ID,
         catalog_Edition, department_ID, predecessor_event_ID,
         publication_predecessor_ID, legacy_publication_ID,
         effective_Semester_ID, effective_Term, package_Key, actor_ID,
         payload_JSON, evidence_JSON)
 ON `APPROVED_TARGET`.`NB_ProgramAmendment` TO 'APPROVED_RUNTIME'@'127.0.0.1';
-- No UPDATE, DELETE, DDL, global privilege or student-binding expansion.
-- Retain the accepted _93 restricted runtime profile, retargeted only to the new target.
