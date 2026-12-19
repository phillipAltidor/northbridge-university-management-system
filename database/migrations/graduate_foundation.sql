-- Additive graduate-only metadata. No legacy records are updated or assigned.
CREATE TABLE NB_GraduateSource (
 source_ID VARCHAR(100) PRIMARY KEY,
 authority ENUM('official','northbridge','synthetic') NOT NULL,
 source_URL VARCHAR(1000) NOT NULL,
 edition VARCHAR(40) NOT NULL,
 review_Status ENUM('provisional','verified','synthetic') NOT NULL,
 evidence_JSON JSON NOT NULL
);
CREATE TABLE NB_GraduatePolicyVersion (
 policy_Key VARCHAR(160) PRIMARY KEY,
 degree_Level ENUM('Masters','PhD') NOT NULL,
 review_Status ENUM('provisional','verified','synthetic') NOT NULL,
 source_ID VARCHAR(100) NOT NULL,
 policy_JSON JSON NOT NULL,
 FOREIGN KEY (source_ID) REFERENCES NB_GraduateSource(source_ID)
);
CREATE TABLE NB_GraduateProgramVersion (
 program_Key VARCHAR(160) PRIMARY KEY,
 program_Code VARCHAR(80) NOT NULL,
 program_Name VARCHAR(200) NOT NULL,
 award ENUM('MS','MA','MAT','PhD') NOT NULL,
 degree_Level ENUM('Masters','PhD') NOT NULL,
 catalog_Version VARCHAR(40) NOT NULL,
 track VARCHAR(80) NOT NULL,
 review_Status ENUM('provisional','verified','synthetic') NOT NULL,
 source_ID VARCHAR(100) NOT NULL,
 policy_Key VARCHAR(160) NULL,
 requirements_JSON JSON NOT NULL,
 UNIQUE (program_Code,catalog_Version,track),
 CHECK ((degree_Level='Masters' AND award IN ('MS','MA','MAT')) OR (degree_Level='PhD' AND award='PhD')),
 FOREIGN KEY (source_ID) REFERENCES NB_GraduateSource(source_ID),
 FOREIGN KEY (policy_Key) REFERENCES NB_GraduatePolicyVersion(policy_Key)
);
CREATE TABLE NB_GraduateCourseVersion (
 course_Key VARCHAR(160) PRIMARY KEY,
 relational_Course_ID VARCHAR(20) NULL,
 course_Code VARCHAR(40) NOT NULL,
 title VARCHAR(200) NOT NULL,
 credits DECIMAL(6,2) NOT NULL,
 degree_Level ENUM('Masters','PhD') NOT NULL,
 catalog_Version VARCHAR(40) NOT NULL,
 first_Term INT NOT NULL,
 last_Term INT NOT NULL,
 review_Status ENUM('provisional','verified','synthetic') NOT NULL,
 source_ID VARCHAR(100) NOT NULL,
 prerequisites_JSON JSON NULL,
 corequisites_JSON JSON NULL,
 CHECK (credits>0 AND first_Term<=last_Term),
 UNIQUE (relational_Course_ID,degree_Level,catalog_Version),
 FOREIGN KEY (relational_Course_ID) REFERENCES Course(course_ID),
 FOREIGN KEY (source_ID) REFERENCES NB_GraduateSource(source_ID)
);
CREATE TABLE NB_GraduateProgramCourse (
 program_Key VARCHAR(160) NOT NULL,
 course_Key VARCHAR(160) NOT NULL,
 category ENUM('Required','Elective') NOT NULL,
 PRIMARY KEY (program_Key,course_Key),
 FOREIGN KEY (program_Key) REFERENCES NB_GraduateProgramVersion(program_Key),
 FOREIGN KEY (course_Key) REFERENCES NB_GraduateCourseVersion(course_Key)
);
CREATE TABLE NB_GraduateAssignment (
 assignment_ID BIGINT AUTO_INCREMENT PRIMARY KEY,
 student_ID INT NOT NULL,
 program_Key VARCHAR(160) NOT NULL,
 effective_Term INT NOT NULL,
 approval_Status ENUM('pending','approved') NOT NULL,
 evidence_JSON JSON NOT NULL,
 UNIQUE (student_ID,effective_Term),
 FOREIGN KEY (student_ID) REFERENCES Graduate_Student(student_ID),
 FOREIGN KEY (program_Key) REFERENCES NB_GraduateProgramVersion(program_Key)
);
CREATE TABLE NB_GraduateMilestoneEvidence (
 evidence_ID BIGINT AUTO_INCREMENT PRIMARY KEY,
 assignment_ID BIGINT NOT NULL,
 milestone_Code VARCHAR(100) NOT NULL,
 approval_Status ENUM('pending','approved','rejected') NOT NULL,
 evidence_JSON JSON NOT NULL,
 FOREIGN KEY (assignment_ID) REFERENCES NB_GraduateAssignment(assignment_ID)
);

CREATE TABLE NB_GraduateEquivalency (
 equivalency_ID BIGINT AUTO_INCREMENT PRIMARY KEY,
 assignment_ID BIGINT NOT NULL,
 source_Course_ID VARCHAR(20) NOT NULL,
 target_Course_Key VARCHAR(160) NOT NULL,
 first_Term INT NOT NULL,
 last_Term INT NOT NULL,
 applied_Credit_Limit DECIMAL(6,2) NOT NULL,
 approval_Status ENUM('pending','approved','rejected') NOT NULL,
 evidence_JSON JSON NOT NULL,
 CHECK(first_Term<=last_Term AND applied_Credit_Limit>=0),
 FOREIGN KEY(assignment_ID) REFERENCES NB_GraduateAssignment(assignment_ID),
 FOREIGN KEY(source_Course_ID) REFERENCES Course(course_ID),
 FOREIGN KEY(target_Course_Key) REFERENCES NB_GraduateCourseVersion(course_Key)
);
CREATE TABLE NB_GraduateClearance (
 clearance_ID BIGINT AUTO_INCREMENT PRIMARY KEY,
 assignment_ID BIGINT NOT NULL,
 clearance_Type ENUM('advisor','thesis','capstone','research','clinical','graduation') NOT NULL,
 approval_Status ENUM('pending','approved','rejected') NOT NULL,
 evidence_JSON JSON NOT NULL,
 FOREIGN KEY(assignment_ID) REFERENCES NB_GraduateAssignment(assignment_ID)
);
