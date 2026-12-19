-- Applied only to isolated candidate74. This is not live-deployment approval.
-- Existing Attendance SELECT is retained; no UPDATE or DELETE is authorized.
GRANT INSERT (student_ID, CRN, course_ID, attendance_Date, Present_Absent)
ON `northbridge_ow_rebuild_2026_74`.`Attendance` TO 'nb_att74'@'127.0.0.1';
-- Candidate permission rollback, if required:
-- REVOKE INSERT (student_ID, CRN, course_ID, attendance_Date, Present_Absent)
-- ON `northbridge_ow_rebuild_2026_74`.`Attendance` FROM 'nb_att74'@'127.0.0.1';
