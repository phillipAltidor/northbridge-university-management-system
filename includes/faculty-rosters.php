<?php
declare(strict_types=1);
require_once __DIR__.'/faculty-schedule.php';
require_once __DIR__.'/graduate/Identity.php';
require_once __DIR__.'/graduate/Repository.php';

/** Current/next terms plus historical terms taught by this faculty member. */
function faculty_roster_semesters(PDO $pdo, int $facultyID): array
{
    $timeline=require __DIR__.'/../config/academic-timeline.php';
    $q=$pdo->prepare("SELECT s.semester_ID,s.semester_Name,
               EXISTS(SELECT 1 FROM Course_Section owned WHERE owned.semester_ID=s.semester_ID AND owned.faculty_ID=?".section_active_sql($pdo,'owned.').") AS has_Assigned_Sections
        FROM Semester s
        WHERE s.semester_Name IN (?,?) OR EXISTS(SELECT 1 FROM Course_Section cs WHERE cs.semester_ID=s.semester_ID AND cs.faculty_ID=?".section_active_sql($pdo,'cs.').")
        ORDER BY CAST(SUBSTRING_INDEX(s.semester_Name,' ',-1) AS UNSIGNED) DESC,
                 CASE WHEN s.semester_Name LIKE 'Fall%' THEN 1 ELSE 0 END DESC,s.semester_ID");
    $q->execute([$facultyID,$timeline['current_semester'],$timeline['next_semester'],$facultyID]);
    return $q->fetchAll();
}

/** Ownership is checked before accessing any student information. */
function faculty_section_roster(PDO $pdo, int $facultyID, int $semesterID, int $crn): ?array
{
    $q=$pdo->prepare('SELECT cs.CRN,cs.course_ID,cs.semester_ID,c.course_Credits,c.course_Type,sem.semester_Name FROM Course_Section cs JOIN Course c ON c.course_ID=cs.course_ID JOIN Semester sem ON sem.semester_ID=cs.semester_ID WHERE cs.CRN=? AND cs.semester_ID=? AND cs.faculty_ID=?');
    $q->execute([$crn,$semesterID,$facultyID]);
    $section=$q->fetch();if(!$section||section_cancelled($pdo,$crn))return null;
    $q=$pdo->prepare("SELECT s.student_ID,u.first_Name,u.middle_Name,u.last_Name,l.user_Email,
                            s.student_Type,s.student_Year,m.major_Name,
                            EXISTS(SELECT 1 FROM Student_History h WHERE h.student_ID=s.student_ID AND h.CRN=? AND h.semester_ID=?) history_Record
        FROM (SELECT student_ID FROM Enrollment WHERE CRN=? AND semester_ID=?
              UNION SELECT student_ID FROM Student_History WHERE CRN=? AND semester_ID=?) roster
        JOIN Student s ON s.student_ID=roster.student_ID
        JOIN User u ON u.user_ID=s.student_ID
        JOIN Login l ON l.user_ID=s.student_ID
        LEFT JOIN Major m ON m.major_ID=s.major_ID
        ORDER BY u.last_Name,u.first_Name,u.middle_Name,s.student_ID");
    $q->execute([$crn,$semesterID,$crn,$semesterID,$crn,$semesterID]);
    $rows=$q->fetchAll();$history=[];$enrolled=[];foreach($rows as$i=>$row){$row=array_replace($section,$row);if($row['history_Record'])$history[$i]=$row;else $enrolled[$i]=$row;}
    $history=\Northbridge\Graduate\CreditRecording::attempts($pdo,$history);$enrolled=\Northbridge\Graduate\CreditRecording::enrollments($pdo,$enrolled);foreach($history+$enrolled as$i=>$row)$rows[$i]=$row;
    foreach($rows as&$row)if($row['student_Type']==='Graduate'){try{$graduateTerm=\Northbridge\Graduate\Repository::term($section['semester_Name']);if($graduateTerm===null)throw new DomainException('The roster academic term requires review.');$identity=(new \Northbridge\Graduate\Identity($pdo))->student((int)$row['student_ID'],$graduateTerm);$row['major_Name']=$identity?$identity['program']['program_Name']:'Legacy association: '.$row['major_Name'];}catch(DomainException){$row['major_Name']='Graduate program requires review';}}unset($row);return $rows;
}
