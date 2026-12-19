-- Replace __DATABASE__, __WEB_USER__, __WEB_HOST__ with the operator-reviewed existing target/principal.
-- This is one additional COLUMN privilege, not a broader table grant.
GRANT INSERT(status) ON `__DATABASE__`.`NB_ProgramChangeRequest` TO '__WEB_USER__'@'__WEB_HOST__';
