<?php
declare(strict_types=1);
require_once __DIR__.'/student-programs.php';
require_once __DIR__.'/student-program-policy.php';
require_once __DIR__.'/admin-permissions.php';require_once __DIR__.'/faculty-advising.php';require_once __DIR__.'/advisor-assignment.php';

/** Request history is separate from active declarations. All writers lock Student first. */
final class ProgramChanges
{
    public function __construct(private PDO $pdo){}
    private static function now(): string {return gmdate('Y-m-d H:i:s');}
    private static function today(): string {return (new DateTimeImmutable('now',new DateTimeZone('America/New_York')))->format('Y-m-d');}
    public function snapshot(int $sid): array
    {
        $service=new StudentPrograms($this->pdo,$sid);$student=$service->student();
        if(!$student)throw new StudentProgramDenied('Your student record could not be found.');
        $p=json_decode($student['profile_JSON']??'null',true,512,JSON_THROW_ON_ERROR);
        $q=$this->pdo->prepare('SELECT dept_ID FROM Undergraduate WHERE student_ID=?');$q->execute([$sid]);$dept=$q->fetchColumn();
        $q=$this->pdo->prepare('SELECT faculty_ID,date_Of_Appnt FROM Advisor WHERE student_ID=? ORDER BY faculty_ID');$q->execute([$sid]);$advisors=$q->fetchAll();
        $revision=0;try{$q=$this->pdo->prepare('SELECT COUNT(*) FROM NB_AdminProgramDeclaration WHERE student_ID=?');$q->execute([$sid]);$revision=(int)$q->fetchColumn();}catch(PDOException$e){if((int)($e->errorInfo[1]??0)!==1146)throw$e;}
        $q=$this->pdo->prepare("SELECT COUNT(*) FROM NB_ProgramChangeRequest WHERE student_ID=? AND status='Applied'");$q->execute([$sid]);$selfRevision=(int)$q->fetchColumn();$q=$this->pdo->prepare('SELECT COUNT(*) FROM NB_UndergraduateProgramCatalogBinding WHERE student_ID=?');$q->execute([$sid]);$catalogRevision=(int)$q->fetchColumn();
        return ['studentSelectionRevision'=>$selfRevision,'catalogBindingRevision'=>$catalogRevision,'declarationRevision'=>$revision,'primaryMajor'=>$student['major_ID']===null?null:(int)$student['major_ID'],'department'=>$dept===false||$dept===null?null:(int)$dept,'majors'=>$service->declarations('major'),'minors'=>$service->declarations('minor'),'advisors'=>$advisors,'advisorRevision'=>AdvisorAssignment::revision($this->pdo,$sid),'profile'=>array_intersect_key($p??[],array_flip(['major','minor','concentration','additionalMajors','additionalMinors']))];
    }
    public function selection(int $sid,string $kind,int $old,int $new): array
    {
        StudentPrograms::kind($kind);$service=new StudentPrograms($this->pdo,$sid);$student=$service->student();
        if(!$student||$student['student_Type']!=='Undergraduate')throw new StudentProgramDenied('Program changes require reviewed undergraduate program rules. Contact the registrar.');
        if($availability=$this->availability($sid))throw new StudentProgramDenied($availability);
        $from=$service->program($kind,$old);$to=$service->program($kind,$new);if($from&&isset($from['versionDepartment']))$from['dept_ID']=$from['versionDepartment'];if($to&&isset($to['versionDepartment']))$to['dept_ID']=$to['versionDepartment'];
        if(!$from||!$to||!$to['definition'])throw new StudentProgramDenied('Select a reviewed undergraduate program.');
        if(!in_array($old,array_map('intval',array_column($service->declarations($kind),'id')),true))throw new StudentProgramDenied('The program you want to replace is not a current declaration.');
        if($reason=$service->reason($kind,$new))throw new StudentProgramDenied($reason);
        $snapshot=$this->snapshot($sid);
        $primary=$kind==='major'&&(int)$student['major_ID']===$old;
        if($primary&&(int)$snapshot['department']!==(int)$from['dept_ID'])throw new StudentProgramDenied('Your primary department needs registrar review.');
        return compact('student','from','to','snapshot','primary')+['operation'=>'replace'];
    }
    public function additionSelection(int $sid,int $new,string $kind='major'): array
    {
        StudentPrograms::kind($kind);$service=new StudentPrograms($this->pdo,$sid);$student=$service->student();
        if(!$student||$student['student_Type']!=='Undergraduate')throw new StudentProgramDenied('Program additions require reviewed undergraduate rules.');
        if($availability=$this->availability($sid))throw new StudentProgramDenied($availability);
        if($reason=$service->reason($kind,$new))throw new StudentProgramDenied($reason);
        $to=$service->program($kind,$new);if(isset($to['versionDepartment']))$to['dept_ID']=$to['versionDepartment'];$rights=(new Northbridge\Academic\CourseVersions($this->pdo))->program($sid,$to['name'],$kind,Northbridge\Academic\program_amendment_current_term(),true);return ['student'=>$student,'from'=>null,'to'=>$to,'snapshot'=>$this->snapshot($sid),'primary'=>false,'operation'=>'add','initialMajor'=>$kind==='major'&&$student['major_ID']===null,'prospectiveRights'=>$rights];
    }
    public function removalSelection(int $sid,int $old,string $kind='major',bool $allowPrimary=false): array
    {
        StudentPrograms::kind($kind);$service=new StudentPrograms($this->pdo,$sid);$student=$service->student();
        if(!$student||$student['student_Type']!=='Undergraduate')throw new StudentProgramDenied('Program removal requires reviewed undergraduate rules.');
        if($availability=$this->availability($sid))throw new StudentProgramDenied($availability);
        if($reason=$service->consistencyReason())throw new StudentProgramDenied($reason);
        $majors=$service->declarations($kind);if(!$allowPrimary&&$kind==='major'&&count($majors)<2)throw new StudentProgramDenied('You must have at least two declared majors to remove a major.');
        if(!$allowPrimary&&$kind==='major'&&(int)$student['major_ID']===$old)throw new StudentProgramDenied('Your primary major cannot be removed. Use Change My Major to replace it.');
        if(!in_array($old,array_map('intval',array_column($majors,'id')),true))throw new StudentProgramDenied('Select one of your declared programs.');
        $from=$service->program($kind,$old);
        if(!$from||!$from['definition'])throw new StudentProgramDenied('This declaration needs registrar review before online removal.');
        $primary=$allowPrimary&&$kind==='major'&&(int)$student['major_ID']===$old;$replacement=null;
        if($primary){$remaining=array_values(array_filter($majors,static fn($m)=>(int)$m['id']!==$old));if($remaining){$replacement=$service->program('major',(int)$remaining[0]['id']);if(!$replacement||!$replacement['definition'])throw new StudentProgramDenied('The remaining major needs reviewed requirements.');$rights=(new Northbridge\Academic\CourseVersions($this->pdo))->program($sid,$replacement['name'],'major',Northbridge\Academic\program_amendment_current_term());$replacement['dept_ID']=$rights['department']??$replacement['dept_ID'];}}
        return ['student'=>$student,'from'=>$from,'to'=>null,'snapshot'=>$this->snapshot($sid),'primary'=>$primary,'primaryAfter'=>$replacement,'adminPrimaryRemoval'=>$allowPrimary,'operation'=>'remove'];
    }
    public function availability(int $sid): ?string
    {
        $q=$this->pdo->prepare("SELECT Status FROM Full_Time_Undergraduate WHERE student_ID=? UNION ALL SELECT Status FROM Part_Time_Undergraduate WHERE student_ID=?");$q->execute([$sid,$sid]);$statuses=$q->fetchAll(PDO::FETCH_COLUMN);
        return count($statuses)===1&&$statuses[0]!=='Former Student'?null:'Program changes are available to current undergraduate students. Contact the registrar.';
    }
    private function lockStudent(int $sid): void
    {
        $q=$this->pdo->prepare('SELECT student_ID FROM Student WHERE student_ID=? FOR UPDATE');$q->execute([$sid]);
        if(!$q->fetchColumn())throw new StudentProgramDenied('Student record not found.');
        $q=$this->pdo->prepare('SELECT student_ID FROM NB_AcademicStudent WHERE student_ID=? FOR UPDATE');$q->execute([$sid]);$q->fetchColumn();
    }
    public function submit(int $sid,string $kind,int $old,int $new,string $reason): int
    {
        return $this->createRequest($sid,$kind,$old,$new,$reason,'replace');
    }
    public function submitAddition(int $sid,int $new,string $reason,string $kind='major'): int
    {
        return $this->createRequest($sid,$kind,null,$new,$reason,'add');
    }
    public function submitRemoval(int $sid,int $old,string $reason,string $kind='major'): int
    {
        return $this->createRequest($sid,$kind,$old,null,$reason,'remove');
    }
    private function createRequest(int $sid,string $kind,?int $old,?int $new,string $reason,string $operation): int
    {
        $reason=trim($reason);if($reason===''||mb_strlen($reason)>1000)throw new StudentProgramDenied('Enter a reason of 1–1000 characters.');
        if($this->pdo->inTransaction())throw new LogicException('Independent transaction required.');
        try{
            $this->pdo->beginTransaction();$this->lockStudent($sid);$s=match($operation){'add'=>$this->additionSelection($sid,$new,$kind),'remove'=>$this->removalSelection($sid,$old,$kind),default=>$this->selection($sid,$kind,$old,$new)};
            $q=$this->pdo->prepare("SELECT request_ID FROM NB_ProgramChangeRequest WHERE student_ID=? AND program_Kind=? AND status='Pending'");$q->execute([$sid,$kind]);if($q->fetchColumn())throw new StudentProgramDenied('You already have a pending '.$kind.' request.');
            $before=$s['snapshot'];$pin=$this->catalogPin($s);if($pin!==null)$before['prospectiveCatalog']=$pin;$q=$this->pdo->prepare('INSERT INTO NB_ProgramChangeRequest(student_ID,program_Kind,request_Action,old_Major_ID,new_Major_ID,old_Minor_ID,new_Minor_ID,student_Reason,submitted_At,before_JSON) VALUES(?,?,?,?,?,?,?,?,?,?)');
            $q->execute([$sid,$kind,$operation,$kind==='major'?$old:null,$kind==='major'?$new:null,$kind==='minor'?$old:null,$kind==='minor'?$new:null,$reason,self::now(),json_encode($before,JSON_THROW_ON_ERROR)]);
            $id=(int)$this->pdo->lastInsertId();$this->pdo->commit();return $id;
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
    public function get(int $id,?int $sid=null): ?array
    {
        $q=$this->pdo->prepare("SELECT r.*,CONCAT_WS(' ',u.first_Name,u.middle_Name,u.last_Name) student_Name,COALESCE(om.major_Name,oi.minor_Name) old_Name,COALESCE(nm.major_Name,ni.minor_Name) new_Name,CONCAT_WS(' ',reviewer.first_Name,reviewer.last_Name) reviewer_Name FROM NB_ProgramChangeRequest r JOIN User u ON u.user_ID=r.student_ID LEFT JOIN Major om ON om.major_ID=r.old_Major_ID LEFT JOIN Major nm ON nm.major_ID=r.new_Major_ID LEFT JOIN Minor oi ON oi.minor_ID=r.old_Minor_ID LEFT JOIN Minor ni ON ni.minor_ID=r.new_Minor_ID LEFT JOIN User reviewer ON reviewer.user_ID=r.reviewed_By WHERE r.request_ID=?".($sid!==null?' AND r.student_ID=?':''));
        $q->execute($sid===null?[$id]:[$id,$sid]);return $q->fetch()?:null;
    }
    public function history(int $sid,string $kind): array
    {
        StudentPrograms::kind($kind);$q=$this->pdo->prepare('SELECT request_ID FROM NB_ProgramChangeRequest WHERE student_ID=? AND program_Kind=? ORDER BY request_ID DESC LIMIT 50');$q->execute([$sid,$kind]);return array_map(fn($id)=>$this->get((int)$id,$sid),$q->fetchAll(PDO::FETCH_COLUMN));
    }
    public function queue(string $status,int $page=1): array
    {
        if(!in_array($status,['Pending','Approved','Rejected','Applied'],true)||$page<1||$page>100000)throw new InvalidArgumentException('Invalid queue filter.');
        $q=$this->pdo->prepare('SELECT COUNT(*) FROM NB_ProgramChangeRequest WHERE status=?');$q->execute([$status]);$total=(int)$q->fetchColumn();$page=min($page,max(1,(int)ceil($total/25)));
        $q=$this->pdo->prepare('SELECT request_ID FROM NB_ProgramChangeRequest WHERE status=? ORDER BY submitted_At,request_ID LIMIT 25 OFFSET '.(($page-1)*25));$q->execute([$status]);
        return ['total'=>$total,'page'=>$page,'pages'=>max(1,(int)ceil($total/25)),'rows'=>array_map(fn($id)=>$this->get((int)$id),$q->fetchAll(PDO::FETCH_COLUMN))];
    }
    public function advisors(int $dept,?int $student=null): array
    {
        return FacultyAdvising::candidates($this->pdo,$dept,$student??0);
    }
    private function catalogPin(array $selection):?array
    {
        if(($selection['to']??null)===null)return null;
        $kind=$selection['to']['definition']['kind'];$rights=(new Northbridge\Academic\CourseVersions($this->pdo))->program((int)$selection['student']['student_ID'],$selection['to']['name'],$kind,Northbridge\Academic\program_amendment_current_term(),true);
        if(!isset($rights['publicationID']))return null;
        return ['packageKey'=>$rights['key'],'publicationHash'=>$rights['publicationHash'],'approvalHash'=>$rights['approvalHash'],'term'=>Northbridge\Academic\program_amendment_current_term()];
    }
    public function reviewSelection(array $r): array
    {
        $s=match($r['request_Action']??'replace'){
            'add'=>$this->additionSelection((int)$r['student_ID'],(int)($r['new_Major_ID']??$r['new_Minor_ID']),$r['program_Kind']),
            'remove'=>$this->removalSelection((int)$r['student_ID'],(int)($r['old_Major_ID']??$r['old_Minor_ID']),$r['program_Kind']),
            default=>$this->selection((int)$r['student_ID'],$r['program_Kind'],(int)($r['old_Major_ID']??$r['old_Minor_ID']),(int)($r['new_Major_ID']??$r['new_Minor_ID']))
        };
        $recorded=json_decode($r['before_JSON'],true,512,JSON_THROW_ON_ERROR);$pin=$recorded['prospectiveCatalog']??null;unset($recorded['prospectiveCatalog']);if(($pin!==null&&!is_array($pin))||Northbridge\Academic\CourseVersions::hash($pin??[])!==Northbridge\Academic\CourseVersions::hash($this->catalogPin($s)??[]))throw new StudentProgramDenied('The requested program catalog or its source approval changed. Submit a fresh reviewed request.');$current=$s['snapshot'];foreach(['studentSelectionRevision','catalogBindingRevision']as$key)if(!array_key_exists($key,$recorded)&&($current[$key]??0)===0)unset($current[$key]);if(!array_key_exists('declarationRevision',$recorded)&&($current['declarationRevision']??0)===0)unset($current['declarationRevision']);if(!array_key_exists('advisorRevision',$recorded)&&($current['advisorRevision']??0)===0)unset($current['advisorRevision']);if($current!=$recorded)throw new StudentProgramDenied('The student’s program or advisor record changed after submission. Reject this request and ask for a new one.');
        return $s;
    }
    public function preview(array $s,?string $concentration=null): array
    {
        $service=new Northbridge\Academic\DegreeAuditService($this->pdo);
        $audit=match($s['operation']){
            'add'=>$service->previewProgramAddition((int)$s['student']['student_ID'],$s['to']['name'],$concentration),
            'remove'=>$service->previewProgramRemoval((int)$s['student']['student_ID'],$s['from']['name'],!empty($s['adminPrimaryRemoval'])),
            default=>$service->previewProgramChange((int)$s['student']['student_ID'],$s['to']['definition']['kind'],$s['from']['name'],$s['to']['name'],$concentration)
        };
        if(!$audit||($audit['availability']!=='available'&&!(($s['primary']??false)&&($s['operation']??null)==='remove'&&($s['primaryAfter']??null)===null&&$audit['availability']==='major-not-declared')))throw new StudentProgramDenied('Degree audit needs registrar review.');
        return $audit;
    }
    /** Shared atomic addition used by direct Admin authorization and existing request approval. */
    public function applyAddition(array $selection,?int $admin,?Closure $fault=null,?int $request=null,?string $concentration=null):?array
    {
        if(!$this->pdo->inTransaction()||($selection['operation']??null)!=='add')throw new LogicException('A locked addition transaction is required.');
        if($admin===null)$this->authorizeStudent((int)$selection['student']['student_ID']);elseif(!admin_can_write($this->pdo,$admin,true))throw new StudentProgramDenied('Write Admin authorization is required.');
        $sid=(int)$selection['student']['student_ID'];$kind=$selection['to']['definition']['kind'];
        $s=$this->additionSelection($sid,(int)$selection['to']['id'],$kind);
        if($s['snapshot']!=$selection['snapshot']||($s['prospectiveRights']['key']??null)!==($selection['prospectiveRights']['key']??null))throw new StudentProgramDenied('Program, catalog or advisor records changed. Review a fresh declaration.');
        if($s['initialMajor']??false){
            $options=array_keys($s['to']['definition']['concentrations']??[]);
            if(($options&&!in_array($concentration,$options,true))||(!$options&&$concentration!==null&&$concentration!==''))throw new StudentProgramDenied('Select a reviewed concentration for the first major.');
        }
        $this->preview($s,$concentration);[, $column,,$link]=StudentPrograms::kind($kind);
        $this->pdo->prepare("INSERT INTO `$link`(student_ID,`$column`,date_Of_Choice) VALUES(?,?,?)")->execute([$sid,(int)$s['to']['id'],self::today()]);if($fault)$fault('declaration');
        $profile=json_decode($s['student']['profile_JSON'],true,512,JSON_THROW_ON_ERROR);
        if($s['initialMajor']??false){
            $this->pdo->prepare('UPDATE Student SET major_ID=? WHERE student_ID=? AND major_ID IS NULL')->execute([(int)$s['to']['id'],$sid]);
            $this->pdo->prepare('UPDATE Undergraduate SET dept_ID=? WHERE student_ID=? AND dept_ID IS NULL')->execute([(int)$s['to']['dept_ID'],$sid]);
            $profile['major']=$s['to']['name'];$profile['concentration']=$concentration?:null;
        }
        $this->persistDeclarationProfile($sid,$kind,$s,$profile);if($fault)$fault('profile');
        $binding=$admin===null?Northbridge\Academic\append_student_program_binding($this->pdo,$sid,$kind,(int)$s['to']['id'],'Bind',(int)$request):Northbridge\Academic\append_prospective_program_binding($this->pdo,$sid,$kind,(int)$s['to']['id'],Northbridge\Academic\program_amendment_current_term(),$admin,'new-declaration',$request);if($fault)$fault('binding');return $binding;
    }
    /** Remove a reviewed declaration inside the authenticated Admin transaction. */
    public function applyRemoval(array $selection,int $admin,?Closure $fault=null):void
    {
        if(!$this->pdo->inTransaction()||($selection['operation']??null)!=='remove')throw new LogicException('A locked removal transaction is required.');
        if(!admin_can_write($this->pdo,$admin,true))throw new StudentProgramDenied('Write Admin authorization is required.');
        $sid=(int)$selection['student']['student_ID'];$kind=$selection['from']['definition']['kind'];$old=(int)$selection['from']['id'];
        $fresh=$this->removalSelection($sid,$old,$kind,!empty($selection['adminPrimaryRemoval']));if($fresh!=$selection)throw new StudentProgramDenied('Program or advisor records changed. Review a fresh form.');
        $this->preview($fresh);[, $column,,$link]=StudentPrograms::kind($kind);
        $q=$this->pdo->prepare("DELETE FROM `$link` WHERE student_ID=? AND `$column`=?");$q->execute([$sid,$old]);if($q->rowCount()!==1)throw new StudentProgramDenied('The declaration changed.');if($fault)$fault('declaration');
        $profile=json_decode($fresh['student']['profile_JSON'],true,512,JSON_THROW_ON_ERROR);
        if($fresh['primary']){$replacement=$fresh['primaryAfter'];$this->pdo->prepare('UPDATE Student SET major_ID=? WHERE student_ID=?')->execute([$replacement['id']??null,$sid]);$this->pdo->prepare('UPDATE Undergraduate SET dept_ID=? WHERE student_ID=?')->execute([$replacement['dept_ID']??null,$sid]);$profile['major']=$replacement['name']??null;$profile['concentration']=null;if($fault)$fault('primary');}
        $this->persistDeclarationProfile($sid,$kind,$fresh,$profile);if((new StudentPrograms($this->pdo,$sid))->consistencyReason()!==null)throw new StudentProgramDenied('The resulting student program requires review.');if($fault)$fault('profile');
        // Existing immutable catalog rows remain historical evidence; no replacement rights are fabricated.
    }
    private function authorizeStudent(int $sid): void
    {
        if(($_SESSION['user_type']??null)!=='Student'||(int)($_SESSION['user_id']??0)!==$sid||!Northbridge\Account\Access::permitted($this->pdo,$sid,true))throw new StudentProgramDenied('Only the signed-in student may change these declarations.');
        $q=$this->pdo->prepare("SELECT user_Password FROM Login WHERE user_ID=? AND user_Type='Student' FOR UPDATE");$q->execute([$sid]);$hash=$q->fetchColumn();
        if(!is_string($hash)||!is_string($_SESSION['auth_version']??null)||!hash_equals(hash('sha256',$hash),$_SESSION['auth_version']))throw new StudentProgramDenied('Sign in again before changing a program.');
    }
    public function selectionVersion(int $sid,string $kind): string
    {
        $q=$this->pdo->prepare('SELECT binding_ID,evidence_JSON FROM NB_UndergraduateProgramCatalogBinding WHERE student_ID=? ORDER BY binding_ID');$q->execute([$sid]);$bindings=$q->fetchAll();
        $q=$this->pdo->prepare("SELECT COALESCE(MAX(request_ID),0) FROM NB_ProgramChangeRequest WHERE student_ID=? AND status='Applied'");$q->execute([$sid]);
        return Northbridge\Academic\CourseVersions::hash(['student'=>$sid,'kind'=>$kind,'term'=>Northbridge\Academic\program_amendment_current_term(),'snapshot'=>$this->snapshot($sid),'bindings'=>$bindings,'actions'=>$q->fetchColumn(),'catalog'=>(new StudentPrograms($this->pdo,$sid))->catalog($kind),'policy'=>student_program_self_service_policy()]);
    }
    /** Student authority is recorded as Student, never as an invented Admin approval. */
    public function applyStudent(int $sid,string $kind,string $operation,?int $old,?int $new,string $version,?string $concentration=null,string $note='',?Closure $fault=null):int
    {
        StudentPrograms::kind($kind);$policy=require __DIR__.'/../config/student-programs.php';
        if(!$policy['enabled']||$policy['mode']!=='student-self-service'||!in_array($operation,['add','replace','remove'],true)||!preg_match('/^[a-f0-9]{64}$/D',$version)||mb_strlen($note)>1000)throw new StudentProgramDenied('Review a valid program selection.');
        if($this->pdo->inTransaction())throw new LogicException('Independent student declaration transaction required.');
        try{
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');$this->pdo->beginTransaction();$this->lockStudent($sid);$this->authorizeStudent($sid);
            if(!hash_equals($this->selectionVersion($sid,$kind),$version))throw new StudentProgramDenied('Your programs or catalog changed. Reload before confirming.');
            $s=match($operation){'add'=>$this->additionSelection($sid,(int)$new,$kind),'remove'=>$this->removalSelection($sid,(int)$old,$kind),default=>$this->selection($sid,$kind,(int)$old,(int)$new)};
            $options=($s['primary']||($s['initialMajor']??false))?array_keys($s['to']['definition']['concentrations']??[]):[];
            if(($options&&!in_array($concentration,$options,true))||(!$options&&$concentration!==null&&$concentration!==''))throw new StudentProgramDenied('Select a valid concentration for the chosen primary major.');
            $this->preview($s,$concentration);$before=$s['snapshot'];$before['studentPolicy']=student_program_self_service_policy();
            $q=$this->pdo->prepare('INSERT INTO NB_ProgramChangeRequest(student_ID,program_Kind,request_Action,old_Major_ID,new_Major_ID,old_Minor_ID,new_Minor_ID,student_Reason,submitted_At,before_JSON,status) VALUES(?,?,?,?,?,?,?,?,?,?,\'Applying\')');
            $q->execute([$sid,$kind,$operation,$kind==='major'?$old:null,$kind==='major'?$new:null,$kind==='minor'?$old:null,$kind==='minor'?$new:null,trim($note)?:'Student self-service selection',self::now(),json_encode($before,JSON_THROW_ON_ERROR)]);$id=(int)$this->pdo->lastInsertId();
            if($operation==='add')$this->applyAddition($s,null,$fault,$id,$concentration);
            else{
                Northbridge\Academic\append_student_program_binding($this->pdo,$sid,$kind,(int)$old,'End',$id);
                [,$column,,$link]=StudentPrograms::kind($kind);$this->pdo->prepare("DELETE FROM `$link` WHERE student_ID=? AND `$column`=?")->execute([$sid,$old]);
                if($operation!=='remove')$this->pdo->prepare("INSERT INTO `$link`(student_ID,`$column`,date_Of_Choice) VALUES(?,?,?)")->execute([$sid,$new,self::today()]);
                $profile=json_decode($s['student']['profile_JSON'],true,512,JSON_THROW_ON_ERROR);
                if($s['primary']){$this->pdo->prepare('UPDATE Student SET major_ID=? WHERE student_ID=?')->execute([$new,$sid]);$this->pdo->prepare('UPDATE Undergraduate SET dept_ID=? WHERE student_ID=?')->execute([$s['to']['dept_ID'],$sid]);$profile['major']=$s['to']['name'];$profile['concentration']=$concentration?:null;}
                $this->persistDeclarationProfile($sid,$kind,$s,$profile);
                if($operation!=='remove')Northbridge\Academic\append_student_program_binding($this->pdo,$sid,$kind,(int)$new,'Bind',$id);
            }
            if($fault)$fault('student-programs');
            if($s['snapshot']['advisors']!==$this->snapshot($sid)['advisors'])throw new RuntimeException('Student selections must preserve advisor assignments.');
            if((new StudentPrograms($this->pdo,$sid))->consistencyReason()!==null)throw new RuntimeException('Post-selection identity is inconsistent.');
            $audit=(new Northbridge\Academic\DegreeAuditService($this->pdo))->audit($sid);if(($audit['availability']??null)!=='available')throw new StudentProgramDenied('The selected requirements need review. No changes were made.');
            $after=$this->snapshot($sid);$after['studentSelectionRevision']++;$after['studentPolicy']=student_program_self_service_policy();
            $q=$this->pdo->prepare("UPDATE NB_ProgramChangeRequest SET status='Applied',reviewed_At=?,decision_Note='Student self-service: 2026-11-26',after_JSON=? WHERE request_ID=? AND status='Applying' AND reviewed_By IS NULL");$q->execute([self::now(),json_encode($after,JSON_THROW_ON_ERROR),$id]);if($q->rowCount()!==1)throw new RuntimeException('Declaration journal changed.');
            if($fault)$fault('student-receipt');$this->authorizeStudent($sid);$this->pdo->commit();return$id;
        }catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw$e;}
    }
    private function persistDeclarationProfile(int $sid,string $kind,array $s,array $profile):void
    {
        $service=new StudentPrograms($this->pdo,$sid);
        if($kind==='minor'){
            $minorNames=array_column($service->declarations('minor'),'name');
            if($s['operation']==='replace'&&($profile['minor']??null)===$s['from']['name'])$profile['minor']=$s['to']['name'];
            elseif(!in_array($profile['minor']??null,$minorNames,true))$profile['minor']=$minorNames[0]??null;
        }
        foreach(['major'=>'additionalMajors','minor'=>'additionalMinors']as$type=>$key)$profile[$key]=array_values(array_diff(array_column($service->declarations($type),'name'),[$profile[$type]??null]));
        $this->pdo->prepare('UPDATE NB_AcademicStudent SET profile_JSON=? WHERE student_ID=?')->execute([json_encode($profile,JSON_THROW_ON_ERROR),$sid]);
    }
    public function decide(int $id,int $admin,string $decision,string $note,?int $advisor=null,?string $concentration=null,bool $requirementsReviewed=false): void
    {
        $note=trim($note);if(!in_array($decision,['Approved','Rejected'],true)||$note===''||mb_strlen($note)>1000)throw new StudentProgramDenied('Choose a decision and enter a note of 1–1000 characters.');
        if($this->pdo->inTransaction())throw new LogicException('Independent transaction required.');
        // Resolve ownership before beginning the transaction so a pre-lock consistent
        // read cannot freeze stale declarations while waiting for the Student lock.
        $owner=$this->pdo->prepare('SELECT student_ID FROM NB_ProgramChangeRequest WHERE request_ID=?');$owner->execute([$id]);$sid=$owner->fetchColumn();
        if($sid===false)throw new StudentProgramDenied('Request not found.');$sid=(int)$sid;
        try{
            $this->pdo->beginTransaction();
            if(!admin_can_write($this->pdo,$admin,true))throw new StudentProgramDenied('Only a write-enabled Admin may review program requests.');
            $this->lockStudent($sid);
            $q=$this->pdo->prepare('SELECT * FROM NB_ProgramChangeRequest WHERE request_ID=? FOR UPDATE');$q->execute([$id]);$r=$q->fetch();
            if(!$r||(int)$r['student_ID']!==$sid)throw new StudentProgramDenied('The request changed. Refresh and try again.');
            if($r['status']!=='Pending')throw new StudentProgramDenied('This request has already been reviewed.');
            $after=null;
            if($decision==='Approved'){
                if(!$requirementsReviewed)throw new StudentProgramDenied('Confirm that program requirements and admission restrictions were reviewed.');$versions=new Northbridge\Academic\CourseVersions($this->pdo);try{$catalogTransition=$versions->transitionManifest($r);}catch(DomainException$e){throw new StudentProgramDenied($e->getMessage());}
                $s=$this->reviewSelection($r);$kind=$r['program_Kind'];$old=(int)($s['from']['id']??0);$new=(int)($s['to']['id']??0);
                $options=($s['primary']||($s['initialMajor']??false))?array_keys($s['to']['definition']['concentrations']??[]):[];
                if($options&&!in_array($concentration,$options,true))throw new StudentProgramDenied('Select a reviewed concentration for the new primary major.');
                if(!$options&&$concentration!==null&&$concentration!=='')throw new StudentProgramDenied('This change does not accept a concentration.');
                if($s['primary']){
                    if(!$advisor)throw new StudentProgramDenied('Select a full-time advisor for the new major’s department.');
                    try{FacultyAdvising::lockFaculty($this->pdo,array_merge(array_column($s['snapshot']['advisors'],'faculty_ID'),[$advisor]));FacultyAdvising::validate($this->pdo,$advisor,$sid,(int)$s['to']['dept_ID']);}catch(DomainException$e){throw new StudentProgramDenied($e->getMessage());}
                }
                // Exercise the same evaluator before any update; it reuses actual completed history.
                if($s['operation']!=='add')$this->preview($s,$concentration);
                [$table,$column,,$link]=StudentPrograms::kind($kind);
                if($s['operation']==='add')$this->applyAddition($s,$admin,null,(int)$r['request_ID'],$concentration);else{
                if(in_array($s['operation'],['replace','remove'],true))$this->pdo->prepare("DELETE FROM `$link` WHERE student_ID=? AND `$column`=?")->execute([$sid,$old]);
                if($s['operation']!=='remove')$this->pdo->prepare("INSERT INTO `$link` VALUES(?,?,?)")->execute([$sid,$new,self::today()]);
                $profile=json_decode($s['student']['profile_JSON'],true,512,JSON_THROW_ON_ERROR);
                if($s['primary']){
                    $this->pdo->prepare('UPDATE Student SET major_ID=? WHERE student_ID=?')->execute([$new,$sid]);
                    $this->pdo->prepare('UPDATE Undergraduate SET dept_ID=? WHERE student_ID=?')->execute([$s['to']['dept_ID'],$sid]);
                    $this->pdo->prepare('DELETE FROM Advisor WHERE student_ID=?')->execute([$sid]);
                    $this->pdo->prepare('INSERT INTO Advisor VALUES(?,?,?)')->execute([$advisor,$sid,self::today()]);
                    AdvisorAssignment::record($this->pdo,$sid,$admin,'program-change',$s['snapshot']['advisors'],AdvisorAssignment::assignments($this->pdo,$sid));
                    $profile['major']=$s['to']['name'];$profile['concentration']=$concentration?:null;
                }
                $this->persistDeclarationProfile($sid,$kind,$s,$profile);
                }
                if($catalogTransition!==null)$versions->applyTransition($r,$catalogTransition,$admin);elseif($s['operation']==='replace')Northbridge\Academic\append_prospective_program_binding($this->pdo,$sid,$kind,$new,Northbridge\Academic\program_amendment_current_term(),$admin,'new-declaration',(int)$r['request_ID']);
                // Verify the actual post-change audit loads; rollback all fields if it cannot.
                $actual=(new Northbridge\Academic\DegreeAuditService($this->pdo))->audit($sid);
                if(!$actual||$actual['availability']!=='available')throw new RuntimeException('Updated audit unavailable.');
                $after=json_encode($this->snapshot($sid),JSON_THROW_ON_ERROR);
            }
            $q=$this->pdo->prepare('UPDATE NB_ProgramChangeRequest SET status=?,reviewed_At=?,reviewed_By=?,decision_Note=?,after_JSON=? WHERE request_ID=?');$q->execute([$decision,self::now(),$admin,$note,$after,$id]);
            $this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
