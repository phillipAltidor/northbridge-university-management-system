-- Empty, append-only change evidence. No existing Advisor assignment is migrated.
-- This history prevents same-day A→B→A stale-form acceptance with date-only Advisor rows.
CREATE TABLE NB_AdvisorAssignmentChange (
 change_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 student_ID INT NOT NULL, admin_ID INT NOT NULL,
 operation ENUM('add','replace','program-change') NOT NULL,
 changed_At DATETIME(6) NOT NULL COMMENT 'UTC',
 before_JSON JSON NOT NULL, after_JSON JSON NOT NULL,
 PRIMARY KEY(change_ID), KEY(student_ID),
 FOREIGN KEY(student_ID) REFERENCES Student(student_ID),
 FOREIGN KEY(admin_ID) REFERENCES Admin(admin_ID)
) ENGINE=InnoDB;
