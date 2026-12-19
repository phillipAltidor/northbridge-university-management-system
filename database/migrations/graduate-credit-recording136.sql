-- Additive exact graduate offering/enrollment/attempt credit snapshots.
-- No historical scalar credits or academic rows are rewritten.
-- Explicit FK/check names reproduce the verified isolated schema exactly.
ALTER TABLE Course_Section ADD UNIQUE INDEX nb_grad_credit_section_identity(CRN,semester_ID,course_ID);
CREATE TABLE `NB_GraduateSectionCredit` (
  `CRN` int NOT NULL,
  `semester_ID` int NOT NULL,
  `course_ID` varchar(20) NOT NULL,
  `course_Key` varchar(160) NOT NULL,
  `program_Key` varchar(160) NOT NULL,
  `credits` decimal(6,2) NOT NULL,
  `receipt_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `approval_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `evidence_JSON` json NOT NULL,
  `recorded_At` datetime(6) NOT NULL,
  PRIMARY KEY (`CRN`),
  UNIQUE KEY `receipt_ID` (`receipt_ID`),
  UNIQUE KEY `approval_Hash` (`approval_Hash`),
  KEY `semester_ID` (`semester_ID`),
  KEY `course_ID` (`course_ID`),
  KEY `course_Key` (`course_Key`),
  KEY `program_Key` (`program_Key`),
  KEY `CRN` (`CRN`,`semester_ID`,`course_ID`),
  CONSTRAINT `nb_graduatesectioncredit_ibfk_2` FOREIGN KEY (`semester_ID`) REFERENCES `Semester` (`semester_ID`),
  CONSTRAINT `nb_graduatesectioncredit_ibfk_3` FOREIGN KEY (`course_ID`) REFERENCES `Course` (`course_ID`),
  CONSTRAINT `nb_graduatesectioncredit_ibfk_4` FOREIGN KEY (`course_Key`) REFERENCES `NB_GraduateCourseVersion` (`course_Key`),
  CONSTRAINT `nb_graduatesectioncredit_ibfk_5` FOREIGN KEY (`program_Key`) REFERENCES `NB_GraduateProgramVersion` (`program_Key`),
  CONSTRAINT `nb_graduatesectioncredit_ibfk_6` FOREIGN KEY (`CRN`, `semester_ID`, `course_ID`) REFERENCES `Course_Section` (`CRN`, `semester_ID`, `course_ID`),
  CONSTRAINT `nb_graduatesectioncredit_chk_1` CHECK ((`credits` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `NB_GraduateEnrollmentCredit` (
  `student_ID` int NOT NULL,
  `CRN` int NOT NULL,
  `semester_ID` int NOT NULL,
  `course_ID` varchar(20) NOT NULL,
  `course_Key` varchar(160) NOT NULL,
  `credits` decimal(6,2) NOT NULL,
  `section_Receipt_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  PRIMARY KEY (`student_ID`,`CRN`),
  KEY `section_Receipt_ID` (`section_Receipt_ID`),
  KEY `course_ID` (`course_ID`),
  KEY `course_Key` (`course_Key`),
  KEY `semester_ID` (`semester_ID`),
  CONSTRAINT `nb_graduateenrollmentcredit_ibfk_1` FOREIGN KEY (`student_ID`, `CRN`) REFERENCES `Enrollment` (`student_ID`, `CRN`) ON DELETE CASCADE,
  CONSTRAINT `nb_graduateenrollmentcredit_ibfk_2` FOREIGN KEY (`section_Receipt_ID`) REFERENCES `NB_GraduateSectionCredit` (`receipt_ID`),
  CONSTRAINT `nb_graduateenrollmentcredit_ibfk_3` FOREIGN KEY (`course_ID`) REFERENCES `Course` (`course_ID`),
  CONSTRAINT `nb_graduateenrollmentcredit_ibfk_4` FOREIGN KEY (`course_Key`) REFERENCES `NB_GraduateCourseVersion` (`course_Key`),
  CONSTRAINT `nb_graduateenrollmentcredit_ibfk_5` FOREIGN KEY (`semester_ID`) REFERENCES `Semester` (`semester_ID`),
  CONSTRAINT `nb_graduateenrollmentcredit_chk_1` CHECK ((`credits` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `NB_GraduateAttemptCredit` (
  `student_ID` int NOT NULL,
  `CRN` int NOT NULL,
  `semester_ID` int NOT NULL,
  `course_ID` varchar(20) NOT NULL,
  `course_Key` varchar(160) NOT NULL,
  `credits` decimal(6,2) NOT NULL,
  `section_Receipt_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `recorded_At` datetime(6) NOT NULL,
  PRIMARY KEY (`student_ID`,`CRN`),
  KEY `section_Receipt_ID` (`section_Receipt_ID`),
  KEY `course_ID` (`course_ID`),
  KEY `course_Key` (`course_Key`),
  KEY `semester_ID` (`semester_ID`),
  CONSTRAINT `nb_graduateattemptcredit_ibfk_1` FOREIGN KEY (`student_ID`, `CRN`) REFERENCES `Student_History` (`student_ID`, `CRN`),
  CONSTRAINT `nb_graduateattemptcredit_ibfk_2` FOREIGN KEY (`section_Receipt_ID`) REFERENCES `NB_GraduateSectionCredit` (`receipt_ID`),
  CONSTRAINT `nb_graduateattemptcredit_ibfk_3` FOREIGN KEY (`course_ID`) REFERENCES `Course` (`course_ID`),
  CONSTRAINT `nb_graduateattemptcredit_ibfk_4` FOREIGN KEY (`course_Key`) REFERENCES `NB_GraduateCourseVersion` (`course_Key`),
  CONSTRAINT `nb_graduateattemptcredit_ibfk_5` FOREIGN KEY (`semester_ID`) REFERENCES `Semester` (`semester_ID`),
  CONSTRAINT `nb_graduateattemptcredit_chk_1` CHECK ((`credits` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
CREATE TRIGGER nb_grad_section_credit_no_update BEFORE UPDATE ON NB_GraduateSectionCredit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate section credit receipts are immutable';
CREATE TRIGGER nb_grad_section_credit_no_delete BEFORE DELETE ON NB_GraduateSectionCredit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate section credit receipts are immutable';
CREATE TRIGGER nb_grad_enrollment_credit_no_update BEFORE UPDATE ON NB_GraduateEnrollmentCredit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate enrollment credits cannot be rewritten';
CREATE TRIGGER nb_grad_attempt_credit_no_update BEFORE UPDATE ON NB_GraduateAttemptCredit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate attempt credit receipts are immutable';
CREATE TRIGGER nb_grad_attempt_credit_no_delete BEFORE DELETE ON NB_GraduateAttemptCredit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate attempt credit receipts are immutable';
