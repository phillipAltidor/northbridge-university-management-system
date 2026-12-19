<?php
declare(strict_types=1);
require_once __DIR__.'/section-cancellation.php';
require_once __DIR__.'/master-schedule-management.php';

/** Composition of the existing writers; unavailable without exact private owner approval. */
final class SpringStaffingOperation
{
    public function __construct(private PDO $pdo, private int $actor) {}
    public static function hash(mixed $value): string
    {
        $sort = static function(mixed $v) use (&$sort): mixed {
            if (!is_array($v)) return $v;
            if (!array_is_list($v)) ksort($v, SORT_STRING);
            return array_map($sort, $v);
        };
        return hash('sha256', json_encode($sort($value), JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
    }
    public static function codeHash(): string
    {
        $files=['includes/spring-staffing-operation.php','admin/cancel-section.php','includes/spring-staffing-page.php','includes/section-management.php','includes/section-cancellation.php','includes/master-schedule-management.php','includes/admin-users.php','config/registration-windows.php','config/section-creation.php'];
        $pins=[]; foreach($files as $file) $pins[$file]=hash_file('sha256',dirname(__DIR__).'/'.$file);
        return self::hash($pins);
    }
    /** Scope fingerprint, without passwords or personal profiles. Read within the caller's locks. */
    public function stateHash(): string
    {
        $tables=['Course','NB_AcademicCourse','Faculty','Faculty_Department','Full_Time_Faculty','Part_Time_Faculty','Department','Semester','Room','Building','Lecture','Lab','Course_Section','NB_AcademicSection','NB_AcademicMeeting','Enrollment','NB_SectionCancellation','NB_FacultyAllocationChange','NB_GraduateOfferingReceipt','Master_Schedule'];
        $pins=[];
        foreach($tables as $table){
            $rows=$this->pdo->query('SELECT * FROM `'.$table.'`')->fetchAll(PDO::FETCH_ASSOC);
            $encoded=array_map(static fn($r)=>self::hash($r),$rows); sort($encoded,SORT_STRING);
            $pins[$table]=self::hash($encoded);
        }
        return self::hash($pins);
    }
    public function approval(): array
    {
        $file=getenv('NORTHBRIDGE_SPRING_STAFFING_FILE'); $pin=getenv('NORTHBRIDGE_SPRING_STAFFING_SHA256');
        if(!$file||!is_string($pin)||!preg_match('/^[a-f0-9]{64}$/D',$pin)||!is_readable($file)) throw new DomainException('Exact Spring staffing execution approval is not configured.');
        $raw=file_get_contents($file);
        if(!hash_equals($pin,hash('sha256',$raw))) throw new DomainException('Spring staffing approval changed or was revoked.');
        $p=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        if(($p['version']??null)!==1||($p['scope']??null)!=='spring-seven-staffing-only'||($p['ownerApproved']??null)!==true||($p['revoked']??true)!==false||($p['notBefore']??PHP_INT_MAX)>time()||($p['expiresAt']??0)<=time()) throw new DomainException('Spring staffing approval is expired, revoked or incomplete.');
        if(($p['actorId']??null)!==$this->actor||($p['targetDatabase']??null)!==$this->pdo->query('SELECT DATABASE()')->fetchColumn()||($p['targetServerUuid']??null)!==$this->pdo->query('SELECT @@server_uuid')->fetchColumn()||(int)($p['targetPort']??0)!==(int)$this->pdo->query('SELECT @@port')->fetchColumn()) throw new DomainException('Spring staffing approval actor or target mismatch.');
        if(!hash_equals($p['codeHash']??'',self::codeHash())||!is_string($p['ownerDecisionReference']??null)||trim($p['ownerDecisionReference'])===''||!preg_match('/^[a-f0-9]{32}$/D',$p['requestKey']??'')) throw new DomainException('Spring staffing code or owner evidence differs.');
        $operations=$p['orderedOperations']??[];
        if(count($operations)!==118||count($p['teachingDesignations']??[])!==7||!hash_equals($p['orderedOperationsSHA256']??'',self::hash($operations))) throw new DomainException('The exact approved 118-operation packet is required.');
        foreach($operations as $i=>$operation){
            $expected=$i<111?'not-offered-spring-2027-existing-service':($i<117?'reassign-existing-section':'create-existing-course-section');
            if(($operation['action']??null)!==$expected) throw new DomainException('Spring operation ordering differs.');
        }
        return $p;
    }
    public function completed(array $p): bool
    {
        $key=substr(hash('sha256',$p['requestKey'].':'.$p['orderedOperations'][0]['CRN']),0,32);
        $q=$this->pdo->prepare('SELECT COUNT(*) FROM NB_SectionCancellation WHERE request_Key=?');$q->execute([$key]);
        return (int)$q->fetchColumn()>0;
    }
    public function review(): array
    {
        (new AdminUsers($this->pdo,$this->actor))->authorize();
        $p=$this->approval();
        if(!$this->completed($p)&&!hash_equals($p['beforeStateHash'],$this->stateHash())) throw new DomainException('Scheduling records changed. This approval needs a fresh review.');
        return $p;
    }
    /** Fault/observation closure is server-internal only. All writes use the normal existing services. */
    public function execute(string $approvedHash,bool $confirmed,?Closure $observer=null): array
    {
        if($this->pdo->inTransaction()) throw new LogicException('Spring staffing requires an independent transaction.');
        (new AdminUsers($this->pdo,$this->actor))->authorize(true);
        $p=$this->approval();
        if(!$confirmed||!hash_equals(self::hash($p),$approvedHash)) throw new DomainException('Confirm the exact approved Spring staffing operation.');
        $lock='nb-section-create:'.$p['targetDatabase'];$q=$this->pdo->prepare('SELECT GET_LOCK(?,5)');$q->execute([$lock]);
        if((int)$q->fetchColumn()!==1) throw new DomainException('Scheduling creation is busy. Review and retry.');
        try{
            $this->pdo->beginTransaction();
            $this->pdo->query('SELECT semester_ID FROM Semester WHERE semester_ID=2 FOR UPDATE')->fetchAll();
            // Lock all affected Spring/resource records before reading the immutable approval snapshot.
            $this->pdo->query('SELECT faculty_ID FROM Faculty ORDER BY faculty_ID FOR UPDATE')->fetchAll();
            $this->pdo->query('SELECT CRN FROM Course_Section WHERE semester_ID=2 ORDER BY CRN FOR UPDATE')->fetchAll();
            if($this->completed($p)) throw new DomainException('This Spring staffing operation was already committed.');
            if(!hash_equals($p['beforeStateHash'],$this->stateHash())) throw new DomainException('Scheduling records changed. No coordinated change was committed.');
            $enrollments=$this->pdo->query('SELECT * FROM Enrollment ORDER BY student_ID,semester_ID,CRN')->fetchAll();
            $cancel=new SectionCancellation($this->pdo,$this->actor);$sections=new SectionManagement($this->pdo,$this->actor);$receipts=[];
            $reason='Owner-approved Northbridge project decision: not offered Spring 2027; no enrolled students. Batch '.$approvedHash.'; operations '.$p['orderedOperationsSHA256'].'; server '.$p['targetServerUuid'].'. Project teaching designations: 200338/ED4220/163195;200339/ED5925H2020/163200;200344/PH4790/162991;200345/PH3600/163042;200349/MC2901/162947;200350/VA2020/162986;200340/ED4200/991470224 including documented field-component responsibility; no external credentials or field placements certified.';
            foreach(array_slice($p['orderedOperations'],0,111) as $i=>$operation){
                $crn=(int)$operation['CRN'];$preview=$cancel->preview($crn,true);
                if($preview['enrollments']||$preview['issues']||$preview['context']['section']!==$operation['sectionBefore']||!hash_equals($operation['sectionVersion'],$preview['version'])) throw new DomainException('A reviewed legacy section or academic dependency changed.');
                $request=substr(hash('sha256',$p['requestKey'].':'.$crn),0,32);
                $receipts[]=$cancel->save($crn,$operation['sectionVersion'],$reason,true,$request,null,true)['id'];
                if($observer)$observer('nonoffering-'.($i+1),$this->pdo);
            }
            foreach(array_slice($p['orderedOperations'],111,6) as $i=>$operation){
                $sections->update((int)$operation['CRN'],$operation['expectedSectionHash'],['faculty_ID'=>$operation['newFacultyId']],'faculty',null,true);
                if($observer)$observer('reassignment-'.($i+1),$this->pdo);
            }
            $new=$p['orderedOperations'][117];
            $created=$sections->create($new['input'],$new['creationContextHash'],false,$observer?fn()=>$observer('section-inserted',$this->pdo):null,false,true);
            foreach($p['teachingDesignations'] as $designation){
                // Audited project designation; not an external qualification or production graduate authority.
                $crn=(int)$designation['CRN'];
                $data=['kind'=>'owner-approved-project-teaching-designation','approvalHash'=>$approvedHash,'orderedOperationsHash'=>$p['orderedOperationsSHA256'],'serverUuid'=>$p['targetServerUuid'],'targetDatabase'=>$p['targetDatabase'],'actorId'=>$this->actor,'ownerDecisionReference'=>$p['ownerDecisionReference'],'designation'=>$designation];
                $this->pdo->prepare('INSERT INTO Course_Section_Update_Log(CRN,admin_ID,before_Data,after_Data) VALUES(?,?,?,?)')->execute([$crn,$this->actor,'{}',json_encode($data,JSON_THROW_ON_ERROR)]);
            }
            if($enrollments!==$this->pdo->query('SELECT * FROM Enrollment ORDER BY student_ID,semester_ID,CRN')->fetchAll()) throw new DomainException('Enrollment preservation check failed.');
            $physical=(int)$this->pdo->query('SELECT COUNT(*) FROM Course_Section WHERE semester_ID=2')->fetchColumn();
            $active=(int)$this->pdo->query('SELECT COUNT(*) FROM Course_Section WHERE semester_ID=2'.section_active_sql($this->pdo))->fetchColumn();
            if($physical!==599||$active!==488||(int)$this->pdo->query('SELECT COUNT(*) FROM Enrollment WHERE semester_ID=2')->fetchColumn()!==263||(int)$this->pdo->query('SELECT COUNT(*) FROM Master_Schedule WHERE semester_ID=2')->fetchColumn()!==0) throw new DomainException('Coordinated Spring reconciliation failed.');
            foreach($p['teachingDesignations'] as $designation){$q=$this->pdo->prepare('SELECT COUNT(*) FROM Course_Section WHERE semester_ID=2 AND faculty_ID=?'.section_active_sql($this->pdo));$q->execute([$designation['facultyId']]);if((int)$q->fetchColumn()!==1) throw new DomainException('The seven Part-Time workloads must each contain one active section.');}
            $validation=(new MasterScheduleManagement($this->pdo,$this->actor))->preview(2,true);
            if($observer)$observer('validated',$this->pdo);
            if(!hash_equals($p['expectedRemainingIssuesHash'],self::hash($validation['issues']))) throw new DomainException('Unexpected Spring validator issue; the complete staffing transaction was rolled back.');
            if($observer)$observer('before-commit',$this->pdo);
            (new AdminUsers($this->pdo,$this->actor))->authorize(true);
            if(!hash_equals($approvedHash,self::hash($this->approval()))) throw new DomainException('Execution approval changed before commit.');
            $this->pdo->commit();
            return ['newCRN'=>$created,'nonofferingReceiptIds'=>$receipts,'physicalSpring'=>$physical,'activeSpring'=>$active,'springEnrollments'=>263,'masterScheduleSaved'=>false,'remainingValidatorIssues'=>$validation['issues']];
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
        finally{$this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
    }
}
