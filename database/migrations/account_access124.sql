-- Additive recovery/access separation. No Login or existing account updates.
CREATE TABLE NB_AccountAccess (
 user_ID INT PRIMARY KEY,
 access_Status ENUM('Inherited','Allowed','Restricted','Review-Required') NOT NULL DEFAULT 'Inherited',
 access_Reason VARCHAR(255) NULL,
 approval_Reference VARCHAR(255) NULL,
 approval_Hash CHAR(64) NULL,
 reviewed_By VARCHAR(100) NULL,
 reviewed_At DATETIME NULL,
 security_Cause ENUM('None','Failed-Attempts') NOT NULL DEFAULT 'None',
 security_CredentialHash CHAR(64) NULL,
 revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
 updated_At DATETIME NOT NULL,
 FOREIGN KEY(user_ID) REFERENCES Login(user_ID),
 CHECK ((access_Status='Inherited' AND access_Reason IS NULL AND approval_Reference IS NULL AND approval_Hash IS NULL AND reviewed_By IS NULL AND reviewed_At IS NULL) OR (access_Status<>'Inherited' AND access_Reason IS NOT NULL AND approval_Reference IS NOT NULL AND approval_Hash IS NOT NULL AND reviewed_By IS NOT NULL AND CHAR_LENGTH(access_Reason)>0 AND CHAR_LENGTH(approval_Reference)>0 AND CHAR_LENGTH(approval_Hash)=64 AND CHAR_LENGTH(reviewed_By)>0 AND reviewed_At IS NOT NULL)),
 CHECK ((security_Cause='None' AND security_CredentialHash IS NULL) OR (security_Cause='Failed-Attempts' AND security_CredentialHash IS NOT NULL AND CHAR_LENGTH(security_CredentialHash)=64))
) ENGINE=InnoDB;
CREATE TABLE NB_AccountSecurityEvent (
 event_ID BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_ID INT NOT NULL,
 event_Type ENUM('login-security-lock','login-security-clear','password-reset','legacy-credential-hash') NOT NULL,
 request_Hash CHAR(64) NOT NULL UNIQUE,
 before_Hash CHAR(64) NOT NULL,
 after_Hash CHAR(64) NOT NULL,
 details_JSON JSON NOT NULL,
 created_At DATETIME NOT NULL,
 FOREIGN KEY(user_ID) REFERENCES Login(user_ID)
) ENGINE=InnoDB;
