-- Append-only display release; no existing submission/history backfill or changes.
CREATE TABLE NB_FacultyGradeRelease (
 receipt_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 released_At DATETIME(6) NOT NULL COMMENT 'UTC instant of explicit display release',
 release_Kind ENUM('immediate-final') NOT NULL,
 FOREIGN KEY(receipt_ID) REFERENCES NB_FacultyGradeSubmission(receipt_ID)
) ENGINE=InnoDB;
