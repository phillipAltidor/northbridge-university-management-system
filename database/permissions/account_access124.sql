-- Substitute the reviewed target and principal only. Never run on a protected baseline.
GRANT SELECT ON `__TARGET__`.NB_AccountAccess TO '__RUNTIME__'@'127.0.0.1';
GRANT INSERT(user_ID,security_Cause,security_CredentialHash,updated_At), UPDATE(security_Cause,security_CredentialHash,revision,updated_At) ON `__TARGET__`.NB_AccountAccess TO '__RUNTIME__'@'127.0.0.1';
GRANT SELECT,INSERT ON `__TARGET__`.NB_AccountSecurityEvent TO '__RUNTIME__'@'127.0.0.1';
