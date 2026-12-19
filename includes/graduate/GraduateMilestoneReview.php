<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/FixtureScope.php';
require_once __DIR__.'/Identity.php';
require_once __DIR__.'/MetadataRevision.php';
require_once __DIR__.'/../account/Access.php';

/** First-entry review events only; never academic approvals, grades or degree clearance. */
final class GraduateMilestoneReview
{
    public const PREFIX='workflow-review:';
    public function __construct(private \PDO $pdo,private int $actor) {}
    private static function hash(mixed $v):bool{return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;}
    public static function code(string $code):string
    {
        if(!preg_match('/^[a-z][a-z0-9-]{0,69}$/D',$code))throw new \DomainException('Select an exact supported review milestone.');return self::PREFIX.$code;
    }
    public static function eventHash(array $event):string{unset($event['eventHash']);return Identity::hash($event);}
    /** Recheck the current credential and role, including inside an event transaction. */
    public static function authenticatedActor(array $account,int $actor,array $session):bool
    {
        return $actor>0&&(int)($account['user_ID']??0)===$actor&&(int)($session['user_id']??0)===$actor
            &&in_array($account['user_Type']??null,['Faculty','Admin','Student'],true)&&($session['user_type']??null)===$account['user_Type']
            &&in_array($account['lock_var']??null,[0,'0'],true)&&is_string($account['user_Password']??null)&&$account['user_Password']!==''
            &&is_string($session['auth_version']??null)&&hash_equals(hash('sha256',$account['user_Password']),$session['auth_version']);
    }
    /** The pure review engine accepts only matched, protected rehearsal identities. */
    private static function scopeCandidate(array $scope):?string
    {
        if(($scope['testTarget']??null)==='northbridge_ow_rebuild_2026_147'&&($scope['syntheticOnly']??null)===true&&is_string($scope['programKey']??null)&&str_starts_with($scope['programKey'],'nb'))return '147';
        foreach(['133','135']as$n)if(is_string($scope['programKey']??null)&&str_starts_with($scope['programKey'],'synthetic'.$n.':')&&is_string($scope['sourceId']??null)&&str_starts_with($scope['sourceId'],'synthetic'.$n.':'))return$n;
        return null;
    }
    /** Exact current employment/appointment facts; no inferred expiry or supervisor authority. */
    public static function supervisorEligible(array $rows,string $today):bool
    {
        if(count($rows)!==1)return false;$r=$rows[0];
        $date=$r['date_Of_Appointment']??null;
        if(!is_string($date)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date))return false;
        $parsed=\DateTimeImmutable::createFromFormat('!Y-m-d',$date,new \DateTimeZone('America/New_York'));
        return $parsed!==false&&$parsed->format('Y-m-d')===$date&&$date<=$today
            &&($r['faculty_Type']??null)==='Full-Time'&&array_key_exists('partTimeId',$r)&&$r['partTimeId']===null
            &&is_numeric($r['percent_Time']??null)&&is_finite((float)$r['percent_Time'])&&(float)$r['percent_Time']>0;
    }
    /** Validate persisted review evidence before rendering it or accepting a next event. */
    public static function validateChain(array $scope,array $chain,\DateTimeImmutable $now):array
    {
        $scopeHash=Identity::hash($scope);$prior=null;$seen=[];$at=null;
        if(!array_is_list($chain))throw new \DomainException('Review evidence chain is malformed.');
        foreach($chain as$i=>$event){
            if(!is_array($event)||($event['kind']??null)!=='graduate-workflow-review-event'||($event['version']??null)!==1||($event['scopeHash']??null)!==$scopeHash
                ||($event['academicApproval']??null)!==false||($event['academicActivationAllowed']??null)!==false||($event['graduationReady']??null)!==false
                ||($event['previousHash']??null)!==($prior['eventHash']??null)||($event['eventHash']??null)!==self::eventHash($event)
                ||($i===0?($event['action']??null)!=='recommend':!in_array($event['action']??null,['approve','reject'],true))||$i>1)throw new \DomainException('Review evidence chain is stale or contradictory.');
            foreach(['studentId','assignmentId','programKey','versionHash','sourceId','sourceHash','milestoneCode']as$f)if(!array_key_exists($f,$scope)||($event[$f]??null)!==$scope[$f])throw new \DomainException('Review chain identity differs from its scope.');
            if(!is_int($event['actorId']??null)||$event['actorId']<1||$event['actorId']===$scope['studentId']
                ||($i===0&&(($event['actorRole']??null)!=='Faculty'||$event['actorId']!==$scope['supervisorId']))
                ||($i===1&&(($event['actorRole']??null)!=='Admin'||($event['actorSecurityLevel']??null)!=='Write'||$event['actorId']===$scope['supervisorId'])))throw new \DomainException('Review chain actor authority is invalid.');
            if(!is_string($event['artifactId']??null)||trim($event['artifactId'])===''||strlen($event['artifactId'])>200||!self::hash($event['artifactHash']??null)
                ||!is_string($event['reason']??null)||trim($event['reason'])===''||strlen($event['reason'])>2000)throw new \DomainException('Review chain artifact or reason is invalid.');
            if($prior!==null&&($event['artifactId']!==$prior['artifactId']||$event['artifactHash']!==$prior['artifactHash']))throw new \DomainException('Review chain artifact differs.');
            $time=is_string($event['recordedAt']??null)?strtotime($event['recordedAt']):false;
            if($time===false||$time>$now->getTimestamp()||$at!==null&&$time<$at||!self::hash($event['nonceHash']??null)||isset($seen[$event['nonceHash']]))throw new \DomainException('Review evidence chronology or nonce is invalid.');
            $seen[$event['nonceHash']]=true;$at=$time;$prior=$event;
        }
        return ['prior'=>$prior,'seen'=>$seen];
    }
    /** Pure preparation; reviewed scope is supplied only by the protected server gate. */
    public static function prepareEvent(array $scope,array $actor,array $chain,array $request,\DateTimeImmutable $now):array
    {
        self::code($scope['milestoneCode']??'');
        if(($scope['reviewed']??null)!==true||($scope['revoked']??null)!==false||($scope['researchEligibilityReviewed']??null)!==true
            ||!is_bool($scope['clinicalRequired']??null)||($scope['clinicalRequired']&&($scope['clinicalEligibilityReviewed']??null)!==true)
            ||($scope['writeAdminApprovalAllowed']??null)!==true||!is_int($scope['studentId']??null)||$scope['studentId']<1||!is_int($scope['assignmentId']??null)||$scope['assignmentId']<1
            ||!is_int($scope['supervisorId']??null)||$scope['supervisorId']<1||self::scopeCandidate($scope)===null)throw new \DomainException('Exact reviewed supervision and source scope is required.');
        foreach(['versionHash','assignmentHash','sourceHash']as$f)if(!self::hash($scope[$f]??null))throw new \DomainException('Exact source, assignment and version hashes required.');
        if(!is_int($actor['id']??null)||$actor['id']<1||($actor['accountAllowed']??null)!==true)throw new \DomainException('Authenticated permitted review actor required.');
        $action=$request['action']??null;
        $faculty=$actor['role']==='Faculty'&&$actor['id']===$scope['supervisorId']&&($actor['fullTime']??null)===true&&($actor['departmentEligible']??null)===true;
        $admin=$actor['role']==='Admin'&&($actor['securityLevel']??null)==='Write';
        if(!($action==='recommend'&&$faculty)&&!(in_array($action,['approve','reject'],true)&&$admin))throw new \DomainException('Your role or assignment does not authorize this review action.');
        if($actor['id']===$scope['studentId']||$admin&&$actor['id']===$scope['supervisorId'])throw new \DomainException('The student or recommending Faculty cannot approve their own review.');
        if(!is_string($request['nonce']??null)||!preg_match('/^[a-f0-9]{48,64}$/D',$request['nonce'])
            ||!is_string($request['artifactId']??null)||trim($request['artifactId'])===''||strlen($request['artifactId'])>200||!self::hash($request['artifactHash']??null)
            ||!is_string($request['reason']??null)||trim($request['reason'])===''||strlen($request['reason'])>2000
            ||!array_key_exists('expectedPriorHash',$request)||$request['expectedPriorHash']!==null&&!self::hash($request['expectedPriorHash']))throw new \DomainException('A valid one-use form, artifact and review reason are required.');
        $scopeHash=Identity::hash($scope);$validated=self::validateChain($scope,$chain,$now);$prior=$validated['prior'];$seen=$validated['seen'];
        if($request['expectedPriorHash']!==($prior['eventHash']??null))throw new \DomainException('This review form is stale. Reload before submitting.');
        $nonceHash=Identity::hash([$actor['id'],$scope['assignmentId'],$scope['milestoneCode'],$request['nonce']]);
        if(isset($seen[$nonceHash]))throw new \DomainException('This review form was already used.');
        if($action==='recommend'&&$prior!==null||$action!=='recommend'&&($prior===null||$prior['action']!=='recommend'))throw new \DomainException('A first Faculty recommendation and one Admin decision are required; corrections are separate.');
        if($prior!==null&&($prior['artifactHash']!==$request['artifactHash']||$prior['artifactId']!==$request['artifactId']))throw new \DomainException('The decision must reference the exact recommended artifact.');
        $e=['version'=>1,'kind'=>'graduate-workflow-review-event','scopeHash'=>$scopeHash,'studentId'=>$scope['studentId'],'assignmentId'=>$scope['assignmentId'],'programKey'=>$scope['programKey'],'versionHash'=>$scope['versionHash'],'sourceId'=>$scope['sourceId'],'sourceHash'=>$scope['sourceHash'],'milestoneCode'=>$scope['milestoneCode'],
            'actorId'=>$actor['id'],'actorRole'=>$actor['role'],'actorSecurityLevel'=>$actor['securityLevel']??null,'action'=>$action,'artifactId'=>$request['artifactId'],'artifactHash'=>$request['artifactHash'],'reason'=>$request['reason'],'nonceHash'=>$nonceHash,'previousHash'=>$prior['eventHash']??null,'recordedAt'=>$now->format(DATE_ATOM),'academicApproval'=>false,'academicActivationAllowed'=>false,'graduationReady'=>false];
        $e['eventHash']=self::eventHash($e);return$e;
    }
    private function context(int $id,string $code,bool $write):array
    {
        self::code($code);
        $database=$this->pdo->query('SELECT DATABASE()')->fetchColumn();
        if(!in_array($database,['northbridge_ow_rebuild_2026_133','northbridge_ow_rebuild_2026_135','northbridge_ow_rebuild_2026_147'],true))throw new \DomainException('Graduate milestone reviews are not activated in this environment.');
        $candidate=$database==='northbridge_ow_rebuild_2026_147'?'147':($database==='northbridge_ow_rebuild_2026_135'?'135':'133');
        $packet=$candidate==='147'?FixtureScope::integration147($this->pdo):FixtureScope::packet($this->pdo);
        if($packet===null)throw new \DomainException('Graduate milestone reviews require a current isolated fixture scope.');
        $q=$this->pdo->prepare('SELECT * FROM NB_GraduateAssignment WHERE assignment_ID=?'.($write?' FOR UPDATE':''));$q->execute([$id]);$assignment=$q->fetch(\PDO::FETCH_ASSOC);
        if(!$assignment||$assignment['approval_Status']!=='approved')throw new \DomainException('An exact reviewed graduate assignment is required.');
        $scope=$packet['milestoneReviews'][(string)$id][$code]??null;
        if(is_array($scope)){if(isset($scope['milestoneCode'])&&$scope['milestoneCode']!==$code)throw new \DomainException('Exact milestone scope differs.');$scope['milestoneCode']=$code;}
        $q=$this->pdo->prepare('SELECT * FROM NB_GraduateProgramVersion WHERE program_Key=?'.($write?' FOR SHARE':''));$q->execute([$assignment['program_Key']]);$program=$q->fetch(\PDO::FETCH_ASSOC);
        if($program)MetadataRevision::assertReadable($this->pdo,'program',$program);
        if(!is_array($scope)||self::scopeCandidate($scope)!==$candidate||!$program||!($candidate==='147'?FixtureScope::student147($this->pdo,(int)$assignment['student_ID'],$program):FixtureScope::student($this->pdo,(int)$assignment['student_ID'],$program)&&FixtureScope::source($this->pdo,$program['source_ID'])))throw new \DomainException('This student has no independently reviewed supervision scope.');
        $q=$this->pdo->prepare('SELECT * FROM NB_GraduateSource WHERE source_ID=?'.($write?' FOR SHARE':''));$q->execute([$program['source_ID']]);$source=$q->fetch(\PDO::FETCH_ASSOC);
        if(!$source||!($candidate==='147'?$source['review_Status']==='verified'&&in_array($source['authority'],['northbridge','official'],true):$source['authority']==='synthetic')||($scope['studentId']??null)!==(int)$assignment['student_ID']||($scope['assignmentId']??null)!==$id||($scope['programKey']??null)!==$assignment['program_Key']
            ||($scope['versionHash']??null)!==Identity::hash($program)||($scope['assignmentHash']??null)!==Identity::hash($assignment)||($scope['sourceId']??null)!==$program['source_ID']||($scope['sourceHash']??null)!==Identity::hash($source))throw new \DomainException('The reviewed program, source or assignment changed.');
        $scope['milestoneCode']=$code;
        if($candidate==='147'){require_once __DIR__.'/OfferingAuthorization.php';if(($scope['supervisorFactsHash']??null)!==Identity::hash(OfferingAuthorization::facultyFacts($this->pdo,$scope['supervisorId'])))throw new \DomainException('The synthetic planning-review supervisor changed.');}
        if(!\Northbridge\Account\Access::permitted($this->pdo,$this->actor,$write))throw new \DomainException('Your account is not authorized for this review.');
        $q=$this->pdo->prepare('SELECT u.user_ID,u.user_Type,l.user_Password,l.lock_var FROM User u JOIN Login l ON l.user_ID=u.user_ID AND l.user_Type=u.user_Type WHERE u.user_ID=?'.($write?' FOR SHARE':''));$q->execute([$this->actor]);$account=$q->fetch(\PDO::FETCH_ASSOC);
        if(!$account||!self::authenticatedActor($account,$this->actor,$_SESSION??[]))throw new \DomainException('Your graduate review session is no longer valid. Please sign in again.');
        $role=$account['user_Type'];$actor=['id'=>$this->actor,'role'=>$role,'accountAllowed'=>true];
        if($role==='Admin'){$q=$this->pdo->prepare('SELECT security_Level FROM Admin WHERE admin_ID=?'.($write?' FOR SHARE':''));$q->execute([$this->actor]);$actor['securityLevel']=$q->fetchColumn();}
        // Keep the exact employment and department membership stable until the event commits.
        // Lock real joined rows, not an aggregate result that cannot protect appointment changes.
        $today=(new \DateTimeImmutable('now',new \DateTimeZone('America/New_York')))->format('Y-m-d');
        $q=$this->pdo->prepare("SELECT f.faculty_ID,f.faculty_Type,fd.dept_ID,fd.percent_Time,fd.date_Of_Appointment,pt.faculty_ID AS partTimeId FROM Full_Time_Faculty ft JOIN Faculty f USING(faculty_ID) JOIN Faculty_Department fd USING(faculty_ID) LEFT JOIN Part_Time_Faculty pt USING(faculty_ID) WHERE f.faculty_ID=? AND f.faculty_Type='Full-Time' AND fd.dept_ID=? AND fd.percent_Time>0 AND fd.date_Of_Appointment<=? AND pt.faculty_ID IS NULL".($write?' FOR SHARE':''));$q->execute([$scope['supervisorId']??0,$scope['departmentId']??0,$today]);$eligibleSupervisor=self::supervisorEligible($q->fetchAll(\PDO::FETCH_ASSOC),$today);
        if(!$eligibleSupervisor)throw new \DomainException('The reviewed supervisor appointment is no longer eligible.');
        if($role==='Faculty'){$actor['fullTime']=$eligibleSupervisor;$actor['departmentEligible']=$eligibleSupervisor;}
        if(!($role==='Admin'||$role==='Faculty'&&$this->actor===($scope['supervisorId']??null)||$role==='Student'&&$this->actor===(int)$assignment['student_ID']))throw new \DomainException('You cannot access another student’s graduate review.');
        $q=$this->pdo->prepare('SELECT * FROM NB_GraduateMilestoneEvidence WHERE assignment_ID=? AND milestone_Code=? ORDER BY evidence_ID');$q->execute([$id,self::code($code)]);$chain=[];
        foreach($q->fetchAll(\PDO::FETCH_ASSOC)as$row){if($row['approval_Status']!=='pending')throw new \DomainException('Workflow review evidence is inconsistent.');$chain[]=json_decode($row['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);}
        return['scope'=>$scope,'actor'=>$actor,'chain'=>$chain,'assignment'=>$assignment];
    }
    public function view(int $id,string $code):array
    {
        $v=$this->context($id,$code,false);$validated=self::validateChain($v['scope'],$v['chain'],new \DateTimeImmutable('now',new \DateTimeZone('America/New_York')));$last=$validated['prior'];
        return['assignmentId'=>$id,'milestoneCode'=>$code,'studentId'=>$v['scope']['studentId'],'actorRole'=>$v['actor']['role'],'securityLevel'=>$v['actor']['securityLevel']??null,'events'=>$v['chain'],'priorHash'=>$last['eventHash']??null,'nextAction'=>$last===null?'recommend':($last['action']==='recommend'?'decision':null),'academicApproval'=>false,'academicActivationAllowed'=>false];
    }
    public function append(int $id,string $code,string $action,string $artifactId,string $artifactHash,string $reason,string $nonce,?string $expectedPriorHash,?\Closure $fault=null):array
    {
        if($this->pdo->inTransaction())throw new \LogicException('Review write requires its own atomic transaction.');
        $this->pdo->beginTransaction();
        try{$v=$this->context($id,$code,true);$e=self::prepareEvent($v['scope'],$v['actor'],$v['chain'],compact('action','artifactId','artifactHash','reason','nonce','expectedPriorHash'),new \DateTimeImmutable('now',new \DateTimeZone('America/New_York')));
            $q=$this->pdo->prepare("INSERT INTO NB_GraduateMilestoneEvidence(assignment_ID,milestone_Code,approval_Status,evidence_JSON) VALUES(?,?,'pending',?)");$q->execute([$id,self::code($code),json_encode($e,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION)]);if($fault)$fault('inserted');$this->pdo->commit();return$e;
        }catch(\Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw$e;}
    }
}
