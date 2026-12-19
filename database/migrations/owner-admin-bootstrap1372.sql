-- Explicit owner-approved isolated bootstrap audit extension. Never apply to live/protected databases.
ALTER TABLE NB_AccountSecurityEvent
 MODIFY event_Type ENUM('login-security-lock','login-security-clear','password-reset','legacy-credential-hash','owner-admin-bootstrap') NOT NULL;
-- Reverse only before any legitimate owner-admin-bootstrap event exists.
-- After legitimate creation preserve the account/receipt and use compatible forward recovery.
