-- Retarget only to a fresh isolated/deployment target after separate approval.
GRANT SELECT ON northbridge_ow_rebuild_2026_85.NB_ProgramDraft TO 'nb_programs85'@'127.0.0.1';
GRANT SELECT ON northbridge_ow_rebuild_2026_85.NB_ProgramDraftRevision TO 'nb_programs85'@'127.0.0.1';
GRANT SELECT ON northbridge_ow_rebuild_2026_85.NB_UndergraduateProgramPublication TO 'nb_programs85'@'127.0.0.1';
GRANT INSERT(draft_ID,program_Kind,program_Name,catalog_Edition,revision,state,payload_JSON),UPDATE(revision,state,payload_JSON) ON northbridge_ow_rebuild_2026_85.NB_ProgramDraft TO 'nb_programs85'@'127.0.0.1';
GRANT INSERT(draft_ID,revision,actor_ID,action,payload_JSON) ON northbridge_ow_rebuild_2026_85.NB_ProgramDraftRevision TO 'nb_programs85'@'127.0.0.1';
GRANT INSERT(publication_ID,major_ID,minor_ID,catalog_Edition,effective_Semester_ID,effective_Term,package_Key,predecessor_ID,draft_ID,draft_Revision,published_By,evidence_JSON) ON northbridge_ow_rebuild_2026_85.NB_UndergraduateProgramPublication TO 'nb_programs85'@'127.0.0.1';
GRANT INSERT(package_Key,catalog_Edition,definition_JSON) ON northbridge_ow_rebuild_2026_85.NB_UndergraduateRequirementPackage TO 'nb_programs85'@'127.0.0.1';
GRANT INSERT(major_ID,major_Name,dept_ID) ON northbridge_ow_rebuild_2026_85.Major TO 'nb_programs85'@'127.0.0.1';
GRANT INSERT(minor_ID,minor_Name,dept_ID) ON northbridge_ow_rebuild_2026_85.Minor TO 'nb_programs85'@'127.0.0.1';
-- No legacy program/requirement UPDATE, no binding writes, no evidence approvals from HTTP.
