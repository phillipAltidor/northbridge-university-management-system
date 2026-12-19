-- Review template. Apply only to the new approved target/principal; never protected baselines.
-- Existing Course/Major/Option-B INSERTs remain unchanged. Add five column-scoped grants (38 columns).
GRANT INSERT(source_ID,authority,source_URL,edition,review_Status,evidence_JSON) ON APPROVED_TARGET.NB_GraduateSource TO 'APPROVED_RUNTIME'@'127.0.0.1';
GRANT INSERT(policy_Key,degree_Level,review_Status,source_ID,policy_JSON) ON APPROVED_TARGET.NB_GraduatePolicyVersion TO 'APPROVED_RUNTIME'@'127.0.0.1';
GRANT INSERT(program_Key,program_Code,program_Name,award,degree_Level,catalog_Version,track,review_Status,source_ID,policy_Key,requirements_JSON) ON APPROVED_TARGET.NB_GraduateProgramVersion TO 'APPROVED_RUNTIME'@'127.0.0.1';
GRANT INSERT(course_Key,relational_Course_ID,course_Code,title,credits,degree_Level,catalog_Version,first_Term,last_Term,review_Status,source_ID,prerequisites_JSON,corequisites_JSON) ON APPROVED_TARGET.NB_GraduateCourseVersion TO 'APPROVED_RUNTIME'@'127.0.0.1';
GRANT INSERT(program_Key,course_Key,category) ON APPROVED_TARGET.NB_GraduateProgramCourse TO 'APPROVED_RUNTIME'@'127.0.0.1';
-- No UPDATE, DELETE, DDL, global privileges or grants to protected databases.
