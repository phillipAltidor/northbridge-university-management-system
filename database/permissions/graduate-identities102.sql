-- Review template only: substitute approved isolated schema/principal. Never run against protected baselines.
-- Retain accepted101 scoped grants; add exactly3 table SELECT and39 individual INSERT-column privileges.
GRANT SELECT, INSERT(major_ID,identity_Key,program_Code,degree_Level,track,dept_ID,source_ID,approved_By,evidence_JSON)
 ON APPROVED_TARGET.NB_GraduateProgramIdentity TO 'APPROVED_RUNTIME'@'127.0.0.1';
GRANT SELECT, INSERT(program_Key,mapping_ID,major_ID,source_ID,approved_By,evidence_JSON)
 ON APPROVED_TARGET.NB_GraduateProgramIdentityVersion TO 'APPROVED_RUNTIME'@'127.0.0.1';
GRANT SELECT, INSERT(receipt_ID,student_ID,assignment_ID,mapping_ID,actor_ID,request_Hash,evidence_JSON)
 ON APPROVED_TARGET.NB_GraduateProvisioningReceipt TO 'APPROVED_RUNTIME'@'127.0.0.1';
GRANT INSERT(student_ID,dept_ID,Program,graduate_Student_Type)
 ON APPROVED_TARGET.Graduate_Student TO 'APPROVED_RUNTIME'@'127.0.0.1';
GRANT INSERT(student_ID,year,credits_Earned,Thesis)
 ON APPROVED_TARGET.Full_Time_Graduate TO 'APPROVED_RUNTIME'@'127.0.0.1';
GRANT INSERT(student_ID,year,credits_Earned,Thesis)
 ON APPROVED_TARGET.Part_Time_Graduate TO 'APPROVED_RUNTIME'@'127.0.0.1';
GRANT INSERT(student_ID,program_Key,effective_Term,approval_Status,evidence_JSON)
 ON APPROVED_TARGET.NB_GraduateAssignment TO 'APPROVED_RUNTIME'@'127.0.0.1';
-- No source/policy/course INSERT expansion; no UPDATE/DELETE of identity/mapping/receipt or other graduate evidence.
-- No global/DDL/GRANT OPTION. Major/User/Login/Student/profile existing INSERTs reused, not expanded.
