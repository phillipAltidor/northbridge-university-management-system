-- Operator-only, exact candidate79 scope. No changes to protected users/databases.
GRANT UPDATE(Grade) ON northbridge_ow_rebuild_2026_79.Enrollment TO 'nb_grades79'@'127.0.0.1';
GRANT INSERT(student_ID,CRN,course_ID,semester_ID,Grade) ON northbridge_ow_rebuild_2026_79.Student_History TO 'nb_grades79'@'127.0.0.1';
GRANT SELECT ON northbridge_ow_rebuild_2026_79.NB_FacultyGradeSubmission TO 'nb_grades79'@'127.0.0.1';
GRANT INSERT(receipt_ID,student_ID,CRN,course_ID,semester_ID,faculty_ID,Grade,submitted_At,window_Hash,evidence_JSON) ON northbridge_ow_rebuild_2026_79.NB_FacultyGradeSubmission TO 'nb_grades79'@'127.0.0.1';
-- No receipt UPDATE/DELETE; no history UPDATE/DELETE or standing/credit/identity grants.
