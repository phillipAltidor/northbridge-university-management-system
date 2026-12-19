-- Additive Statistics access review, immutable account evidence and Admin-provided reports.
CREATE TABLE NB_StatisticsAccess (
 review_ID CHAR(32) PRIMARY KEY,
 stat_Member_ID INT NOT NULL,
 previous_ID CHAR(32) NULL UNIQUE,
 employment_Status ENUM('Unverified','Full-Time','Part-Time') NOT NULL DEFAULT 'Unverified',
 security_Level ENUM('Read-Only') NOT NULL DEFAULT 'Read-Only',
 review_Status ENUM('pending','approved') NOT NULL DEFAULT 'pending',
 reviewed_By INT NULL,
 reviewed_At DATETIME(6) NULL,
 source_Reference VARCHAR(1000) NULL,
 FOREIGN KEY(stat_Member_ID) REFERENCES Stat_Dept_Member(stat_Member_ID),
 FOREIGN KEY(previous_ID) REFERENCES NB_StatisticsAccess(review_ID),
 FOREIGN KEY(reviewed_By) REFERENCES Admin(admin_ID),
 CHECK(review_Status<>'approved' OR (employment_Status='Full-Time' AND reviewed_By IS NOT NULL AND reviewed_At IS NOT NULL AND source_Reference IS NOT NULL AND CHAR_LENGTH(TRIM(source_Reference))>0))
);
CREATE TABLE NB_StatisticsAccountChange (
 change_ID CHAR(32) PRIMARY KEY,
 stat_Member_ID INT NOT NULL,
 operation ENUM('address','password') NOT NULL,
 previous_ID CHAR(32) NULL,
 before_JSON JSON NOT NULL,
 after_JSON JSON NOT NULL,
 changed_At DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 FOREIGN KEY(stat_Member_ID) REFERENCES Stat_Dept_Member(stat_Member_ID),
 FOREIGN KEY(previous_ID) REFERENCES NB_StatisticsAccountChange(change_ID)
);
CREATE TABLE NB_StatisticsSummary (
 summary_ID CHAR(32) PRIMARY KEY,
 semester_ID INT NOT NULL UNIQUE,
 published_By INT NOT NULL,
 published_At DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 policy_Hash CHAR(64) NOT NULL,
 source_Hash CHAR(64) NOT NULL,
 payload_Hash CHAR(64) NOT NULL,
 payload_JSON JSON NOT NULL,
 reason VARCHAR(1000) NOT NULL,
 request_Key CHAR(32) NOT NULL UNIQUE,
 FOREIGN KEY(semester_ID) REFERENCES Semester(semester_ID),
 FOREIGN KEY(published_By) REFERENCES Admin(admin_ID)
);
