-- Additive, append-only. Never drop populated correction evidence.
CREATE TABLE NB_AdminGradeCorrection (
 correction_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 student_ID INT NOT NULL, CRN INT NOT NULL, course_ID VARCHAR(20) NOT NULL, semester_ID INT NOT NULL,
 admin_ID INT NOT NULL, manual_Case SMALLINT NOT NULL,
 revision_No INT UNSIGNED NOT NULL, previous_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 receipt_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 original_Grade VARCHAR(5) NOT NULL, corrected_Grade VARCHAR(5) NOT NULL,
 corrected_At DATETIME(6) NOT NULL COMMENT 'UTC committed display correction; not term completion',
 request_Key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_JSON JSON NOT NULL, payload_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 UNIQUE KEY attempt_revision(student_ID,CRN,revision_No), UNIQUE KEY single_successor(previous_ID), UNIQUE KEY one_request(request_Key),
 FOREIGN KEY(student_ID,CRN) REFERENCES Student_History(student_ID,CRN),
 FOREIGN KEY(course_ID) REFERENCES Course(course_ID), FOREIGN KEY(semester_ID) REFERENCES Semester(semester_ID),
 FOREIGN KEY(admin_ID) REFERENCES Admin(admin_ID), FOREIGN KEY(previous_ID) REFERENCES NB_AdminGradeCorrection(correction_ID),
 FOREIGN KEY(receipt_ID) REFERENCES NB_FacultyGradeSubmission(receipt_ID),
 CHECK(manual_Case IN(76,85)), CHECK(revision_No>0),
 CHECK(original_Grade IN('A','A-','B+','B','B-','C+','C','C-','D+','D','D-','F')),
 CHECK(corrected_Grade IN('A','A-','B+','B','B-','C+','C','C-','D+','D','D-','F')),
 CHECK(original_Grade<>corrected_Grade)
) ENGINE=InnoDB;
