-- Additive receipt only. Apply to the fresh isolated candidate, never an accepted baseline.
CREATE TABLE NB_FacultyGradeSubmission (
 receipt_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 student_ID INT NOT NULL,
 CRN INT NOT NULL,
 course_ID VARCHAR(20) NOT NULL,
 semester_ID INT NOT NULL,
 faculty_ID INT NOT NULL,
 Grade VARCHAR(5) NOT NULL,
 submitted_At DATETIME(6) NOT NULL COMMENT 'UTC server submission instant',
 window_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 evidence_JSON JSON NOT NULL,
 UNIQUE KEY grade_first_entry(student_ID,CRN),
 FOREIGN KEY(student_ID,CRN) REFERENCES Enrollment(student_ID,CRN),
 FOREIGN KEY(student_ID,CRN) REFERENCES Student_History(student_ID,CRN),
 FOREIGN KEY(course_ID) REFERENCES Course(course_ID),
 FOREIGN KEY(semester_ID) REFERENCES Semester(semester_ID),
 FOREIGN KEY(faculty_ID) REFERENCES Faculty(faculty_ID),
 CHECK(Grade IN('A','A-','B+','B','B-','C+','C','C-','D+','D','D-','F'))
) ENGINE=InnoDB;
