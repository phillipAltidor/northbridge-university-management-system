-- EMPTY-TARGET SCHEMA151 ONLY;100 tables/30 triggers/227 FKs.
-- Table identifier case is canonical for case-sensitive Linux/MySQL; row/receipt data is unchanged. No accounts, curriculum data or credentials.
-- Never apply over a populated database. Use the authorized private snapshot and ordered migrations for data.

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Admin` (
  `admin_ID` int NOT NULL,
  `security_Level` enum('Write','Read-Only') NOT NULL DEFAULT 'Write',
  PRIMARY KEY (`admin_ID`),
  CONSTRAINT `admin_ibfk_1` FOREIGN KEY (`admin_ID`) REFERENCES `User` (`user_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Advisor` (
  `faculty_ID` int NOT NULL,
  `student_ID` int NOT NULL,
  `date_Of_Appnt` date NOT NULL,
  PRIMARY KEY (`faculty_ID`,`student_ID`),
  KEY `student_ID` (`student_ID`),
  CONSTRAINT `advisor_ibfk_1` FOREIGN KEY (`faculty_ID`) REFERENCES `Faculty` (`faculty_ID`),
  CONSTRAINT `advisor_ibfk_2` FOREIGN KEY (`student_ID`) REFERENCES `Student` (`student_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Attendance` (
  `student_ID` int NOT NULL,
  `CRN` int NOT NULL,
  `course_ID` varchar(20) NOT NULL,
  `attendance_Date` date NOT NULL,
  `Present_Absent` varchar(10) NOT NULL,
  PRIMARY KEY (`student_ID`,`CRN`,`attendance_Date`),
  KEY `CRN` (`CRN`),
  KEY `course_ID` (`course_ID`),
  CONSTRAINT `attendance_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `Student` (`student_ID`),
  CONSTRAINT `attendance_ibfk_2` FOREIGN KEY (`CRN`) REFERENCES `Course_Section` (`CRN`),
  CONSTRAINT `attendance_ibfk_3` FOREIGN KEY (`course_ID`) REFERENCES `Course` (`course_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Building` (
  `Bldg_ID` varchar(8) NOT NULL,
  `Bldg_Name` varchar(255) NOT NULL,
  `building_Usage` varchar(255) NOT NULL,
  PRIMARY KEY (`Bldg_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Course` (
  `course_ID` varchar(20) NOT NULL,
  `dept_ID` int NOT NULL,
  `course_Name` varchar(255) NOT NULL,
  `course_Credits` int NOT NULL,
  `course_DSC` varchar(500) NOT NULL,
  `course_Type` varchar(20) NOT NULL,
  PRIMARY KEY (`course_ID`),
  KEY `dept_ID` (`dept_ID`),
  CONSTRAINT `course_ibfk_1` FOREIGN KEY (`dept_ID`) REFERENCES `Department` (`dept_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Course_Prerequisite` (
  `course_ID` varchar(20) NOT NULL,
  `prerequisite_course_ID` varchar(20) NOT NULL,
  `min_Grade_Req` varchar(5) NOT NULL,
  PRIMARY KEY (`course_ID`,`prerequisite_course_ID`),
  KEY `prerequisite_course_ID` (`prerequisite_course_ID`),
  CONSTRAINT `course_prerequisite_ibfk_1` FOREIGN KEY (`course_ID`) REFERENCES `Course` (`course_ID`),
  CONSTRAINT `course_prerequisite_ibfk_2` FOREIGN KEY (`prerequisite_course_ID`) REFERENCES `Course` (`course_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Course_Section` (
  `CRN` int NOT NULL,
  `course_ID` varchar(20) NOT NULL,
  `section_No` int NOT NULL,
  `faculty_ID` int NOT NULL,
  `time_Slot_ID` int NOT NULL,
  `room_ID` varchar(20) DEFAULT NULL,
  `semester_ID` int NOT NULL,
  `available_Seats` int NOT NULL DEFAULT '10',
  PRIMARY KEY (`CRN`),
  UNIQUE KEY `nb_grad_credit_section_identity` (`CRN`,`semester_ID`,`course_ID`),
  KEY `course_ID` (`course_ID`),
  KEY `faculty_ID` (`faculty_ID`),
  KEY `room_ID` (`room_ID`),
  KEY `time_Slot_ID` (`time_Slot_ID`),
  KEY `semester_ID` (`semester_ID`),
  CONSTRAINT `course_section_ibfk_1` FOREIGN KEY (`course_ID`) REFERENCES `Course` (`course_ID`),
  CONSTRAINT `course_section_ibfk_2` FOREIGN KEY (`faculty_ID`) REFERENCES `Faculty` (`faculty_ID`),
  CONSTRAINT `course_section_ibfk_3` FOREIGN KEY (`room_ID`) REFERENCES `Room` (`room_ID`),
  CONSTRAINT `course_section_ibfk_4` FOREIGN KEY (`time_Slot_ID`) REFERENCES `Time_Slot` (`time_Slot_ID`),
  CONSTRAINT `course_section_ibfk_5` FOREIGN KEY (`semester_ID`) REFERENCES `Semester` (`semester_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Course_Section_Update_Log` (
  `log_ID` bigint NOT NULL AUTO_INCREMENT,
  `CRN` int NOT NULL,
  `admin_ID` int NOT NULL,
  `updated_At` timestamp(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `before_Data` json NOT NULL,
  `after_Data` json NOT NULL,
  PRIMARY KEY (`log_ID`),
  KEY `section_update_history` (`CRN`,`log_ID`),
  KEY `admin_ID` (`admin_ID`),
  CONSTRAINT `course_section_update_log_ibfk_1` FOREIGN KEY (`CRN`) REFERENCES `Course_Section` (`CRN`),
  CONSTRAINT `course_section_update_log_ibfk_2` FOREIGN KEY (`admin_ID`) REFERENCES `Admin` (`admin_ID`)
) ENGINE=InnoDB AUTO_INCREMENT=57 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Day` (
  `day_ID` int NOT NULL,
  `day_Of_Week` varchar(12) NOT NULL,
  PRIMARY KEY (`day_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Department` (
  `dept_ID` int NOT NULL,
  `dept_Name` varchar(100) NOT NULL,
  `office_ID` varchar(20) NOT NULL,
  `Email` varchar(255) NOT NULL,
  `Phone_No` varchar(20) NOT NULL,
  `chair_ID` int NOT NULL,
  `dept_Manager` varchar(100) NOT NULL,
  PRIMARY KEY (`dept_ID`),
  UNIQUE KEY `Email` (`Email`),
  KEY `office_ID` (`office_ID`),
  KEY `chair_ID` (`chair_ID`),
  CONSTRAINT `department_ibfk_1` FOREIGN KEY (`office_ID`) REFERENCES `Office` (`office_ID`),
  CONSTRAINT `department_ibfk_2` FOREIGN KEY (`chair_ID`) REFERENCES `Faculty` (`faculty_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Enrollment` (
  `student_ID` int NOT NULL,
  `CRN` int NOT NULL,
  `semester_ID` int NOT NULL,
  `Grade` varchar(5) DEFAULT NULL,
  PRIMARY KEY (`student_ID`,`CRN`),
  KEY `CRN` (`CRN`),
  KEY `semester_ID` (`semester_ID`),
  CONSTRAINT `enrollment_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `Student` (`student_ID`),
  CONSTRAINT `enrollment_ibfk_2` FOREIGN KEY (`CRN`) REFERENCES `Course_Section` (`CRN`),
  CONSTRAINT `enrollment_ibfk_3` FOREIGN KEY (`semester_ID`) REFERENCES `Semester` (`semester_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Faculty` (
  `faculty_ID` int NOT NULL,
  `office_ID` varchar(20) NOT NULL,
  `Specialty` varchar(100) NOT NULL,
  `faculty_Rank` varchar(50) NOT NULL,
  `faculty_Type` varchar(20) NOT NULL,
  PRIMARY KEY (`faculty_ID`),
  KEY `office_ID` (`office_ID`),
  CONSTRAINT `faculty_ibfk_1` FOREIGN KEY (`faculty_ID`) REFERENCES `User` (`user_ID`),
  CONSTRAINT `faculty_ibfk_2` FOREIGN KEY (`office_ID`) REFERENCES `Office` (`office_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Faculty_Department` (
  `faculty_ID` int NOT NULL,
  `dept_ID` int NOT NULL,
  `percent_Time` decimal(5,2) NOT NULL,
  `date_Of_Appointment` date NOT NULL,
  PRIMARY KEY (`faculty_ID`,`dept_ID`),
  KEY `dept_ID` (`dept_ID`),
  CONSTRAINT `faculty_department_ibfk_1` FOREIGN KEY (`faculty_ID`) REFERENCES `Faculty` (`faculty_ID`),
  CONSTRAINT `faculty_department_ibfk_2` FOREIGN KEY (`dept_ID`) REFERENCES `Department` (`dept_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Faculty_History` (
  `faculty_ID` int NOT NULL,
  `CRN` int NOT NULL,
  `course_ID` varchar(20) NOT NULL,
  `semester_ID` int NOT NULL,
  PRIMARY KEY (`faculty_ID`,`CRN`),
  KEY `CRN` (`CRN`),
  KEY `course_ID` (`course_ID`),
  KEY `semester_ID` (`semester_ID`),
  CONSTRAINT `faculty_history_ibfk_1` FOREIGN KEY (`faculty_ID`) REFERENCES `Faculty` (`faculty_ID`),
  CONSTRAINT `faculty_history_ibfk_2` FOREIGN KEY (`CRN`) REFERENCES `Course_Section` (`CRN`),
  CONSTRAINT `faculty_history_ibfk_3` FOREIGN KEY (`course_ID`) REFERENCES `Course` (`course_ID`),
  CONSTRAINT `faculty_history_ibfk_4` FOREIGN KEY (`semester_ID`) REFERENCES `Semester` (`semester_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Full_Time_Faculty` (
  `faculty_ID` int NOT NULL,
  `no_of_Classes` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`faculty_ID`),
  CONSTRAINT `full_time_faculty_ibfk_1` FOREIGN KEY (`faculty_ID`) REFERENCES `Faculty` (`faculty_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Full_Time_Graduate` (
  `student_ID` int NOT NULL,
  `year` int NOT NULL,
  `credits_Earned` int NOT NULL DEFAULT '0',
  `Thesis` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`student_ID`),
  CONSTRAINT `full_time_graduate_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `Graduate_Student` (`student_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Full_Time_Undergraduate` (
  `student_ID` int NOT NULL,
  `Status` varchar(50) NOT NULL,
  `min_Credits` int NOT NULL,
  `max_Credits` int NOT NULL,
  `credits_Earned` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`student_ID`),
  CONSTRAINT `full_time_undergraduate_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `Undergraduate` (`student_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Graduate_Student` (
  `student_ID` int NOT NULL,
  `dept_ID` int NOT NULL,
  `Program` varchar(100) NOT NULL,
  `graduate_Student_Type` varchar(20) NOT NULL,
  PRIMARY KEY (`student_ID`),
  KEY `dept_ID` (`dept_ID`),
  CONSTRAINT `graduate_student_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `Student` (`student_ID`),
  CONSTRAINT `graduate_student_ibfk_2` FOREIGN KEY (`dept_ID`) REFERENCES `Department` (`dept_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Hold` (
  `hold_ID` int NOT NULL,
  `hold_Type` varchar(100) NOT NULL,
  PRIMARY KEY (`hold_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Lab` (
  `lab_ID` varchar(20) NOT NULL,
  `no_Of_Workstations` int NOT NULL,
  PRIMARY KEY (`lab_ID`),
  CONSTRAINT `lab_ibfk_1` FOREIGN KEY (`lab_ID`) REFERENCES `Room` (`room_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Lecture` (
  `lecture_ID` varchar(20) NOT NULL,
  `avail_Seats` int NOT NULL,
  PRIMARY KEY (`lecture_ID`),
  CONSTRAINT `lecture_ibfk_1` FOREIGN KEY (`lecture_ID`) REFERENCES `Room` (`room_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Login` (
  `user_ID` int NOT NULL,
  `user_Email` varchar(255) NOT NULL,
  `user_Password` varchar(255) NOT NULL,
  `no_Of_Tries` int NOT NULL DEFAULT '0',
  `lock_var` tinyint(1) NOT NULL DEFAULT '0',
  `user_Type` varchar(20) NOT NULL,
  PRIMARY KEY (`user_ID`),
  UNIQUE KEY `user_Email` (`user_Email`),
  CONSTRAINT `login_ibfk_1` FOREIGN KEY (`user_ID`) REFERENCES `User` (`user_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Major` (
  `major_ID` int NOT NULL,
  `major_Name` varchar(100) NOT NULL,
  `dept_ID` int NOT NULL,
  PRIMARY KEY (`major_ID`),
  KEY `dept_ID` (`dept_ID`),
  CONSTRAINT `major_ibfk_1` FOREIGN KEY (`dept_ID`) REFERENCES `Department` (`dept_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Major_Requirements` (
  `major_ID` int NOT NULL,
  `course_ID` varchar(20) NOT NULL,
  `min_Grade_Req` varchar(5) NOT NULL,
  PRIMARY KEY (`major_ID`,`course_ID`),
  KEY `course_ID` (`course_ID`),
  CONSTRAINT `major_requirements_ibfk_1` FOREIGN KEY (`major_ID`) REFERENCES `Major` (`major_ID`),
  CONSTRAINT `major_requirements_ibfk_2` FOREIGN KEY (`course_ID`) REFERENCES `Course` (`course_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Master_Schedule` (
  `semester_ID` int NOT NULL,
  `admin_ID` int NOT NULL,
  `saved_At` timestamp(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `schedule_Data` json NOT NULL,
  PRIMARY KEY (`semester_ID`),
  KEY `admin_ID` (`admin_ID`),
  CONSTRAINT `master_schedule_ibfk_1` FOREIGN KEY (`semester_ID`) REFERENCES `Semester` (`semester_ID`),
  CONSTRAINT `master_schedule_ibfk_2` FOREIGN KEY (`admin_ID`) REFERENCES `Admin` (`admin_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Minor` (
  `minor_ID` int NOT NULL,
  `minor_Name` varchar(100) NOT NULL,
  `dept_ID` int NOT NULL,
  PRIMARY KEY (`minor_ID`),
  KEY `dept_ID` (`dept_ID`),
  CONSTRAINT `minor_ibfk_1` FOREIGN KEY (`dept_ID`) REFERENCES `Department` (`dept_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Minor_Requirements` (
  `minor_ID` int NOT NULL,
  `course_ID` varchar(20) NOT NULL,
  `min_Grade_Req` varchar(5) NOT NULL,
  PRIMARY KEY (`minor_ID`,`course_ID`),
  KEY `course_ID` (`course_ID`),
  CONSTRAINT `minor_requirements_ibfk_1` FOREIGN KEY (`minor_ID`) REFERENCES `Minor` (`minor_ID`),
  CONSTRAINT `minor_requirements_ibfk_2` FOREIGN KEY (`course_ID`) REFERENCES `Course` (`course_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_AcademicCourse` (
  `course_ID` varchar(20) NOT NULL,
  `version_Key` varchar(64) NOT NULL,
  `definition_JSON` json NOT NULL,
  `rule_JSON` json NOT NULL,
  `properties_JSON` json DEFAULT NULL,
  PRIMARY KEY (`course_ID`),
  UNIQUE KEY `version_Key` (`version_Key`),
  CONSTRAINT `nb_academiccourse_ibfk_1` FOREIGN KEY (`course_ID`) REFERENCES `Course` (`course_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_AcademicMeeting` (
  `CRN` int NOT NULL,
  `ordinal` int NOT NULL,
  `day_Of_Week` varchar(12) NOT NULL,
  `start_Time` time NOT NULL,
  `end_Time` time NOT NULL,
  `start_Date` date NOT NULL,
  `end_Date` date NOT NULL,
  PRIMARY KEY (`CRN`,`ordinal`),
  CONSTRAINT `nb_academicmeeting_ibfk_1` FOREIGN KEY (`CRN`) REFERENCES `NB_AcademicSection` (`CRN`),
  CONSTRAINT `nb_academicmeeting_chk_1` CHECK ((`start_Time` < `end_Time`)),
  CONSTRAINT `nb_academicmeeting_chk_2` CHECK ((`start_Date` <= `end_Date`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_AcademicProgram` (
  `program_Name` varchar(255) NOT NULL,
  `program_Kind` varchar(16) NOT NULL,
  `catalog_Edition` varchar(32) NOT NULL,
  `definition_JSON` json NOT NULL,
  PRIMARY KEY (`program_Name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_AcademicRebuild` (
  `singleton` tinyint NOT NULL,
  `candidateSHA256` char(64) NOT NULL,
  `scheduleSHA256` char(64) NOT NULL,
  `integrationStatus` varchar(64) NOT NULL,
  `auditJSON` json NOT NULL,
  PRIMARY KEY (`singleton`),
  CONSTRAINT `nb_academicrebuild_chk_1` CHECK ((`singleton` = 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_AcademicSection` (
  `CRN` int NOT NULL,
  `official_CRN` varchar(16) DEFAULT NULL,
  `source_Section` varchar(32) NOT NULL,
  `source_Term` varchar(8) NOT NULL,
  `delivery_Group` int NOT NULL,
  `source_JSON` json NOT NULL,
  PRIMARY KEY (`CRN`),
  CONSTRAINT `nb_academicsection_ibfk_1` FOREIGN KEY (`CRN`) REFERENCES `Course_Section` (`CRN`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_AcademicStudent` (
  `student_ID` int NOT NULL,
  `profile_JSON` json NOT NULL,
  PRIMARY KEY (`student_ID`),
  CONSTRAINT `nb_academicstudent_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `Student` (`student_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_AccountAccess` (
  `user_ID` int NOT NULL,
  `access_Status` enum('Inherited','Allowed','Restricted','Review-Required') NOT NULL DEFAULT 'Inherited',
  `access_Reason` varchar(255) DEFAULT NULL,
  `approval_Reference` varchar(255) DEFAULT NULL,
  `approval_Hash` char(64) DEFAULT NULL,
  `reviewed_By` varchar(100) DEFAULT NULL,
  `reviewed_At` datetime DEFAULT NULL,
  `security_Cause` enum('None','Failed-Attempts') NOT NULL DEFAULT 'None',
  `security_CredentialHash` char(64) DEFAULT NULL,
  `revision` bigint unsigned NOT NULL DEFAULT '1',
  `updated_At` datetime NOT NULL,
  PRIMARY KEY (`user_ID`),
  CONSTRAINT `nb_accountaccess_ibfk_1` FOREIGN KEY (`user_ID`) REFERENCES `Login` (`user_ID`),
  CONSTRAINT `nb_accountaccess_chk_1` CHECK ((((`access_Status` = _utf8mb4'Inherited') and (`access_Reason` is null) and (`approval_Reference` is null) and (`approval_Hash` is null) and (`reviewed_By` is null) and (`reviewed_At` is null)) or ((`access_Status` <> _utf8mb4'Inherited') and (`access_Reason` is not null) and (`approval_Reference` is not null) and (`approval_Hash` is not null) and (`reviewed_By` is not null) and (char_length(`access_Reason`) > 0) and (char_length(`approval_Reference`) > 0) and (char_length(`approval_Hash`) = 64) and (char_length(`reviewed_By`) > 0) and (`reviewed_At` is not null)))),
  CONSTRAINT `nb_accountaccess_chk_2` CHECK ((((`security_Cause` = _utf8mb4'None') and (`security_CredentialHash` is null)) or ((`security_Cause` = _utf8mb4'Failed-Attempts') and (`security_CredentialHash` is not null) and (char_length(`security_CredentialHash`) = 64))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_AccountNotification` (
  `notification_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `request_ID` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `user_ID` int NOT NULL,
  `kind` enum('reset-code','password-changed') NOT NULL,
  `key_ID` varchar(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sealed_Payload` text NOT NULL,
  `payload_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_At` datetime(6) NOT NULL,
  `delivery_State` enum('pending','sending','sent','failed','expired') NOT NULL DEFAULT 'pending',
  `attempt_Count` int unsigned NOT NULL DEFAULT '0',
  `next_Attempt` datetime(6) NOT NULL,
  `lease_Token` char(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `lease_Until` datetime(6) DEFAULT NULL,
  `sent_At` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`notification_ID`),
  UNIQUE KEY `one_account_notice` (`request_ID`,`kind`),
  KEY `account_mail_ready` (`delivery_State`,`next_Attempt`),
  KEY `user_ID` (`user_ID`),
  CONSTRAINT `nb_accountnotification_ibfk_1` FOREIGN KEY (`request_ID`) REFERENCES `Password_Reset` (`request_ID`),
  CONSTRAINT `nb_accountnotification_ibfk_2` FOREIGN KEY (`user_ID`) REFERENCES `User` (`user_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_AccountNotificationDelivery` (
  `event_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `notification_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `attempt_No` int unsigned NOT NULL,
  `outcome` enum('sent','retry','failed','expired') NOT NULL,
  `recorded_At` datetime(6) NOT NULL,
  `failure_Code` varchar(40) DEFAULT NULL,
  PRIMARY KEY (`event_ID`),
  UNIQUE KEY `one_account_delivery_attempt` (`notification_ID`,`attempt_No`),
  CONSTRAINT `nb_accountnotificationdelivery_ibfk_1` FOREIGN KEY (`notification_ID`) REFERENCES `NB_AccountNotification` (`notification_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_AccountSecurityEvent` (
  `event_ID` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_ID` int NOT NULL,
  `event_Type` enum('login-security-lock','login-security-clear','password-reset','legacy-credential-hash') NOT NULL,
  `request_Hash` char(64) NOT NULL,
  `before_Hash` char(64) NOT NULL,
  `after_Hash` char(64) NOT NULL,
  `details_JSON` json NOT NULL,
  `created_At` datetime NOT NULL,
  PRIMARY KEY (`event_ID`),
  UNIQUE KEY `request_Hash` (`request_Hash`),
  KEY `user_ID` (`user_ID`),
  CONSTRAINT `nb_accountsecurityevent_ibfk_1` FOREIGN KEY (`user_ID`) REFERENCES `Login` (`user_ID`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_AdminGradeCorrection` (
  `correction_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `student_ID` int NOT NULL,
  `CRN` int NOT NULL,
  `course_ID` varchar(20) NOT NULL,
  `semester_ID` int NOT NULL,
  `admin_ID` int NOT NULL,
  `manual_Case` smallint NOT NULL,
  `revision_No` int unsigned NOT NULL,
  `previous_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `receipt_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `original_Grade` varchar(5) NOT NULL,
  `corrected_Grade` varchar(5) NOT NULL,
  `corrected_At` datetime(6) NOT NULL COMMENT 'UTC committed display correction; not term completion',
  `request_Key` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `payload_JSON` json NOT NULL,
  `payload_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  PRIMARY KEY (`correction_ID`),
  UNIQUE KEY `attempt_revision` (`student_ID`,`CRN`,`revision_No`),
  UNIQUE KEY `one_request` (`request_Key`),
  UNIQUE KEY `single_successor` (`previous_ID`),
  KEY `course_ID` (`course_ID`),
  KEY `semester_ID` (`semester_ID`),
  KEY `admin_ID` (`admin_ID`),
  KEY `receipt_ID` (`receipt_ID`),
  CONSTRAINT `nb_admingradecorrection_ibfk_1` FOREIGN KEY (`student_ID`, `CRN`) REFERENCES `Student_History` (`student_ID`, `CRN`),
  CONSTRAINT `nb_admingradecorrection_ibfk_2` FOREIGN KEY (`course_ID`) REFERENCES `Course` (`course_ID`),
  CONSTRAINT `nb_admingradecorrection_ibfk_3` FOREIGN KEY (`semester_ID`) REFERENCES `Semester` (`semester_ID`),
  CONSTRAINT `nb_admingradecorrection_ibfk_4` FOREIGN KEY (`admin_ID`) REFERENCES `Admin` (`admin_ID`),
  CONSTRAINT `nb_admingradecorrection_ibfk_5` FOREIGN KEY (`previous_ID`) REFERENCES `NB_AdminGradeCorrection` (`correction_ID`),
  CONSTRAINT `nb_admingradecorrection_ibfk_6` FOREIGN KEY (`receipt_ID`) REFERENCES `NB_FacultyGradeSubmission` (`receipt_ID`),
  CONSTRAINT `nb_admingradecorrection_chk_1` CHECK ((`manual_Case` in (76,85))),
  CONSTRAINT `nb_admingradecorrection_chk_2` CHECK ((`revision_No` > 0)),
  CONSTRAINT `nb_admingradecorrection_chk_3` CHECK ((`original_Grade` in (_utf8mb4'A',_utf8mb4'A-',_utf8mb4'B+',_utf8mb4'B',_utf8mb4'B-',_utf8mb4'C+',_utf8mb4'C',_utf8mb4'C-',_utf8mb4'D+',_utf8mb4'D',_utf8mb4'D-',_utf8mb4'F'))),
  CONSTRAINT `nb_admingradecorrection_chk_4` CHECK ((`corrected_Grade` in (_utf8mb4'A',_utf8mb4'A-',_utf8mb4'B+',_utf8mb4'B',_utf8mb4'B-',_utf8mb4'C+',_utf8mb4'C',_utf8mb4'C-',_utf8mb4'D+',_utf8mb4'D',_utf8mb4'D-',_utf8mb4'F'))),
  CONSTRAINT `nb_admingradecorrection_chk_5` CHECK ((`original_Grade` <> `corrected_Grade`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_AdminProgramDeclaration` (
  `action_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `student_ID` int NOT NULL,
  `admin_ID` int NOT NULL,
  `major_ID` int DEFAULT NULL,
  `minor_ID` int DEFAULT NULL,
  `package_Key` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `effective_Semester_ID` int NOT NULL,
  `effective_Term` int NOT NULL,
  `revision_No` int unsigned NOT NULL,
  `request_Key` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `declared_At` datetime(6) NOT NULL COMMENT 'UTC server action timestamp',
  `payload_JSON` json NOT NULL,
  `payload_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  PRIMARY KEY (`action_ID`),
  UNIQUE KEY `student_revision` (`student_ID`,`revision_No`),
  UNIQUE KEY `one_submission` (`request_Key`),
  KEY `admin_ID` (`admin_ID`),
  KEY `major_ID` (`major_ID`),
  KEY `minor_ID` (`minor_ID`),
  KEY `package_Key` (`package_Key`),
  KEY `effective_Semester_ID` (`effective_Semester_ID`),
  CONSTRAINT `nb_adminprogramdeclaration_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `Student` (`student_ID`),
  CONSTRAINT `nb_adminprogramdeclaration_ibfk_2` FOREIGN KEY (`admin_ID`) REFERENCES `Admin` (`admin_ID`),
  CONSTRAINT `nb_adminprogramdeclaration_ibfk_3` FOREIGN KEY (`major_ID`) REFERENCES `Major` (`major_ID`),
  CONSTRAINT `nb_adminprogramdeclaration_ibfk_4` FOREIGN KEY (`minor_ID`) REFERENCES `Minor` (`minor_ID`),
  CONSTRAINT `nb_adminprogramdeclaration_ibfk_5` FOREIGN KEY (`package_Key`) REFERENCES `NB_UndergraduateRequirementPackage` (`package_Key`),
  CONSTRAINT `nb_adminprogramdeclaration_ibfk_6` FOREIGN KEY (`effective_Semester_ID`) REFERENCES `Semester` (`semester_ID`),
  CONSTRAINT `nb_adminprogramdeclaration_chk_1` CHECK (((`major_ID` is null) <> (`minor_ID` is null))),
  CONSTRAINT `nb_adminprogramdeclaration_chk_2` CHECK ((`revision_No` > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_AdvisorAssignmentChange` (
  `change_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `student_ID` int NOT NULL,
  `admin_ID` int NOT NULL,
  `operation` enum('add','replace','program-change') NOT NULL,
  `changed_At` datetime(6) NOT NULL COMMENT 'UTC',
  `before_JSON` json NOT NULL,
  `after_JSON` json NOT NULL,
  PRIMARY KEY (`change_ID`),
  KEY `student_ID` (`student_ID`),
  KEY `admin_ID` (`admin_ID`),
  CONSTRAINT `nb_advisorassignmentchange_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `Student` (`student_ID`),
  CONSTRAINT `nb_advisorassignmentchange_ibfk_2` FOREIGN KEY (`admin_ID`) REFERENCES `Admin` (`admin_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_AttendanceReview` (
  `student_ID` int NOT NULL,
  `CRN` int NOT NULL,
  `course_ID` varchar(20) NOT NULL,
  `semester_ID` int NOT NULL,
  `attendance_Date` date NOT NULL,
  `cutoff_At` datetime(6) NOT NULL COMMENT 'UTC',
  `recorded_At` datetime(6) NOT NULL COMMENT 'UTC',
  `evidence_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  PRIMARY KEY (`student_ID`,`CRN`,`attendance_Date`),
  KEY `CRN` (`CRN`),
  KEY `course_ID` (`course_ID`),
  KEY `semester_ID` (`semester_ID`),
  CONSTRAINT `nb_attendancereview_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `Student` (`student_ID`),
  CONSTRAINT `nb_attendancereview_ibfk_2` FOREIGN KEY (`CRN`) REFERENCES `Course_Section` (`CRN`),
  CONSTRAINT `nb_attendancereview_ibfk_3` FOREIGN KEY (`course_ID`) REFERENCES `Course` (`course_ID`),
  CONSTRAINT `nb_attendancereview_ibfk_4` FOREIGN KEY (`semester_ID`) REFERENCES `Semester` (`semester_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_CourseDraft` (
  `draft_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `course_Code` varchar(20) NOT NULL,
  `catalog_Version` varchar(20) NOT NULL,
  `degree_Level` enum('Undergraduate','Masters','PhD') NOT NULL,
  `dept_ID` int NOT NULL,
  `base_Course_ID` varchar(20) DEFAULT NULL,
  `revision` int NOT NULL,
  `state` enum('Draft','Published') NOT NULL DEFAULT 'Draft',
  `payload_JSON` json NOT NULL,
  `published_Course_ID` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`draft_ID`),
  UNIQUE KEY `course_identity` (`course_Code`,`catalog_Version`,`degree_Level`),
  KEY `dept_ID` (`dept_ID`),
  KEY `base_Course_ID` (`base_Course_ID`),
  KEY `published_Course_ID` (`published_Course_ID`),
  CONSTRAINT `nb_coursedraft_ibfk_1` FOREIGN KEY (`dept_ID`) REFERENCES `Department` (`dept_ID`),
  CONSTRAINT `nb_coursedraft_ibfk_2` FOREIGN KEY (`base_Course_ID`) REFERENCES `Course` (`course_ID`),
  CONSTRAINT `nb_coursedraft_ibfk_3` FOREIGN KEY (`published_Course_ID`) REFERENCES `Course` (`course_ID`),
  CONSTRAINT `nb_coursedraft_chk_1` CHECK ((`revision` > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_CourseDraftRevision` (
  `draft_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `revision` int NOT NULL,
  `actor_ID` int NOT NULL,
  `action` enum('Draft','Publish') NOT NULL,
  `payload_JSON` json NOT NULL,
  `recorded_At` timestamp(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`draft_ID`,`revision`),
  KEY `actor_ID` (`actor_ID`),
  CONSTRAINT `nb_coursedraftrevision_ibfk_1` FOREIGN KEY (`draft_ID`) REFERENCES `NB_CourseDraft` (`draft_ID`),
  CONSTRAINT `nb_coursedraftrevision_ibfk_2` FOREIGN KEY (`actor_ID`) REFERENCES `Admin` (`admin_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_DepartmentCreationReceipt` (
  `receipt_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `dept_ID` int NOT NULL,
  `actor_ID` int NOT NULL,
  `request_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_SHA256` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `before_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `after_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `evidence_JSON` json NOT NULL,
  `recorded_At` timestamp(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`receipt_ID`),
  UNIQUE KEY `dept_ID` (`dept_ID`),
  UNIQUE KEY `request_Hash` (`request_Hash`),
  KEY `actor_ID` (`actor_ID`),
  CONSTRAINT `nb_departmentcreationreceipt_ibfk_1` FOREIGN KEY (`dept_ID`) REFERENCES `Department` (`dept_ID`),
  CONSTRAINT `nb_departmentcreationreceipt_ibfk_2` FOREIGN KEY (`actor_ID`) REFERENCES `Admin` (`admin_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_FacilityChange` (
  `change_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `actor_ID` int NOT NULL,
  `operation` enum('CreateBuilding','UpdateBuilding','CreateRoom') NOT NULL,
  `Bldg_ID` varchar(8) NOT NULL,
  `room_ID` varchar(20) DEFAULT NULL,
  `predecessor_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `before_JSON` json DEFAULT NULL,
  `after_JSON` json NOT NULL,
  `recorded_At` timestamp(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`change_ID`),
  UNIQUE KEY `predecessor_once` (`predecessor_ID`),
  KEY `building_revision` (`Bldg_ID`,`recorded_At`,`change_ID`),
  KEY `actor_ID` (`actor_ID`),
  KEY `room_ID` (`room_ID`),
  CONSTRAINT `nb_facilitychange_ibfk_1` FOREIGN KEY (`actor_ID`) REFERENCES `Admin` (`admin_ID`),
  CONSTRAINT `nb_facilitychange_ibfk_2` FOREIGN KEY (`Bldg_ID`) REFERENCES `Building` (`Bldg_ID`),
  CONSTRAINT `nb_facilitychange_ibfk_3` FOREIGN KEY (`room_ID`) REFERENCES `Room` (`room_ID`),
  CONSTRAINT `nb_facilitychange_ibfk_4` FOREIGN KEY (`predecessor_ID`) REFERENCES `NB_FacilityChange` (`change_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_FacultyCreationReceipt` (
  `receipt_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `faculty_ID` int NOT NULL,
  `actor_ID` int NOT NULL,
  `target_Database` varchar(64) NOT NULL,
  `office_ID` varchar(20) NOT NULL,
  `dept_ID` int NOT NULL,
  `percent_Time` decimal(5,2) NOT NULL,
  `appointment_Date` date NOT NULL,
  `employment_Type` enum('Full-Time','Part-Time') NOT NULL,
  `request_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `profile_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `facts_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `receipt_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `recorded_At_UTC` datetime(6) NOT NULL,
  `evidence_JSON` json NOT NULL,
  PRIMARY KEY (`receipt_ID`),
  UNIQUE KEY `faculty_ID` (`faculty_ID`),
  UNIQUE KEY `request_Hash` (`request_Hash`),
  KEY `actor_ID` (`actor_ID`),
  KEY `office_ID` (`office_ID`),
  KEY `dept_ID` (`dept_ID`),
  CONSTRAINT `nb_facultycreationreceipt_ibfk_1` FOREIGN KEY (`faculty_ID`) REFERENCES `Faculty` (`faculty_ID`),
  CONSTRAINT `nb_facultycreationreceipt_ibfk_2` FOREIGN KEY (`actor_ID`) REFERENCES `Admin` (`admin_ID`),
  CONSTRAINT `nb_facultycreationreceipt_ibfk_3` FOREIGN KEY (`office_ID`) REFERENCES `Office` (`office_ID`),
  CONSTRAINT `nb_facultycreationreceipt_ibfk_4` FOREIGN KEY (`dept_ID`) REFERENCES `Department` (`dept_ID`),
  CONSTRAINT `nb_facultycreationreceipt_chk_1` CHECK (((`percent_Time` > 0) and (`percent_Time` <= 100)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_FacultyGradeRelease` (
  `receipt_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `released_At` datetime(6) NOT NULL COMMENT 'UTC instant of explicit display release',
  `release_Kind` enum('immediate-final') NOT NULL,
  PRIMARY KEY (`receipt_ID`),
  CONSTRAINT `nb_facultygraderelease_ibfk_1` FOREIGN KEY (`receipt_ID`) REFERENCES `NB_FacultyGradeSubmission` (`receipt_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_FacultyGradeSubmission` (
  `receipt_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `student_ID` int NOT NULL,
  `CRN` int NOT NULL,
  `course_ID` varchar(20) NOT NULL,
  `semester_ID` int NOT NULL,
  `faculty_ID` int NOT NULL,
  `Grade` varchar(5) NOT NULL,
  `submitted_At` datetime(6) NOT NULL COMMENT 'UTC server submission instant',
  `window_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `evidence_JSON` json NOT NULL,
  PRIMARY KEY (`receipt_ID`),
  UNIQUE KEY `grade_first_entry` (`student_ID`,`CRN`),
  KEY `course_ID` (`course_ID`),
  KEY `semester_ID` (`semester_ID`),
  KEY `faculty_ID` (`faculty_ID`),
  CONSTRAINT `nb_facultygradesubmission_ibfk_1` FOREIGN KEY (`student_ID`, `CRN`) REFERENCES `Enrollment` (`student_ID`, `CRN`),
  CONSTRAINT `nb_facultygradesubmission_ibfk_2` FOREIGN KEY (`student_ID`, `CRN`) REFERENCES `Student_History` (`student_ID`, `CRN`),
  CONSTRAINT `nb_facultygradesubmission_ibfk_3` FOREIGN KEY (`course_ID`) REFERENCES `Course` (`course_ID`),
  CONSTRAINT `nb_facultygradesubmission_ibfk_4` FOREIGN KEY (`semester_ID`) REFERENCES `Semester` (`semester_ID`),
  CONSTRAINT `nb_facultygradesubmission_ibfk_5` FOREIGN KEY (`faculty_ID`) REFERENCES `Faculty` (`faculty_ID`),
  CONSTRAINT `nb_facultygradesubmission_chk_1` CHECK ((`Grade` in (_utf8mb4'A',_utf8mb4'A-',_utf8mb4'B+',_utf8mb4'B',_utf8mb4'B-',_utf8mb4'C+',_utf8mb4'C',_utf8mb4'C-',_utf8mb4'D+',_utf8mb4'D',_utf8mb4'D-',_utf8mb4'F')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_GraduateAssignment` (
  `assignment_ID` bigint NOT NULL AUTO_INCREMENT,
  `student_ID` int NOT NULL,
  `program_Key` varchar(160) NOT NULL,
  `effective_Term` int NOT NULL,
  `approval_Status` enum('pending','approved') NOT NULL,
  `evidence_JSON` json NOT NULL,
  PRIMARY KEY (`assignment_ID`),
  UNIQUE KEY `student_ID` (`student_ID`,`effective_Term`),
  KEY `program_Key` (`program_Key`),
  CONSTRAINT `nb_graduateassignment_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `Graduate_Student` (`student_ID`),
  CONSTRAINT `nb_graduateassignment_ibfk_2` FOREIGN KEY (`program_Key`) REFERENCES `NB_GraduateProgramVersion` (`program_Key`)
) ENGINE=InnoDB AUTO_INCREMENT=301 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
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
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_GraduateClearance` (
  `clearance_ID` bigint NOT NULL AUTO_INCREMENT,
  `assignment_ID` bigint NOT NULL,
  `clearance_Type` enum('advisor','thesis','capstone','research','clinical','graduation') NOT NULL,
  `approval_Status` enum('pending','approved','rejected') NOT NULL,
  `evidence_JSON` json NOT NULL,
  PRIMARY KEY (`clearance_ID`),
  KEY `assignment_ID` (`assignment_ID`),
  CONSTRAINT `nb_graduateclearance_ibfk_1` FOREIGN KEY (`assignment_ID`) REFERENCES `NB_GraduateAssignment` (`assignment_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_GraduateCourseVersion` (
  `course_Key` varchar(160) NOT NULL,
  `relational_Course_ID` varchar(20) DEFAULT NULL,
  `course_Code` varchar(40) NOT NULL,
  `title` varchar(200) NOT NULL,
  `credits` decimal(6,2) NOT NULL,
  `degree_Level` enum('Masters','PhD') NOT NULL,
  `catalog_Version` varchar(40) NOT NULL,
  `first_Term` int NOT NULL,
  `last_Term` int DEFAULT NULL,
  `review_Status` enum('provisional','verified','synthetic') NOT NULL,
  `source_ID` varchar(100) NOT NULL,
  `prerequisites_JSON` json DEFAULT NULL,
  `corequisites_JSON` json DEFAULT NULL,
  PRIMARY KEY (`course_Key`),
  KEY `source_ID` (`source_ID`),
  KEY `nb_grad_course_edition_lookup` (`relational_Course_ID`,`degree_Level`,`catalog_Version`),
  CONSTRAINT `nb_graduatecourseversion_ibfk_1` FOREIGN KEY (`relational_Course_ID`) REFERENCES `Course` (`course_ID`),
  CONSTRAINT `nb_graduatecourseversion_ibfk_2` FOREIGN KEY (`source_ID`) REFERENCES `NB_GraduateSource` (`source_ID`),
  CONSTRAINT `nb_grad_course_credit_nonnegative` CHECK (((`credits` >= 0) and (`first_Term` > 0) and ((`last_Term` is null) or (`first_Term` <= `last_Term`))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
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
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_GraduateEquivalency` (
  `equivalency_ID` bigint NOT NULL AUTO_INCREMENT,
  `assignment_ID` bigint NOT NULL,
  `source_Course_ID` varchar(20) NOT NULL,
  `target_Course_Key` varchar(160) NOT NULL,
  `first_Term` int NOT NULL,
  `last_Term` int NOT NULL,
  `applied_Credit_Limit` decimal(6,2) NOT NULL,
  `approval_Status` enum('pending','approved','rejected') NOT NULL,
  `evidence_JSON` json NOT NULL,
  PRIMARY KEY (`equivalency_ID`),
  KEY `assignment_ID` (`assignment_ID`),
  KEY `source_Course_ID` (`source_Course_ID`),
  KEY `target_Course_Key` (`target_Course_Key`),
  CONSTRAINT `nb_graduateequivalency_ibfk_1` FOREIGN KEY (`assignment_ID`) REFERENCES `NB_GraduateAssignment` (`assignment_ID`),
  CONSTRAINT `nb_graduateequivalency_ibfk_2` FOREIGN KEY (`source_Course_ID`) REFERENCES `Course` (`course_ID`),
  CONSTRAINT `nb_graduateequivalency_ibfk_3` FOREIGN KEY (`target_Course_Key`) REFERENCES `NB_GraduateCourseVersion` (`course_Key`),
  CONSTRAINT `nb_graduateequivalency_chk_1` CHECK (((`first_Term` <= `last_Term`) and (`applied_Credit_Limit` >= 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_GraduateMetadataRevision` (
  `revision_ID` char(32) NOT NULL,
  `object_Type` enum('program','course') NOT NULL,
  `program_Key` varchar(160) DEFAULT NULL,
  `course_Key` varchar(160) DEFAULT NULL,
  `predecessor_Program_Key` varchar(160) DEFAULT NULL,
  `predecessor_Course_Key` varchar(160) DEFAULT NULL,
  `group_Hash` char(64) NOT NULL,
  `revision_Ordinal` int NOT NULL,
  `predecessor_Hash` char(64) NOT NULL,
  `definition_Hash` char(64) NOT NULL,
  `effective_First_Term` int NOT NULL,
  `effective_Last_Term` int DEFAULT NULL,
  `source_ID` varchar(100) NOT NULL,
  `publication_Hash` char(64) NOT NULL,
  `approved_By` int NOT NULL,
  `evidence_JSON` json NOT NULL,
  PRIMARY KEY (`revision_ID`),
  UNIQUE KEY `graduate_revision_ordinal` (`object_Type`,`group_Hash`,`revision_Ordinal`),
  UNIQUE KEY `graduate_program_revision` (`program_Key`),
  UNIQUE KEY `graduate_course_revision` (`course_Key`),
  KEY `predecessor_Program_Key` (`predecessor_Program_Key`),
  KEY `predecessor_Course_Key` (`predecessor_Course_Key`),
  KEY `source_ID` (`source_ID`),
  KEY `approved_By` (`approved_By`),
  CONSTRAINT `nb_graduatemetadatarevision_ibfk_1` FOREIGN KEY (`program_Key`) REFERENCES `NB_GraduateProgramVersion` (`program_Key`),
  CONSTRAINT `nb_graduatemetadatarevision_ibfk_2` FOREIGN KEY (`course_Key`) REFERENCES `NB_GraduateCourseVersion` (`course_Key`),
  CONSTRAINT `nb_graduatemetadatarevision_ibfk_3` FOREIGN KEY (`predecessor_Program_Key`) REFERENCES `NB_GraduateProgramVersion` (`program_Key`),
  CONSTRAINT `nb_graduatemetadatarevision_ibfk_4` FOREIGN KEY (`predecessor_Course_Key`) REFERENCES `NB_GraduateCourseVersion` (`course_Key`),
  CONSTRAINT `nb_graduatemetadatarevision_ibfk_5` FOREIGN KEY (`source_ID`) REFERENCES `NB_GraduateSource` (`source_ID`),
  CONSTRAINT `nb_graduatemetadatarevision_ibfk_6` FOREIGN KEY (`approved_By`) REFERENCES `Admin` (`admin_ID`),
  CONSTRAINT `nb_graduatemetadatarevision_chk_1` CHECK (((`revision_Ordinal` >= 2) and (`effective_First_Term` > 0) and ((`effective_Last_Term` is null) or (`effective_Last_Term` >= `effective_First_Term`)))),
  CONSTRAINT `nb_graduatemetadatarevision_chk_2` CHECK ((((`object_Type` = _utf8mb4'program') and (`program_Key` is not null) and (`predecessor_Program_Key` is not null) and (`course_Key` is null) and (`predecessor_Course_Key` is null)) or ((`object_Type` = _utf8mb4'course') and (`course_Key` is not null) and (`predecessor_Course_Key` is not null) and (`program_Key` is null) and (`predecessor_Program_Key` is null))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_GraduateMilestoneEvidence` (
  `evidence_ID` bigint NOT NULL AUTO_INCREMENT,
  `assignment_ID` bigint NOT NULL,
  `milestone_Code` varchar(100) NOT NULL,
  `approval_Status` enum('pending','approved','rejected') NOT NULL,
  `evidence_JSON` json NOT NULL,
  PRIMARY KEY (`evidence_ID`),
  KEY `assignment_ID` (`assignment_ID`),
  CONSTRAINT `nb_graduatemilestoneevidence_ibfk_1` FOREIGN KEY (`assignment_ID`) REFERENCES `NB_GraduateAssignment` (`assignment_ID`)
) ENGINE=InnoDB AUTO_INCREMENT=491 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_GraduateOfferingReceipt` (
  `receipt_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `CRN` int NOT NULL,
  `program_Key` varchar(160) NOT NULL,
  `course_Key` varchar(160) NOT NULL,
  `faculty_ID` int NOT NULL,
  `actor_ID` int NOT NULL,
  `request_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `qualification_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `recorded_At` timestamp(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `evidence_JSON` json NOT NULL,
  PRIMARY KEY (`receipt_ID`),
  UNIQUE KEY `CRN` (`CRN`),
  UNIQUE KEY `request_Hash` (`request_Hash`),
  KEY `program_Key` (`program_Key`),
  KEY `course_Key` (`course_Key`),
  KEY `faculty_ID` (`faculty_ID`),
  KEY `actor_ID` (`actor_ID`),
  CONSTRAINT `nb_graduateofferingreceipt_ibfk_1` FOREIGN KEY (`CRN`) REFERENCES `Course_Section` (`CRN`),
  CONSTRAINT `nb_graduateofferingreceipt_ibfk_2` FOREIGN KEY (`program_Key`) REFERENCES `NB_GraduateProgramVersion` (`program_Key`),
  CONSTRAINT `nb_graduateofferingreceipt_ibfk_3` FOREIGN KEY (`course_Key`) REFERENCES `NB_GraduateCourseVersion` (`course_Key`),
  CONSTRAINT `nb_graduateofferingreceipt_ibfk_4` FOREIGN KEY (`faculty_ID`) REFERENCES `Faculty` (`faculty_ID`),
  CONSTRAINT `nb_graduateofferingreceipt_ibfk_5` FOREIGN KEY (`actor_ID`) REFERENCES `Admin` (`admin_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_GraduateOriginalTransition` (
  `receipt_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `student_ID` int NOT NULL,
  `assignment_ID` bigint NOT NULL,
  `program_Key` varchar(160) NOT NULL,
  `effective_Term` int NOT NULL,
  `mapping_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `actor_ID` int NOT NULL,
  `request_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `nonce_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `payload_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `recorded_At` timestamp(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `evidence_JSON` json NOT NULL,
  PRIMARY KEY (`receipt_ID`),
  UNIQUE KEY `assignment_ID` (`assignment_ID`),
  UNIQUE KEY `request_Hash` (`request_Hash`),
  UNIQUE KEY `nonce_Hash` (`nonce_Hash`),
  UNIQUE KEY `student_ID` (`student_ID`,`effective_Term`),
  KEY `program_Key` (`program_Key`),
  KEY `mapping_ID` (`mapping_ID`),
  KEY `actor_ID` (`actor_ID`),
  CONSTRAINT `nb_graduateoriginaltransition_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `Graduate_Student` (`student_ID`),
  CONSTRAINT `nb_graduateoriginaltransition_ibfk_2` FOREIGN KEY (`assignment_ID`) REFERENCES `NB_GraduateAssignment` (`assignment_ID`),
  CONSTRAINT `nb_graduateoriginaltransition_ibfk_3` FOREIGN KEY (`program_Key`) REFERENCES `NB_GraduateProgramVersion` (`program_Key`),
  CONSTRAINT `nb_graduateoriginaltransition_ibfk_4` FOREIGN KEY (`mapping_ID`) REFERENCES `NB_GraduateProgramIdentityVersion` (`mapping_ID`),
  CONSTRAINT `nb_graduateoriginaltransition_ibfk_5` FOREIGN KEY (`actor_ID`) REFERENCES `Admin` (`admin_ID`),
  CONSTRAINT `nb_graduateoriginaltransition_chk_1` CHECK ((`effective_Term` > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_GraduatePolicyVersion` (
  `policy_Key` varchar(160) NOT NULL,
  `degree_Level` enum('Masters','PhD') NOT NULL,
  `review_Status` enum('provisional','verified','synthetic') NOT NULL,
  `source_ID` varchar(100) NOT NULL,
  `policy_JSON` json NOT NULL,
  PRIMARY KEY (`policy_Key`),
  KEY `source_ID` (`source_ID`),
  CONSTRAINT `nb_graduatepolicyversion_ibfk_1` FOREIGN KEY (`source_ID`) REFERENCES `NB_GraduateSource` (`source_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_GraduateProgramCourse` (
  `program_Key` varchar(160) NOT NULL,
  `course_Key` varchar(160) NOT NULL,
  `category` enum('Required','Elective') NOT NULL,
  PRIMARY KEY (`program_Key`,`course_Key`),
  KEY `course_Key` (`course_Key`),
  CONSTRAINT `nb_graduateprogramcourse_ibfk_1` FOREIGN KEY (`program_Key`) REFERENCES `NB_GraduateProgramVersion` (`program_Key`),
  CONSTRAINT `nb_graduateprogramcourse_ibfk_2` FOREIGN KEY (`course_Key`) REFERENCES `NB_GraduateCourseVersion` (`course_Key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_GraduateProgramIdentity` (
  `major_ID` int NOT NULL,
  `identity_Key` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `program_Code` varchar(80) NOT NULL,
  `degree_Level` enum('Masters','PhD') NOT NULL,
  `track` varchar(80) NOT NULL,
  `dept_ID` int NOT NULL,
  `source_ID` varchar(100) NOT NULL,
  `approved_By` int NOT NULL,
  `approved_At` timestamp(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `evidence_JSON` json NOT NULL,
  PRIMARY KEY (`major_ID`),
  UNIQUE KEY `identity_Key` (`identity_Key`),
  UNIQUE KEY `program_Code` (`program_Code`,`degree_Level`,`track`,`dept_ID`),
  KEY `dept_ID` (`dept_ID`),
  KEY `source_ID` (`source_ID`),
  KEY `approved_By` (`approved_By`),
  CONSTRAINT `nb_graduateprogramidentity_ibfk_1` FOREIGN KEY (`major_ID`) REFERENCES `Major` (`major_ID`),
  CONSTRAINT `nb_graduateprogramidentity_ibfk_2` FOREIGN KEY (`dept_ID`) REFERENCES `Department` (`dept_ID`),
  CONSTRAINT `nb_graduateprogramidentity_ibfk_3` FOREIGN KEY (`source_ID`) REFERENCES `NB_GraduateSource` (`source_ID`),
  CONSTRAINT `nb_graduateprogramidentity_ibfk_4` FOREIGN KEY (`approved_By`) REFERENCES `Admin` (`admin_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_GraduateProgramIdentityVersion` (
  `program_Key` varchar(160) NOT NULL,
  `mapping_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `major_ID` int NOT NULL,
  `source_ID` varchar(100) NOT NULL,
  `approved_By` int NOT NULL,
  `approved_At` timestamp(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `evidence_JSON` json NOT NULL,
  PRIMARY KEY (`program_Key`),
  UNIQUE KEY `mapping_ID` (`mapping_ID`),
  KEY `major_ID` (`major_ID`),
  KEY `source_ID` (`source_ID`),
  KEY `approved_By` (`approved_By`),
  CONSTRAINT `nb_graduateprogramidentityversion_ibfk_1` FOREIGN KEY (`program_Key`) REFERENCES `NB_GraduateProgramVersion` (`program_Key`),
  CONSTRAINT `nb_graduateprogramidentityversion_ibfk_2` FOREIGN KEY (`major_ID`) REFERENCES `NB_GraduateProgramIdentity` (`major_ID`),
  CONSTRAINT `nb_graduateprogramidentityversion_ibfk_3` FOREIGN KEY (`source_ID`) REFERENCES `NB_GraduateSource` (`source_ID`),
  CONSTRAINT `nb_graduateprogramidentityversion_ibfk_4` FOREIGN KEY (`approved_By`) REFERENCES `Admin` (`admin_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_GraduateProgramVersion` (
  `program_Key` varchar(160) NOT NULL,
  `program_Code` varchar(80) NOT NULL,
  `program_Name` varchar(200) NOT NULL,
  `award` enum('MS','MA','MAT','PhD') NOT NULL,
  `degree_Level` enum('Masters','PhD') NOT NULL,
  `catalog_Version` varchar(40) NOT NULL,
  `track` varchar(80) NOT NULL,
  `review_Status` enum('provisional','verified','synthetic') NOT NULL,
  `source_ID` varchar(100) NOT NULL,
  `policy_Key` varchar(160) DEFAULT NULL,
  `requirements_JSON` json NOT NULL,
  PRIMARY KEY (`program_Key`),
  KEY `source_ID` (`source_ID`),
  KEY `policy_Key` (`policy_Key`),
  KEY `nb_grad_program_edition_lookup` (`program_Code`,`catalog_Version`,`track`),
  CONSTRAINT `nb_graduateprogramversion_ibfk_1` FOREIGN KEY (`source_ID`) REFERENCES `NB_GraduateSource` (`source_ID`),
  CONSTRAINT `nb_graduateprogramversion_ibfk_2` FOREIGN KEY (`policy_Key`) REFERENCES `NB_GraduatePolicyVersion` (`policy_Key`),
  CONSTRAINT `nb_graduateprogramversion_chk_1` CHECK ((((`degree_Level` = _utf8mb4'Masters') and (`award` in (_utf8mb4'MS',_utf8mb4'MA',_utf8mb4'MAT'))) or ((`degree_Level` = _utf8mb4'PhD') and (`award` = _utf8mb4'PhD'))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_GraduateProvisioningReceipt` (
  `receipt_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `student_ID` int NOT NULL,
  `assignment_ID` bigint NOT NULL,
  `mapping_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `actor_ID` int NOT NULL,
  `request_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `recorded_At` timestamp(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `evidence_JSON` json NOT NULL,
  PRIMARY KEY (`receipt_ID`),
  UNIQUE KEY `student_ID` (`student_ID`),
  UNIQUE KEY `assignment_ID` (`assignment_ID`),
  UNIQUE KEY `request_Hash` (`request_Hash`),
  KEY `mapping_ID` (`mapping_ID`),
  KEY `actor_ID` (`actor_ID`),
  CONSTRAINT `nb_graduateprovisioningreceipt_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `Graduate_Student` (`student_ID`),
  CONSTRAINT `nb_graduateprovisioningreceipt_ibfk_2` FOREIGN KEY (`assignment_ID`) REFERENCES `NB_GraduateAssignment` (`assignment_ID`),
  CONSTRAINT `nb_graduateprovisioningreceipt_ibfk_3` FOREIGN KEY (`mapping_ID`) REFERENCES `NB_GraduateProgramIdentityVersion` (`mapping_ID`),
  CONSTRAINT `nb_graduateprovisioningreceipt_ibfk_4` FOREIGN KEY (`actor_ID`) REFERENCES `Admin` (`admin_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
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
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_GraduateSource` (
  `source_ID` varchar(100) NOT NULL,
  `authority` enum('official','northbridge','synthetic') NOT NULL,
  `source_URL` varchar(1000) NOT NULL,
  `edition` varchar(40) NOT NULL,
  `review_Status` enum('provisional','verified','synthetic') NOT NULL,
  `evidence_JSON` json NOT NULL,
  PRIMARY KEY (`source_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_NotificationDelivery` (
  `event_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `notification_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `attempt_No` int unsigned NOT NULL,
  `outcome` enum('sent','retry','failed') NOT NULL,
  `recorded_At` datetime(6) NOT NULL,
  `failure_Code` varchar(40) DEFAULT NULL,
  PRIMARY KEY (`event_ID`),
  UNIQUE KEY `one_attempt_result` (`notification_ID`,`attempt_No`),
  CONSTRAINT `nb_notificationdelivery_ibfk_1` FOREIGN KEY (`notification_ID`) REFERENCES `NB_NotificationOutbox` (`notification_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_NotificationOutbox` (
  `notification_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cancellation_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `student_ID` int NOT NULL,
  `recipient` varchar(254) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `body_Text` text NOT NULL,
  `message_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `delivery_State` enum('pending','sending','sent','failed') NOT NULL DEFAULT 'pending',
  `attempt_Count` int unsigned NOT NULL DEFAULT '0',
  `next_Attempt` datetime(6) NOT NULL,
  `lease_Token` char(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `lease_Until` datetime(6) DEFAULT NULL,
  `sent_At` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`notification_ID`),
  UNIQUE KEY `one_cancellation_notice` (`cancellation_ID`,`student_ID`),
  KEY `ready_queue` (`delivery_State`,`next_Attempt`),
  KEY `student_ID` (`student_ID`),
  CONSTRAINT `nb_notificationoutbox_ibfk_1` FOREIGN KEY (`cancellation_ID`) REFERENCES `NB_SectionCancellation` (`cancellation_ID`),
  CONSTRAINT `nb_notificationoutbox_ibfk_2` FOREIGN KEY (`student_ID`) REFERENCES `Student` (`student_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_ProgramAmendment` (
  `event_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `amendment_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `revision` int NOT NULL,
  `action` enum('Draft','Published') NOT NULL,
  `major_ID` int DEFAULT NULL,
  `minor_ID` int DEFAULT NULL,
  `catalog_Edition` varchar(20) NOT NULL,
  `department_ID` int NOT NULL,
  `predecessor_event_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `publication_predecessor_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `legacy_publication_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `effective_Semester_ID` int DEFAULT NULL,
  `effective_Term` int DEFAULT NULL,
  `package_Key` char(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `actor_ID` int NOT NULL,
  `payload_JSON` json NOT NULL,
  `evidence_JSON` json DEFAULT NULL,
  `recorded_At` timestamp(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`event_ID`),
  UNIQUE KEY `amendment_revision` (`amendment_ID`,`revision`),
  UNIQUE KEY `amendment_predecessor` (`predecessor_event_ID`),
  UNIQUE KEY `publication_predecessor` (`publication_predecessor_ID`),
  UNIQUE KEY `amendment_package` (`package_Key`),
  KEY `major_ID` (`major_ID`),
  KEY `minor_ID` (`minor_ID`),
  KEY `legacy_publication_ID` (`legacy_publication_ID`),
  KEY `effective_Semester_ID` (`effective_Semester_ID`),
  KEY `actor_ID` (`actor_ID`),
  KEY `department_ID` (`department_ID`),
  CONSTRAINT `nb_programamendment_ibfk_1` FOREIGN KEY (`major_ID`) REFERENCES `Major` (`major_ID`),
  CONSTRAINT `nb_programamendment_ibfk_2` FOREIGN KEY (`minor_ID`) REFERENCES `Minor` (`minor_ID`),
  CONSTRAINT `nb_programamendment_ibfk_3` FOREIGN KEY (`predecessor_event_ID`) REFERENCES `NB_ProgramAmendment` (`event_ID`),
  CONSTRAINT `nb_programamendment_ibfk_4` FOREIGN KEY (`publication_predecessor_ID`) REFERENCES `NB_ProgramAmendment` (`event_ID`),
  CONSTRAINT `nb_programamendment_ibfk_5` FOREIGN KEY (`legacy_publication_ID`) REFERENCES `NB_UndergraduateProgramPublication` (`publication_ID`),
  CONSTRAINT `nb_programamendment_ibfk_6` FOREIGN KEY (`effective_Semester_ID`) REFERENCES `Semester` (`semester_ID`),
  CONSTRAINT `nb_programamendment_ibfk_7` FOREIGN KEY (`package_Key`) REFERENCES `NB_UndergraduateRequirementPackage` (`package_Key`),
  CONSTRAINT `nb_programamendment_ibfk_8` FOREIGN KEY (`actor_ID`) REFERENCES `Admin` (`admin_ID`),
  CONSTRAINT `nb_programamendment_ibfk_9` FOREIGN KEY (`department_ID`) REFERENCES `Department` (`dept_ID`),
  CONSTRAINT `nb_programamendment_chk_1` CHECK ((((`major_ID` is not null) + (`minor_ID` is not null)) = 1)),
  CONSTRAINT `nb_programamendment_chk_2` CHECK ((`revision` > 0)),
  CONSTRAINT `nb_programamendment_chk_3` CHECK ((((`action` = _utf8mb4'Draft') and (`package_Key` is null) and (`effective_Term` is null) and (`effective_Semester_ID` is null) and (`evidence_JSON` is null) and (`publication_predecessor_ID` is null) and (`legacy_publication_ID` is null)) or ((`action` = _utf8mb4'Published') and (`package_Key` is not null) and (`effective_Term` is not null) and (`effective_Semester_ID` is not null) and (`evidence_JSON` is not null))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_ProgramChangeRequest` (
  `request_ID` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_ID` int NOT NULL,
  `program_Kind` enum('major','minor') NOT NULL,
  `request_Action` enum('replace','add','remove') NOT NULL DEFAULT 'replace',
  `old_Major_ID` int DEFAULT NULL,
  `new_Major_ID` int DEFAULT NULL,
  `old_Minor_ID` int DEFAULT NULL,
  `new_Minor_ID` int DEFAULT NULL,
  `student_Reason` varchar(1000) NOT NULL,
  `status` enum('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `submitted_At` datetime NOT NULL,
  `reviewed_At` datetime DEFAULT NULL,
  `reviewed_By` int DEFAULT NULL,
  `decision_Note` varchar(1000) DEFAULT NULL,
  `before_JSON` json NOT NULL,
  `after_JSON` json DEFAULT NULL,
  `pending_Student_ID` int GENERATED ALWAYS AS ((case when (`status` = _utf8mb4'Pending') then `student_ID` else NULL end)) STORED,
  PRIMARY KEY (`request_ID`),
  UNIQUE KEY `one_pending_kind` (`pending_Student_ID`,`program_Kind`),
  KEY `queue_status` (`status`,`submitted_At`,`request_ID`),
  KEY `program_change_student` (`student_ID`),
  KEY `program_change_reviewer` (`reviewed_By`),
  KEY `program_change_old_major` (`old_Major_ID`),
  KEY `program_change_new_major` (`new_Major_ID`),
  KEY `program_change_old_minor` (`old_Minor_ID`),
  KEY `program_change_new_minor` (`new_Minor_ID`),
  CONSTRAINT `program_change_new_major` FOREIGN KEY (`new_Major_ID`) REFERENCES `Major` (`major_ID`),
  CONSTRAINT `program_change_new_minor` FOREIGN KEY (`new_Minor_ID`) REFERENCES `Minor` (`minor_ID`),
  CONSTRAINT `program_change_old_major` FOREIGN KEY (`old_Major_ID`) REFERENCES `Major` (`major_ID`),
  CONSTRAINT `program_change_old_minor` FOREIGN KEY (`old_Minor_ID`) REFERENCES `Minor` (`minor_ID`),
  CONSTRAINT `program_change_reviewer` FOREIGN KEY (`reviewed_By`) REFERENCES `Admin` (`admin_ID`),
  CONSTRAINT `program_change_student` FOREIGN KEY (`student_ID`) REFERENCES `Student` (`student_ID`),
  CONSTRAINT `program_change_decision` CHECK ((((`status` = _utf8mb4'Pending') and (`reviewed_By` is null) and (`reviewed_At` is null) and (`decision_Note` is null) and (`after_JSON` is null)) or ((`status` = _utf8mb4'Approved') and (`reviewed_By` is not null) and (`reviewed_At` is not null) and (`decision_Note` is not null) and (`after_JSON` is not null)) or ((`status` = _utf8mb4'Rejected') and (`reviewed_By` is not null) and (`reviewed_At` is not null) and (`decision_Note` is not null) and (`after_JSON` is null)))),
  CONSTRAINT `program_change_kind` CHECK ((((`request_Action` = _utf8mb4'replace') and (((`program_Kind` = _utf8mb4'major') and (`old_Major_ID` is not null) and (`new_Major_ID` is not null) and (`old_Minor_ID` is null) and (`new_Minor_ID` is null) and (`old_Major_ID` <> `new_Major_ID`)) or ((`program_Kind` = _utf8mb4'minor') and (`old_Minor_ID` is not null) and (`new_Minor_ID` is not null) and (`old_Major_ID` is null) and (`new_Major_ID` is null) and (`old_Minor_ID` <> `new_Minor_ID`)))) or ((`request_Action` = _utf8mb4'add') and (((`program_Kind` = _utf8mb4'major') and (`old_Major_ID` is null) and (`new_Major_ID` is not null) and (`old_Minor_ID` is null) and (`new_Minor_ID` is null)) or ((`program_Kind` = _utf8mb4'minor') and (`old_Minor_ID` is null) and (`new_Minor_ID` is not null) and (`old_Major_ID` is null) and (`new_Major_ID` is null)))) or ((`request_Action` = _utf8mb4'remove') and (((`program_Kind` = _utf8mb4'major') and (`old_Major_ID` is not null) and (`new_Major_ID` is null) and (`old_Minor_ID` is null) and (`new_Minor_ID` is null)) or ((`program_Kind` = _utf8mb4'minor') and (`old_Minor_ID` is not null) and (`new_Minor_ID` is null) and (`old_Major_ID` is null) and (`new_Major_ID` is null))))))
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_ProgramDraft` (
  `draft_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `program_Kind` enum('major','minor') NOT NULL,
  `program_Name` varchar(100) NOT NULL,
  `catalog_Edition` varchar(20) NOT NULL,
  `revision` int NOT NULL,
  `state` enum('Draft','Published') NOT NULL DEFAULT 'Draft',
  `payload_JSON` json NOT NULL,
  PRIMARY KEY (`draft_ID`),
  UNIQUE KEY `draft_identity` (`program_Kind`,`program_Name`,`catalog_Edition`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_ProgramDraftRevision` (
  `draft_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `revision` int NOT NULL,
  `actor_ID` int NOT NULL,
  `action` enum('Draft','Published') NOT NULL,
  `payload_JSON` json NOT NULL,
  `recorded_At` timestamp(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`draft_ID`,`revision`),
  KEY `actor_ID` (`actor_ID`),
  CONSTRAINT `nb_programdraftrevision_ibfk_1` FOREIGN KEY (`draft_ID`) REFERENCES `NB_ProgramDraft` (`draft_ID`),
  CONSTRAINT `nb_programdraftrevision_ibfk_2` FOREIGN KEY (`actor_ID`) REFERENCES `Admin` (`admin_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_SectionCancellation` (
  `cancellation_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `CRN` int NOT NULL,
  `semester_ID` int NOT NULL,
  `admin_ID` int NOT NULL,
  `request_Key` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cancelled_At` datetime(6) NOT NULL,
  `payload_JSON` json NOT NULL,
  `payload_Hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  PRIMARY KEY (`cancellation_ID`),
  UNIQUE KEY `CRN` (`CRN`),
  UNIQUE KEY `request_Key` (`request_Key`),
  KEY `semester_ID` (`semester_ID`),
  KEY `admin_ID` (`admin_ID`),
  CONSTRAINT `nb_sectioncancellation_ibfk_1` FOREIGN KEY (`CRN`) REFERENCES `Course_Section` (`CRN`),
  CONSTRAINT `nb_sectioncancellation_ibfk_2` FOREIGN KEY (`semester_ID`) REFERENCES `Semester` (`semester_ID`),
  CONSTRAINT `nb_sectioncancellation_ibfk_3` FOREIGN KEY (`admin_ID`) REFERENCES `Admin` (`admin_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_StatisticsAccess` (
  `review_ID` char(32) NOT NULL,
  `stat_Member_ID` int NOT NULL,
  `previous_ID` char(32) DEFAULT NULL,
  `employment_Status` enum('Unverified','Full-Time','Part-Time') NOT NULL DEFAULT 'Unverified',
  `security_Level` enum('Read-Only') NOT NULL DEFAULT 'Read-Only',
  `review_Status` enum('pending','approved') NOT NULL DEFAULT 'pending',
  `reviewed_By` int DEFAULT NULL,
  `reviewed_At` datetime(6) DEFAULT NULL,
  `source_Reference` varchar(1000) DEFAULT NULL,
  PRIMARY KEY (`review_ID`),
  UNIQUE KEY `previous_ID` (`previous_ID`),
  KEY `stat_Member_ID` (`stat_Member_ID`),
  KEY `reviewed_By` (`reviewed_By`),
  CONSTRAINT `nb_statisticsaccess_ibfk_1` FOREIGN KEY (`stat_Member_ID`) REFERENCES `Stat_Dept_Member` (`stat_Member_ID`),
  CONSTRAINT `nb_statisticsaccess_ibfk_2` FOREIGN KEY (`previous_ID`) REFERENCES `NB_StatisticsAccess` (`review_ID`),
  CONSTRAINT `nb_statisticsaccess_ibfk_3` FOREIGN KEY (`reviewed_By`) REFERENCES `Admin` (`admin_ID`),
  CONSTRAINT `nb_statisticsaccess_chk_1` CHECK (((`review_Status` <> _utf8mb4'approved') or ((`employment_Status` = _utf8mb4'Full-Time') and (`reviewed_By` is not null) and (`reviewed_At` is not null) and (`source_Reference` is not null) and (char_length(trim(`source_Reference`)) > 0))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_StatisticsAccountChange` (
  `change_ID` char(32) NOT NULL,
  `stat_Member_ID` int NOT NULL,
  `operation` enum('address','password') NOT NULL,
  `previous_ID` char(32) DEFAULT NULL,
  `before_JSON` json NOT NULL,
  `after_JSON` json NOT NULL,
  `changed_At` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`change_ID`),
  KEY `stat_Member_ID` (`stat_Member_ID`),
  KEY `previous_ID` (`previous_ID`),
  CONSTRAINT `nb_statisticsaccountchange_ibfk_1` FOREIGN KEY (`stat_Member_ID`) REFERENCES `Stat_Dept_Member` (`stat_Member_ID`),
  CONSTRAINT `nb_statisticsaccountchange_ibfk_2` FOREIGN KEY (`previous_ID`) REFERENCES `NB_StatisticsAccountChange` (`change_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_StatisticsSummary` (
  `summary_ID` char(32) NOT NULL,
  `semester_ID` int NOT NULL,
  `published_By` int NOT NULL,
  `published_At` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `policy_Hash` char(64) NOT NULL,
  `source_Hash` char(64) NOT NULL,
  `payload_Hash` char(64) NOT NULL,
  `payload_JSON` json NOT NULL,
  `reason` varchar(1000) NOT NULL,
  `request_Key` char(32) NOT NULL,
  PRIMARY KEY (`summary_ID`),
  UNIQUE KEY `semester_ID` (`semester_ID`),
  UNIQUE KEY `request_Key` (`request_Key`),
  KEY `published_By` (`published_By`),
  CONSTRAINT `nb_statisticssummary_ibfk_1` FOREIGN KEY (`semester_ID`) REFERENCES `Semester` (`semester_ID`),
  CONSTRAINT `nb_statisticssummary_ibfk_2` FOREIGN KEY (`published_By`) REFERENCES `Admin` (`admin_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_UndergraduateCoursePublication` (
  `course_ID` varchar(20) NOT NULL,
  `predecessor_ID` varchar(20) NOT NULL,
  `course_Code` varchar(20) NOT NULL,
  `catalog_Edition` varchar(20) NOT NULL,
  `effective_Semester_ID` int NOT NULL,
  `effective_Term` int NOT NULL,
  `draft_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `draft_Revision` int NOT NULL,
  `approved_By` int NOT NULL,
  `evidence_JSON` json NOT NULL,
  PRIMARY KEY (`course_ID`),
  UNIQUE KEY `edition_identity` (`course_Code`,`catalog_Edition`),
  KEY `predecessor_ID` (`predecessor_ID`),
  KEY `effective_Semester_ID` (`effective_Semester_ID`),
  KEY `draft_ID` (`draft_ID`,`draft_Revision`),
  KEY `approved_By` (`approved_By`),
  CONSTRAINT `nb_undergraduatecoursepublication_ibfk_1` FOREIGN KEY (`course_ID`) REFERENCES `NB_AcademicCourse` (`course_ID`),
  CONSTRAINT `nb_undergraduatecoursepublication_ibfk_2` FOREIGN KEY (`predecessor_ID`) REFERENCES `NB_AcademicCourse` (`course_ID`),
  CONSTRAINT `nb_undergraduatecoursepublication_ibfk_3` FOREIGN KEY (`effective_Semester_ID`) REFERENCES `Semester` (`semester_ID`),
  CONSTRAINT `nb_undergraduatecoursepublication_ibfk_4` FOREIGN KEY (`draft_ID`, `draft_Revision`) REFERENCES `NB_CourseDraftRevision` (`draft_ID`, `revision`),
  CONSTRAINT `nb_undergraduatecoursepublication_ibfk_5` FOREIGN KEY (`approved_By`) REFERENCES `Admin` (`admin_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_UndergraduateProgramCatalogBinding` (
  `binding_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `student_ID` int NOT NULL,
  `major_ID` int DEFAULT NULL,
  `minor_ID` int DEFAULT NULL,
  `package_Key` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `effective_Semester_ID` int NOT NULL,
  `effective_Term` int NOT NULL,
  `action` enum('Bind','End') NOT NULL,
  `predecessor_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `approved_By` int NOT NULL,
  `request_ID` bigint unsigned DEFAULT NULL,
  `evidence_JSON` json NOT NULL,
  PRIMARY KEY (`binding_ID`),
  UNIQUE KEY `predecessor_once` (`predecessor_ID`),
  KEY `student_ID` (`student_ID`),
  KEY `major_ID` (`major_ID`),
  KEY `minor_ID` (`minor_ID`),
  KEY `package_Key` (`package_Key`),
  KEY `effective_Semester_ID` (`effective_Semester_ID`),
  KEY `approved_By` (`approved_By`),
  KEY `request_ID` (`request_ID`),
  CONSTRAINT `nb_undergraduateprogramcatalogbinding_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `Student` (`student_ID`),
  CONSTRAINT `nb_undergraduateprogramcatalogbinding_ibfk_2` FOREIGN KEY (`major_ID`) REFERENCES `Major` (`major_ID`),
  CONSTRAINT `nb_undergraduateprogramcatalogbinding_ibfk_3` FOREIGN KEY (`minor_ID`) REFERENCES `Minor` (`minor_ID`),
  CONSTRAINT `nb_undergraduateprogramcatalogbinding_ibfk_4` FOREIGN KEY (`package_Key`) REFERENCES `NB_UndergraduateRequirementPackage` (`package_Key`),
  CONSTRAINT `nb_undergraduateprogramcatalogbinding_ibfk_5` FOREIGN KEY (`effective_Semester_ID`) REFERENCES `Semester` (`semester_ID`),
  CONSTRAINT `nb_undergraduateprogramcatalogbinding_ibfk_6` FOREIGN KEY (`predecessor_ID`) REFERENCES `NB_UndergraduateProgramCatalogBinding` (`binding_ID`),
  CONSTRAINT `nb_undergraduateprogramcatalogbinding_ibfk_7` FOREIGN KEY (`approved_By`) REFERENCES `Admin` (`admin_ID`),
  CONSTRAINT `nb_undergraduateprogramcatalogbinding_ibfk_8` FOREIGN KEY (`request_ID`) REFERENCES `NB_ProgramChangeRequest` (`request_ID`),
  CONSTRAINT `nb_undergraduateprogramcatalogbinding_chk_1` CHECK (((`major_ID` is null) <> (`minor_ID` is null)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_UndergraduateProgramPublication` (
  `publication_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `major_ID` int DEFAULT NULL,
  `minor_ID` int DEFAULT NULL,
  `catalog_Edition` varchar(20) NOT NULL,
  `effective_Semester_ID` int NOT NULL,
  `effective_Term` int NOT NULL,
  `package_Key` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `predecessor_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `draft_ID` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `draft_Revision` int NOT NULL,
  `published_By` int NOT NULL,
  `evidence_JSON` json NOT NULL,
  PRIMARY KEY (`publication_ID`),
  UNIQUE KEY `draft_once` (`draft_ID`),
  UNIQUE KEY `major_edition` (`major_ID`,`catalog_Edition`),
  UNIQUE KEY `minor_edition` (`minor_ID`,`catalog_Edition`),
  UNIQUE KEY `predecessor_once` (`predecessor_ID`),
  KEY `effective_Semester_ID` (`effective_Semester_ID`),
  KEY `package_Key` (`package_Key`),
  KEY `draft_ID` (`draft_ID`,`draft_Revision`),
  KEY `published_By` (`published_By`),
  CONSTRAINT `nb_undergraduateprogrampublication_ibfk_1` FOREIGN KEY (`major_ID`) REFERENCES `Major` (`major_ID`),
  CONSTRAINT `nb_undergraduateprogrampublication_ibfk_2` FOREIGN KEY (`minor_ID`) REFERENCES `Minor` (`minor_ID`),
  CONSTRAINT `nb_undergraduateprogrampublication_ibfk_3` FOREIGN KEY (`effective_Semester_ID`) REFERENCES `Semester` (`semester_ID`),
  CONSTRAINT `nb_undergraduateprogrampublication_ibfk_4` FOREIGN KEY (`package_Key`) REFERENCES `NB_UndergraduateRequirementPackage` (`package_Key`),
  CONSTRAINT `nb_undergraduateprogrampublication_ibfk_5` FOREIGN KEY (`predecessor_ID`) REFERENCES `NB_UndergraduateProgramPublication` (`publication_ID`),
  CONSTRAINT `nb_undergraduateprogrampublication_ibfk_6` FOREIGN KEY (`draft_ID`, `draft_Revision`) REFERENCES `NB_ProgramDraftRevision` (`draft_ID`, `revision`),
  CONSTRAINT `nb_undergraduateprogrampublication_ibfk_7` FOREIGN KEY (`published_By`) REFERENCES `Admin` (`admin_ID`),
  CONSTRAINT `nb_undergraduateprogrampublication_chk_1` CHECK (((`major_ID` is null) <> (`minor_ID` is null)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `NB_UndergraduateRequirementPackage` (
  `package_Key` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `catalog_Edition` varchar(20) NOT NULL,
  `definition_JSON` json NOT NULL,
  PRIMARY KEY (`package_Key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Office` (
  `office_ID` varchar(20) NOT NULL,
  `No_Of_Desks` int NOT NULL,
  PRIMARY KEY (`office_ID`),
  CONSTRAINT `office_ibfk_1` FOREIGN KEY (`office_ID`) REFERENCES `Room` (`room_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Part_Time_Faculty` (
  `faculty_ID` int NOT NULL,
  `no_of_Classes` int NOT NULL DEFAULT '0',
  `DOA` date NOT NULL,
  PRIMARY KEY (`faculty_ID`),
  CONSTRAINT `part_time_faculty_ibfk_1` FOREIGN KEY (`faculty_ID`) REFERENCES `Faculty` (`faculty_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Part_Time_Graduate` (
  `student_ID` int NOT NULL,
  `year` int NOT NULL,
  `credits_Earned` int NOT NULL DEFAULT '0',
  `Thesis` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`student_ID`),
  CONSTRAINT `part_time_graduate_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `Graduate_Student` (`student_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Part_Time_Undergraduate` (
  `student_ID` int NOT NULL,
  `Status` varchar(50) NOT NULL,
  `min_Credits` int NOT NULL,
  `max_Credits` int NOT NULL,
  `credits_Earned` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`student_ID`),
  CONSTRAINT `part_time_undergraduate_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `Undergraduate` (`student_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Password_Reset` (
  `request_ID` char(64) NOT NULL,
  `user_ID` int DEFAULT NULL,
  `email_Hash` char(64) NOT NULL,
  `ip_Hash` char(64) NOT NULL,
  `credential_Hash` char(64) DEFAULT NULL,
  `code_Hash` varchar(255) DEFAULT NULL,
  `grant_Hash` char(64) DEFAULT NULL,
  `attempts` int NOT NULL DEFAULT '0',
  `created_At` datetime NOT NULL,
  `expires_At` datetime NOT NULL,
  `verified_At` datetime DEFAULT NULL,
  `consumed_At` datetime DEFAULT NULL,
  PRIMARY KEY (`request_ID`),
  KEY `reset_email_created` (`email_Hash`,`created_At`),
  KEY `reset_ip_created` (`ip_Hash`,`created_At`),
  KEY `reset_user` (`user_ID`),
  CONSTRAINT `password_reset_ibfk_1` FOREIGN KEY (`user_ID`) REFERENCES `Login` (`user_ID`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Period` (
  `period_ID` int NOT NULL,
  `start_Time` time NOT NULL,
  `end_Time` time NOT NULL,
  PRIMARY KEY (`period_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Room` (
  `room_ID` varchar(20) NOT NULL,
  `Bldg_ID` varchar(8) NOT NULL,
  `room_Number` int NOT NULL,
  `room_Type` varchar(20) NOT NULL,
  PRIMARY KEY (`room_ID`),
  KEY `Bldg_ID` (`Bldg_ID`),
  CONSTRAINT `room_ibfk_1` FOREIGN KEY (`Bldg_ID`) REFERENCES `Building` (`Bldg_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Semester` (
  `semester_ID` int NOT NULL,
  `semester_Name` varchar(50) NOT NULL,
  PRIMARY KEY (`semester_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Stat_Dept_Member` (
  `stat_Member_ID` int NOT NULL,
  PRIMARY KEY (`stat_Member_ID`),
  CONSTRAINT `stat_dept_member_ibfk_1` FOREIGN KEY (`stat_Member_ID`) REFERENCES `User` (`user_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Student` (
  `student_ID` int NOT NULL,
  `major_ID` int NOT NULL,
  `student_Year` int NOT NULL,
  `student_Type` varchar(20) NOT NULL,
  PRIMARY KEY (`student_ID`),
  KEY `major_ID` (`major_ID`),
  CONSTRAINT `student_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `User` (`user_ID`),
  CONSTRAINT `student_ibfk_2` FOREIGN KEY (`major_ID`) REFERENCES `Major` (`major_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Student_History` (
  `student_ID` int NOT NULL,
  `CRN` int NOT NULL,
  `course_ID` varchar(20) NOT NULL,
  `semester_ID` int NOT NULL,
  `Grade` varchar(5) DEFAULT NULL,
  PRIMARY KEY (`student_ID`,`CRN`),
  KEY `CRN` (`CRN`),
  KEY `course_ID` (`course_ID`),
  KEY `semester_ID` (`semester_ID`),
  CONSTRAINT `student_history_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `Student` (`student_ID`),
  CONSTRAINT `student_history_ibfk_2` FOREIGN KEY (`CRN`) REFERENCES `Course_Section` (`CRN`),
  CONSTRAINT `student_history_ibfk_3` FOREIGN KEY (`course_ID`) REFERENCES `Course` (`course_ID`),
  CONSTRAINT `student_history_ibfk_4` FOREIGN KEY (`semester_ID`) REFERENCES `Semester` (`semester_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Student_Hold` (
  `hold_ID` int NOT NULL,
  `student_ID` int NOT NULL,
  `hold_Date` date NOT NULL,
  PRIMARY KEY (`student_ID`,`hold_ID`),
  KEY `hold_ID` (`hold_ID`),
  CONSTRAINT `student_hold_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `Student` (`student_ID`),
  CONSTRAINT `student_hold_ibfk_2` FOREIGN KEY (`hold_ID`) REFERENCES `Hold` (`hold_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Student_Major` (
  `student_ID` int NOT NULL,
  `major_ID` int NOT NULL,
  `date_Of_Choice` date NOT NULL,
  PRIMARY KEY (`student_ID`,`major_ID`),
  KEY `major_ID` (`major_ID`),
  CONSTRAINT `student_major_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `Student` (`student_ID`),
  CONSTRAINT `student_major_ibfk_2` FOREIGN KEY (`major_ID`) REFERENCES `Major` (`major_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Student_Minor` (
  `student_ID` int NOT NULL,
  `minor_ID` int NOT NULL,
  `date_Of_Choice` date NOT NULL,
  PRIMARY KEY (`student_ID`,`minor_ID`),
  KEY `minor_ID` (`minor_ID`),
  CONSTRAINT `student_minor_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `Student` (`student_ID`),
  CONSTRAINT `student_minor_ibfk_2` FOREIGN KEY (`minor_ID`) REFERENCES `Minor` (`minor_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Time_Slot` (
  `time_Slot_ID` int NOT NULL,
  `Time_Slot_Day` varchar(100) NOT NULL,
  `Time_Slot_Period` varchar(100) NOT NULL,
  PRIMARY KEY (`time_Slot_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Time_Slot_Day` (
  `time_Slot_ID` int NOT NULL,
  `day_ID` int NOT NULL,
  PRIMARY KEY (`time_Slot_ID`,`day_ID`),
  KEY `day_ID` (`day_ID`),
  CONSTRAINT `time_slot_day_ibfk_1` FOREIGN KEY (`time_Slot_ID`) REFERENCES `Time_Slot` (`time_Slot_ID`),
  CONSTRAINT `time_slot_day_ibfk_2` FOREIGN KEY (`day_ID`) REFERENCES `Day` (`day_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Time_Slot_Period` (
  `time_Slot_ID` int NOT NULL,
  `period_ID` int NOT NULL,
  PRIMARY KEY (`time_Slot_ID`,`period_ID`),
  KEY `period_ID` (`period_ID`),
  CONSTRAINT `time_slot_period_ibfk_1` FOREIGN KEY (`time_Slot_ID`) REFERENCES `Time_Slot` (`time_Slot_ID`),
  CONSTRAINT `time_slot_period_ibfk_2` FOREIGN KEY (`period_ID`) REFERENCES `Period` (`period_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `Undergraduate` (
  `student_ID` int NOT NULL,
  `dept_ID` int NOT NULL,
  `undergraduate_student_Type` varchar(20) NOT NULL,
  PRIMARY KEY (`student_ID`),
  KEY `dept_ID` (`dept_ID`),
  CONSTRAINT `undergraduate_ibfk_1` FOREIGN KEY (`student_ID`) REFERENCES `Student` (`student_ID`),
  CONSTRAINT `undergraduate_ibfk_2` FOREIGN KEY (`dept_ID`) REFERENCES `Department` (`dept_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `User` (
  `user_ID` int NOT NULL,
  `first_Name` varchar(50) NOT NULL,
  `middle_Name` varchar(50) DEFAULT NULL,
  `last_Name` varchar(50) NOT NULL,
  `gender` varchar(20) NOT NULL,
  `DOB` date NOT NULL,
  `street` varchar(100) NOT NULL,
  `city` varchar(50) NOT NULL,
  `state` varchar(50) NOT NULL,
  `zip_Code` varchar(10) NOT NULL,
  `user_Type` varchar(20) NOT NULL,
  PRIMARY KEY (`user_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `User_Update_Log` (
  `log_ID` bigint NOT NULL AUTO_INCREMENT,
  `user_ID` int NOT NULL,
  `admin_ID` int NOT NULL,
  `updated_At` timestamp(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `request_Note` varchar(1000) NOT NULL,
  `before_Data` json NOT NULL,
  `after_Data` json NOT NULL,
  PRIMARY KEY (`log_ID`),
  KEY `user_update_history` (`user_ID`,`log_ID`),
  KEY `admin_ID` (`admin_ID`),
  CONSTRAINT `user_update_log_ibfk_1` FOREIGN KEY (`user_ID`) REFERENCES `User` (`user_ID`),
  CONSTRAINT `user_update_log_ibfk_2` FOREIGN KEY (`admin_ID`) REFERENCES `Admin` (`admin_ID`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;


DELIMITER $$
CREATE TRIGGER `northbridge_enrollment_insert` BEFORE INSERT ON `Enrollment` FOR EACH ROW BEGIN
    DECLARE seats INT DEFAULT NULL;
    DECLARE term_id INT DEFAULT NULL;
    SELECT available_Seats, semester_ID INTO seats, term_id FROM Course_Section WHERE CRN=NEW.CRN FOR UPDATE;
    IF term_id IS NULL OR term_id<>NEW.semester_ID THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Enrollment must match the course section semester.';
    END IF;
    IF seats<=0 OR seats>10 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='This section is full or its seat count is invalid.';
    END IF;
    UPDATE Course_Section SET available_Seats=available_Seats-1 WHERE CRN=NEW.CRN;
END$$
CREATE TRIGGER `nb_cancelled_enrollment_insert` BEFORE INSERT ON `Enrollment` FOR EACH ROW BEGIN IF  EXISTS(SELECT 1 FROM NB_SectionCancellation WHERE CRN=NEW.CRN FOR SHARE) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Registration for a cancelled section is prohibited'; END IF; END$$
CREATE TRIGGER `northbridge_enrollment_update` BEFORE UPDATE ON `Enrollment` FOR EACH ROW BEGIN
    DECLARE seats INT DEFAULT NULL;
    DECLARE term_id INT DEFAULT NULL;
    DECLARE old_seats INT DEFAULT NULL;
    SELECT available_Seats, semester_ID INTO seats, term_id FROM Course_Section WHERE CRN=NEW.CRN FOR UPDATE;
    IF term_id IS NULL OR term_id<>NEW.semester_ID THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Enrollment must match the course section semester.';
    END IF;
    IF NEW.CRN<>OLD.CRN THEN
        SELECT available_Seats INTO old_seats FROM Course_Section WHERE CRN=OLD.CRN FOR UPDATE;
        IF seats<=0 OR seats>10 OR old_seats IS NULL OR old_seats<0 OR old_seats>=10 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='The target section is full or a seat count is invalid.';
        END IF;
        UPDATE Course_Section SET available_Seats=available_Seats+1 WHERE CRN=OLD.CRN;
        UPDATE Course_Section SET available_Seats=available_Seats-1 WHERE CRN=NEW.CRN;
    END IF;
END$$
CREATE TRIGGER `nb_cancelled_enrollment_update` BEFORE UPDATE ON `Enrollment` FOR EACH ROW BEGIN IF NEW.CRN <> OLD.CRN AND  EXISTS(SELECT 1 FROM NB_SectionCancellation WHERE CRN=NEW.CRN FOR SHARE) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Registration for a cancelled section is prohibited'; END IF; END$$
CREATE TRIGGER `northbridge_enrollment_delete` BEFORE DELETE ON `Enrollment` FOR EACH ROW BEGIN
    DECLARE seats INT DEFAULT NULL;
    SELECT available_Seats INTO seats FROM Course_Section WHERE CRN=OLD.CRN FOR UPDATE;
    IF seats IS NULL OR seats<0 OR seats>=10 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='The section seat count is invalid.';
    END IF;
    UPDATE Course_Section SET available_Seats=available_Seats+1 WHERE CRN=OLD.CRN;
END$$
CREATE TRIGGER `nb_account_notification_content` BEFORE UPDATE ON `NB_AccountNotification` FOR EACH ROW BEGIN
 IF NOT(NEW.notification_ID <=> OLD.notification_ID) OR NOT(NEW.request_ID <=> OLD.request_ID) OR NOT(NEW.user_ID <=> OLD.user_ID) OR NOT(NEW.kind <=> OLD.kind) OR NOT(NEW.key_ID <=> OLD.key_ID) OR NOT(NEW.sealed_Payload <=> OLD.sealed_Payload) OR NOT(NEW.payload_Hash <=> OLD.payload_Hash) OR NOT(NEW.created_At <=> OLD.created_At) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Account notification content is immutable'; END IF;
END$$
CREATE TRIGGER `nb_account_notification_delete` BEFORE DELETE ON `NB_AccountNotification` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Account notification evidence must be preserved'$$
CREATE TRIGGER `nb_account_delivery_update` BEFORE UPDATE ON `NB_AccountNotificationDelivery` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Account delivery evidence is immutable'$$
CREATE TRIGGER `nb_account_delivery_delete` BEFORE DELETE ON `NB_AccountNotificationDelivery` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Account delivery evidence is immutable'$$
CREATE TRIGGER `nb_fac_creation143_no_update` BEFORE UPDATE ON `NB_FacultyCreationReceipt` FOR EACH ROW BEGIN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Faculty creation evidence is immutable';
END$$
CREATE TRIGGER `nb_fac_creation143_no_delete` BEFORE DELETE ON `NB_FacultyCreationReceipt` FOR EACH ROW BEGIN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Faculty creation evidence is immutable';
END$$
CREATE TRIGGER `nb_grad_attempt_credit_no_update` BEFORE UPDATE ON `NB_GraduateAttemptCredit` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate attempt credit receipts are immutable'$$
CREATE TRIGGER `nb_grad_attempt_credit_no_delete` BEFORE DELETE ON `NB_GraduateAttemptCredit` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate attempt credit receipts are immutable'$$
CREATE TRIGGER `nb_grad_enrollment_credit_no_update` BEFORE UPDATE ON `NB_GraduateEnrollmentCredit` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate enrollment credits cannot be rewritten'$$
CREATE TRIGGER `nb_grad_revision_no_update` BEFORE UPDATE ON `NB_GraduateMetadataRevision` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate metadata revision evidence is immutable'$$
CREATE TRIGGER `nb_grad_revision_no_delete` BEFORE DELETE ON `NB_GraduateMetadataRevision` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate metadata revision evidence is immutable'$$
CREATE TRIGGER `nb_grad_offering141_no_update` BEFORE UPDATE ON `NB_GraduateOfferingReceipt` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate offering evidence is immutable'$$
CREATE TRIGGER `nb_grad_offering141_no_delete` BEFORE DELETE ON `NB_GraduateOfferingReceipt` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate offering evidence is immutable'$$
CREATE TRIGGER `nb_grad_original_transition_no_update` BEFORE UPDATE ON `NB_GraduateOriginalTransition` FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate original-transition receipts are immutable'; END$$
CREATE TRIGGER `nb_grad_original_transition_no_delete` BEFORE DELETE ON `NB_GraduateOriginalTransition` FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate original-transition receipts cannot be deleted'; END$$
CREATE TRIGGER `nb_grad_section_credit_no_update` BEFORE UPDATE ON `NB_GraduateSectionCredit` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate section credit receipts are immutable'$$
CREATE TRIGGER `nb_grad_section_credit_no_delete` BEFORE DELETE ON `NB_GraduateSectionCredit` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate section credit receipts are immutable'$$
CREATE TRIGGER `nb_delivery_immutable_update` BEFORE UPDATE ON `NB_NotificationDelivery` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Notification delivery evidence is immutable'$$
CREATE TRIGGER `nb_delivery_immutable_delete` BEFORE DELETE ON `NB_NotificationDelivery` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Notification delivery evidence is immutable'$$
CREATE TRIGGER `nb_notification_message_immutable` BEFORE UPDATE ON `NB_NotificationOutbox` FOR EACH ROW BEGIN
 IF NOT(NEW.notification_ID <=> OLD.notification_ID) OR NOT(NEW.cancellation_ID <=> OLD.cancellation_ID) OR NOT(NEW.student_ID <=> OLD.student_ID) OR NOT(NEW.recipient <=> OLD.recipient) OR NOT(NEW.subject <=> OLD.subject) OR NOT(NEW.body_Text <=> OLD.body_Text) OR NOT(NEW.message_Hash <=> OLD.message_Hash) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Queued notification content is immutable'; END IF;
END$$
CREATE TRIGGER `nb_notification_immutable_delete` BEFORE DELETE ON `NB_NotificationOutbox` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Queued notifications must be preserved'$$
CREATE TRIGGER `nb_cancellation_immutable_update` BEFORE UPDATE ON `NB_SectionCancellation` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Section cancellation evidence is immutable'$$
CREATE TRIGGER `nb_cancellation_immutable_delete` BEFORE DELETE ON `NB_SectionCancellation` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Section cancellation evidence is immutable'$$
CREATE TRIGGER `nb_program_binding_no_update` BEFORE UPDATE ON `NB_UndergraduateProgramCatalogBinding` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Program catalog binding evidence is append-only'$$
CREATE TRIGGER `nb_program_binding_no_delete` BEFORE DELETE ON `NB_UndergraduateProgramCatalogBinding` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Program catalog binding evidence is append-only'$$
DELIMITER ;
