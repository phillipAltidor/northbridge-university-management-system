-- Reviewed isolated target/account substitution only. No UPDATE/DELETE/DDL/global privilege.
GRANT SELECT, INSERT ON `__ISOLATED_TARGET__`.`NB_FacultyCreationReceipt`
TO '__RESTRICTED_RUNTIME_USER__'@'__RUNTIME_HOST__';
