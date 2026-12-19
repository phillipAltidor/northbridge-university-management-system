<?php
declare(strict_types=1);
require_once __DIR__.'/course-versions.php';
require_once __DIR__.'/evaluator.php';
require_once dirname(__DIR__).'/academic-timeline.php';

final class GradeCorrectionReview extends DomainException {}

/** Ordinary corrections are distinct from historical synthetic fixture receipts. */
final class AdminCorrectionPolicy
{
    public const REVISION='NB-admin-UG-correction-v2';
    public static function definition():array
    {
        return ['revision'=>self::REVISION,'authority'=>'northbridge-project-owner-decision',
            'studentLevel'=>'Undergraduate','studentStatus'=>'current','grades'=>'approved-final-letter-grades',
            'required'=>['Write Admin','reason','request reference','authorization attestation','exact confirmation'],
            'futureTerms'=>false,'specialGrades'=>false,'firstEntry'=>false,'academicCompletion'=>'separate'];
    }
    public static function enabled():bool
    {
        $p=require dirname(__DIR__,2).'/config/admin-grade-corrections.php';
        $switch=getenv('NORTHBRIDGE_ADMIN_GRADE_CORRECTIONS_ENABLED');
        return ($p['enabled']??false)===true&&($p['policy']??null)===self::REVISION
            &&($p['authority']??null)==='northbridge-project-owner-decision'
            &&($switch===false||$switch==='1');
    }
    public static function proof(array $p,string $database):bool
    {
        return ($p['synthetic']??null)===false&&($p['targetDatabase']??null)===$database
            &&is_array($p['correctionPolicy']??null)&&Northbridge\Academic\CourseVersions::hash($p['correctionPolicy'])===Northbridge\Academic\CourseVersions::hash(self::definition())
            &&($p['correctionPolicyHash']??null)===Northbridge\Academic\CourseVersions::hash(self::definition());
    }
}


/** Validate original immutable Faculty evidence, even after an authorized projection correction. */
function grade_original_release_valid(array $r,string $db,DateTimeImmutable $instant,string $base):bool
{
    require_once dirname(__DIR__).'/faculty-grades.php';
    $policy=json_decode($r['evidence_JSON']??'null',true);
    if(($policy['kind']??null)==='northbridge-final-grade-entry')return FinalGradePolicy::proof($r,$db,$instant,$base);
    $valid=$r['release_Kind']==='immediate-final'&&$r['course_Type']==='Undergraduate'&&$r['student_Type']==='Undergraduate'
        &&isset(Northbridge\Academic\Transcript::POINTS[$r['Grade']])&&$r['Grade']===$base
        &&$r['course_ID']===$r['history_Course']&&$r['course_ID']===$r['section_Course']
        &&(int)$r['semester_ID']===(int)$r['enrollment_Semester']&&(int)$r['semester_ID']===(int)$r['history_Semester']&&(int)$r['semester_ID']===(int)$r['section_Semester'];
    $dates=[];foreach(['submitted_At','released_At']as$k){$v=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u',(string)$r[$k],new DateTimeZone('UTC'));if(!$v||$v->format('Y-m-d H:i:s.u')!==$r[$k])return false;$dates[$k]=$v;}
    if($dates['released_At']<$dates['submitted_At']||$dates['released_At']>$instant)return false;
    try{$e=json_decode($r['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);$valid=$valid&&is_array($e)&&Northbridge\Academic\CourseVersions::hash($e)===$r['window_Hash']&&($e['reviewed']??false)===true&&($e['gradeKind']??null)==='final'&&($e['CRN']??null)===(int)$r['CRN']&&($e['semester_ID']??null)===(int)$r['semester_ID']&&($e['course_ID']??null)===$r['course_ID'];
        if(($e['synthetic']??false)===true&&(!in_array($db,['northbridge_ow_rebuild_2026_81','northbridge_ow_rebuild_2026_88'],true)||getenv('NORTHBRIDGE_GRADE_TEST_POLICIES')!=='1'))return false;
    }catch(JsonException|TypeError){return false;}return $valid;
}
function grade_release_rows(PDO $pdo,int $sid):array
{
    $q=$pdo->prepare("SELECT r.*,g.released_At,g.release_Kind,e.Grade enrollment_Grade,e.semester_ID enrollment_Semester,h.Grade history_Grade,h.course_ID history_Course,h.semester_ID history_Semester,cs.course_ID section_Course,cs.semester_ID section_Semester,c.course_Type,s.student_Type FROM NB_FacultyGradeSubmission r JOIN NB_FacultyGradeRelease g USING(receipt_ID) JOIN Course_Section cs ON cs.CRN=r.CRN JOIN Course c ON c.course_ID=r.course_ID JOIN Student s ON s.student_ID=r.student_ID LEFT JOIN Enrollment e ON e.student_ID=r.student_ID AND e.CRN=r.CRN LEFT JOIN Student_History h ON h.student_ID=r.student_ID AND h.CRN=r.CRN WHERE r.student_ID=? ORDER BY r.CRN");$q->execute([$sid]);return$q->fetchAll();
}
/** Result map only; never an extra academic attempt. Invalid evidence cannot feed academic calculators. */
function grade_correction_states(PDO $pdo,int $sid):array
{
    $q=$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='NB_AdminGradeCorrection'");if(!(int)$q->fetchColumn())return[];
    $q=$pdo->prepare('SELECT * FROM NB_AdminGradeCorrection WHERE student_ID=? ORDER BY CRN,revision_No');$q->execute([$sid]);$groups=[];foreach($q as$r)$groups[(int)$r['CRN']][]=$r;if(!$groups)return[];
    $db=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();$now=academic_today()->setTimezone(new DateTimeZone('UTC'));$releases=[];foreach(grade_release_rows($pdo,$sid)as$r)$releases[(int)$r['CRN']]=$r;$out=[];
    foreach($groups as$crn=>$chain){$valid=true;$prev=null;$hash=null;$grade=null;$receipt=$chain[0]['receipt_ID'];$base=$chain[0]['original_Grade'];$lastDate=null;$version=(new Northbridge\Academic\CourseVersions($pdo))->section($crn);
        $q=$pdo->prepare('SELECT h.*,e.Grade enrollment_Grade,e.semester_ID enrollment_Semester,cs.course_ID section_Course,cs.semester_ID section_Semester,s.student_Type,c.course_Type,se.semester_Name FROM Student_History h JOIN Student s USING(student_ID) JOIN Course_Section cs USING(CRN) JOIN Course c ON c.course_ID=h.course_ID JOIN Semester se ON se.semester_ID=h.semester_ID LEFT JOIN Enrollment e ON e.student_ID=h.student_ID AND e.CRN=h.CRN WHERE h.student_ID=? AND h.CRN=?');$q->execute([$sid,$crn]);$projection=$q->fetch();
        $graduate=($projection['student_Type']??null)==='Graduate'&&($projection['course_Type']??null)==='Graduate';$versionKey=$version['course']['version_Key']??null;if($graduate){require_once dirname(__DIR__).'/graduate/GradeCorrection.php';try{$versionKey=\Northbridge\Graduate\GradeCorrection::course($pdo,$sid,$crn,$projection)['version_Key'];}catch(Throwable){$valid=false;}}
        foreach($chain as$i=>$r){try{$p=json_decode($r['payload_JSON'],true,512,JSON_THROW_ON_ERROR);$valid=$valid&&Northbridge\Academic\CourseVersions::hash($p)===$r['payload_Hash']&&($p['previousHash']??null)===$hash&&($p['authorized']??null)===true&&($p['actorSecurity']??null)==='Write'&&is_string($p['beforeDigest']??null)&&preg_match('/^[a-f0-9]{64}$/D',$p['beforeDigest'])===1&&($p['policy']??null)===($graduate?\Northbridge\Graduate\GradeCorrection::POLICY:(($p['synthetic']??null)===false?AdminCorrectionPolicy::REVISION:'NB-admin-UG-correction-v1'))&&($p['versionKey']??null)===$versionKey&&is_string($p['reason']??null)&&trim($p['reason'])!==''&&is_string($p['evidence']??null)&&trim($p['evidence'])!=='';
            foreach(['correction_ID','student_ID','CRN','course_ID','semester_ID','admin_ID','manual_Case','revision_No','previous_ID','receipt_ID','original_Grade','corrected_Grade','corrected_At','request_Key']as$k)$valid=$valid&&array_key_exists($k,$p)&&(string)($p[$k]??'')===(string)($r[$k]??'');
            if($graduate){$valid=$valid&&\Northbridge\Graduate\GradeCorrection::proof($pdo,$p,$r);}else{require_once dirname(__DIR__).'/graduate/FixtureScope.php';$isolated147=\Northbridge\Graduate\FixtureScope::undergraduateCorrection147($pdo,$sid,$crn);if(($p['synthetic']??null)===false){$valid=$valid&&AdminCorrectionPolicy::proof($p,$db);}elseif(($p['synthetic']??null)!==true||!($db==='northbridge_ow_rebuild_2026_88'&&getenv('NORTHBRIDGE_CORRECTION_TEST_POLICIES')==='1'||$isolated147))$valid=false;}
            $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u',$r['corrected_At'],new DateTimeZone('UTC'));$valid=$valid&&$date!==false&&$date->format('Y-m-d H:i:s.u')===$r['corrected_At']&&$date<=$now&&($lastDate===null||$date>=$lastDate);$lastDate=$date;
        }catch(JsonException|TypeError){$valid=false;}
        $valid=$valid&&(!$graduate||array_key_exists($r['original_Grade'],\Northbridge\Graduate\ProjectPolicy::definition()['gradePoints'])&&array_key_exists($r['corrected_Grade'],\Northbridge\Graduate\ProjectPolicy::definition()['gradePoints']));
        $valid=$valid&&(int)$r['revision_No']===$i+1&&$r['previous_ID']===$prev&&$r['receipt_ID']===$receipt&&($i===0||$r['original_Grade']===$grade)&&isset(Northbridge\Academic\Transcript::POINTS[$r['original_Grade']],Northbridge\Academic\Transcript::POINTS[$r['corrected_Grade']])&&$r['original_Grade']!==$r['corrected_Grade'];
        $valid=$valid&&$projection&&(int)$r['student_ID']===$sid&&(int)$r['CRN']===$crn&&$r['course_ID']===$projection['course_ID']&&(int)$r['semester_ID']===(int)$projection['semester_ID'];$prev=$r['correction_ID'];$hash=$r['payload_Hash'];$grade=$r['corrected_Grade'];}
        $valid=$valid&&$projection&&($graduate||$projection['student_Type']==='Undergraduate'&&$projection['course_Type']==='Undergraduate')&&$projection['course_ID']===$projection['section_Course']&&(int)$projection['semester_ID']===(int)$projection['section_Semester']&&$projection['Grade']===$grade&&($projection['enrollment_Semester']===null||((int)$projection['enrollment_Semester']===(int)$projection['semester_ID']&&$projection['enrollment_Grade']===$grade));
        if($receipt!==null){$r=$releases[$crn]??null;$valid=$valid&&$r&&$r['receipt_ID']===$receipt&&grade_correction_original_release($pdo,$r,$sid,$db,$now,$base);}elseif(isset($releases[$crn])||!$projection||($graduate?($p['phase']??null)!=='Completed'||($p['graduateCompletionVerified']??null)!==true:academic_semester_status($projection['semester_Name'])!=='Completed'))$valid=false;
        $out[$crn]=['state'=>$valid?'corrected':'review-required','grade'=>$valid?$grade:null,'baseGrade'=>$base,'receipt'=>$receipt,'head'=>$prev,'hash'=>$hash,'revision'=>count($chain),'correctedAt'=>end($chain)['corrected_At'],'eligibilityReview'=>!empty($p['downstreamReview'])];
    }return$out;
}
function grade_correction_assert_integrity(PDO $pdo,int $sid):void
{
    foreach(grade_correction_states($pdo,$sid)as$s)if($s['state']==='review-required')throw new GradeCorrectionReview('Grade correction evidence requires registrar review. Academic eligibility cannot be confirmed.');
}

/** Restore the original approved academic snapshot for source checks, never for displayed grades. */
function grade_correction_base_facts(PDO $pdo,int $sid,array $facts):array
{
    $states=grade_correction_states($pdo,$sid);foreach($states as$state)if($state['state']!=='corrected')throw new GradeCorrectionReview('Invalid correction chain cannot establish academic facts.');
    foreach($facts['history']as&$h){$state=$states[(int)$h['CRN']]??null;if($state)$h['Grade']=$state['baseGrade'];}unset($h);return$facts;
}
function grade_correction_original_release(PDO $pdo,array $r,int $sid,string $db,DateTimeImmutable $now,string $base):bool
{
    if(($r['student_Type']??null)!=='Graduate')return grade_original_release_valid($r,$db,$now,$base);
    require_once dirname(__DIR__).'/faculty-grades.php';
    require_once dirname(__DIR__).'/graduate/GradingAuthorization.php';
    $r['history_Grade']=$base;$r['enrollment_Grade']=$base;
    return \Northbridge\Graduate\GradingAuthorization::releaseValid($pdo,$r,$sid,$now);
}
