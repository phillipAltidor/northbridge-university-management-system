-- Owner-approved project-only legacy course revisions; no historical record updates.
-- Apply after admin-course-authoring77.sql on the exact backed-up target.
ALTER TABLE NB_CourseDraft MODIFY degree_Level ENUM('Undergraduate','Masters','PhD','Graduate') NOT NULL;
DELIMITER $$
CREATE TRIGGER nb_course_revision_no_update BEFORE UPDATE ON NB_CourseDraftRevision FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Course revision evidence is append-only'; END$$
CREATE TRIGGER nb_course_revision_no_delete BEFORE DELETE ON NB_CourseDraftRevision FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Course revision evidence is append-only'; END$$
CREATE TRIGGER nb_course_published_draft_no_update BEFORE UPDATE ON NB_CourseDraft FOR EACH ROW
BEGIN IF OLD.state='Published' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Published course evidence is immutable'; END IF; END$$
DELIMITER ;
