-- Isolated81 only; retain the verified80 runtime profile. No global grants.
GRANT UPDATE(street,city,state,zip_Code) ON northbridge_ow_rebuild_2026_81.User TO 'nb_faculty81'@'127.0.0.1';
GRANT UPDATE(user_Password) ON northbridge_ow_rebuild_2026_81.Login TO 'nb_faculty81'@'127.0.0.1';
GRANT SELECT ON northbridge_ow_rebuild_2026_81.NB_AttendanceReview TO 'nb_faculty81'@'127.0.0.1';
-- Separate scheduler account provisioned privately. No Attendance INSERT/UPDATE/DELETE.
GRANT SELECT ON northbridge_ow_rebuild_2026_81.Course_Section TO 'nb_review81'@'127.0.0.1';
GRANT SELECT ON northbridge_ow_rebuild_2026_81.Semester TO 'nb_review81'@'127.0.0.1';
GRANT SELECT ON northbridge_ow_rebuild_2026_81.Student TO 'nb_review81'@'127.0.0.1';
GRANT SELECT ON northbridge_ow_rebuild_2026_81.Enrollment TO 'nb_review81'@'127.0.0.1';
GRANT SELECT ON northbridge_ow_rebuild_2026_81.Attendance TO 'nb_review81'@'127.0.0.1';
GRANT SELECT ON northbridge_ow_rebuild_2026_81.NB_AcademicMeeting TO 'nb_review81'@'127.0.0.1';
GRANT SELECT,INSERT ON northbridge_ow_rebuild_2026_81.NB_AttendanceReview TO 'nb_review81'@'127.0.0.1';
