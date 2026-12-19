<?php
declare(strict_types=1);
require_once __DIR__.'/section-status.php';
require_once __DIR__.'/academic-timeline.php';
require_once __DIR__.'/graduate/CreditRecording.php';
require_once __DIR__.'/academic/course-versions.php';
require_once __DIR__.'/final-grade-policy.php';
require_once __DIR__.'/account/Access.php';

final class FacultyGradesDenied extends DomainException {}

/** Exact section window verifier shared by current grade entry and historical proofs. */
final class FacultyGradingWindow
{
    public static function evaluate(array $manifest,array $section,string $term,DateTimeImmutable $now,string $database,bool $testPolicies=false,bool $isolatedGraduate135=false,bool $integratedSynthetic=false):array
    {
        $deny=static fn(string $reason)=>['allowed'=>false,'reason'=>$reason,'hash'=>null,'evidence'=>null];
        if(($manifest['timezone']??null)!=='America/New_York'||($manifest['gradeKind']??null)!=='final'||!is_array($manifest['windows']??null)||!array_is_list($manifest['windows']))return $deny('The grading calendar requires review.');
        $integratedSynthetic=$integratedSynthetic&&($database==='northbridge_ow_rebuild_2026_147'||getenv('APP_ENV')==='test'&&preg_match('/^northbridge_[a-z0-9_]+_test_[a-z0-9_]+$/D',$database)&&getenv('NORTHBRIDGE_GRADUATE_TEST_POLICIES')==='1')&&$testPolicies&&($section['course_Type']??null)==='Graduate';
        $graduate135=$isolatedGraduate135&&in_array($database,['northbridge_ow_rebuild_2026_135','northbridge_ow_rebuild_2026_136'],true)&&($section['course_Type']??null)==='Graduate'&&$testPolicies;
        if(!in_array($term,['Fall 2026','Spring 2027'],true)&&!(($graduate135||$integratedSynthetic)&&preg_match('/^(Spring|Fall) 20[0-9]{2}$/D',$term)))return $deny('Grading is unavailable for this semester.');
        $matches=array_values(array_filter($manifest['windows'],static fn($w)=>is_array($w)&&($w['semester_ID']??null)===(int)$section['semester_ID']&&($w['CRN']??null)===(int)$section['CRN']&&($w['gradeKind']??null)==='final'));
        if(count($matches)!==1)return $deny('This section has no unambiguous reviewed final grading window.');
        $w=$matches[0];$hash=$w['policyHash']??null;unset($w['policyHash']);
        if(!is_string($hash)||!hash_equals(Northbridge\Academic\CourseVersions::hash($w),$hash)||($w['course_ID']??null)!==$section['course_ID']||($w['reviewed']??false)!==true)return $deny('The section grading evidence requires review.');
        if(($w['synthetic']??false)===true&&((!in_array($database,['northbridge_ow_rebuild_2026_81','northbridge_ow_rebuild_2026_88'],true)&&!$graduate135&&!$integratedSynthetic)||!$testPolicies))return $deny('Test grading policies cannot authorize this submission.');
        $e=$w['evidence']??null;
        if(!is_array($e)||!is_string($e['reference']??null)||trim($e['reference'])===''||!is_string($e['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$e['sha256'])||!is_string($e['reviewedBy']??null)||trim($e['reviewedBy'])==='')return $deny('Reviewed examination evidence is required.');
        $zone=new DateTimeZone('America/New_York');$dates=[];
        foreach(['examEnd','opensAt','closesAt']as$key){$raw=$w[$key]??null;if(!is_string($raw)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/D',$raw))return $deny('Exact examination and grading timestamps require review.');$d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',$raw);if(!$d||$d->format('Y-m-d\TH:i:sP')!==$raw||$d->setTimezone($zone)->format('Y-m-d\TH:i:sP')!==$raw)return $deny('Grading timestamps must use the university timezone.');$dates[$key]=$d;}
        if($dates['opensAt']->getTimestamp()!==$dates['examEnd']->getTimestamp()||$dates['closesAt']->getTimestamp()-$dates['examEnd']->getTimestamp()!==172800)return $deny('The approved examination-end and 48-hour grading policy does not match.');
        if($now<$dates['opensAt'])return $deny('Final grade submission opens '.$dates['opensAt']->format('M j, Y').' at '.$dates['opensAt']->format('g:i A T').'.');
        if($now>=$dates['closesAt'])return $deny('The final grading window closed '.$dates['closesAt']->format('M j, Y').' at '.$dates['closesAt']->format('g:i A T').'.');
        return ['allowed'=>true,'reason'=>'First-time final grade submission is open.','hash'=>$hash,'evidence'=>$w];
    }
}

/** Exact135/136-only fixture bridge; never authorizes a real graduate section or grading calendar. */
final class FacultyGraduateGrading135
{
    private static function denied():array{return ['allowed'=>false,'reason'=>'Graduate grading requires separately verified academic policies.','hash'=>null,'evidence'=>null,'syntheticGraduate135'=>false];}
    /** Pure fixture contract. Actual scope must come from FixtureScope::packet(), never a form. */
    public static function evaluate(array $entry,array $section,string $term,string $database,array $program,array $course,array $source,array $students,bool $actorAllowed,?array $courseSource=null):array
    {
        $n=$database==='northbridge_ow_rebuild_2026_136'?'136':'135';$courseSource??=$source;$deny=self::denied();$hash=static fn($v)=>is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v);
        if(!in_array($database,['northbridge_ow_rebuild_2026_135','northbridge_ow_rebuild_2026_136'],true)||!$actorAllowed||($section['course_Type']??null)!=='Graduate'||($entry['version']??null)!==1||($entry['kind']??null)!=='isolated-graduate-final-window'.$n||($entry['reviewed']??null)!==true||($entry['synthetic']??null)!==true)return$deny;
        foreach(['CRN','semester_ID','faculty_ID']as$f)if(!is_int($entry[$f]??null)||$entry[$f]!==($section[$f]??null))return$deny;
        if(($entry['course_ID']??null)!==($section['course_ID']??null)||($entry['semesterName']??null)!==$term||!is_string($entry['programKey']??null)||!str_starts_with($entry['programKey'],'synthetic'.$n.':')||($program['program_Key']??null)!==$entry['programKey']
            ||!is_string($entry['sourceId']??null)||!str_starts_with($entry['sourceId'],'synthetic'.$n.':')||($program['source_ID']??null)!==$entry['sourceId']||($source['source_ID']??null)!==$entry['sourceId']||($courseSource['source_ID']??null)!==($course['source_ID']??null)
            ||($program['review_Status']??null)!=='synthetic'||($course['review_Status']??null)!=='synthetic'||($source['review_Status']??null)!=='synthetic'||($source['authority']??null)!=='synthetic'
            ||($entry['courseKey']??null)!==($course['course_Key']??null)||($course['relational_Course_ID']??null)!==$section['course_ID']||!in_array($program['degree_Level']??null,['Masters','PhD'],true)||($course['degree_Level']??null)!==$program['degree_Level'])return$deny;
        if(($course['source_ID']??null)!==$entry['sourceId']&&(($entry['courseSourceId']??null)!==$course['source_ID']||($entry['courseSourceHash']??null)!==Northbridge\Graduate\Identity::hash($courseSource)||($courseSource['authority']??null)!=='synthetic'||($courseSource['review_Status']??null)!=='synthetic'||!str_starts_with($courseSource['source_ID']??'','synthetic'.$n.':')))return$deny;
        foreach(['programVersionHash'=>$program,'courseVersionHash'=>$course,'sourceHash'=>$source]as$field=>$value)if(!$hash($entry[$field]??null)||!hash_equals($entry[$field],Northbridge\Graduate\Identity::hash($value)))return$deny;
        if(!is_array($entry['studentIds']??null)||!array_is_list($entry['studentIds'])||!$students||count(array_unique($entry['studentIds']))!==count($entry['studentIds'])||count(array_filter($entry['studentIds'],static fn($id)=>is_int($id)&&$id>0))!==count($entry['studentIds']))return$deny;
        $expected=$entry['studentIds'];sort($students,SORT_NUMERIC);sort($expected,SORT_NUMERIC);if($students!==$expected)return$deny;
        $clock=$entry['clock']??null;if(!is_string($clock)||!preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:-04:00|-05:00)$/D',$clock))return$deny;
        $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',$clock);if(!$date||$date->format(DATE_ATOM)!==$clock||$date->setTimezone(new DateTimeZone('America/New_York'))->format(DATE_ATOM)!==$clock)return$deny;
        if(!is_array($entry['window']??null))return$deny;
        $manifest=['timezone'=>'America/New_York','gradeKind'=>'final','windows'=>[$entry['window']]];$allowed=FacultyGradingWindow::evaluate($manifest,$section,$term,$date,$database,true,true);if(!$allowed['allowed'])return$deny;
        $scopeHash=Northbridge\Graduate\Identity::hash($entry);$allowed['hash']=Northbridge\Academic\CourseVersions::hash(['window'=>$allowed['hash'],'fixtureScope'=>$scopeHash]);$allowed['evidence']+=['isolatedGraduate135'=>true,'fixtureScopeHash'=>$scopeHash,'programKey'=>$entry['programKey'],'courseKey'=>$entry['courseKey']];
        return$allowed+['syntheticGraduate135'=>true,'gradingClock'=>$clock,'gradeValues'=>FacultyGrades::GRADUATE_GRADES];
    }
    public static function resolve(PDO $pdo,array $section,string $term,array $roster,string $password,bool $lock):array
    {
        $deny=self::denied();$database=$pdo->query('SELECT DATABASE()')->fetchColumn();$n=$database==='northbridge_ow_rebuild_2026_136'?'136':'135';if(!in_array($database,['northbridge_ow_rebuild_2026_135','northbridge_ow_rebuild_2026_136'],true)||getenv('NORTHBRIDGE_GRADUATE_'.$n.'_GRADING')!=='1')return$deny;
        require_once __DIR__.'/graduate/FixtureScope.php';require_once __DIR__.'/graduate/Repository.php';require_once __DIR__.'/account/Access.php';
        $packet=Northbridge\Graduate\FixtureScope::packet($pdo);$entry=$packet['gradingWindows'][(string)$section['CRN']]??null;if(!is_array($entry))return$deny;
        $actor=(int)$section['faculty_ID'];$actorAllowed=(int)($_SESSION['user_id']??0)===$actor&&($_SESSION['user_type']??null)==='Faculty'&&is_string($_SESSION['auth_version']??null)&&hash_equals($_SESSION['auth_version'],hash('sha256',$password))&&Northbridge\Account\Access::permitted($pdo,$actor,$lock);if(!$actorAllowed)return$deny;
        $share=$lock?' FOR SHARE':'';$one=static function(string$sql,array$args)use($pdo):?array{$q=$pdo->prepare($sql);$q->execute($args);return$q->fetch(PDO::FETCH_ASSOC)?:null;};
        $program=$one('SELECT * FROM NB_GraduateProgramVersion WHERE program_Key=?'.$share,[$entry['programKey']??'']);$course=$one('SELECT * FROM NB_GraduateCourseVersion WHERE course_Key=?'.$share,[$entry['courseKey']??'']);$source=$one('SELECT * FROM NB_GraduateSource WHERE source_ID=?'.$share,[$entry['sourceId']??'']);if(!$program||!$course||!$source)return$deny;
        try{Northbridge\Graduate\MetadataRevision::assertReadable($pdo,'program',$program);Northbridge\Graduate\MetadataRevision::assertReadable($pdo,'course',$course);}catch(Throwable){return$deny;}
        $termId=Northbridge\Graduate\Repository::term($term);if($termId===null||!Northbridge\Graduate\CourseVersion::applies($course,$termId)||!$one('SELECT program_Key,course_Key FROM NB_GraduateProgramCourse WHERE program_Key=? AND course_Key=?'.$share,[$program['program_Key'],$course['course_Key']]))return$deny;
        $ids=[];foreach($roster as$r){$sid=(int)$r['student_ID'];if($r['student_Type']!=='Graduate')return$deny;
            $profile=$one('SELECT student_ID,profile_JSON FROM NB_AcademicStudent WHERE student_ID=?'.$share,[$sid]);$login=$one('SELECT user_ID,user_Email FROM Login WHERE user_ID=?'.$share,[$sid]);
            if(!$profile||!$login||!Northbridge\Graduate\FixtureScope::student($pdo,$sid,$program))return$deny;
            $assignment=$one("SELECT * FROM NB_GraduateAssignment WHERE student_ID=? AND approval_Status='approved' AND effective_Term<=? ORDER BY effective_Term DESC LIMIT 1".$share,[$sid,$termId]);if(!$assignment||$assignment['program_Key']!==$program['program_Key'])return$deny;
            $context=(new Northbridge\Graduate\Repository($pdo))->context($sid,$termId);if($context['status']!=='configured'||($context['program']['program_Key']??null)!==$program['program_Key'])return$deny;$ids[]=$sid;
        }
        $courseSource=$one('SELECT * FROM NB_GraduateSource WHERE source_ID=?'.$share,[$course['source_ID']]);if(!$courseSource||!Northbridge\Graduate\FixtureScope::source($pdo,$courseSource['source_ID']))return$deny;return self::evaluate($entry,$section,$term,$database,$program,$course,$source,$ids,$actorAllowed,$courseSource);
    }
}

final class FacultyGrades
{
    public const GRADES=['A','A-','B+','B','B-','C+','C','C-','D+','D','D-','F'];
    public const GRADUATE_GRADES=['A','A-','B+','B','B-','C+','C','F'];
    public function __construct(private PDO $pdo,private int $facultyID,private ?Closure $clock=null,private ?string $authVersion=null){}
    public function now():DateTimeImmutable{return ($this->clock?($this->clock)():academic_today())->setTimezone(new DateTimeZone('America/New_York'));}
    public function view(int $crn,int $semester,bool $lock=false):array
    {
        $q=$this->pdo->prepare('SELECT cs.CRN,cs.course_ID,cs.faculty_ID,cs.semester_ID,c.course_Type FROM Course_Section cs JOIN Course c USING(course_ID) WHERE cs.CRN=? AND cs.semester_ID=? AND cs.faculty_ID=?'.($lock?' FOR UPDATE':''));$q->execute([$crn,$semester,$this->facultyID]);$section=$q->fetch();if($section&&section_cancelled($this->pdo,$crn))throw new FacultyGradesDenied('This section is inactive and cannot accept attendance or grades.');
        $q=$this->pdo->prepare("SELECT l.user_Password FROM Faculty f JOIN User u ON u.user_ID=f.faculty_ID JOIN Login l ON l.user_ID=f.faculty_ID WHERE f.faculty_ID=? AND u.user_Type='Faculty' AND l.user_Type='Faculty'".($lock?' FOR SHARE':''));$q->execute([$this->facultyID]);$password=$q->fetchColumn();
        if(!$section||!$password||($this->authVersion!==null&&!hash_equals($this->authVersion,hash('sha256',$password))))throw new FacultyGradesDenied('The selected section is not available to your Faculty account.');
        $q=$this->pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=?');$q->execute([$semester]);$term=(string)$q->fetchColumn();
        $q=$this->pdo->prepare("SELECT e.student_ID,e.semester_ID,e.Grade,s.student_Type,u.first_Name,u.middle_Name,u.last_Name,h.student_ID history_ID,r.receipt_ID
            FROM Enrollment e JOIN Student s USING(student_ID) JOIN User u ON u.user_ID=s.student_ID
            LEFT JOIN Student_History h ON h.student_ID=e.student_ID AND h.CRN=e.CRN
            LEFT JOIN NB_FacultyGradeSubmission r ON r.student_ID=e.student_ID AND r.CRN=e.CRN
            WHERE e.CRN=? AND e.semester_ID=? AND u.user_Type='Student' ORDER BY e.student_ID".($lock?' FOR SHARE':''));$q->execute([$crn,$semester]);$roster=$q->fetchAll();
        $creditRows=$this->pdo->prepare('SELECT e.student_ID,e.CRN,e.semester_ID,cs.course_ID,c.course_Credits FROM Enrollment e JOIN Course_Section cs ON cs.CRN=e.CRN JOIN Course c USING(course_ID) WHERE e.CRN=? AND e.semester_ID=?');$creditRows->execute([$crn,$semester]);$creditFacts=Northbridge\Graduate\CreditRecording::enrollments($this->pdo,$creditRows->fetchAll());
        $creditsById=[];foreach($creditFacts as$cf)$creditsById[(int)$cf['student_ID']]=$cf;foreach($roster as&$member){$credit=$creditsById[(int)$member['student_ID']]??null;if(isset($credit['credit_Receipt'])){$member['recorded_Credits']=$credit['course_Credits'];$member['credit_Receipt']=$credit['credit_Receipt'];}}unset($member);
        if(($_SESSION['user_type']??null)!=='Faculty'||(int)($_SESSION['user_id']??0)!==$this->facultyID||!is_string($_SESSION['auth_version']??null)||!hash_equals($_SESSION['auth_version'],hash('sha256',$password))||!Northbridge\Account\Access::permitted($this->pdo,$this->facultyID,$lock))throw new FacultyGradesDenied('Your Faculty authentication or account access changed. Sign in again.');
        $window=FinalGradePolicy::gate($this->pdo,$section,$term,$roster,$this->now());
        $version=hash('sha256',json_encode([$section,$term,$window['hash'],$roster],JSON_THROW_ON_ERROR));
        return compact('section','term','window','roster','version');
    }
    /** Internal failure seam only; no HTTP field supplies a clock, policy or callback. */
    public function save(int $crn,int $semester,string $version,array $grades,?Closure $afterWrite=null):void
    {
        if($this->pdo->inTransaction())throw new LogicException('Independent grading transaction required.');
        if($crn<1||$semester<1||!preg_match('/^[a-f0-9]{64}$/D',$version)||count($grades)>10)throw new FacultyGradesDenied('Invalid grading submission. Reload the roster.');
        $clean=[];foreach($grades as$id=>$grade){if(!is_string($grade)||!ctype_digit((string)$id)||(string)(int)$id!==(string)$id||strlen((string)$id)>10||(int)$id<1||(int)$id>2147483647)throw new FacultyGradesDenied('Choose an enrolled student and an allowed letter grade.');if($grade==='')continue;if(!in_array($grade,self::GRADES,true))throw new FacultyGradesDenied('Choose an allowed undergraduate letter grade.');$clean[(int)$id]=$grade;}
        if(!$clean)throw new FacultyGradesDenied('Select a grade for at least one eligible student.');ksort($clean,SORT_NUMERIC);
        $before=$this->view($crn,$semester);if(array_diff(array_keys($clean),array_column($before['roster'],'student_ID')))throw new FacultyGradesDenied('Grades can only be assigned to students currently enrolled in this section.');
        try{
            $this->pdo->beginTransaction();
            foreach($clean as$id=>$grade){$q=$this->pdo->prepare('SELECT student_ID FROM Student WHERE student_ID=? FOR UPDATE');$q->execute([$id]);if(!$q->fetchColumn())throw new FacultyGradesDenied('The enrolled roster changed. Reload before submitting.');}
            $fresh=$this->view($crn,$semester,true);
            if(!$fresh['window']['allowed'])throw new FacultyGradesDenied($fresh['window']['reason']);
            if(!hash_equals($fresh['version'],$version))throw new FacultyGradesDenied('The roster, assignment or grading policy changed. Reload before submitting.');
            $members=[];foreach($fresh['roster']as$r)$members[(int)$r['student_ID']]=$r;
            foreach($clean as$id=>$grade){$r=$members[$id]??null;$graduate=($fresh['window']['syntheticGraduate135']??false)===true||($fresh['window']['graduatePolicy']??false)===true;if($graduate&&!in_array($grade,self::GRADUATE_GRADES,true))throw new FacultyGradesDenied('Choose an allowed graduate letter grade.');if(!$r||($graduate?$r['student_Type']!=='Graduate':$r['student_Type']!=='Undergraduate'))throw new FacultyGradesDenied('This student is not eligible for this grading workflow.');if($r['Grade']!==null||$r['history_ID']!==null||$r['receipt_ID']!==null)throw new FacultyGradesDenied('A grade or history record already exists. Faculty corrections are not permitted.');}
            foreach($clean as$id=>$grade){
                $q=$this->pdo->prepare('UPDATE Enrollment SET Grade=? WHERE student_ID=? AND CRN=? AND semester_ID=? AND Grade IS NULL');$q->execute([$grade,$id,$crn,$semester]);if($q->rowCount()!==1)throw new FacultyGradesDenied('The grade changed. No grades were submitted.');if($afterWrite)$afterWrite('enrollment');
                $this->pdo->prepare('INSERT INTO Student_History(student_ID,CRN,course_ID,semester_ID,Grade) VALUES(?,?,?,?,?)')->execute([$id,$crn,$fresh['section']['course_ID'],$semester,$grade]);Northbridge\Graduate\CreditRecording::recordAttempt($this->pdo,$id,$crn);if($afterWrite)$afterWrite('history');
                $receiptID=bin2hex(random_bytes(16));$submittedAt=((($fresh['window']['syntheticGraduate135']??false)===true||($fresh['window']['syntheticOperationalGrading']??false)===true)?new DateTimeImmutable($fresh['window']['gradingClock']):$this->now())->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
                $this->pdo->prepare('INSERT INTO NB_FacultyGradeSubmission(receipt_ID,student_ID,CRN,course_ID,semester_ID,faculty_ID,Grade,submitted_At,window_Hash,evidence_JSON) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$receiptID,$id,$crn,$fresh['section']['course_ID'],$semester,$this->facultyID,$grade,$submittedAt,$fresh['window']['hash'],json_encode($fresh['window']['evidence'],JSON_THROW_ON_ERROR)]);if($afterWrite)$afterWrite('receipt');
                $this->pdo->prepare('INSERT INTO NB_FacultyGradeRelease(receipt_ID,released_At,release_Kind) VALUES(?,?,?)')->execute([$receiptID,$submittedAt,'immediate-final']);if($afterWrite)$afterWrite('release');
            }
            foreach(array_keys($clean)as$id)FinalGradePolicy::reconcile($this->pdo,$id,$fresh['section'],$fresh['term']);
            if($afterWrite)$afterWrite('academic-reconciliation');
            $closing=$this->view($crn,$semester,true);if(!$closing['window']['allowed']||$closing['window']['hash']!==$fresh['window']['hash'])throw new FacultyGradesDenied('The approved grading policy or academic evidence changed. No grades were submitted.');
            $this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw$e;}
    }
}
