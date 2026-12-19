CREATE TABLE NB_GraduateProgramIdentity (
 major_ID INT PRIMARY KEY, identity_Key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 program_Code VARCHAR(80) NOT NULL, degree_Level ENUM('Masters','PhD') NOT NULL, track VARCHAR(80) NOT NULL,
 dept_ID INT NOT NULL, source_ID VARCHAR(100) NOT NULL, approved_By INT NOT NULL,
 approved_At TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), evidence_JSON JSON NOT NULL,
 UNIQUE(program_Code,degree_Level,track,dept_ID),
 FOREIGN KEY(major_ID) REFERENCES Major(major_ID), FOREIGN KEY(dept_ID) REFERENCES Department(dept_ID),
 FOREIGN KEY(source_ID) REFERENCES NB_GraduateSource(source_ID), FOREIGN KEY(approved_By) REFERENCES Admin(admin_ID)
);
CREATE TABLE NB_GraduateProgramIdentityVersion (
 program_Key VARCHAR(160) PRIMARY KEY, mapping_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 major_ID INT NOT NULL, source_ID VARCHAR(100) NOT NULL, approved_By INT NOT NULL,
 approved_At TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), evidence_JSON JSON NOT NULL,
 FOREIGN KEY(program_Key) REFERENCES NB_GraduateProgramVersion(program_Key),
 FOREIGN KEY(major_ID) REFERENCES NB_GraduateProgramIdentity(major_ID),
 FOREIGN KEY(source_ID) REFERENCES NB_GraduateSource(source_ID), FOREIGN KEY(approved_By) REFERENCES Admin(admin_ID)
);
CREATE TABLE NB_GraduateProvisioningReceipt (
 receipt_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY, student_ID INT NOT NULL UNIQUE,
 assignment_ID BIGINT NOT NULL UNIQUE, mapping_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 actor_ID INT NOT NULL, request_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 recorded_At TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), evidence_JSON JSON NOT NULL,
 FOREIGN KEY(student_ID) REFERENCES Graduate_Student(student_ID), FOREIGN KEY(assignment_ID) REFERENCES NB_GraduateAssignment(assignment_ID),
 FOREIGN KEY(mapping_ID) REFERENCES NB_GraduateProgramIdentityVersion(mapping_ID), FOREIGN KEY(actor_ID) REFERENCES Admin(admin_ID)
);
