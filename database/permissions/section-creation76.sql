-- Candidate76 only. No global privileges, metadata UPDATE/DELETE or live changes.
GRANT INSERT (CRN,course_ID,section_No,faculty_ID,time_Slot_ID,room_ID,semester_ID,available_Seats)
ON `northbridge_ow_rebuild_2026_76`.`Course_Section` TO 'nb_create76'@'127.0.0.1';
GRANT INSERT (CRN,official_CRN,source_Section,source_Term,delivery_Group,source_JSON)
ON `northbridge_ow_rebuild_2026_76`.`NB_AcademicSection` TO 'nb_create76'@'127.0.0.1';
GRANT INSERT (CRN,ordinal,day_Of_Week,start_Time,end_Time,start_Date,end_Date)
ON `northbridge_ow_rebuild_2026_76`.`NB_AcademicMeeting` TO 'nb_create76'@'127.0.0.1';
-- Permission rollback uses REVOKE INSERT with the same column lists and target only.
