-- Additive offering evidence; apply before the matching graduate section writer.
CREATE TABLE NB_GraduateOfferingReceipt (
 receipt_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 CRN INT NOT NULL UNIQUE,
 program_Key VARCHAR(160) NOT NULL,
 course_Key VARCHAR(160) NOT NULL,
 faculty_ID INT NOT NULL,
 actor_ID INT NOT NULL,
 request_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 qualification_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 recorded_At TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 evidence_JSON JSON NOT NULL,
 FOREIGN KEY (CRN) REFERENCES Course_Section(CRN),
 FOREIGN KEY (program_Key) REFERENCES NB_GraduateProgramVersion(program_Key),
 FOREIGN KEY (course_Key) REFERENCES NB_GraduateCourseVersion(course_Key),
 FOREIGN KEY (faculty_ID) REFERENCES Faculty(faculty_ID),
 FOREIGN KEY (actor_ID) REFERENCES Admin(admin_ID)
) ENGINE=InnoDB;
CREATE TRIGGER nb_grad_offering141_no_update BEFORE UPDATE ON NB_GraduateOfferingReceipt FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate offering evidence is immutable';
CREATE TRIGGER nb_grad_offering141_no_delete BEFORE DELETE ON NB_GraduateOfferingReceipt FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate offering evidence is immutable';
