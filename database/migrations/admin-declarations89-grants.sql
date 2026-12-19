-- Operator template: replace only the isolated target/user after approved release review.
-- Additive delta to the accepted runtime profile. Never grant on protected baselines.
GRANT SELECT ON `APPROVED_TARGET`.`NB_AdminProgramDeclaration` TO 'APPROVED_RUNTIME'@'127.0.0.1';
GRANT INSERT (action_ID,student_ID,admin_ID,major_ID,minor_ID,package_Key,effective_Semester_ID,effective_Term,revision_No,request_Key,declared_At,payload_JSON,payload_Hash)
ON `APPROVED_TARGET`.`NB_AdminProgramDeclaration` TO 'APPROVED_RUNTIME'@'127.0.0.1';
-- No UPDATE, DELETE, DDL, global privileges, or graduate/binding/grade privilege changes.
