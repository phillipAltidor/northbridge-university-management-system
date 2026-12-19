<?php
declare(strict_types=1);
require_once __DIR__.'/admin-users.php';
require_once __DIR__.'/section-management.php';
require_once __DIR__.'/academic/course-versions.php';
/** Explicit pre-term manual action. No automatic scheduler or post-start exception. */
final class SectionCancellation
{
    public function __construct(private PDO $pdo,private int $actor,private ?Closure $clock=null){}
    public function preview(int $crn,bool $lock=false):array
    {
        (new AdminUsers($this->pdo,$this->actor))->authorize($lock);
        if($crn<1||$crn>2147483647)throw new DomainException('Select an exact valid section.');
        $context=(new SectionManagement($this->pdo,$this->actor))->context($crn);$section=$context['section'];
        $q=$this->pdo->prepare('SELECT * FROM NB_SectionCancellation WHERE CRN=?'.($lock?' FOR SHARE':''));$q->execute([$crn]);$cancelled=$q->fetch()?:null;
        $policy=require __DIR__.'/../config/registration-windows.php';$calendar=$policy['terms'][$context['term']]['parts']['full']??null;
        $now=($this->clock?($this->clock)():academic_today())->setTimezone(new DateTimeZone($policy['timezone']));
        if(!$calendar||($policy['approved']??null)!==true)throw new DomainException('Approved semester-start evidence is required before cancellation.');
        foreach(['start','end']as$key){$date=DateTimeImmutable::createFromFormat('!Y-m-d',(string)$calendar[$key],new DateTimeZone($policy['timezone']));if(!$date||$date->format('Y-m-d')!==$calendar[$key])throw new DomainException('The exact approved semester dates require review.');}if($calendar['start']>$calendar['end'])throw new DomainException('The approved semester dates are contradictory.');
        $q=$this->pdo->prepare('SELECT e.*,l.user_Email FROM Enrollment e JOIN Login l ON l.user_ID=e.student_ID WHERE e.CRN=? ORDER BY e.student_ID'.($lock?' FOR UPDATE':''));$q->execute([$crn]);$enrollments=$q->fetchAll();
        $q=$this->pdo->prepare('SELECT COUNT(*) FROM Enrollment WHERE CRN=?');$q->execute([$crn]);if((int)$q->fetchColumn()!==count($enrollments))throw new DomainException('An enrolled account lacks a notification address. Registrar review is required.');
        $issues=[];if($cancelled)$issues[]='This section is already cancelled.';if($now->format('Y-m-d')>=$calendar['start'])$issues[]='Sections cannot be cancelled through this pre-semester workflow after the semester starts.';
        if(count($enrollments)>=5)$issues[]='Only sections with fewer than five registered students qualify.';
        foreach($enrollments as$e)if((int)$e['semester_ID']!==(int)$section['semester_ID']||$e['Grade']!==null||!filter_var($e['user_Email'],FILTER_VALIDATE_EMAIL))$issues[]='An enrollment, recorded grade or notification address requires registrar review.';
        // Existing academic evidence is never erased as a side effect of cancellation.
        foreach(['Student_History','Attendance','NB_FacultyGradeSubmission','NB_AdminGradeCorrection','NB_GraduateAttemptCredit','NB_GraduateEnrollmentCredit']as$table){
            $q=$this->pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE CRN=?");$q->execute([$crn]);if((int)$q->fetchColumn()>0)$issues[]='Existing academic evidence requires a separately authorized registrar process.';
        }
        $q=$this->pdo->prepare('SELECT * FROM Master_Schedule WHERE semester_ID=?'.($lock?' FOR UPDATE':''));$q->execute([$section['semester_ID']]);$snapshot=$q->fetch()?:null;
        $packet=compact('context','enrollments','calendar','policy','snapshot','cancelled');$version=Northbridge\Academic\CourseVersions::hash($packet);return$packet+compact('version','issues');
    }
    public function save(int $crn,string $version,string $reason,bool $confirm,string $request,?Closure $fault=null,bool $joinScheduleTransaction=false):array
    {
        $ownsTransaction=!$this->pdo->inTransaction();
        if(!$ownsTransaction&&!$joinScheduleTransaction)throw new LogicException('Cancellation requires an independent transaction.');
        if($joinScheduleTransaction&&$ownsTransaction)throw new LogicException('Coordinated cancellation requires an existing transaction.');
        if(!$confirm||trim($reason)===''||mb_strlen($reason)>1000||!preg_match('/^[a-f0-9]{64}$/D',$version)||!preg_match('/^[a-f0-9]{32}$/D',$request))throw new DomainException('Confirm this exact section and document the cancellation reason.');
        (new AdminUsers($this->pdo,$this->actor))->authorize(true);
        try{
            if($ownsTransaction)$this->pdo->beginTransaction();$initial=(new SectionManagement($this->pdo,$this->actor))->record($crn);
            $q=$this->pdo->prepare('SELECT semester_ID FROM Semester WHERE semester_ID=? FOR UPDATE');$q->execute([$initial['semester_ID']]);$q->fetchColumn();
            $q=$this->pdo->prepare('SELECT CRN FROM Course_Section WHERE CRN=? FOR UPDATE');$q->execute([$crn]);$q->fetchColumn();
            $p=$this->preview($crn,true);if($p['issues'])throw new DomainException($p['issues'][0]);if(!hash_equals($p['version'],$version))throw new DomainException('Section or enrollment information changed. Review a fresh cancellation.');
            $id=bin2hex(random_bytes(16));$at=(new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');$s=$p['context']['section'];
            $e=['version'=>1,'kind'=>'manual-preterm-under-enrolled-section-cancellation','targetDatabase'=>$this->pdo->query('SELECT DATABASE()')->fetchColumn(),'CRN'=>$crn,'semesterId'=>(int)$s['semester_ID'],'actorId'=>$this->actor,'actorSecurity'=>'Write','requestKey'=>$request,'reason'=>trim($reason),'before'=>$p,'recordedAtUtc'=>$at,'academicRecordsAltered'=>false];
            $this->pdo->prepare('INSERT INTO NB_SectionCancellation VALUES(?,?,?,?,?,?,?,?)')->execute([$id,$crn,$s['semester_ID'],$this->actor,$request,$at,json_encode($e,JSON_THROW_ON_ERROR),Northbridge\Academic\CourseVersions::hash($e)]);if($fault)$fault('receipt');
            foreach($p['enrollments']as$r){$subject='Course section cancellation — '.$p['context']['term'];$body='Northbridge University has cancelled course '.$s['course_ID'].', section '.$s['section_No'].' (CRN '.$crn.') for '.$p['context']['term'].' because fewer than five students registered. Your registration in this section has been removed. Review your schedule in the Student portal and contact your advisor for alternatives. No replacement enrollment has been made.';
                $message=['recipient'=>$r['user_Email'],'subject'=>$subject,'body'=>$body,'importance'=>'high'];
                $this->pdo->prepare('INSERT INTO NB_NotificationOutbox(notification_ID,cancellation_ID,student_ID,recipient,subject,body_Text,message_Hash,next_Attempt) VALUES(?,?,?,?,?,?,?,?)')->execute([bin2hex(random_bytes(16)),$id,$r['student_ID'],$message['recipient'],$subject,$body,Northbridge\Academic\CourseVersions::hash($message),$at]);
                $q=$this->pdo->prepare('DELETE FROM Enrollment WHERE student_ID=? AND CRN=? AND semester_ID=? AND Grade IS NULL');$q->execute([$r['student_ID'],$crn,$s['semester_ID']]);if($q->rowCount()!==1)throw new DomainException('An enrollment changed; no cancellation was committed.');
            }if($fault)$fault('notifications');
            if(schedule_enrolled_count($this->pdo,(int)$s['semester_ID'],$crn)!==0)throw new DomainException('Cancellation reconciliation requires review.');
            schedule_sync_faculty_counts($this->pdo,[(int)$s['faculty_ID']]);
            if($p['snapshot']){$snapshot=json_decode($p['snapshot']['schedule_Data'],true,512,JSON_THROW_ON_ERROR);$snapshot['sections']=schedule_sections($this->pdo,(int)$s['semester_ID']);$snapshot['cancellationEvidence'][]=$id;$this->pdo->prepare('UPDATE Master_Schedule SET admin_ID=?,saved_At=CURRENT_TIMESTAMP(6),schedule_Data=? WHERE semester_ID=?')->execute([$this->actor,json_encode($snapshot,JSON_THROW_ON_ERROR),$s['semester_ID']]);}
            (new AdminUsers($this->pdo,$this->actor))->authorize(true);if($fault)$fault('before-commit');$final=require __DIR__.'/../config/registration-windows.php';if(Northbridge\Academic\CourseVersions::hash($final)!==Northbridge\Academic\CourseVersions::hash($p['policy']))throw new DomainException('The approved semester calendar changed.');
            if($ownsTransaction)$this->pdo->commit();return['id'=>$id,'notices'=>count($p['enrollments'])];
        }catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw$e;}
    }
    /** Operator-only retirement of reviewed, empty legacy sections; never a calendar override. */
    public function retireEmptyLegacyBatch(array $approval,string $approvedHash,?Closure $fault=null):array
    {
        if(PHP_SAPI!=='cli'||$this->pdo->inTransaction())throw new DomainException('Legacy retirement requires an independent operator transaction.');
        $hash=Northbridge\Academic\CourseVersions::hash($approval);
        $now=new DateTimeImmutable('now',new DateTimeZone('UTC'));
        if(!preg_match('/^[a-f0-9]{64}$/D',$approvedHash)||!hash_equals($approvedHash,$hash)
            ||($approval['version']??null)!==1||($approval['operation']??null)!=='empty-legacy-section-retirement'
            ||($approval['ownerApproved']??null)!==true||($approval['revoked']??null)!==false
            ||empty($approval['ownerDecisionReference'])||($approval['actorId']??null)!==$this->actor
            ||!preg_match('/^[a-f0-9]{32}$/D',$approval['requestKey']??'')
            ||!isset($approval['expiresAtUtc'])||$now>=new DateTimeImmutable($approval['expiresAtUtc'])
            ||!isset($approval['issuedAtUtc'])||$now<new DateTimeImmutable($approval['issuedAtUtc']))throw new DomainException('Exact current owner/operator retirement approval is required.');
        if($approval['targetDatabase']!==$this->pdo->query('SELECT DATABASE()')->fetchColumn()
            ||$approval['serverUuid']!==$this->pdo->query('SELECT @@server_uuid')->fetchColumn())throw new DomainException('Retirement approval target mismatch.');
        $rows=$approval['sections']??[];$ids=array_column($rows,'CRN');
        if(!$rows||count($rows)!==($approval['expectedCount']??null)||count($ids)!==count(array_unique($ids))||count($rows)>100)throw new DomainException('Exact ordered retirement scope is required.');
        $sorted=$ids;sort($sorted,SORT_NUMERIC);if($ids!==$sorted)throw new DomainException('Retirement locks require ordered exact section identities.');
        $term=(int)($approval['semesterId']??0);$facultyIds=array_values(array_unique(array_map('intval',array_column($rows,'faculty_ID'))));sort($facultyIds,SORT_NUMERIC);
        $exceptions=$approval['nonTeachingExceptions']??[];
        foreach($exceptions as$e)if(($e['semesterId']??null)!==$term||($e['scope']??null)!=='non-teaching-this-term-only'||!in_array($e['facultyId']??0,$facultyIds,true))throw new DomainException('Non-teaching exception scope differs.');
        try{
            $this->pdo->beginTransaction();(new AdminUsers($this->pdo,$this->actor))->authorize(true);
            $q=$this->pdo->prepare('SELECT * FROM Semester WHERE semester_ID=? FOR UPDATE');$q->execute([$term]);$semester=$q->fetch();
            if(!$semester||$semester!==$approval['semester'])throw new DomainException('Semester evidence changed.');
            foreach($facultyIds as$id){$q=$this->pdo->prepare('SELECT faculty_ID FROM Faculty WHERE faculty_ID=? FOR UPDATE');$q->execute([$id]);if(!$q->fetchColumn())throw new DomainException('Faculty identity changed.');$q=$this->pdo->prepare('SELECT * FROM Faculty WHERE faculty_ID=?');$q->execute([$id]);$f=$q->fetch();$q=$this->pdo->prepare('SELECT * FROM Faculty_Department WHERE faculty_ID=? ORDER BY dept_ID FOR SHARE');$q->execute([$id]);if(!hash_equals($approval['facultyHashes'][$id]??'',Northbridge\Academic\CourseVersions::hash([$f,$q->fetchAll()])))throw new DomainException('Faculty appointment evidence changed.');}
            foreach($rows as$row){$q=$this->pdo->prepare('SELECT * FROM Course_Section WHERE CRN=? FOR UPDATE');$q->execute([$row['CRN']]);$current=$q->fetch();
                if($current!==$row|| (int)$current['semester_ID']!==$term||section_cancelled($this->pdo,(int)$row['CRN']))throw new DomainException('Retirement evidence is stale or already consumed.');
                $q=$this->pdo->prepare('SELECT * FROM Course WHERE course_ID=? FOR SHARE');$q->execute([$current['course_ID']]);$course=$q->fetch();
                if(!$course||$course['course_Type']!=='Graduate'||!hash_equals($approval['courseHashes'][$current['course_ID']]??'',Northbridge\Academic\CourseVersions::hash($course)))throw new DomainException('Legacy graduate course evidence changed.');
            }
            // Discover all physical CRN dependencies, including future additive evidence tables.
            $columns=$this->pdo->query("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND LOWER(COLUMN_NAME)='crn' ORDER BY TABLE_NAME")->fetchAll();
            foreach($columns as$c){$table=$c['TABLE_NAME'];$column=$c['COLUMN_NAME'];if($table==='Course_Section')continue;
                if(!preg_match('/^[A-Za-z0-9_]+$/D',$table.$column))throw new DomainException('Unsupported dependency identifier.');
                $q=$this->pdo->prepare("SELECT `$column` FROM `$table` WHERE `$column` IN (".implode(',',array_fill(0,count($ids),'?')).') FOR UPDATE');$q->execute($ids);
                if($q->fetch())throw new DomainException('Retirement blocked by existing academic or audit dependencies.');
            }
            $q=$this->pdo->prepare('SELECT semester_ID FROM Master_Schedule WHERE semester_ID=? FOR UPDATE');$q->execute([$term]);if($q->fetch())throw new DomainException('A saved schedule requires a separately reviewed retirement operation.');
            $receipts=[];$at=$now->format('Y-m-d H:i:s.u');
            foreach($rows as$i=>$row){$id=bin2hex(random_bytes(16));$request=substr(hash('sha256',$approval['requestKey'].':'.$row['CRN']),0,32);
                $e=['version'=>1,'kind'=>'reviewed-empty-legacy-section-retirement','targetDatabase'=>$approval['targetDatabase'],'serverUuid'=>$approval['serverUuid'],'CRN'=>(int)$row['CRN'],'semesterId'=>$term,'actorId'=>$this->actor,'actorSecurity'=>'Write','requestKey'=>$request,'batchRequestKey'=>$approval['requestKey'],'approvalHash'=>$hash,'ownerDecisionReference'=>$approval['ownerDecisionReference'],'before'=>$row,'nonTeachingExceptions'=>$exceptions,'recordedAtUtc'=>$at,'academicRecordsAltered'=>false,'notificationsRequired'=>false];
                $this->pdo->prepare('INSERT INTO NB_SectionCancellation VALUES(?,?,?,?,?,?,?,?)')->execute([$id,$row['CRN'],$term,$this->actor,$request,$at,json_encode($e,JSON_THROW_ON_ERROR),Northbridge\Academic\CourseVersions::hash($e)]);$receipts[]=$id;if($fault)$fault('section-'.($i+1));
            }
            schedule_sync_faculty_counts($this->pdo,$facultyIds);
            foreach($facultyIds as$id){$q=$this->pdo->prepare('SELECT faculty_Type FROM Faculty WHERE faculty_ID=?');$q->execute([$id]);$type=$q->fetchColumn();$q=$this->pdo->prepare('SELECT COUNT(*) FROM Course_Section cs WHERE cs.faculty_ID=? AND cs.semester_ID=?'.section_active_sql($this->pdo,'cs.'));$q->execute([$id,$term]);$count=(int)$q->fetchColumn();
                $exception=array_values(array_filter($exceptions,fn($e)=>$e['facultyId']===$id));
                if(($type==='Full-Time'&&$count>2)||($type==='Part-Time'&&$count!==1&&!($count===0&&count($exception)===1)))throw new DomainException('The resulting teaching workload lacks an exact approved exception.');
            }
            (new AdminUsers($this->pdo,$this->actor))->authorize(true);if($fault)$fault('before-commit');if(new DateTimeImmutable('now',new DateTimeZone('UTC'))>=new DateTimeImmutable($approval['expiresAtUtc']))throw new DomainException('Retirement approval expired.');$this->pdo->commit();return['retired'=>count($receipts),'receipts'=>$receipts,'approvalHash'=>$hash];
        }catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw$e;}
    }

}
