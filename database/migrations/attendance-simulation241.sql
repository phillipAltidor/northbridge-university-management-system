-- Project-only simulation provenance. Never manufacture observed attendance.
-- Run with a migration operator; application receives SELECT only on this table.
CREATE TABLE NB_AttendanceSimulation (
 student_ID INT NOT NULL,
 CRN INT NOT NULL,
 attendance_Date DATE NOT NULL,
 course_ID VARCHAR(20) NOT NULL,
 simulated_Mark VARCHAR(10) NOT NULL,
 authorization_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 roster_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 meeting_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 target_Database VARCHAR(64) NOT NULL,
 target_UUID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 evidence_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 generated_At_UTC DATETIME NOT NULL,
 PRIMARY KEY (student_ID,CRN,attendance_Date),
 CONSTRAINT fk_attendance_simulation_record FOREIGN KEY(student_ID,CRN,attendance_Date) REFERENCES Attendance(student_ID,CRN,attendance_Date),
 CONSTRAINT chk_attendance_simulation_mark CHECK(simulated_Mark IN ('Present','Absent'))
) ENGINE=InnoDB;
DELIMITER $$
CREATE TRIGGER nb_attendance_simulation_no_update BEFORE UPDATE ON NB_AttendanceSimulation FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Simulation provenance is immutable'$$
CREATE TRIGGER nb_attendance_simulation_no_delete BEFORE DELETE ON NB_AttendanceSimulation FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Simulation provenance is immutable'$$
DELIMITER ;
