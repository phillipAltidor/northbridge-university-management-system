<?php
declare(strict_types=1);
require_once __DIR__.'/graduate/Repository.php';
require_once __DIR__.'/student-records.php';

/** Recorded assignment facts only; this does not validate admission or authorize academic operations. */
function faculty_recorded_graduate_program(PDO $pdo,int $studentID): ?array
{
    $q=$pdo->prepare("SELECT DISTINCT p.program_Key,p.program_Name,p.degree_Level,a.effective_Term
        FROM Student s JOIN Graduate_Student g USING(student_ID)
        JOIN NB_GraduateProvisioningReceipt r ON r.student_ID=s.student_ID
        JOIN NB_GraduateAssignment a ON a.assignment_ID=r.assignment_ID AND a.student_ID=s.student_ID
        JOIN NB_GraduateProgramVersion p ON p.program_Key=a.program_Key
        JOIN NB_GraduateProgramIdentityVersion v ON v.program_Key=p.program_Key AND v.major_ID=s.major_ID AND v.mapping_ID=r.mapping_ID
        JOIN NB_GraduateProgramIdentity i ON i.major_ID=v.major_ID AND i.dept_ID=g.dept_ID
          AND i.program_Code=p.program_Code AND i.degree_Level=p.degree_Level AND i.track=p.track
        WHERE s.student_ID=? AND s.student_Type='Graduate'
          AND a.approval_Status='approved' AND a.effective_Term>0
          AND p.degree_Level=CASE g.Program WHEN 'Master\'s' THEN 'Masters' WHEN 'PhD' THEN 'PhD' ELSE '' END");
    $q->execute([$studentID]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
    return count($rows)===1?$rows[0]:null;
}

/** Load the recorded edition for display without assigning credit or evaluating completion. */
function faculty_graduate_catalog_preview(PDO $pdo,array $recorded): ?array
{
    $repo=new \Northbridge\Graduate\Repository($pdo);
    $program=$repo->program($recorded['program_Key']);
    if (!$program || $program['review_Status']!=='verified' || $program['source_Status']!=='verified'
        || !in_array($program['authority'],['northbridge','official'],true)) {
        return null;
    }
    $requirements=json_decode($program['requirements_JSON'],true,512,JSON_THROW_ON_ERROR);
    $term=(int)$recorded['effective_Term'];
    if (!is_array($requirements) || !is_array($requirements['required']??null)
        || !is_array($requirements['electives']??null)
        || !(is_int($requirements['firstTerm']??null) && $requirements['firstTerm']<=$term)) {
        return null;
    }
    \Northbridge\Graduate\Audit::evaluate($requirements,[],null);
    $courses=$repo->curriculum($recorded['program_Key']);
    $keys=$requirements['required'];
    foreach (array_merge($requirements['electives'],$requirements['researchRequirements']??[]) as $group) {
        $keys=array_merge($keys,$group['courses']);
    }
    if (!empty($requirements['capstone']['courseKey'])) {
        $keys[]=$requirements['capstone']['courseKey'];
    }
    if (!$keys) return null;
    foreach (array_unique($keys) as $key) {
        $course=$courses[$key]??null;
        if (!$course || $course['degree_Level']!==$program['degree_Level'] || $course['review_Status']!=='verified') {
            return null;
        }
    }
    return ['edition'=>$program['catalog_Version'],'requirements'=>$requirements,'courses'=>$courses];
}

/** Add display evidence to a read-only Faculty audit without changing academic decisions. */
function faculty_graduate_audit_display(PDO $pdo,int $studentID,array $audit): array
{
    if (isset($audit['readiness']['checks']['Final grade entry'])) {
        $audit['readiness']['checks']['Final grade entry']='First entry opens at the scheduled exam end for 48 hours when a grading window is configured. Faculty assignment and graduate evidence checks still apply.';
    }
    if (isset($audit['program'])) return $audit;
    try {
        $recorded=faculty_recorded_graduate_program($pdo,$studentID);
    } catch (PDOException) {
        return $audit;
    }
    if ($recorded===null) return $audit;

    $audit['readiness']['recordedProgram']=$recorded;
    $audit['readiness']['programReview']=null;
    $audit['readiness']['checks']['Program and catalog assignment']='Assignment recorded; academic policy review required';
    try {
        $catalog=faculty_graduate_catalog_preview($pdo,$recorded);
    } catch (DomainException|PDOException|JsonException) {
        return $audit;
    }
    if ($catalog===null) return $audit;

    try {
        $catalog['enrollments']=[];
        $records=student_records_transcript($pdo,$studentID);
        foreach ($records['terms'] as $term) {
            if (!in_array($term['status'],['In progress','Upcoming'],true)) continue;
            foreach ($term['rows'] as $row) {
                if ($row['record_Source']==='enrollment' && $row['course_Type']==='Graduate') $catalog['enrollments'][]=$row;
            }
        }
    } catch (DomainException|RuntimeException|JsonException) {
        unset($catalog['enrollments']);
    }
    $audit['readiness']['catalogPreview']=$catalog;
    return $audit;
}
