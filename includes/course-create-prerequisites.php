<?php
declare(strict_types=1);

/** Focused ordinary Create Course form; imported/revision graphs keep their existing rules. */
function course_create_validate_prerequisites(array $rule): void
{
    if ($rule === ['type'=>'no-course-prerequisites','sourceExplicitlyStatesNone'=>true]
        || (count($rule) === 2 && ($rule['type']??null) === 'no-course-prerequisites' && ($rule['sourceExplicitlyStatesNone']??null) === true)) return;
    $rules = ($rule['type']??null) === 'and' ? ($rule['rules']??null) : [$rule];
    if (($rule['type']??null) === 'and' && (count($rule)!==2 || !is_array($rules) || !array_is_list($rules) || count($rules)<2 || count($rules)>3)) {
        throw new DomainException('Select no prerequisites, or one to three completed courses with minimum passing grades.');
    }
    foreach ($rules as $item) {
        if (!is_array($item) || ($item['type']??null)!=='course'
            || count($item)!==4 || !isset($item['courseCode'],$item['catalogVersion'])
            || !in_array($item['minimumGrade']??null,['A','A-','B+','B','B-','C+','C','C-','D+','D','D-'],true)) {
            throw new DomainException('Each prerequisite must be a completed course with a minimum passing letter grade; select up to three.');
        }
    }
}

/** Only exact references understood by the accepted CourseManagement resolver. */
function course_create_prerequisite_options(PDO $pdo): array
{
    $rows=$pdo->query("SELECT c.course_ID,c.course_Name,c.course_Type,c.dept_ID,d.dept_Name,
        JSON_UNQUOTE(JSON_EXTRACT(a.definition_JSON,'$.courseCode')) AS code,
        JSON_UNQUOTE(JSON_EXTRACT(a.definition_JSON,'$.catalogVersion')) AS catalog
        FROM NB_AcademicCourse a JOIN Course c USING(course_ID)
        JOIN Department d ON d.dept_ID=c.dept_ID ORDER BY c.course_ID")->fetchAll(PDO::FETCH_ASSOC);
    $groups=[];
    foreach($rows as $row) {
        if(!is_string($row['code']) || !is_string($row['catalog'])
            || !preg_match('/^[A-Z]{2,5}[0-9]{3,5}$/D',$row['code'])
            || !preg_match('/^20[0-9]{2}-20[0-9]{2}$/D',$row['catalog'])) continue;
        $groups[$row['course_Type'].'|'.$row['code'].'|'.$row['catalog']][]=$row;
    }
    $options=[];
    foreach($groups as $group) if(count($group)===1) $options[]=$group[0];
    return $options;
}
