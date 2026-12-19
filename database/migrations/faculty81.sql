-- Additive review evidence only. Attendance retains Present/Absent and its original primary key.
CREATE TABLE NB_AttendanceReview (
 student_ID INT NOT NULL, CRN INT NOT NULL, course_ID VARCHAR(20) NOT NULL, semester_ID INT NOT NULL,
 attendance_Date DATE NOT NULL, cutoff_At DATETIME(6) NOT NULL COMMENT 'UTC',
 recorded_At DATETIME(6) NOT NULL COMMENT 'UTC', evidence_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 PRIMARY KEY(student_ID,CRN,attendance_Date),
 FOREIGN KEY(student_ID) REFERENCES Student(student_ID), FOREIGN KEY(CRN) REFERENCES Course_Section(CRN),
 FOREIGN KEY(course_ID) REFERENCES Course(course_ID), FOREIGN KEY(semester_ID) REFERENCES Semester(semester_ID)
) ENGINE=InnoDB;
