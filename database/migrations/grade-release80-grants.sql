-- Exact isolated80 permissions, operator only. Inherit the accepted79 profile.
GRANT SELECT ON northbridge_ow_rebuild_2026_80.NB_FacultyGradeRelease TO 'nb_release80'@'127.0.0.1';
GRANT INSERT(receipt_ID,released_At,release_Kind) ON northbridge_ow_rebuild_2026_80.NB_FacultyGradeRelease TO 'nb_release80'@'127.0.0.1';
-- No release UPDATE/DELETE, release endpoint, corrections or completion permissions.
