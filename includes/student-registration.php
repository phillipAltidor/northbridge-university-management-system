<?php
declare(strict_types=1);
require_once __DIR__.'/schedule.php';
require_once __DIR__.'/graduate/CreditRecording.php';
require_once __DIR__.'/academic/rebuild-registrar.php';

final class StudentRegistrationDenied extends DomainException
{
    public function __construct(public readonly array $reasons){parent::__construct(implode(' ',$reasons));}
}

function student_registration_policy(): array
{
    $policy=require __DIR__.'/../config/registration-windows.php';
    if((getenv('NORTHBRIDGE_GRADUATE_135_FIXTURES')==='1'||getenv('NORTHBRIDGE_GRADUATE_136_FIXTURES')==='1'||getenv('NORTHBRIDGE_GRADUATE_1401_FIXTURES')==='1'||getenv('NORTHBRIDGE_INTEGRATED_147_FIXTURES')==='1')){
        global $pdo;
        if(isset($pdo)&&$pdo instanceof PDO){require_once __DIR__.'/graduate/FixtureScope.php';$journey=\Northbridge\Graduate\FixtureScope::studentJourney135($pdo,(int)($_SESSION['user_id']??0));
            if($journey!==null&&is_array($journey['registrationPolicy']??null))$policy=$journey['registrationPolicy'];
        }
    }
    $override=getenv('NORTHBRIDGE_REGISTRATION_FIXTURE_POLICY');
    if($override!==false&&$override!==''){
        global $pdo;
        $path=realpath($override);
        if(!in_array($pdo->query('SELECT DATABASE()')->fetchColumn(),['northbridge_ow_rebuild_2026_40','northbridge_ow_rebuild_2026_49'],true)||!$path||!str_starts_with($path,'/private/tmp/'))throw new RuntimeException('Registration fixture policy requires a designated isolated fixture database.');
        $policy=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    }
    return $policy;
}

/** Date-only deadlines include their entire New York calendar day. */
function student_registration_window(array $policy,array $student,string $term,array $meetings,?DateTimeImmutable $now=null): array
{
    if(!($policy['approved']??false)||!($policy['enabled']??false))return ['allowed'=>false,'reason'=>'Registration and drop changes are not available yet.'];
    $entry=$policy['terms'][$term]??null;
    if(!$entry)return ['allowed'=>false,'reason'=>'Registration dates for this semester have not been approved.'];
    $starts=array_filter(array_column($meetings,'start_Date'));$ends=array_filter(array_column($meetings,'end_Date'));
    if(count($starts)!==count($meetings)||count($ends)!==count($meetings)||!$starts)return ['allowed'=>false,'reason'=>'This section needs a reviewed registration calendar.'];
    $part=null;foreach($entry['parts'] as $key=>$candidate)if(min($starts)===$candidate['start']&&max($ends)===$candidate['end']){$part=$candidate+['name'=>$key];break;}
    if(!$part)return ['allowed'=>false,'reason'=>'This section has an unreviewed part-of-term calendar.'];
    $standing=$student['student_Type']==='Graduate'?'Graduate':(string)($student['registrationYear']??$student['student_Year']);
    $open=$part['opens']??$entry['starts'][$standing]??$entry['starts']['default']??null;
    if(!$open)return ['allowed'=>false,'reason'=>'Your registration opening date needs review.'];
    $zone=new DateTimeZone($policy['timezone']);$from=new DateTimeImmutable($open.' 00:00:00',$zone);$until=(new DateTimeImmutable($part['close'].' 00:00:00',$zone))->modify('+1 day');$now=($now??new DateTimeImmutable('now',$zone))->setTimezone($zone);
    $allowed=$now>=$from&&$now<$until;
    return ['allowed'=>$allowed,'reason'=>$allowed?'Registration and drop window is open.':($now<$from?'Your registration window has not opened.':'The add/drop deadline for this section has passed.'),'opens'=>$open,'closes'=>$part['close'],'part'=>$part['name'],'phase'=>$allowed?'open':($now<$from?'not-open':'closed')];
}

/** All meeting rows must be usable before any conflict check can be trusted. */
function student_registration_meetings_reviewed(array $meetings): bool
{
    if(!$meetings)return false;
    $days=['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
    foreach($meetings as $meeting){
        $weekday=array_search($meeting['day_Of_Week']??null,$days,true);
        $start=$meeting['start_Time']??'';$end=$meeting['end_Time']??'';
        if($weekday===false||!is_string($start)||!is_string($end)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/D',$start)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/D',$end)||$start>=$end)return false;
        $dates=[];
        foreach(['start_Date','end_Date'] as $key){$value=$meeting[$key]??null;if(!is_string($value))return false;$date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);if(!$date||$date->format('Y-m-d')!==$value)return false;$dates[$key]=$date;}
        if($dates['start_Date']>$dates['end_Date'])return false;
        $offset=($weekday+1-(int)$dates['start_Date']->format('N')+7)%7;
        if($dates['start_Date']->modify('+'.$offset.' days')>$dates['end_Date'])return false;
    }
    return true;
}

final class StudentRegistration
{
    private ?array $student=null;
    private ?array $context=null;
    private array $courses=[];
    private array $properties=[];
    private array $atomicCourses=[];
    private float $atomicCredits=0;
    private bool $inAtomicSwap=false;
    private ?\Northbridge\Academic\RebuildRegistrar $registrar=null;
    private ?array $isolatedTimeline=null;
    public function __construct(private PDO $pdo,private int $studentID,private array $policy,private ?DateTimeImmutable $now=null,private ?Closure $closedDropAuthorization=null)
    {
        // Exact tagged147 journeys only; no request parameter or original identity can supply a calendar.
        if($pdo->query('SELECT DATABASE()')->fetchColumn()==='northbridge_ow_rebuild_2026_147'){
            require_once __DIR__.'/graduate/IsolatedPilot.php';
            $journey=\Northbridge\Graduate\FixtureScope::studentJourney135($pdo,$studentID);
            if($journey!==null){$this->isolatedTimeline=\Northbridge\Graduate\FixtureScope::timeline135($pdo,$studentID);
                if(is_array($journey['registrationPolicy']??null))$this->policy=$journey['registrationPolicy'];
                if($this->now===null)$this->now=\Northbridge\Graduate\IsolatedPilot::clock($pdo,$studentID);
            }
        }
    }

    public function student(): ?array
    {
        if($this->student!==null)return $this->student;
        $q=$this->pdo->prepare("SELECT s.student_ID,s.student_Type,s.student_Year,CASE s.student_Type WHEN 'Undergraduate' THEN u.undergraduate_student_Type WHEN 'Graduate' THEN g.graduate_Student_Type END enrollment_Type,CASE u.undergraduate_student_Type WHEN 'Full-Time' THEN (SELECT Status FROM Full_Time_Undergraduate f WHERE f.student_ID=s.student_ID) WHEN 'Part-Time' THEN (SELECT Status FROM Part_Time_Undergraduate p WHERE p.student_ID=s.student_ID) END undergraduate_Status FROM Student s JOIN User p ON p.user_ID=s.student_ID LEFT JOIN Undergraduate u ON u.student_ID=s.student_ID LEFT JOIN Graduate_Student g ON g.student_ID=s.student_ID WHERE s.student_ID=? AND p.user_Type='Student'");$q->execute([$this->studentID]);$row=$q->fetch();
        if(!$row)return null;
        $this->student=$row;
        if($row['student_Type']==='Undergraduate'&&academic_portal_enabled($this->pdo)){
            $this->registrar??=new \Northbridge\Academic\RebuildRegistrar($this->pdo);$this->context=$this->registrar->student($this->studentID,true,forRegistration:true);
            if($this->context){
                $credits=$this->context['completedStandingCredits'];
                $this->student['registrationYear']=$credits>=88?4:($credits>=57?3:($credits>=32?2:1));
            }
        }
        return $this->student;
    }
    public function limit(): ?int{return match($this->student()['enrollment_Type']??null){'Full-Time'=>16,'Part-Time'=>8,default=>null};}
    public function semesters(): array
    {
        $timeline=$this->isolatedTimeline??(require __DIR__.'/../config/academic-timeline.php');$q=$this->pdo->prepare('SELECT semester_ID,semester_Name FROM Semester WHERE semester_Name IN (?,?) ORDER BY semester_ID');$q->execute([$timeline['current_semester'],$timeline['next_semester']]);return $q->fetchAll();
    }
    public function enrollments(int $term): array
    {
        return $this->registrations($term);
    }
    private function registrations(int $term): array
    {
        $q=$this->pdo->prepare('SELECT e.CRN,e.semester_ID,e.Grade,cs.course_ID,c.course_Credits FROM Enrollment e JOIN Course_Section cs ON cs.CRN=e.CRN JOIN Course c ON c.course_ID=cs.course_ID WHERE e.student_ID=? AND e.semester_ID=? ORDER BY e.CRN');$q->execute([$this->studentID,$term]);return \Northbridge\Graduate\CreditRecording::enrollments($this->pdo,$q->fetchAll(),$this->studentID);
    }
    public function credits(int $term): float{return array_sum(array_map(static fn($r)=>(float)$r['course_Credits'],$this->registrations($term)));}
    private function course(string $id): ?array
    {
        if(!array_key_exists($id,$this->courses)){
            if(!academic_portal_enabled($this->pdo))return $this->courses[$id]=null;
            require_once __DIR__.'/academic/course-versions.php';$r=(new \Northbridge\Academic\CourseVersions($this->pdo))->byID($id);$this->courses[$id]=$r?['key'=>$r['version_Key'],'definition'=>json_decode($r['definition_JSON'],true,512,JSON_THROW_ON_ERROR),'rule'=>json_decode($r['rule_JSON'],true,512,JSON_THROW_ON_ERROR)]:null;
        }
        return $this->courses[$id];
    }
    public function meetings(int $crn): array
    {
        $relation=academic_portal_meeting_relation($this->pdo);$q=$this->pdo->prepare("SELECT m.* FROM $relation m WHERE m.CRN=?");$q->execute([$crn]);return $q->fetchAll();
    }
    private function prerequisite(string $id,string $term,int $semesterID): array
    {
        if(($this->student()['student_Type']??null)==='Graduate'){require_once __DIR__.'/graduate/Registrar.php';return (new \Northbridge\Graduate\Registrar($this->pdo,$this->studentID))->prerequisite($id,$term,$this->registrations($semesterID));}

        $this->student();$course=$this->course($id);
        if(!$course||!$this->context)return ['status'=>'review-required','reason'=>'Reviewed undergraduate prerequisite records are required.'];
        if(!$this->properties)foreach($this->pdo->query('SELECT definition_JSON,properties_JSON FROM NB_AcademicCourse WHERE properties_JSON IS NOT NULL') as $row){$definition=json_decode($row['definition_JSON'],true,512,JSON_THROW_ON_ERROR);$this->properties[$definition['courseCode']]=json_decode($row['properties_JSON'],true,512,JSON_THROW_ON_ERROR);}
        preg_match('/^(Spring|Fall) (\d+)$/',$term,$m);$target=(int)($m[2].($m[1]==='Fall'?'09':'02'));
        $bundle=$this->atomicCourses;$targetSemester=$semesterID;if($targetSemester!==false)foreach($this->registrations((int)$targetSemester)as$registered){if($registered['course_ID']===$id||$registered['Grade']!==null)continue;$entry=$this->course($registered['course_ID']);if($entry)$bundle[$entry['definition']['courseCode']]=$entry['definition']['catalogVersion'];}
        $properties=$this->properties;
        foreach ($this->context['attempts'] as $attempt) {
            if (isset($attempt['attributeApproval'], $attempt['labBearing'])) {
                $properties[$attempt['courseCode']]['labBearing']=$attempt['labBearing'];
            }
        }
        return (new \Northbridge\Academic\RebuildPrerequisiteEvaluator($this->context,$properties,$target,$course['key'],$bundle))->evaluate($course['rule']);
    }
    private function evaluateOne(int $crn,string $action): array
    {
        if(!in_array($action,['register','drop'],true))throw new InvalidArgumentException('Invalid registration action.');
        $student=$this->student();if(!$student)return ['allowed'=>false,'reasons'=>['Your student record could not be found.'],'section'=>null];
        $q=$this->pdo->prepare('SELECT cs.*,c.course_Name,c.course_Type,c.course_Credits,s.semester_Name FROM Course_Section cs JOIN Course c ON c.course_ID=cs.course_ID JOIN Semester s ON s.semester_ID=cs.semester_ID WHERE cs.CRN=?');$q->execute([$crn]);$section=$q->fetch();
        if(!$section)return ['allowed'=>false,'reasons'=>['Course section could not be found.'],'section'=>null];
        try{$section=\Northbridge\Graduate\CreditRecording::section($this->pdo,$section);}catch(DomainException){return ['allowed'=>false,'reasons'=>['Recorded section credits require registrar review.'],'section'=>$section];}
        $reasons=[];
        if(section_cancelled($this->pdo,$crn))$reasons[]='This section has been cancelled. Choose another available offering.';
        if($student['student_Type']==='Undergraduate'){
            if(($student['undergraduate_Status']??null)==='Former Student')$reasons[]='Former students cannot change registration. Contact the registrar about readmission.';
            elseif(empty($student['undergraduate_Status']))$reasons[]='Your current student status needs registrar review before changing registration.';
        }
        if($student['student_Type']==='Graduate'){
            require_once __DIR__.'/graduate/Registrar.php';
            $graduate=(new \Northbridge\Graduate\Registrar($this->pdo,$this->studentID))->registration($section,$this->registrations((int)$section['semester_ID']),$action);
            $reasons=array_merge($reasons,$graduate['reasons']);
        }
        $allowedTerms=array_column($this->semesters(),'semester_ID');
        if(!in_array($section['semester_ID'],$allowedTerms,true))$reasons[]='Only the current and next semester can be changed here.';
        $pattern=$this->meetings($crn);$window=student_registration_window($this->policy,$student,$section['semester_Name'],$pattern,$this->now);
        // A server-owned Admin contract may waive only an established closed deadline.
        // Unknown calendars, opening dates and every other registrar check stay enforced.
        if(!$window['allowed']&&$action==='drop'&&($window['phase']??null)==='closed'&&$this->closedDropAuthorization!==null
            &&($this->closedDropAuthorization)($section,$window)===true){
            $window['allowed']=true;$window['exception']='NB-Write-Admin-late-drop-20261128';
            $window['reason']='Write Admin late drop authorized; ungraded enrollment protections apply.';
        }
        if(!$window['allowed'])$reasons[]=$window['reason'];
        $registered=$this->registrations((int)$section['semester_ID']);$own=array_values(array_filter($registered,static fn($r)=>(int)$r['CRN']===$crn));
        if($action==='drop'){
            if(!$own)$reasons[]='You are not registered for this section.';
            if($own&&$own[0]['Grade']!==null)$reasons[]='A graded record must be reviewed by the registrar.';
            foreach(['Student_History','Attendance'] as $table){$q=$this->pdo->prepare("SELECT 1 FROM `$table` WHERE student_ID=? AND CRN=? LIMIT 1");$q->execute([$this->studentID,$crn]);if($q->fetchColumn())$reasons[]='Recorded history or attendance requires registrar review before dropping.';}
            $q=$this->pdo->prepare('SELECT 1 FROM NB_FacultyGradeSubmission WHERE student_ID=? AND CRN=? LIMIT 1');$q->execute([$this->studentID,$crn]);if($q->fetchColumn())$reasons[]='A final-grade submission or release requires registrar review before dropping.';
        }else{
            if($student['student_Type']!==$section['course_Type'])$reasons[]='Choose a course at your academic level.';
            if($own)$reasons[]='You are already registered for this section.';
            $q=$this->pdo->prepare('SELECT 1 FROM Student_Hold WHERE student_ID=? LIMIT 1');$q->execute([$this->studentID]);if($q->fetchColumn())$reasons[]='A hold on your account prevents registration.';
            $limit=$this->limit();if($limit===null)$reasons[]='Your enrollment type needs review.';elseif($this->credits((int)$section['semester_ID'])+($this->atomicCredits?:((float)$section['course_Credits']))>$limit)$reasons[]='This would exceed your '.$limit.'-credit semester limit.';
            if((int)$section['available_Seats']<=0)$reasons[]='No seats are currently available.';
            if($student['student_Type']==='Undergraduate'){
            require_once __DIR__.'/academic/course-versions.php';if(!(new \Northbridge\Academic\CourseVersions($this->pdo))->effective($section['course_ID'],(int)$section['semester_ID']))$reasons[]='This course version is not effective for the selected semester.';
            $course=$this->course($section['course_ID']);
            foreach($registered as $r){$other=$this->course($r['course_ID']);if($course&&$other&&$other['definition']['courseCode']===$course['definition']['courseCode']&&(int)$r['CRN']!==$crn)$reasons[]='You are already registered for another section of this course.';}
            if($course&&$this->context)foreach($this->context['attempts'] as $attempt)if($attempt['courseCode']===$course['definition']['courseCode']&&$attempt['status']==='completed'&&\Northbridge\Academic\Transcript::meets($attempt,null)===true){$reasons[]='You have already passed this course.';break;}
            $prerequisite=$this->prerequisite($section['course_ID'],$section['semester_Name'],(int)$section['semester_ID']);
            if($prerequisite['status']!=='satisfied')$reasons[]=$prerequisite['status']==='conditional'?'A final prerequisite grade or required approval is pending.':'Prerequisites are not satisfied or need registrar review.';
            if($student['student_Type']==='Undergraduate'&&$course&&$this->registrar){preg_match('/^(Spring|Fall) (\d+)$/',$section['semester_Name'],$parts);$target=(int)($parts[2].($parts[1]==='Fall'?'09':'02'));$applicability=$this->registrar->registrationApplicability($this->studentID,$section['course_ID'],$target);if($applicability['status']!=='applicable')$reasons[]=$applicability['reason'];}
            }
            if(!student_registration_meetings_reviewed($pattern))$reasons[]='Meeting information needs review before registration.';
            foreach($registered as $r)if((int)$r['CRN']!==$crn){
                $otherPattern=$this->meetings((int)$r['CRN']);
                if(!student_registration_meetings_reviewed($otherPattern)){$reasons[]='A registered class has meeting information that needs review before checking conflicts.';continue;}
                if(academic_portal_meetings_overlap($pattern,$otherPattern)){$reasons[]='This section conflicts with another registered class.';break;}
            }
        }
        return ['allowed'=>!$reasons,'reasons'=>array_values(array_unique($reasons)),'section'=>$section,'window'=>$window];
    }
    /** Resolve explicitly related course sections; no silent section assignment. */
    public function pairing(int $crn,string $action,?int $companion=null): array
    {
        if(!in_array($action,['register','drop'],true))throw new InvalidArgumentException('Invalid action.');
        $q=$this->pdo->prepare('SELECT CRN,course_ID,semester_ID FROM Course_Section WHERE CRN=?');$q->execute([$crn]);$section=$q->fetch();$out=['crns'=>[$crn],'companion'=>null,'partnerCode'=>null,'reasons'=>[]];if(!$section)return $out;
        $course=$this->course($section['course_ID']);$pairs=require __DIR__.'/../config/transcript-course-pairs.php';$code=$course['definition']['courseCode']??null;$partner=$code===null?null:($pairs[$code]??array_search($code,$pairs,true));if($partner===false)$partner=null;
        if(($course['definition']['origin']??null)==='northbridge-version'&&$partner!==null){$out['reasons'][]='This successor lecture/lab relationship needs reviewed exact-version evidence before registration or dropping.';return $out;}
        if(($course['definition']['catalogVersion']??null)!=='2026-2027')$partner=null;
        if(!$partner){if($companion!==null)$out['reasons'][]='This course does not accept a lecture/lab companion selection.';return $out;}$out['partnerCode']=$partner;
        $policy=json_decode(file_get_contents(__DIR__.'/../config/lecture-lab-pairs.json'),true,512,JSON_THROW_ON_ERROR);$optional=$policy['catalogOptionalPairs']??[];if($companion===null&&(in_array($code,$optional,true)||in_array($partner,$optional,true)))return $out;
        if($action==='drop'&&$companion===null){$q=$this->pdo->prepare("SELECT e.CRN FROM Enrollment e JOIN Course_Section cs ON cs.CRN=e.CRN JOIN NB_AcademicCourse n ON n.course_ID=cs.course_ID WHERE e.student_ID=? AND e.semester_ID=? AND JSON_UNQUOTE(JSON_EXTRACT(n.definition_JSON,'$.courseCode'))=?");$q->execute([$this->studentID,$section['semester_ID'],$partner]);$owned=$q->fetchAll(PDO::FETCH_COLUMN);if(count($owned)>1){$out['reasons'][]='Your lecture/lab registrations need registrar review.';return $out;}if($owned)$companion=(int)$owned[0];else return $out;}
        if($companion===null){$out['reasons'][]='Select a '.$partner.' section. The lecture and lab must be registered together.';return $out;}
        $q=$this->pdo->prepare('SELECT CRN,course_ID,semester_ID FROM Course_Section WHERE CRN=?');$q->execute([$companion]);$other=$q->fetch();$otherCourse=$other?$this->course($other['course_ID']):null;
        if(!$other||(int)$other['semester_ID']!==(int)$section['semester_ID']||($otherCourse['definition']['courseCode']??null)!==$partner||($otherCourse['definition']['catalogVersion']??null)!=='2026-2027'){$out['reasons'][]='Choose the matching lecture/lab section in the same semester.';return $out;}
        $out['crns'][]=$companion;$out['companion']=$companion;return $out;
    }
    public function evaluate(int $crn,string $action,?int $companion=null): array
    {
        $plan=$this->pairing($crn,$action,$companion);$selected=null;$reasons=$plan['reasons'];$bundle=[];$this->atomicCourses=[];$this->atomicCredits=0;
        try{
            if($action==='register'&&count($plan['crns'])===2){foreach($plan['crns']as$id){$q=$this->pdo->prepare('SELECT course_ID FROM Course_Section WHERE CRN=?');$q->execute([$id]);$entry=$this->course($q->fetchColumn());$this->atomicCourses[$entry['definition']['courseCode']]=$entry['definition']['catalogVersion'];$this->atomicCredits+=(float)$entry['definition']['credits'];}}
            foreach($plan['crns']as$id){$evaluation=$this->evaluateOne($id,$action);$selected??=$evaluation;$reasons=array_merge($reasons,$evaluation['reasons']);$bundle[]=$evaluation['section'];}
            if($action==='register'&&count($plan['crns'])===2&&academic_portal_meetings_overlap($this->meetings($plan['crns'][0]),$this->meetings($plan['crns'][1])))$reasons[]='The selected lecture and lab have overlapping meeting times.';
        }finally{$this->atomicCourses=[];$this->atomicCredits=0;}
        $selected['allowed']=!$reasons;$selected['reasons']=array_values(array_unique($reasons));$selected['bundleSections']=$bundle;$selected['companion']=$plan['companion'];return $selected;
    }
    /** Lock Student then both sections in numeric order; commit all components or none. */
    private function recheckGraduateAuthority(array $sections,string $action):void
    {
        if(($this->student()['student_Type']??null)!=='Graduate')return;
        foreach($sections as$section){
            $q=$this->pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=?');$q->execute([$section['semester_ID']]);$section['semester_Name']=$q->fetchColumn();
            $term=\Northbridge\Graduate\Repository::term($section['semester_Name']);
            if($term===null)throw new StudentRegistrationDenied(['The graduate semester requires review.']);
            $context=(new \Northbridge\Graduate\Repository($this->pdo))->context($this->studentID,$term);
            if($context['status']!=='configured')throw new StudentRegistrationDenied(['Graduate academic evidence changed. No change was saved.']);
            if(is_array($context['operationPermissions']??null)){
                if(!$context['operationPermissions']['progression'])throw new StudentRegistrationDenied(['Graduate progression authority changed. No change was saved.']);
                try{\Northbridge\Graduate\AcademicOperations::registration($this->pdo,$this->studentID,$section,$action);}
                catch(Throwable){throw new StudentRegistrationDenied(['Graduate enrollment authorization changed. No change was saved.']);}
                if((new \Northbridge\Graduate\Registrar($this->pdo,$this->studentID))->progression($term)['status']!=='calculated')throw new StudentRegistrationDenied(['Graduate progression evidence changed. No change was saved.']);
            }
        }
    }
    public function change(int $crn,string $action,?int $companion=null,?Closure $guard=null):void
    {
        for($attempt=0;;$attempt++)try{$this->changeOnce($crn,$action,$companion,$guard);return;}
        catch(PDOException $e){
            if($this->inAtomicSwap||$this->pdo->inTransaction()||$guard!==null||$attempt>=2||!in_array((int)($e->errorInfo[1]??0),[1205,1213],true))throw$e;
            $this->student=null;$this->context=null;$this->registrar=null;$this->courses=[];$this->properties=[];
            usleep(20000*($attempt+1));
        }
    }
    private function changeOnce(int $crn,string $action,?int $companion=null,?Closure $guard=null): void
    {
        $ownsTransaction=!$this->pdo->inTransaction();if(!$ownsTransaction&&!$this->inAtomicSwap)throw new LogicException('Registration requires its own transaction.');
        $plan=$this->pairing($crn,$action,$companion);if($plan['reasons'])throw new StudentRegistrationDenied($plan['reasons']);$ids=$plan['crns'];sort($ids,SORT_NUMERIC);
        try{
            $ownsTransaction&&$this->pdo->beginTransaction();$q=$this->pdo->prepare('SELECT student_ID FROM Student WHERE student_ID=? FOR UPDATE');$q->execute([$this->studentID]);if(!$q->fetchColumn())throw new StudentRegistrationDenied(['Your student record could not be found.']);
            $locked=[];foreach($ids as$id){$q=$this->pdo->prepare('SELECT * FROM Course_Section WHERE CRN=? FOR UPDATE');$q->execute([$id]);$row=$q->fetch();if(!$row)throw new StudentRegistrationDenied(['Course section could not be found.']);$locked[$id]=$row;}
            if($guard)$guard('locked');
            $this->student=null;$this->context=null;$this->registrar=null;$this->courses=[];$this->properties=[];
            $fresh=$this->pairing($crn,$action,$plan['companion']);$freshIDs=$fresh['crns'];sort($freshIDs,SORT_NUMERIC);if($freshIDs!==$ids||$fresh['reasons'])throw new StudentRegistrationDenied(['The lecture/lab choices changed. Refresh and try again.']);
            $evaluation=$this->evaluate($crn,$action,$plan['companion']);if(!$evaluation['allowed'])throw new StudentRegistrationDenied($evaluation['reasons']);
            foreach($locked as$id=>$row){$q=$this->pdo->prepare('SELECT student_ID FROM Enrollment WHERE CRN=? AND semester_ID=? FOR SHARE');$q->execute([$id,$row['semester_ID']]);$enrolled=count($q->fetchAll());$capacity=schedule_section_capacity($this->pdo,$id);if((int)$row['available_Seats']!==$capacity-$enrolled||$enrolled>$capacity)throw new StudentRegistrationDenied(['The section seat count needs registrar review.']);if($action==='register'&&$enrolled>=$capacity)throw new StudentRegistrationDenied(['No seats are currently available.']);}
            if($action==='register'){foreach($locked as$id=>$row){$this->pdo->prepare('INSERT INTO Enrollment(student_ID,CRN,semester_ID,Grade) VALUES(?,?,?,NULL)')->execute([$this->studentID,$id,$row['semester_ID']]);\Northbridge\Graduate\CreditRecording::recordEnrollment($this->pdo,$this->studentID,(int)$id);}}
            else{
                $remaining=array_values(array_filter($this->registrations((int)$locked[$crn]['semester_ID']),static fn($r)=>!in_array((int)$r['CRN'],$ids,true)));$before=[];foreach($remaining as$r)$before[$r['CRN']]=$this->prerequisite($r['course_ID'],$evaluation['section']['semester_Name'],(int)$evaluation['section']['semester_ID'])['status'];
                foreach($locked as$id=>$row){$delete=$this->pdo->prepare('DELETE FROM Enrollment WHERE student_ID=? AND CRN=? AND semester_ID=? AND Grade IS NULL');$delete->execute([$this->studentID,$id,$row['semester_ID']]);if($delete->rowCount()!==1)throw new StudentRegistrationDenied(['Your registration changed. Refresh and try again.']);}
                $this->student=null;$this->context=null;$this->registrar=null;foreach($remaining as$r){if($this->inAtomicSwap)continue;$after=$this->prerequisite($r['course_ID'],$evaluation['section']['semester_Name'],(int)$evaluation['section']['semester_ID'])['status'];if(in_array($before[$r['CRN']],['satisfied','conditional'],true)&&!in_array($after,['satisfied','conditional'],true))throw new StudentRegistrationDenied(['Another registered course depends on this lecture/lab pair. Review related courses before dropping.']);}
            }
            foreach($locked as$id=>$row){$q=$this->pdo->prepare('SELECT available_Seats FROM Course_Section WHERE CRN=?');$q->execute([$id]);$want=(int)$row['available_Seats']+($action==='register'?-1:1);if((int)$q->fetchColumn()!==$want)throw new RuntimeException('Seat triggers did not maintain availability.');}
            if($guard)$guard('commit');
            $this->recheckGraduateAuthority($locked,$action);
            if($ownsTransaction)$this->pdo->commit();
        }catch(Throwable$e){if($ownsTransaction&&$this->pdo->inTransaction())$this->pdo->rollBack();throw$e;}
    }
    /** Replace an enrollment atomically; an unsuccessful add restores the original seats. */
    public function swap(int $oldCRN,int $newCRN,?int $newCompanion=null):void
    {
        for($attempt=0;;$attempt++)try{$this->swapOnce($oldCRN,$newCRN,$newCompanion);return;}
        catch(PDOException $e){if($this->pdo->inTransaction()||$attempt>=2||!in_array((int)($e->errorInfo[1]??0),[1205,1213],true))throw$e;usleep(20000*($attempt+1));}
    }
    private function swapOnce(int $oldCRN,int $newCRN,?int $newCompanion=null): void
    {
        if($this->pdo->inTransaction()||$this->inAtomicSwap)throw new LogicException('Swap requires its own transaction.');
        $drop=$this->pairing($oldCRN,'drop');$add=$this->pairing($newCRN,'register',$newCompanion);
        if($drop['reasons']||$add['reasons'])throw new StudentRegistrationDenied(array_merge($drop['reasons'],$add['reasons']));
        if(array_intersect($drop['crns'],$add['crns']))throw new StudentRegistrationDenied(['Choose a different replacement section.']);
        $ids=array_values(array_unique(array_merge($drop['crns'],$add['crns'])));sort($ids,SORT_NUMERIC);
        try{
            $this->pdo->beginTransaction();$q=$this->pdo->prepare('SELECT student_ID FROM Student WHERE student_ID=? FOR UPDATE');$q->execute([$this->studentID]);if(!$q->fetchColumn())throw new StudentRegistrationDenied(['Your student record could not be found.']);
            $sections=[];foreach($ids as$id){$q=$this->pdo->prepare('SELECT * FROM Course_Section WHERE CRN=? FOR UPDATE');$q->execute([$id]);$r=$q->fetch();if(!$r)throw new StudentRegistrationDenied(['Course section could not be found.']);$q=$this->pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=?');$q->execute([$r['semester_ID']]);$r['semester_Name']=$q->fetchColumn();$sections[$id]=$r;}
            $term=(int)$sections[$oldCRN]['semester_ID'];foreach($sections as$r)if((int)$r['semester_ID']!==$term)throw new StudentRegistrationDenied(['Swap courses within the same semester.']);
            $this->student=null;$this->context=null;$this->registrar=null;$this->courses=[];$this->properties=[];
            $retained=array_values(array_filter($this->registrations($term),static fn($r)=>!in_array((int)$r['CRN'],$drop['crns'],true)));$before=[];foreach($retained as$r)$before[$r['CRN']]=$this->prerequisite($r['course_ID'],$sections[$oldCRN]['semester_Name'],(int)$sections[$oldCRN]['semester_ID'])['status'];
            $this->inAtomicSwap=true;
            $this->change($oldCRN,'drop');$this->change($newCRN,'register',$newCompanion);
            $this->student=null;$this->context=null;$this->registrar=null;$this->courses=[];$this->properties=[];
            foreach($retained as$r){$after=$this->prerequisite($r['course_ID'],$sections[$oldCRN]['semester_Name'],(int)$sections[$oldCRN]['semester_ID'])['status'];if(in_array($before[$r['CRN']],['satisfied','conditional'],true)&&!in_array($after,['satisfied','conditional'],true))throw new StudentRegistrationDenied(['The replacement would invalidate another registered course prerequisite.']);}
            $this->recheckGraduateAuthority(array_intersect_key($sections,array_flip($drop['crns'])),'drop');
            $this->recheckGraduateAuthority(array_intersect_key($sections,array_flip($add['crns'])),'register');
            $this->pdo->commit();
        }catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw$e;}
        finally{$this->inAtomicSwap=false;$this->student=null;$this->context=null;$this->registrar=null;}
    }

}
