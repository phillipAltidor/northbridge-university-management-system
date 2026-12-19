-- REVIEW ONLY: substitute an explicitly approved isolated target and account.
-- No schema/data migration. Do not apply to live62 without deployment approval.
GRANT INSERT (`dept_ID`,`dept_Name`,`office_ID`,`Email`,`Phone_No`,`chair_ID`,`dept_Manager`) ON `{{TARGET_SCHEMA}}`.`Department` TO '{{APP_USER}}'@'127.0.0.1';
GRANT UPDATE (`dept_Name`,`office_ID`,`Email`,`Phone_No`,`chair_ID`,`dept_Manager`) ON `{{TARGET_SCHEMA}}`.`Department` TO '{{APP_USER}}'@'127.0.0.1';
GRANT INSERT (`faculty_ID`,`dept_ID`,`percent_Time`,`date_Of_Appointment`) ON `{{TARGET_SCHEMA}}`.`Faculty_Department` TO '{{APP_USER}}'@'127.0.0.1';
