-- Candidate82 only. Retain the accepted81 role/workflow profile.
GRANT SELECT ON northbridge_ow_rebuild_2026_82.NB_AdvisorAssignmentChange TO 'nb_advisor82'@'127.0.0.1';
GRANT INSERT(change_ID,student_ID,admin_ID,operation,changed_At,before_JSON,after_JSON) ON northbridge_ow_rebuild_2026_82.NB_AdvisorAssignmentChange TO 'nb_advisor82'@'127.0.0.1';
-- No log UPDATE/DELETE or broader original-table/production privileges.
