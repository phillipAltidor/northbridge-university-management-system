<?php
declare(strict_types=1);
/** Owner-approved Northbridge project rule, not an external catalog policy. */
function student_program_self_service_policy(): array
{
    return ['revision'=>'student-self-service-2026-11-26','mode'=>'student-self-service','level'=>'Undergraduate',
        'approvalRequired'=>false,'preserveAdvisors'=>true,'preserveHistoricalCatalogs'=>true];
}
