<?php
declare(strict_types=1);
require_once __DIR__.'/faculty-attendance.php';
require_once __DIR__.'/environment.php';

/** Explicit fictional project data only; this is never observed attendance. */
final class AttendanceSimulation
{
    public function __construct(private PDO $pdo) {}

    public static function installed(PDO $pdo):bool
    {
        $q=$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='NB_AttendanceSimulation'");
        return (int)$q->fetchColumn()===1;
    }

    /** No injectable HTTP clock. Dates are taken only from validated meeting rows. */
    public static function completedDates(array $meetings,string $term,DateTimeImmutable $now,string $firstDate,array $policy):array
    {
        if(!$meetings)return [];
        $first=DateTimeImmutable::createFromFormat('!Y-m-d',$firstDate);
        if(!$first||$first->format('Y-m-d')!==$firstDate)return [];
        $zone=new DateTimeZone($policy['timezone']);$now=$now->setTimezone($zone);
        $probe=$meetings[0];
        if(!isset($probe['start_Date'],$probe['start_Time'],$probe['day_Of_Week']))return [];
        try{$start=new DateTimeImmutable($probe['start_Date'],$zone);}catch(Throwable){return [];}
        // Validate the entire graph before enumerating any occurrence.
        $days=['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
        $n=array_search($probe['day_Of_Week'],$days,true);if($n===false)return [];
        $start=$start->modify('+'.(($n+1-(int)$start->format('N')+7)%7).' days');
        try{$check=$start->setTime(...array_map('intval',explode(':',$probe['start_Time'])));}catch(Throwable){return [];}
        if(!FacultyAttendanceWindow::evaluate($meetings,$term,$check,$policy)['allowed'])return [];
        $ends=[];
        foreach($meetings as$m){
            $d=new DateTimeImmutable(max($firstDate,$m['start_Date']),$zone);
            $d=$d->modify('+'.((array_search($m['day_Of_Week'],$days,true)+1-(int)$d->format('N')+7)%7).' days');
            $last=min($m['end_Date'],$now->format('Y-m-d'));
            for(;$d->format('Y-m-d')<=$last;$d=$d->modify('+7 days')){
                $date=$d->format('Y-m-d');$end=new DateTimeImmutable($date.' '.$m['end_Time'],$zone);
                if(!isset($ends[$date])||$end>$ends[$date])$ends[$date]=$end;
            }
        }
        // One mark per student/date in the original schema: wait for the last interval.
        $dates=[];foreach($ends as$date=>$end)if($now>=$end)$dates[]=$date;
        sort($dates,SORT_STRING);return $dates;
    }

    private function authority():array
    {
        if(PHP_SAPI!=='cli')throw new DomainException('Attendance simulation is available only to the local project operator CLI.');
        $mode=(string)runtime_value('APP_ENV','local');
        if(!in_array($mode,['local','demo','test','testing'],true))throw new DomainException('Attendance simulation is disabled in staging and production.');
        $file=(string)runtime_value('NORTHBRIDGE_ATTENDANCE_SIMULATION_AUTH_FILE','');
        $hash=(string)runtime_value('NORTHBRIDGE_ATTENDANCE_SIMULATION_AUTH_SHA256','');
        $real=$file!==''?realpath($file):false;$web=realpath(dirname(__DIR__));
        if(!$real||!is_file($real)||!is_readable($real)||($web&&str_starts_with($real,$web.DIRECTORY_SEPARATOR))||((fileperms($real)&0077)!==0)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||!hash_equals($hash,hash_file('sha256',$real)))throw new DomainException('A private, unchanged project attendance authorization is required.');
        $a=json_decode(file_get_contents($real),true,512,JSON_THROW_ON_ERROR);
        $now=new DateTimeImmutable('now',new DateTimeZone('UTC'));
        if(($a['version']??null)!==1||($a['scope']??null)!=='fictional-northbridge-attendance'||($a['revoked']??true)!==false||($a['ownerApproved']??false)!==true||($a['historicalRoster']??'')!=='current-roster-simulation-not-observed-history'||!isset($a['notBefore'],$a['expiresAt'])||$now<new DateTimeImmutable($a['notBefore'])||$now>=new DateTimeImmutable($a['expiresAt']))throw new DomainException('Project attendance authority is expired, revoked or invalid.');
        $target=$this->pdo->query('SELECT DATABASE() db,@@server_uuid uuid,@@port port')->fetch();
        if(($a['database']??'')!==$target['db']||($a['serverUUID']??'')!==$target['uuid']||($a['port']??0)!==(int)$target['port'])throw new DomainException('Project attendance authority does not match this isolated target.');
        if(!hash_equals((string)($a['codeSHA256']??''),hash_file('sha256',__FILE__))||!hash_equals((string)($a['windowSHA256']??''),hash_file('sha256',__DIR__.'/faculty-attendance.php'))||!hash_equals((string)($a['exceptionsSHA256']??''),hash_file('sha256',__DIR__.'/../config/attendance-review.php')))throw new DomainException('Attendance implementation or exception policy changed; re-review authority.');
        if(!is_array($a['semesterIDs']??null)||!$a['semesterIDs']||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',(string)($a['firstDate']??''))||!isset($a['sectionIDs'])||!is_array($a['sectionIDs']))throw new DomainException('Project attendance scope is incomplete.');
        if(!self::installed($this->pdo))throw new DomainException('The immutable simulation provenance ledger is not installed.');
        foreach(array_merge($a['semesterIDs'],$a['sectionIDs'])as$id)if(!is_int($id)||$id<1||$id>2147483647)throw new DomainException('Invalid physical identity scope.');
        $first=DateTimeImmutable::createFromFormat('!Y-m-d',$a['firstDate']);
        if(!$first||$first->format('Y-m-d')!==$a['firstDate'])throw new DomainException('Invalid first attendance date.');
        $a['authorizationSHA256']=$hash;return $a;
    }

    /** One transaction per section. A failure never commits partial section history. */
    public function run(?Closure $testAfterInsert=null):array
    {
        if($this->pdo->inTransaction())throw new LogicException('Simulation requires its own transactions.');
        $auth=$this->authority();
        if($testAfterInsert&&((string)runtime_value('APP_ENV','local')!=='testing'||($auth['testOnly']??false)!==true))throw new DomainException('Failure injection requires separate disposable testing authority.');
        $lock='nb-attendance-simulation:'.$auth['database'];$q=$this->pdo->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);
        if((int)$q->fetchColumn()!==1)throw new DomainException('Another attendance simulation is running. Retry later.');
        $result=['generated'=>0,'preserved'=>0,'sections'=>0,'skippedSections'=>0,'origin'=>'Simulated; not observed attendance'];
        try{
            $ids=[];foreach($auth['semesterIDs']as$id){if(!is_int($id)||$id<1)throw new DomainException('Invalid physical semester scope.');$ids[]=$id;}
            $query='SELECT cs.CRN FROM Course_Section cs WHERE cs.semester_ID IN ('.implode(',',$ids).')'.section_active_sql($this->pdo,'cs.').' ORDER BY cs.CRN';
            $sections=$this->pdo->query($query)->fetchAll(PDO::FETCH_COLUMN);
            foreach($sections as$crn){
                $crn=(int)$crn;if($auth['sectionIDs']&&!in_array($crn,$auth['sectionIDs'],true))continue;
                $this->authority(); // Fresh revocation, expiry, target and code checks for every transaction.
                $this->pdo->beginTransaction();
                try{
                    $q=$this->pdo->prepare('SELECT student_ID FROM Enrollment WHERE CRN=? ORDER BY student_ID');$q->execute([$crn]);$students=$q->fetchAll(PDO::FETCH_COLUMN);
                    foreach($students as$id){$q=$this->pdo->prepare('SELECT student_ID FROM Student WHERE student_ID=? FOR SHARE');$q->execute([$id]);}
                    $q=$this->pdo->prepare('SELECT cs.CRN,cs.course_ID,cs.faculty_ID,cs.semester_ID,s.semester_Name FROM Course_Section cs JOIN Semester s ON s.semester_ID=cs.semester_ID WHERE cs.CRN=? FOR SHARE');$q->execute([$crn]);$section=$q->fetch();
                    if(!$section||!in_array((int)$section['semester_ID'],$ids,true)||section_cancelled($this->pdo,$crn)){++$result['skippedSections'];$this->pdo->rollBack();continue;}
                    $q=$this->pdo->prepare('SELECT ordinal,day_Of_Week,start_Time,end_Time,start_Date,end_Date FROM NB_AcademicMeeting WHERE CRN=? ORDER BY ordinal FOR SHARE');$q->execute([$crn]);$meetings=$q->fetchAll();
                    $now=academic_today();$policy=require __DIR__.'/../config/faculty-attendance.php';
                    $dates=self::completedDates($meetings,$section['semester_Name'],$now,$auth['firstDate'],$policy);
                    $q=$this->pdo->prepare("SELECT e.student_ID FROM Enrollment e JOIN Student s ON s.student_ID=e.student_ID JOIN User u ON u.user_ID=s.student_ID WHERE e.CRN=? AND e.semester_ID=? AND u.user_Type='Student' ORDER BY e.student_ID FOR SHARE");$q->execute([$crn,$section['semester_ID']]);$roster=$q->fetchAll(PDO::FETCH_COLUMN);
                    if(array_diff($roster,$students))throw new DomainException('Enrollment changed during simulation. Retry with the current roster.');
                    if(!$dates||!$roster){++$result['skippedSections'];$this->pdo->rollBack();continue;}
                    $rosterHash=hash('sha256',json_encode($roster,JSON_THROW_ON_ERROR));$meetingHash=hash('sha256',json_encode([$section,$meetings],JSON_THROW_ON_ERROR));
                    $q=$this->pdo->prepare('SELECT student_ID,attendance_Date FROM Attendance WHERE CRN=? FOR SHARE');$q->execute([$crn]);$existing=[];foreach($q->fetchAll()as$r)$existing[$r['student_ID'].'|'.$r['attendance_Date']]=true;
                    $insert=$this->pdo->prepare('INSERT INTO Attendance(student_ID,CRN,course_ID,attendance_Date,Present_Absent) VALUES(?,?,?,?,?)');
                    $receipt=$this->pdo->prepare('INSERT INTO NB_AttendanceSimulation(student_ID,CRN,attendance_Date,course_ID,simulated_Mark,authorization_SHA256,roster_SHA256,meeting_SHA256,target_Database,target_UUID,evidence_SHA256,generated_At_UTC) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
                    $created=0;$preserved=0;
                    foreach($dates as$date){
                        if(faculty_attendance_cancelled($crn,$date))continue;
                        foreach($roster as$id){
                            if(isset($existing[$id.'|'.$date])){++$preserved;continue;}
                            $mark=random_int(0,1)===1?'Present':'Absent'; // Uniform project sample, no academic inference.
                            $stamp=(new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
                            $payload=[$id,$crn,$date,$section['course_ID'],$mark,$auth['authorizationSHA256'],$rosterHash,$meetingHash,$auth['database'],$auth['serverUUID'],$stamp];
                            $insert->execute([$id,$crn,$section['course_ID'],$date,$mark]);
                            $receipt->execute([$id,$crn,$date,$section['course_ID'],$mark,$auth['authorizationSHA256'],$rosterHash,$meetingHash,$auth['database'],$auth['serverUUID'],hash('sha256',json_encode($payload,JSON_THROW_ON_ERROR)),$stamp]);
                            ++$created;if($testAfterInsert)$testAfterInsert($created);
                        }
                    }
                    $this->authority();$this->pdo->commit();
                    $result['generated']+=$created;$result['preserved']+=$preserved;++$result['sections'];
                }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
            }
        }finally{$q=$this->pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);}
        return $result;
    }
}
