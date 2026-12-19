-- Student-owned declarations under Northbridge project policy 2026-11-26.
-- Preserve every prior Admin decision and immutable catalog-binding row.
ALTER TABLE NB_ProgramChangeRequest
  MODIFY status ENUM('Pending','Approved','Rejected','Applying','Applied') NOT NULL DEFAULT 'Pending',
  DROP CHECK program_change_decision,
  ADD CONSTRAINT program_change_decision CHECK (
    (status IN ('Pending','Applying') AND reviewed_By IS NULL AND reviewed_At IS NULL AND decision_Note IS NULL AND after_JSON IS NULL)
    OR (status='Approved' AND reviewed_By IS NOT NULL AND reviewed_At IS NOT NULL AND decision_Note IS NOT NULL AND after_JSON IS NOT NULL)
    OR (status='Rejected' AND reviewed_By IS NOT NULL AND reviewed_At IS NOT NULL AND decision_Note IS NOT NULL AND after_JSON IS NULL)
    OR (status='Applied' AND reviewed_By IS NULL AND reviewed_At IS NOT NULL AND decision_Note='Student self-service: 2026-11-26' AND after_JSON IS NOT NULL)
  );
ALTER TABLE NB_UndergraduateProgramCatalogBinding
  MODIFY approved_By INT NULL,
  ADD CONSTRAINT program_binding_actor165 CHECK (
    approved_By IS NOT NULL OR
    COALESCE((JSON_UNQUOTE(JSON_EXTRACT(evidence_JSON,'$.kind'))='student-self-service-program-binding'
     AND JSON_UNQUOTE(JSON_EXTRACT(evidence_JSON,'$.actorRole'))='Student'
     AND CAST(JSON_UNQUOTE(JSON_EXTRACT(evidence_JSON,'$.actorId')) AS UNSIGNED)=student_ID
     AND request_ID IS NOT NULL),FALSE)
  );
DELIMITER $$
CREATE TRIGGER nb_student_program_action_no_update BEFORE UPDATE ON NB_ProgramChangeRequest
FOR EACH ROW BEGIN
 IF OLD.status='Applied' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Student program actions are immutable'; END IF;
END$$
CREATE TRIGGER nb_student_program_action_no_delete BEFORE DELETE ON NB_ProgramChangeRequest
FOR EACH ROW BEGIN
 IF OLD.status='Applied' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Student program actions are immutable'; END IF;
END$$
DELIMITER ;
