-- Additive authoring only. Applied by migration operator, never runtime DDL.
CREATE TABLE NB_CourseDraft (
 draft_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 course_Code VARCHAR(20) NOT NULL,
 catalog_Version VARCHAR(20) NOT NULL,
 degree_Level ENUM('Undergraduate','Masters','PhD') NOT NULL,
 dept_ID INT NOT NULL,
 base_Course_ID VARCHAR(20) NULL,
 revision INT NOT NULL,
 state ENUM('Draft','Published') NOT NULL DEFAULT 'Draft',
 payload_JSON JSON NOT NULL,
 published_Course_ID VARCHAR(20) NULL,
 UNIQUE KEY course_identity(course_Code,catalog_Version,degree_Level),
 FOREIGN KEY (dept_ID) REFERENCES Department(dept_ID),
 FOREIGN KEY (base_Course_ID) REFERENCES Course(course_ID),
 FOREIGN KEY (published_Course_ID) REFERENCES Course(course_ID),
 CHECK(revision>0)
) ENGINE=InnoDB;
CREATE TABLE NB_CourseDraftRevision (
 draft_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 revision INT NOT NULL,
 actor_ID INT NOT NULL,
 action ENUM('Draft','Publish') NOT NULL,
 payload_JSON JSON NOT NULL,
 recorded_At TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 PRIMARY KEY(draft_ID,revision),
 FOREIGN KEY(draft_ID) REFERENCES NB_CourseDraft(draft_ID),
 FOREIGN KEY(actor_ID) REFERENCES Admin(admin_ID)
) ENGINE=InnoDB;
