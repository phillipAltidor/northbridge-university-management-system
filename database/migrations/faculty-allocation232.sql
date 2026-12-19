-- Additive Faculty allocation evidence; existing appointment dates and identities are untouched.
CREATE TABLE NB_FacultyAllocationChange (
 change_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 operation_Key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 faculty_ID INT NOT NULL,
 admin_ID INT NOT NULL,
 recorded_At_UTC DATETIME(6) NOT NULL,
 payload_JSON JSON NOT NULL,
 payload_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 UNIQUE KEY allocation_operation_faculty (operation_Key,faculty_ID),
 KEY allocation_history (faculty_ID,recorded_At_UTC,change_ID),
 FOREIGN KEY (faculty_ID) REFERENCES Faculty(faculty_ID),
 FOREIGN KEY (admin_ID) REFERENCES Admin(admin_ID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TRIGGER nb_allocation232_no_update BEFORE UPDATE ON NB_FacultyAllocationChange FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Faculty allocation evidence is immutable';
CREATE TRIGGER nb_allocation232_no_delete BEFORE DELETE ON NB_FacultyAllocationChange FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Faculty allocation evidence is immutable';
