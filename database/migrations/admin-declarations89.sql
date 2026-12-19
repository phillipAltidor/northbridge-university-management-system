-- Additive append-only evidence; active declarations remain in existing link tables.
CREATE TABLE NB_AdminProgramDeclaration (
 action_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 student_ID INT NOT NULL, admin_ID INT NOT NULL,
 major_ID INT NULL, minor_ID INT NULL,
 package_Key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 effective_Semester_ID INT NOT NULL, effective_Term INT NOT NULL,
 revision_No INT UNSIGNED NOT NULL,
 request_Key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 declared_At DATETIME(6) NOT NULL COMMENT 'UTC server action timestamp',
 payload_JSON JSON NOT NULL, payload_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 UNIQUE KEY student_revision(student_ID,revision_No), UNIQUE KEY one_submission(request_Key),
 FOREIGN KEY(student_ID) REFERENCES Student(student_ID), FOREIGN KEY(admin_ID) REFERENCES Admin(admin_ID),
 FOREIGN KEY(major_ID) REFERENCES Major(major_ID), FOREIGN KEY(minor_ID) REFERENCES Minor(minor_ID),
 FOREIGN KEY(package_Key) REFERENCES NB_UndergraduateRequirementPackage(package_Key),
 FOREIGN KEY(effective_Semester_ID) REFERENCES Semester(semester_ID),
 CHECK((major_ID IS NULL)<>(minor_ID IS NULL)), CHECK(revision_No>0)
) ENGINE=InnoDB;
