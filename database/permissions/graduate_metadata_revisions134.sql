-- Replace placeholders only for a fresh approved isolated/deployment target.
-- No UPDATE/DELETE, schema privileges, global grants or protected targets.
GRANT SELECT,INSERT ON APPROVED_TARGET.NB_GraduateMetadataRevision TO 'APPROVED_RUNTIME'@'127.0.0.1';
