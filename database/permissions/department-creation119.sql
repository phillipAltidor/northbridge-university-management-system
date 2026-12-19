-- Review template: replace placeholders with the approved isolated target and runtime only.
GRANT SELECT, INSERT(receipt_ID,dept_ID,actor_ID,request_Hash,source_SHA256,before_Hash,after_Hash,evidence_JSON)
 ON APPROVED_TARGET.NB_DepartmentCreationReceipt TO 'APPROVED_RUNTIME'@'127.0.0.1';
-- No UPDATE/DELETE, global privileges, DDL or GRANT OPTION for the runtime.
