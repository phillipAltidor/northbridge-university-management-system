-- Operator-reviewed placeholders; never apply to a protected baseline.
-- Existing User/Login column grants are reused. No new UPDATE/DELETE/DDL/global privilege.
GRANT SELECT, INSERT (review_ID,stat_Member_ID,previous_ID,employment_Status,security_Level,review_Status,reviewed_By,reviewed_At,source_Reference) ON `__TARGET_DB__`.NB_StatisticsAccess TO '__RUNTIME_USER__'@'127.0.0.1';
GRANT SELECT, INSERT (change_ID,stat_Member_ID,operation,previous_ID,before_JSON,after_JSON) ON `__TARGET_DB__`.NB_StatisticsAccountChange TO '__RUNTIME_USER__'@'127.0.0.1';
GRANT SELECT, INSERT (summary_ID,semester_ID,published_By,policy_Hash,source_Hash,payload_Hash,payload_JSON,reason,request_Key) ON `__TARGET_DB__`.NB_StatisticsSummary TO '__RUNTIME_USER__'@'127.0.0.1';
