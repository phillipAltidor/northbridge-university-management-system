<?php
declare(strict_types=1);
require_once __DIR__.'/academic/course-versions.php';
require_once __DIR__.'/academic-timeline.php';
require_once __DIR__.'/academic/evaluator.php';
require_once __DIR__.'/academic/grade-corrections.php';

/** Pure validation of a135/136-only display receipt against an independently resolved private scope.
 * This supplies visibility only; never an academic completion/credit/GPA authorization.
 */
function student_graduate_grade_release135_proof(array $row,int $studentID,array $section,array $gate):bool
{
    require_once __DIR__.'/faculty-grades.php';require_once __DIR__.'/graduate/Identity.php';
    if(($gate['allowed']??null)!==true||($gate['syntheticGraduate135']??null)!==true||($row['release_Kind']??null)!=='immediate-final'
        ||($row['student_Type']??null)!=='Graduate'||($row['course_Type']??null)!=='Graduate'||(int)($row['student_ID']??0)!==$studentID
        ||!is_string($row['receipt_ID']??null)||!preg_match('/^[a-f0-9]{32}$/D',$row['receipt_ID'])
        ||!in_array($row['Grade']??null,FacultyGrades::GRADUATE_GRADES,true)||($row['Grade']??null)!==($row['enrollment_Grade']??null)||($row['Grade']??null)!==($row['history_Grade']??null))return false;
    foreach(['CRN','faculty_ID','semester_ID']as$key)if(!isset($row[$key],$section[$key])||(int)$row[$key]!==$section[$key])return false;
    if(($row['course_ID']??null)!==($section['course_ID']??null)||($row['course_ID']??null)!==($row['history_Course']??null)||($row['course_ID']??null)!==($row['section_Course']??null))return false;
    foreach(['enrollment_Semester','history_Semester','section_Semester']as$key)if(!isset($row[$key])||(int)$row[$key]!==$section['semester_ID'])return false;
    $clock=$gate['gradingClock']??null;if(!is_string($clock))return false;
    try{$model=new DateTimeImmutable($clock);$dates=[];foreach(['submitted_At','released_At']as$key){$raw=$row[$key]??null;if(!is_string($raw))return false;$date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u',$raw,new DateTimeZone('UTC'));if(!$date||$date->format('Y-m-d H:i:s.u')!==$raw)return false;$dates[$key]=$date;}
        if($dates['submitted_At']->format('U.u')!==$model->format('U.u')||$dates['released_At']<$dates['submitted_At']||$dates['released_At']>$model)return false;
        $e=json_decode($row['evidence_JSON']??'',true,512,JSON_THROW_ON_ERROR);
        return is_array($e)&&is_array($gate['evidence']??null)&&is_string($row['window_Hash']??null)&&hash_equals($gate['hash'],$row['window_Hash'])
            &&Northbridge\Graduate\Identity::hash($e)===Northbridge\Graduate\Identity::hash($gate['evidence']);
    }catch(Throwable){return false;}
}
/** Resolve read proof without requiring a Faculty session or a mutable progression calculation. */
function student_graduate_grade_release135_valid(PDO $pdo,array $row,int $studentID):bool
{
    if(($row['course_Type']??null)!=='Graduate'||($row['student_Type']??null)!=='Graduate'||(int)($row['student_ID']??0)!==$studentID
        ||!in_array($pdo->query('SELECT DATABASE()')->fetchColumn(),['northbridge_ow_rebuild_2026_135','northbridge_ow_rebuild_2026_136'],true)||getenv('NORTHBRIDGE_GRADUATE_'.($pdo->query('SELECT DATABASE()')->fetchColumn()==='northbridge_ow_rebuild_2026_136'?'136':'135').'_GRADING')!=='1')return false;
    require_once __DIR__.'/faculty-grades.php';require_once __DIR__.'/graduate/FixtureScope.php';require_once __DIR__.'/graduate/Repository.php';
    try{
        $packet=Northbridge\Graduate\FixtureScope::packet($pdo);$entry=$packet['gradingWindows'][(string)($row['CRN']??'')]??null;if(!is_array($entry))return false;
        $one=static function(string$sql,array$args)use($pdo):?array{$q=$pdo->prepare($sql);$q->execute($args);return$q->fetch(PDO::FETCH_ASSOC)?:null;};
        $section=$one('SELECT cs.CRN,cs.course_ID,cs.semester_ID,cs.faculty_ID,c.course_Type,se.semester_Name FROM Course_Section cs JOIN Course c USING(course_ID) JOIN Semester se USING(semester_ID) WHERE cs.CRN=?',[$row['CRN']??0]);
        if(!$section)return false;foreach(['CRN','semester_ID','faculty_ID']as$key)$section[$key]=(int)$section[$key];$term=Northbridge\Graduate\Repository::term($section['semester_Name']);if($term===null)return false;
        $program=$one('SELECT * FROM NB_GraduateProgramVersion WHERE program_Key=?',[$entry['programKey']??'']);$course=$one('SELECT * FROM NB_GraduateCourseVersion WHERE course_Key=?',[$entry['courseKey']??'']);$source=$one('SELECT * FROM NB_GraduateSource WHERE source_ID=?',[$entry['sourceId']??'']);
        if(!$program||!$course||!$source||!Northbridge\Graduate\CourseVersion::applies($course,$term))return false;
        Northbridge\Graduate\MetadataRevision::assertReadable($pdo,'program',$program);Northbridge\Graduate\MetadataRevision::assertReadable($pdo,'course',$course);
        if(!$one('SELECT program_Key,course_Key FROM NB_GraduateProgramCourse WHERE program_Key=? AND course_Key=?',[$program['program_Key'],$course['course_Key']]))return false;
        $q=$pdo->prepare("SELECT e.student_ID,s.student_Type FROM Enrollment e JOIN Student s USING(student_ID) JOIN User u ON u.user_ID=s.student_ID WHERE e.CRN=? AND e.semester_ID=? AND u.user_Type='Student' ORDER BY e.student_ID");$q->execute([$section['CRN'],$section['semester_ID']]);$students=[];
        foreach($q->fetchAll(PDO::FETCH_ASSOC)as$member){$id=(int)$member['student_ID'];if($member['student_Type']!=='Graduate'||!Northbridge\Graduate\FixtureScope::student($pdo,$id,$program))return false;
            $assignment=$one("SELECT * FROM NB_GraduateAssignment WHERE student_ID=? AND effective_Term<=? AND approval_Status='approved' ORDER BY effective_Term DESC LIMIT 1",[$id,$term]);
            if(!$assignment||$assignment['program_Key']!==$program['program_Key']||!Northbridge\Graduate\Evidence::approved($assignment,json_decode($assignment['evidence_JSON'],true,512,JSON_THROW_ON_ERROR),$program['program_Key']))return false;$students[]=$id;
        }
        if(!in_array($studentID,$students,true))return false;
        $courseSource=$one('SELECT * FROM NB_GraduateSource WHERE source_ID=?',[$course['source_ID']]);if(!$courseSource||!Northbridge\Graduate\FixtureScope::source($pdo,$courseSource['source_ID']))return false;$gate=FacultyGraduateGrading135::evaluate($entry,$section,$section['semester_Name'],$pdo->query('SELECT DATABASE()')->fetchColumn(),$program,$course,$source,$students,true,$courseSource);
        return student_graduate_grade_release135_proof($row,$studentID,$section,$gate);
    }catch(Throwable){return false;}
}

/** Read-only display evidence. Never supplies an academic attempt or completion status. */
function student_grade_releases(PDO $pdo,int $studentID,?DateTimeImmutable $now=null):array
{
    $installed=$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='NB_FacultyGradeRelease'")->fetchColumn();
    if(!(int)$installed)return []; // Legacy readers remain compatible; no implicit release.
    $q=$pdo->prepare("SELECT r.*,g.released_At,g.release_Kind,e.Grade enrollment_Grade,e.semester_ID enrollment_Semester,
        h.Grade history_Grade,h.course_ID history_Course,h.semester_ID history_Semester,
        cs.course_ID section_Course,cs.semester_ID section_Semester,c.course_Type,s.student_Type
        FROM NB_FacultyGradeSubmission r JOIN NB_FacultyGradeRelease g USING(receipt_ID)
        JOIN Course_Section cs ON cs.CRN=r.CRN JOIN Course c ON c.course_ID=r.course_ID JOIN Student s ON s.student_ID=r.student_ID
        LEFT JOIN Enrollment e ON e.student_ID=r.student_ID AND e.CRN=r.CRN
        LEFT JOIN Student_History h ON h.student_ID=r.student_ID AND h.CRN=r.CRN
        WHERE r.student_ID=? ORDER BY r.CRN");$q->execute([$studentID]);$out=[];
    $instant=($now??academic_today())->setTimezone(new DateTimeZone('UTC'));$db=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();$states=grade_correction_states($pdo,$studentID);
    foreach($q as$r){$state=$states[(int)$r['CRN']]??null;$base=$state['baseGrade']??$r['Grade'];$valid=grade_correction_original_release($pdo,$r,$studentID,$db,$instant,$base);
        if(!$valid&&$state===null&&in_array($db,['northbridge_ow_rebuild_2026_135','northbridge_ow_rebuild_2026_136'],true))$valid=student_graduate_grade_release135_valid($pdo,$r,$studentID);
        if(!$valid&&$state===null&&$r['course_Type']==='Graduate'){
            require_once __DIR__.'/faculty-grades.php';require_once __DIR__.'/graduate/GradingAuthorization.php';
            $valid=\Northbridge\Graduate\GradingAuthorization::releaseValid($pdo,$r,$studentID,$instant);
        }
        $effective=$state['grade']??$r['Grade'];$valid=$valid&&($state===null||$state['state']==='corrected')&&$effective===$r['enrollment_Grade']&&$effective===$r['history_Grade'];
        $out[(int)$r['CRN']]=['state'=>$valid?($state?'corrected':'released'):'review-required','grade'=>$valid?$effective:null,'releasedAt'=>$valid?($state['correctedAt']??$r['released_At']):null];
    }return$out;
}
