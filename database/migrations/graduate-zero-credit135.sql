-- Required by explicitly designed/documented zero-credit graduate requirements.
-- No course identity, credit value or historical row is changed.
-- Apply to a separately approved fresh target before the matching publisher.
ALTER TABLE NB_GraduateCourseVersion
  DROP CHECK nb_graduatecourseversion_chk_1,
  ADD CONSTRAINT nb_grad_course_credit_nonnegative
    CHECK (credits >= 0 AND first_Term > 0 AND (last_Term IS NULL OR first_Term <= last_Term));
-- Reversal requires quiescence and an independently verified absence of every
-- zero-credit version and dependent receipt. Never rewrite zero to a positive
-- value, erase populated academic evidence, or restore a stale database.
