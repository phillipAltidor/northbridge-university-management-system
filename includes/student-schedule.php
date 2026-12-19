<?php
require_once __DIR__.'/student-semester-schedule.php';

/** Compatibility reader for the Student dashboard; exact semester IDs remain attached. */
function student_schedule_meetings(PDO $pdo,int $studentID,string $semester,?int $semesterID=null): array
{
    if($studentID<1)return [];
    $ownTransaction=!$pdo->inTransaction();
    try{
        if($ownTransaction){$pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();}
        $reader=new StudentSemesterSchedule($pdo);$view=$reader->read($studentID,$semester,$semesterID);
        if(!$view['selectionRequired'])return StudentSemesterSchedule::calendarRows($view);
        $rows=[];foreach($view['choices']as$c){$part=$reader->read($studentID,$semester,(int)$c['semester_ID']);foreach($part['sections']as$s)$rows[]=array_replace($s,['day_Of_Week'=>null,'start_Time'=>null,'end_Time'=>null,'start_Date'=>null,'end_Date'=>null,'meeting_Review'=>true,'semester_Selection_Required'=>true]);}
        return $rows;
    }finally{if($ownTransaction&&$pdo->inTransaction())$pdo->rollBack();}
}
