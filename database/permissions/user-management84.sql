-- Isolated84 only; retain the complete accepted83 profile. No UPDATE security_Level.
GRANT SELECT(stat_Member_ID) ON northbridge_ow_rebuild_2026_84.Stat_Dept_Member TO 'nb_users84'@'127.0.0.1';
GRANT INSERT(admin_ID,security_Level) ON northbridge_ow_rebuild_2026_84.Admin TO 'nb_users84'@'127.0.0.1';
GRANT INSERT(student_ID,major_ID,student_Year,student_Type) ON northbridge_ow_rebuild_2026_84.Student TO 'nb_users84'@'127.0.0.1';
GRANT INSERT(student_ID,dept_ID,undergraduate_student_Type) ON northbridge_ow_rebuild_2026_84.Undergraduate TO 'nb_users84'@'127.0.0.1';
GRANT INSERT(student_ID,Status,min_Credits,max_Credits,credits_Earned) ON northbridge_ow_rebuild_2026_84.Full_Time_Undergraduate TO 'nb_users84'@'127.0.0.1';
GRANT INSERT(student_ID,Status,min_Credits,max_Credits,credits_Earned) ON northbridge_ow_rebuild_2026_84.Part_Time_Undergraduate TO 'nb_users84'@'127.0.0.1';
GRANT INSERT(student_ID,major_ID,date_Of_Choice) ON northbridge_ow_rebuild_2026_84.Student_Major TO 'nb_users84'@'127.0.0.1';
GRANT INSERT(student_ID,profile_JSON) ON northbridge_ow_rebuild_2026_84.NB_AcademicStudent TO 'nb_users84'@'127.0.0.1';
GRANT INSERT(faculty_ID,office_ID,Specialty,faculty_Rank,faculty_Type) ON northbridge_ow_rebuild_2026_84.Faculty TO 'nb_users84'@'127.0.0.1';
GRANT INSERT(faculty_ID,no_of_Classes) ON northbridge_ow_rebuild_2026_84.Full_Time_Faculty TO 'nb_users84'@'127.0.0.1';
GRANT INSERT(faculty_ID,no_of_Classes,DOA) ON northbridge_ow_rebuild_2026_84.Part_Time_Faculty TO 'nb_users84'@'127.0.0.1';
GRANT INSERT(faculty_ID,dept_ID,percent_Time,date_Of_Appointment) ON northbridge_ow_rebuild_2026_84.Faculty_Department TO 'nb_users84'@'127.0.0.1';
-- No graduate inserts, new table-wide grants, DDL, global or protected-schema grants.
