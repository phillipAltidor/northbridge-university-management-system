-- Isolated 134 engineering only. No old version column or row is changed.
-- Apply before updated publisher/readers; all existing composite groups must be unique.
-- Do not reverse after receipts exist. A populated chain requires forward recovery.
CREATE TABLE NB_GraduateMetadataRevision (
 revision_ID CHAR(32) PRIMARY KEY,
 object_Type ENUM('program','course') NOT NULL,
 program_Key VARCHAR(160) NULL,
 course_Key VARCHAR(160) NULL,
 predecessor_Program_Key VARCHAR(160) NULL,
 predecessor_Course_Key VARCHAR(160) NULL,
 group_Hash CHAR(64) NOT NULL,
 revision_Ordinal INT NOT NULL,
 predecessor_Hash CHAR(64) NOT NULL,
 definition_Hash CHAR(64) NOT NULL,
 effective_First_Term INT NOT NULL,
 effective_Last_Term INT NULL,
 source_ID VARCHAR(100) NOT NULL,
 publication_Hash CHAR(64) NOT NULL,
 approved_By INT NOT NULL,
 evidence_JSON JSON NOT NULL,
 UNIQUE KEY graduate_program_revision (program_Key),
 UNIQUE KEY graduate_course_revision (course_Key),
 UNIQUE KEY graduate_revision_ordinal (object_Type,group_Hash,revision_Ordinal),
 CHECK (revision_Ordinal>=2 AND effective_First_Term>0 AND (effective_Last_Term IS NULL OR effective_Last_Term>=effective_First_Term)),
 CHECK ((object_Type='program' AND program_Key IS NOT NULL AND predecessor_Program_Key IS NOT NULL AND course_Key IS NULL AND predecessor_Course_Key IS NULL)
     OR (object_Type='course' AND course_Key IS NOT NULL AND predecessor_Course_Key IS NOT NULL AND program_Key IS NULL AND predecessor_Program_Key IS NULL)),
 FOREIGN KEY (program_Key) REFERENCES NB_GraduateProgramVersion(program_Key),
 FOREIGN KEY (course_Key) REFERENCES NB_GraduateCourseVersion(course_Key),
 FOREIGN KEY (predecessor_Program_Key) REFERENCES NB_GraduateProgramVersion(program_Key),
 FOREIGN KEY (predecessor_Course_Key) REFERENCES NB_GraduateCourseVersion(course_Key),
 FOREIGN KEY (source_ID) REFERENCES NB_GraduateSource(source_ID),
 FOREIGN KEY (approved_By) REFERENCES Admin(admin_ID)
) ENGINE=InnoDB;
CREATE TRIGGER nb_grad_revision_no_update BEFORE UPDATE ON NB_GraduateMetadataRevision FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate metadata revision evidence is immutable';
CREATE TRIGGER nb_grad_revision_no_delete BEFORE DELETE ON NB_GraduateMetadataRevision FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Graduate metadata revision evidence is immutable';
-- Preserve the lookup prefixes needed by existing foreign keys, then remove only
-- edition-level uniqueness. Exact immutable primary keys remain unchanged.
ALTER TABLE NB_GraduateProgramVersion ADD KEY nb_grad_program_edition_lookup(program_Code,catalog_Version,track), DROP INDEX program_Code;
ALTER TABLE NB_GraduateCourseVersion ADD KEY nb_grad_course_edition_lookup(relational_Course_ID,degree_Level,catalog_Version), DROP INDEX relational_Course_ID;
