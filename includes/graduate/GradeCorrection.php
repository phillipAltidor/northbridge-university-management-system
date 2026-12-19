<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/Progression.php';
require_once __DIR__.'/GradingAuthorization.php';
/** Graduate branch of the existing Admin correction ledger. No first-entry or milestone writer. */
final class GradeCorrection
{
    public const POLICY='NB-admin-graduate-correction-v1';
    public static function course(\PDO $pdo,int $sid,int $crn,array $row):array
    {
        $term=Repository::term($row['semester_Name']??'');if($term===null)throw new \DomainException('Exact graduate semester requires review.');
        $q=$pdo->prepare("SELECT a.*,p.degree_Level,p.policy_Key FROM NB_GraduateAssignment a JOIN NB_GraduateProgramVersion p USING(program_Key) WHERE a.student_ID=? AND a.effective_Term<=? AND a.approval_Status='approved' ORDER BY a.effective_Term DESC,assignment_ID DESC LIMIT 1");$q->execute([$sid,$term]);$a=$q->fetch();if(!$a)throw new \DomainException('Exact graduate program assignment requires review.');
        $q=$pdo->prepare('SELECT c.*,s.review_Status source_Status,s.authority FROM NB_GraduateCourseVersion c JOIN NB_GraduateProgramCourse pc USING(course_Key) JOIN NB_GraduateSource s USING(source_ID) WHERE pc.program_Key=? AND c.relational_Course_ID=?');$q->execute([$a['program_Key'],$row['course_ID']]);$matches=[];foreach($q as$c)if(CourseVersion::applies($c,$term))$matches[]=$c;
        if(count($matches)!==1)throw new \DomainException('An unambiguous exact graduate course version is required.');$c=$matches[0];
        if($c['degree_Level']!==$a['degree_Level']||$c['review_Status']!=='verified'||$c['source_Status']!=='verified'||!in_array($c['authority'],['official','northbridge'],true))throw new \DomainException('Approved graduate course and policy evidence is required.');
        MetadataRevision::assertReadable($pdo,'course',$c);$q=$pdo->prepare('SELECT course_Key FROM NB_GraduateOfferingReceipt WHERE CRN=?');$q->execute([$crn]);$offering=$q->fetchColumn();if($offering&&$offering!==$c['course_Key'])throw new \DomainException('Historical offering and graduate course versions differ.');
        return['version_Key'=>$c['course_Key'],'graduateTerm'=>$term,'assignment'=>$a,'version'=>$c];
    }
    public static function totals(array $r):array
    {
        if(($r['status']??null)!=='calculated'||!is_array($r['careerTotals']??null)||!is_array($r['degreeTotals']??null))throw new \DomainException('Approved graduate calculations require registrar review.');
        return['earnedCredits'=>(float)$r['careerTotals']['earnedCredits'],'gpa'=>$r['careerTotals']['gpa'],'gpaCredits'=>$r['careerTotals']['gpaCredits'],'creditReview'=>false,'gradeReview'=>false,'degreeGpa'=>$r['degreeTotals']['gpa'],'degreeCredits'=>$r['degreeTotals']['earnedCredits'],'standing'=>$r['standing'],'academicRequirementsComplete'=>$r['academicRequirementsComplete'],'formalClearance'=>'review-required'];
    }
    public static function evaluator(\PDO $pdo,int $sid):Progression
    {
        // Ordinary evaluation always uses the server clock. Explicit private fixture clocks never enter production.
        $clock=null;if(method_exists(FixtureScope::class,'engineering')){$scope=FixtureScope::engineering($pdo);$raw=$scope['students'][(string)$sid]['calculationClock']??null;if(is_string($raw))$clock=new \DateTimeImmutable($raw);}
        return new Progression($pdo,$clock);
    }
    public static function preview(\PDO $pdo,int $sid,int $crn,array $row):array
    {
        if($row['student_Type']!=='Graduate'||$row['course_Type']!=='Graduate')throw new \DomainException('Mixed academic-level correction is not supported.');
        $q=$pdo->prepare('SELECT * FROM Graduate_Student WHERE student_ID=?');$q->execute([$sid]);$g=$q->fetch();if(!$g||!in_array($g['Program'],["Master's",'PhD'],true)||!in_array($g['graduate_Student_Type'],['Full-Time','Part-Time'],true))throw new \DomainException('Graduate identity and enrollment subtype require review.');
        if(!array_key_exists($row['Grade']??'',ProjectPolicy::definition()['gradePoints'])||$row['course_ID']!==$row['section_Course']||(int)$row['semester_ID']!==(int)$row['section_Semester']||$row['enrollment_Semester']!==null&&((int)$row['enrollment_Semester']!==(int)$row['semester_ID']||$row['enrollment_Grade']!==$row['Grade']))throw new \DomainException('A consistent previously recorded graduate letter grade is required.');
        $phase=\academic_semester_status($row['semester_Name']);$journey=FixtureScope::engineering($pdo)!==null?FixtureScope::timeline135($pdo,$sid):null;if($journey){$physical=Repository::term($row['semester_Name']);$current=Repository::term($journey['current_semester']);$phase=$physical<$current?'Completed':($physical===$current?'In progress':'Upcoming');}if($phase==='Upcoming')throw new \DomainException('Future-semester corrections are not authorized.');$course=self::course($pdo,$sid,$crn,$row);$term=$course['graduateTerm'];
        \grade_correction_assert_integrity($pdo,$sid);$states=\grade_correction_states($pdo,$sid);$state=$states[$crn]??null;$releases=\student_grade_releases($pdo,$sid);$q=$pdo->prepare('SELECT receipt_ID FROM NB_FacultyGradeSubmission WHERE student_ID=? AND CRN=?');$q->execute([$sid,$crn]);$receipt=$q->fetchColumn()?:null;
        if(($phase!=='Completed'||$receipt!==null)&&(!in_array($releases[$crn]['state']??null,['released','corrected'],true)||($releases[$crn]['grade']??null)!==$row['Grade']))throw new \DomainException('Original final-grade release evidence requires review.');
        $evaluator=self::evaluator($pdo,$sid);$calculation=$evaluator->forStudent($sid,$term);$totals=self::totals($calculation);$projected=$evaluator->correctionProjection($sid,$term,$crn,$row['Grade'],$phase==='Completed');self::totals($projected);
        $table=$g['graduate_Student_Type']==='Full-Time'?'Full_Time_Graduate':'Part_Time_Graduate';$other=$g['graduate_Student_Type']==='Full-Time'?'Part_Time_Graduate':'Full_Time_Graduate';$q=$pdo->prepare("SELECT * FROM `$table` WHERE student_ID=?");$q->execute([$sid]);$subtype=$q->fetch();$q=$pdo->prepare("SELECT COUNT(*) FROM `$other` WHERE student_ID=?");$q->execute([$sid]);if(!$subtype||(int)$q->fetchColumn()!==0)throw new \DomainException('Exactly one graduate enrollment subtype is required.');
        $q=$pdo->prepare('SELECT * FROM Student_History WHERE student_ID=? ORDER BY CRN');$q->execute([$sid]);$histories=$q->fetchAll();$q=$pdo->prepare('SELECT e.*,s.semester_Name FROM Enrollment e JOIN Semester s USING(semester_ID) WHERE student_ID=? ORDER BY CRN');$q->execute([$sid]);$enrollments=$q->fetchAll();$transcript=\student_records_transcript($pdo,$sid);$graduate=true;$packet=compact('row','phase','course','state','receipt','totals','subtype','histories','enrollments','transcript','graduate','calculation');$version=Identity::hash($packet);$enabled=false;$authority=null;
        try{$authority=AcademicOperations::resolve($pdo,$sid,$term,'correction');$p=$authority['payload'];$section=$p['sections'][(string)$crn]??null;$enabled=($p['actorId']??null)===(int)($_SESSION['user_id']??0)&&($p['policyRevision']??null)===ProjectPolicy::VERSION&&($p['allowedGrades']??null)===array_keys(ProjectPolicy::definition()['gradePoints'])&&($section['courseId']??null)===$row['course_ID']&&($section['semesterId']??null)===(int)$row['semester_ID']&&($section['courseVersionHash']??null)===Identity::hash(array_diff_key($course['version'],array_flip(['source_Status','authority'])));}catch(\DomainException){}
        return$packet+compact('table','version','enabled','authority');
    }
    /** Independent immutable audit proof; current expiration does not erase a previously authorized correction. */
    public static function proof(\PDO $pdo,array $p,array $row):bool
    {
        try{$a=$p['correctionAuthority']??null;$v=$a['payload']??null;$approval=$a['approval']??null;$target=$pdo->query('SELECT DATABASE()')->fetchColumn();if(!is_array($v)||!is_array($approval)||($a['packetHash']??null)!==Identity::hash($v)||($approval['packetHash']??null)!==Identity::hash($v)||($approval['targetDatabase']??null)!==$target||($v['targetDatabase']??null)!==$target||($approval['status']??null)!=='approved'||($approval['revoked']??null)!==false||($v['operation']??null)!=='correction'||($v['studentId']??null)!==(int)$row['student_ID']||($v['actorId']??null)!==(int)$row['admin_ID']||($approval['actorId']??null)!==(int)$row['admin_ID']||($v['policyRevision']??null)!==ProjectPolicy::VERSION||($p['projectPolicyRevision']??null)!==ProjectPolicy::VERSION||($p['projectPolicyHash']??null)!==Identity::hash(ProjectPolicy::definition())||($p['phase']??null)==='Completed'&&($p['graduateCompletionVerified']??null)!==true)return false;
            $time=strtotime($row['corrected_At'].' UTC');if(!$time||strtotime($approval['approvedAt']??'')>$time||strtotime($approval['expiresAt']??'')<=$time)return false;BindingAuthorization::artifacts($approval);
            $scope=$v['sections'][(string)$row['CRN']]??null;if(($scope['courseId']??null)!==$row['course_ID']||($scope['semesterId']??null)!==(int)$row['semester_ID']||!in_array($row['corrected_Grade'],$v['allowedGrades']??[],true))return false;
            if(($approval['synthetic']??null)===true){$q=$pdo->prepare('SELECT first_Name FROM User WHERE user_ID=?');$q->execute([$row['student_ID']]);if(!preg_match('/^Synthetic[0-9]+$/D',(string)$q->fetchColumn())||getenv('APP_ENV')==='production')return false;}
            return true;
        }catch(\Throwable){return false;}
    }
}
