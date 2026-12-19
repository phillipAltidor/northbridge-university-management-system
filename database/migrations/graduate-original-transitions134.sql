-- Additive original-graduate compatibility sidecar. Never rewrites legacy parent/profile/history.
CREATE TABLE NB_GraduateOriginalTransition (
 receipt_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 student_ID INT NOT NULL, assignment_ID BIGINT NOT NULL UNIQUE,
 program_Key VARCHAR(160) NOT NULL, effective_Term INT NOT NULL,
 mapping_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 actor_ID INT NOT NULL, request_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 nonce_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 payload_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 recorded_At TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), evidence_JSON JSON NOT NULL,
 UNIQUE(student_ID,effective_Term),
 FOREIGN KEY(student_ID) REFERENCES Graduate_Student(student_ID),
 FOREIGN KEY(assignment_ID) REFERENCES NB_GraduateAssignment(assignment_ID),
 FOREIGN KEY(program_Key) REFERENCES NB_GraduateProgramVersion(program_Key),
 FOREIGN KEY(mapping_ID) REFERENCES NB_GraduateProgramIdentityVersion(mapping_ID),
 FOREIGN KEY(actor_ID) REFERENCES Admin(admin_ID), CHECK(effective_Term>0)
) ENGINE=InnoDB;
DELIMITER $$
CREATE TRIGGER nb_grad_original_transition_no_update BEFORE UPDATE ON NB_GraduateOriginalTransition FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate original-transition receipts are immutable'; END$$
CREATE TRIGGER nb_grad_original_transition_no_delete BEFORE DELETE ON NB_GraduateOriginalTransition FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate original-transition receipts cannot be deleted'; END$$
DELIMITER ;
