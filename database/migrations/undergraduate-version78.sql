-- Additive only; no original course, section, attempt or declaration changes.
CREATE TABLE NB_UndergraduateCoursePublication (
 course_ID VARCHAR(20) PRIMARY KEY,
 predecessor_ID VARCHAR(20) NOT NULL,
 course_Code VARCHAR(20) NOT NULL,
 catalog_Edition VARCHAR(20) NOT NULL,
 effective_Semester_ID INT NOT NULL,
 effective_Term INT NOT NULL,
 draft_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 draft_Revision INT NOT NULL,
 approved_By INT NOT NULL,
 evidence_JSON JSON NOT NULL,
 UNIQUE KEY edition_identity(course_Code,catalog_Edition),
 FOREIGN KEY(course_ID) REFERENCES NB_AcademicCourse(course_ID),
 FOREIGN KEY(predecessor_ID) REFERENCES NB_AcademicCourse(course_ID),
 FOREIGN KEY(effective_Semester_ID) REFERENCES Semester(semester_ID),
 FOREIGN KEY(draft_ID,draft_Revision) REFERENCES NB_CourseDraftRevision(draft_ID,revision),
 FOREIGN KEY(approved_By) REFERENCES Admin(admin_ID)
) ENGINE=InnoDB;
CREATE TABLE NB_UndergraduateRequirementPackage (
 package_Key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 catalog_Edition VARCHAR(20) NOT NULL,
 definition_JSON JSON NOT NULL
) ENGINE=InnoDB;
CREATE TABLE NB_UndergraduateProgramCatalogBinding (
 binding_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 student_ID INT NOT NULL,
 major_ID INT NULL,
 minor_ID INT NULL,
 package_Key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 effective_Semester_ID INT NOT NULL,
 effective_Term INT NOT NULL,
 action ENUM('Bind','End') NOT NULL,
 predecessor_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 approved_By INT NOT NULL,
 request_ID BIGINT UNSIGNED NULL,
 evidence_JSON JSON NOT NULL,
 UNIQUE KEY predecessor_once(predecessor_ID),
 FOREIGN KEY(student_ID) REFERENCES Student(student_ID),
 FOREIGN KEY(major_ID) REFERENCES Major(major_ID),
 FOREIGN KEY(minor_ID) REFERENCES Minor(minor_ID),
 FOREIGN KEY(package_Key) REFERENCES NB_UndergraduateRequirementPackage(package_Key),
 FOREIGN KEY(effective_Semester_ID) REFERENCES Semester(semester_ID),
 FOREIGN KEY(predecessor_ID) REFERENCES NB_UndergraduateProgramCatalogBinding(binding_ID),
 FOREIGN KEY(approved_By) REFERENCES Admin(admin_ID),
 FOREIGN KEY(request_ID) REFERENCES NB_ProgramChangeRequest(request_ID),
 CHECK((major_ID IS NULL)<>(minor_ID IS NULL))
) ENGINE=InnoDB;
