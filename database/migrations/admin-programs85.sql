-- Additive authoring/publication only. Never UPDATE legacy programs or student bindings.
CREATE TABLE NB_ProgramDraft (
 draft_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 program_Kind ENUM('major','minor') NOT NULL,
 program_Name VARCHAR(100) NOT NULL,
 catalog_Edition VARCHAR(20) NOT NULL,
 revision INT NOT NULL,
 state ENUM('Draft','Published') NOT NULL DEFAULT 'Draft',
 payload_JSON JSON NOT NULL,
 UNIQUE KEY draft_identity(program_Kind,program_Name,catalog_Edition)
) ENGINE=InnoDB;
CREATE TABLE NB_ProgramDraftRevision (
 draft_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 revision INT NOT NULL,
 actor_ID INT NOT NULL,
 action ENUM('Draft','Published') NOT NULL,
 payload_JSON JSON NOT NULL,
 recorded_At TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 PRIMARY KEY(draft_ID,revision),
 FOREIGN KEY(draft_ID) REFERENCES NB_ProgramDraft(draft_ID),
 FOREIGN KEY(actor_ID) REFERENCES Admin(admin_ID)
) ENGINE=InnoDB;
CREATE TABLE NB_UndergraduateProgramPublication (
 publication_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 major_ID INT NULL,
 minor_ID INT NULL,
 catalog_Edition VARCHAR(20) NOT NULL,
 effective_Semester_ID INT NOT NULL,
 effective_Term INT NOT NULL,
 package_Key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 predecessor_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 draft_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 draft_Revision INT NOT NULL,
 published_By INT NOT NULL,
 evidence_JSON JSON NOT NULL,
 UNIQUE KEY major_edition(major_ID,catalog_Edition),
 UNIQUE KEY minor_edition(minor_ID,catalog_Edition),
 UNIQUE KEY draft_once(draft_ID),
 UNIQUE KEY predecessor_once(predecessor_ID),
 FOREIGN KEY(major_ID) REFERENCES Major(major_ID),
 FOREIGN KEY(minor_ID) REFERENCES Minor(minor_ID),
 FOREIGN KEY(effective_Semester_ID) REFERENCES Semester(semester_ID),
 FOREIGN KEY(package_Key) REFERENCES NB_UndergraduateRequirementPackage(package_Key),
 FOREIGN KEY(predecessor_ID) REFERENCES NB_UndergraduateProgramPublication(publication_ID),
 FOREIGN KEY(draft_ID,draft_Revision) REFERENCES NB_ProgramDraftRevision(draft_ID,revision),
 FOREIGN KEY(published_By) REFERENCES Admin(admin_ID),
 CHECK((major_ID IS NULL)<>(minor_ID IS NULL))
) ENGINE=InnoDB;
