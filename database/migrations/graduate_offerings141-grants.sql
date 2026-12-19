-- Operator substitutes ONLY the reviewed isolated target/runtime account.
-- No global, DDL, UPDATE, DELETE or GRANT OPTION privilege is required.
GRANT SELECT, INSERT ON `__ISOLATED_TARGET__`.`NB_GraduateOfferingReceipt`
TO '__RESTRICTED_RUNTIME_USER__'@'localhost';
