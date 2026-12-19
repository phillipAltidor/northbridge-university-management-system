-- Isolated _77 runtime only. Migration operator must verify target and account.
-- Retains the accepted76 grants; no global, cross-schema, DDL or destructive grants.
GRANT SELECT, INSERT(draft_ID,course_Code,catalog_Version,degree_Level,dept_ID,base_Course_ID,revision,payload_JSON) ON northbridge_ow_rebuild_2026_77.NB_CourseDraft TO 'nb_course77'@'127.0.0.1';
GRANT UPDATE(dept_ID,revision,payload_JSON,state,published_Course_ID) ON northbridge_ow_rebuild_2026_77.NB_CourseDraft TO 'nb_course77'@'127.0.0.1';
GRANT SELECT, INSERT(draft_ID,revision,actor_ID,action,payload_JSON) ON northbridge_ow_rebuild_2026_77.NB_CourseDraftRevision TO 'nb_course77'@'127.0.0.1';
GRANT INSERT(course_ID,dept_ID,course_Name,course_Credits,course_DSC,course_Type) ON northbridge_ow_rebuild_2026_77.Course TO 'nb_course77'@'127.0.0.1';
GRANT INSERT(course_ID,version_Key,definition_JSON,rule_JSON,properties_JSON) ON northbridge_ow_rebuild_2026_77.NB_AcademicCourse TO 'nb_course77'@'127.0.0.1';
GRANT INSERT(course_ID,prerequisite_course_ID,min_Grade_Req) ON northbridge_ow_rebuild_2026_77.Course_Prerequisite TO 'nb_course77'@'127.0.0.1';
