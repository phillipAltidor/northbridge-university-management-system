-- Candidate78 only. Migration operator; never runtime DDL/global permissions.
GRANT SELECT ON northbridge_ow_rebuild_2026_78.NB_UndergraduateCoursePublication TO 'nb_versions78'@'127.0.0.1';
GRANT SELECT ON northbridge_ow_rebuild_2026_78.NB_UndergraduateRequirementPackage TO 'nb_versions78'@'127.0.0.1';
GRANT SELECT ON northbridge_ow_rebuild_2026_78.NB_UndergraduateProgramCatalogBinding TO 'nb_versions78'@'127.0.0.1';
GRANT INSERT(course_ID,predecessor_ID,course_Code,catalog_Edition,effective_Semester_ID,effective_Term,draft_ID,draft_Revision,approved_By,evidence_JSON) ON northbridge_ow_rebuild_2026_78.NB_UndergraduateCoursePublication TO 'nb_versions78'@'127.0.0.1';
GRANT INSERT(binding_ID,student_ID,major_ID,minor_ID,package_Key,effective_Semester_ID,effective_Term,action,predecessor_ID,approved_By,request_ID,evidence_JSON) ON northbridge_ow_rebuild_2026_78.NB_UndergraduateProgramCatalogBinding TO 'nb_versions78'@'127.0.0.1';
-- Package INSERT and all sidecar UPDATE/DELETE remain absent.
