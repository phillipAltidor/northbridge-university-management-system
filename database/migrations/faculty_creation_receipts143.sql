-- Additive evidence for NEW Faculty only. Existing identities/appointments untouched.
CREATE TABLE NB_FacultyCreationReceipt (
 receipt_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 faculty_ID INT NOT NULL UNIQUE,
 actor_ID INT NOT NULL,
 target_Database VARCHAR(64) NOT NULL,
 office_ID VARCHAR(20) NOT NULL,
 dept_ID INT NOT NULL,
 percent_Time DECIMAL(5,2) NOT NULL,
 appointment_Date DATE NOT NULL,
 employment_Type ENUM('Full-Time','Part-Time') NOT NULL,
 request_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 profile_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 facts_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 receipt_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 recorded_At_UTC DATETIME(6) NOT NULL,
 evidence_JSON JSON NOT NULL,
 FOREIGN KEY (faculty_ID) REFERENCES Faculty(faculty_ID),
 FOREIGN KEY (actor_ID) REFERENCES Admin(admin_ID),
 FOREIGN KEY (office_ID) REFERENCES Office(office_ID),
 FOREIGN KEY (dept_ID) REFERENCES Department(dept_ID),
 CHECK(percent_Time>0 AND percent_Time<=100)
) ENGINE=InnoDB;
CREATE TRIGGER nb_fac_creation143_no_update BEFORE UPDATE ON NB_FacultyCreationReceipt FOR EACH ROW
BEGIN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Faculty creation evidence is immutable';
END;
CREATE TRIGGER nb_fac_creation143_no_delete BEFORE DELETE ON NB_FacultyCreationReceipt FOR EACH ROW
BEGIN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Faculty creation evidence is immutable';
END;
