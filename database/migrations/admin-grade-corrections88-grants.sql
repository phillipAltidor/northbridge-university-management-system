-- Template only: substitute the approved isolated deployment target and account.
-- Never apply to a protected baseline. No global, DDL, delete or evidence-update grants.
GRANT SELECT, INSERT(correction_ID,student_ID,CRN,course_ID,semester_ID,admin_ID,manual_Case,revision_No,previous_ID,receipt_ID,original_Grade,corrected_Grade,corrected_At,request_Key,payload_JSON,payload_Hash) ON `CANDIDATE`.`NB_AdminGradeCorrection` TO 'RUNTIME'@'127.0.0.1';
GRANT UPDATE(Grade) ON `CANDIDATE`.`Student_History` TO 'RUNTIME'@'127.0.0.1';
GRANT UPDATE(student_Year) ON `CANDIDATE`.`Student` TO 'RUNTIME'@'127.0.0.1';
GRANT UPDATE(credits_Earned) ON `CANDIDATE`.`Full_Time_Undergraduate` TO 'RUNTIME'@'127.0.0.1';
GRANT UPDATE(credits_Earned) ON `CANDIDATE`.`Part_Time_Undergraduate` TO 'RUNTIME'@'127.0.0.1';
