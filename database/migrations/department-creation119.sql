-- Additive owner-approved creation evidence. Existing department and personnel rows unchanged.
CREATE TABLE NB_DepartmentCreationReceipt (
 receipt_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 dept_ID INT NOT NULL UNIQUE,
 actor_ID INT NOT NULL,
 request_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 source_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 before_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 after_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 evidence_JSON JSON NOT NULL,
 recorded_At TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 FOREIGN KEY(dept_ID) REFERENCES Department(dept_ID),
 FOREIGN KEY(actor_ID) REFERENCES Admin(admin_ID)
) ENGINE=InnoDB;
