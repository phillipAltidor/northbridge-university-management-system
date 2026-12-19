-- Apply before compatible PHP; runtime needs SELECT/INSERT on this ledger and
-- UPDATE(Present_Absent) on Attendance, never ledger UPDATE/DELETE permissions.
CREATE TABLE NB_AttendanceCorrection (
 correction_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 operation_ID CHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 faculty_ID INT NOT NULL,
 student_ID INT NOT NULL,
 CRN INT NOT NULL,
 attendance_Date DATE NOT NULL,
 course_ID VARCHAR(20) NOT NULL,
 semester_ID INT NOT NULL,
 previous_Mark VARCHAR(10) NOT NULL,
 corrected_Mark VARCHAR(10) NOT NULL,
 reason VARCHAR(500) NOT NULL,
 state_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 target_Database VARCHAR(64) NOT NULL,
 target_UUID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 corrected_At_UTC DATETIME(6) NOT NULL,
 UNIQUE KEY attendance_correction_replay(operation_ID,student_ID),
 KEY attendance_correction_history(student_ID,CRN,attendance_Date,corrected_At_UTC),
 CONSTRAINT fk_attendance_correction_record FOREIGN KEY(student_ID,CRN,attendance_Date) REFERENCES Attendance(student_ID,CRN,attendance_Date),
 CONSTRAINT fk_attendance_correction_faculty FOREIGN KEY(faculty_ID) REFERENCES Faculty(faculty_ID),
 CONSTRAINT fk_attendance_correction_semester FOREIGN KEY(semester_ID) REFERENCES Semester(semester_ID),
 CONSTRAINT chk_attendance_correction_marks CHECK(previous_Mark IN ('Present','Absent') AND corrected_Mark IN ('Present','Absent') AND previous_Mark<>corrected_Mark)
) ENGINE=InnoDB;
DELIMITER $$
CREATE TRIGGER nb_attendance_correction_no_update BEFORE UPDATE ON NB_AttendanceCorrection FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Attendance correction evidence is immutable'$$
CREATE TRIGGER nb_attendance_correction_no_delete BEFORE DELETE ON NB_AttendanceCorrection FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Attendance correction evidence is immutable'$$
DELIMITER ;
