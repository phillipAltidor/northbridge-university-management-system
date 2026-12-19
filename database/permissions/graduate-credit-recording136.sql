-- Substitute only the independently reviewed fresh target and runtime account.
-- No UPDATE/DELETE/DDL/global privilege. Enrollment snapshot removal is solely
-- the existing Enrollment foreign-key lifecycle during an authorized drop.
GRANT SELECT, INSERT ON `__TARGET__`.NB_GraduateSectionCredit TO '__RUNTIME__'@'127.0.0.1';
GRANT SELECT, INSERT ON `__TARGET__`.NB_GraduateEnrollmentCredit TO '__RUNTIME__'@'127.0.0.1';
GRANT SELECT, INSERT ON `__TARGET__`.NB_GraduateAttemptCredit TO '__RUNTIME__'@'127.0.0.1';
