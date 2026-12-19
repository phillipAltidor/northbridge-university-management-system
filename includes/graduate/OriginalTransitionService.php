<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/MetadataRevision.php';
require_once __DIR__.'/OriginalTransition.php';
require_once __DIR__.'/CourseVersion.php';
require_once __DIR__.'/FixtureScope.php';
require_once __DIR__.'/Repository.php';
require_once __DIR__.'/../admin-permissions.php';
require_once __DIR__.'/CreditRecording.php';

/** Reviewed additive legacy-parent coexistence. Never rewrites original academic facts. */
final class OriginalTransitionService
{
    public function __construct(private \PDO $pdo,private int $actor){}
    private static function sha(mixed $v):bool{return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;}
    private function authorize(bool $write=false):void{require_once __DIR__.'/../admin-users.php';(new \AdminUsers($this->pdo,$this->actor))->authorize($write);}
    private static function now():\DateTimeImmutable{return new \DateTimeImmutable('now',new \DateTimeZone('America/New_York'));}
    private static function one(\PDO $pdo,string $sql,array $args=[]):?array{$q=$pdo->prepare($sql);$q->execute($args);return$q->fetch(\PDO::FETCH_ASSOC)?:null;}
    private static function many(\PDO $pdo,string $sql,array $args=[]):array{$q=$pdo->prepare($sql);$q->execute($args);return$q->fetchAll(\PDO::FETCH_ASSOC);}
    /** Independent history foreign keys must retain the CRN's exact physical course and semester. */
    public static function validateHistoricalSection(array $history,?array $section):void
    {
        if(!$section||!is_string($history['course_ID']??null)||$history['course_ID']===''||($section['course_ID']??null)!==$history['course_ID']
            ||(int)($history['CRN']??0)<1||(int)($section['CRN']??0)!==(int)$history['CRN']||(int)($history['semester_ID']??0)<1||(int)($section['semester_ID']??0)!==(int)$history['semester_ID'])throw new \DomainException('Recorded graduate history contradicts its exact course section identity; registrar review is required.');
    }
    /** Private factual capture helper, never an approval. No credential values are selected. */
    public static function capture(\PDO $pdo,int $sid,bool $lock=false):array
    {
        if($sid<1||$lock&&!$pdo->inTransaction())throw new \DomainException('An exact locked graduate identity is required.');
        $share=$lock?' FOR SHARE':'';$update=$lock?' FOR UPDATE':'';
        $student=self::one($pdo,'SELECT * FROM Student WHERE student_ID=?'.$update,[$sid]);
        $graduate=self::one($pdo,'SELECT * FROM Graduate_Student WHERE student_ID=?'.$update,[$sid]);
        $user=self::one($pdo,'SELECT user_ID,user_Type FROM User WHERE user_ID=?'.$share,[$sid]);
        $login=self::one($pdo,'SELECT user_ID,user_Type,lock_var FROM Login WHERE user_ID=?'.$share,[$sid]);
        $ft=self::one($pdo,'SELECT * FROM Full_Time_Graduate WHERE student_ID=?'.$share,[$sid]);$pt=self::one($pdo,'SELECT * FROM Part_Time_Graduate WHERE student_ID=?'.$share,[$sid]);
        $ug=self::one($pdo,'SELECT student_ID FROM Undergraduate WHERE student_ID=?'.$share,[$sid]);
        $degree=match($graduate['Program']??null){"Master's"=>'Masters','PhD'=>'PhD',default=>null};
        $employment=$graduate['graduate_Student_Type']??null;
        if(!$student||$student['student_Type']!=='Graduate'||!$degree||!$user||$user['user_Type']!=='Student'||!$login||$login['user_Type']!=='Student'||$ug
            ||!in_array($employment,['Full-Time','Part-Time'],true)||($employment==='Full-Time'?(!$ft||$pt):(!$pt||$ft)))throw new \DomainException('Graduate identity and exactly one recorded employment subtype require review.');
        $profile=self::one($pdo,'SELECT * FROM NB_AcademicStudent WHERE student_ID=?'.$share,[$sid]);
        $history=self::many($pdo,'SELECT h.*,c.course_Credits,se.semester_Name FROM Student_History h JOIN Course c ON c.course_ID=h.course_ID JOIN Semester se ON se.semester_ID=h.semester_ID WHERE h.student_ID=? ORDER BY h.semester_ID,h.CRN'.$share,[$sid]);
        $history=CreditRecording::attempts($pdo,$history,$sid);
        $sectionLookup=$pdo->prepare('SELECT CRN,course_ID,semester_ID FROM Course_Section WHERE CRN=?'.$share);
        foreach($history as$attempt){$sectionLookup->execute([$attempt['CRN']]);self::validateHistoricalSection($attempt,$sectionLookup->fetch(\PDO::FETCH_ASSOC)?:null);}
        $facts=['Student'=>$student,'Graduate_Student'=>$graduate,'Full_Time_Graduate'=>$ft,'Part_Time_Graduate'=>$pt,'NB_AcademicStudent'=>$profile,
            'Student_History'=>$history,'Enrollment'=>self::many($pdo,'SELECT * FROM Enrollment WHERE student_ID=? ORDER BY semester_ID,CRN'.$share,[$sid]),
            'Student_Major'=>self::many($pdo,'SELECT * FROM Student_Major WHERE student_ID=? ORDER BY major_ID'.$share,[$sid]),
            'Student_Minor'=>self::many($pdo,'SELECT * FROM Student_Minor WHERE student_ID=? ORDER BY minor_ID'.$share,[$sid]),
            'Advisor'=>self::many($pdo,'SELECT * FROM Advisor WHERE student_ID=? ORDER BY faculty_ID'.$share,[$sid])];
        $assignments=self::many($pdo,'SELECT * FROM NB_GraduateAssignment WHERE student_ID=? ORDER BY effective_Term,assignment_ID'.$update,[$sid]);
        $original=['studentId'=>$sid,'degreeLevel'=>$degree,'legacyMajorId'=>(int)$student['major_ID'],'recordedDepartmentId'=>(int)$graduate['dept_ID'],'employment'=>$employment,
            'accountLocked'=>(bool)$login['lock_var'],'credentialValuesIncluded'=>false,'originalFactHash'=>Identity::hash($facts),'recordedHistoryAttemptCount'=>count($history),
            'approvedAssignment'=>(bool)array_filter($assignments,fn($a)=>$a['approval_Status']==='approved')];
        return compact('original','facts','history','profile','assignments')+['profileHash'=>Identity::hash($profile),'historyHash'=>Identity::hash($history),'assignmentStateHash'=>Identity::hash($assignments)];
    }
    /** Exact version/mapping capture; approvals are still checked by Identity::mapping. */
    public static function metadata(\PDO $pdo,string $key,bool $lock=false):array
    {
        $s=$lock?' FOR SHARE':'';$version=self::one($pdo,'SELECT * FROM NB_GraduateProgramVersion WHERE program_Key=?'.$s,[$key]);
        if(!$version)throw new \DomainException('Select an exact published graduate version.');MetadataRevision::assertReadable($pdo,'program',$version);
        $mapping=(new Identity($pdo))->mapping($key);
        $links=self::many($pdo,'SELECT * FROM NB_GraduateProgramCourse WHERE program_Key=? ORDER BY course_Key'.$s,[$key]);$courses=[];$physical=[];$sources=[];
        foreach($links as$l){$c=self::one($pdo,'SELECT * FROM NB_GraduateCourseVersion WHERE course_Key=?'.$s,[$l['course_Key']]);if(!$c||!is_string($c['relational_Course_ID'])||$c['relational_Course_ID']==='')throw new \DomainException('Every target course needs an exact physical version.');MetadataRevision::assertReadable($pdo,'course',$c);$courses[$c['course_Key']]=$c;$physical[$c['relational_Course_ID']]=self::one($pdo,'SELECT * FROM Course WHERE course_ID=?'.$s,[$c['relational_Course_ID']]);$sources[$c['source_ID']]=self::one($pdo,'SELECT * FROM NB_GraduateSource WHERE source_ID=?'.$s,[$c['source_ID']]);}
        $policy=self::one($pdo,'SELECT * FROM NB_GraduatePolicyVersion WHERE policy_Key=?'.$s,[$version['policy_Key']]);if(!$policy)throw new \DomainException('The target graduate policy is unavailable.');
        $sources[$version['source_ID']]=self::one($pdo,'SELECT * FROM NB_GraduateSource WHERE source_ID=?'.$s,[$version['source_ID']]);$sources[$policy['source_ID']]=self::one($pdo,'SELECT * FROM NB_GraduateSource WHERE source_ID=?'.$s,[$policy['source_ID']]);
        $definition=json_decode($policy['policy_JSON'],true,512,JSON_THROW_ON_ERROR);Policy::validate($definition);
        return compact('version','mapping','links','courses','physical','sources','policy')+['target'=>['programVersion'=>$version,'identityMapping'=>$mapping,'sourceReviewed'=>true,'academicRulesReviewed'=>true,'identityMappingReviewed'=>true,
            'identityMappingHash'=>Identity::hash($mapping),'programCourseHash'=>Identity::hash(['links'=>$links,'courses'=>$courses,'physical'=>$physical,'sources'=>$sources]),'policyHash'=>Identity::hash($policy)]];
    }
    private static function registry():array
    {
        $path=realpath(getenv('NORTHBRIDGE_GRADUATE_TRANSITION_FILE')?:__DIR__.'/../../config/graduate-original-transition-approvals.json');$root=realpath(__DIR__.'/../..');
        if(!$path||!is_readable($path))throw new \DomainException('Graduate transition authority is unavailable.');
        $bytes=file_get_contents($path);$r=json_decode($bytes,true,512,JSON_THROW_ON_ERROR);
        if(($r['version']??null)!==1||($r['kind']??null)!=='graduate-original-transition-registry'||!is_array($r['packets']??null)||!is_array($r['allowedTargets']??null)||!is_array($r['revoked']??null))throw new \DomainException('Graduate transition registry requires review.');
        if($r['packets']||$r['allowedTargets']){if(str_starts_with($path,$root.'/')||!self::sha(getenv('NORTHBRIDGE_GRADUATE_TRANSITION_SHA256'))||!hash_equals(getenv('NORTHBRIDGE_GRADUATE_TRANSITION_SHA256'),hash('sha256',$bytes)))throw new \DomainException('Nonempty transition authority must be private and independently hash-pinned.');}
        return['data'=>$r,'path'=>$path,'hash'=>hash('sha256',$bytes)];
    }
    private static function packet(\PDO $pdo,string $hash):array
    {
        if(!self::sha($hash))throw new \DomainException('Select an exact reviewed transition packet.');$r=self::registry();$db=$pdo->query('SELECT DATABASE()')->fetchColumn();
        if(!is_string($db)||preg_match('/^northbridge_ow_rebuild_2026_([1-9][0-9]*)$/D',$db,$m)!==1||(int)$m[1]<=133||($r['data']['allowedTargets'][$db]['reviewed']??null)!==true)throw new \DomainException('This protected database is not an approved fresh transition target.');
        $p=$r['data']['packets'][$hash]??null;if(!is_array($p)||Identity::hash($p)!==$hash||in_array($hash,$r['data']['revoked'],true)||isset($p['request']['bindingAuthorization'])&&in_array(Identity::hash($p['request']['bindingAuthorization']),$r['data']['revoked'],true))throw new \DomainException('The exact transition packet is missing, changed or revoked.');
        return['packet'=>$p,'registry'=>$r,'database'=>$db,'packetHash'=>$hash];
    }
    private static function graph(mixed $rule,array $courses,int $depth=0):bool
    {
        if(!is_array($rule)||$depth>64)return false;$type=$rule['type']??null;$fields=match($type){'none'=>['type'],'permission'=>['type','code'],'course'=>['type','courseKey','minimumPoints'],'all','any'=>['type','items'],default=>[]};if(!$fields||array_diff(array_keys($rule),$fields))return false;
        if($type==='none')return true;if($type==='permission')return is_string($rule['code']??null)&&trim($rule['code'])!=='';
        if($type==='course')return is_string($rule['courseKey']??null)&&isset($courses[$rule['courseKey']])&&is_numeric($rule['minimumPoints']??null)&&is_finite((float)$rule['minimumPoints'])&&(float)$rule['minimumPoints']>=0&&(float)$rule['minimumPoints']<=4;
        if(!is_array($rule['items']??null)||!array_is_list($rule['items'])||!$rule['items'])return false;foreach($rule['items']as$item)if(!self::graph($item,$courses,$depth+1))return false;return true;
    }
    /** Pure exact policy contract. Its return value alone never executes or authorizes SQL. */
    public static function validatePacket(array $packet,array $captured,array $metadata,string $database,\DateTimeImmutable $now):array
    {
        if(($packet['version']??null)!==1||($packet['kind']??null)!=='graduate-original-transition-packet'||!is_array($packet['original']??null)||!is_array($packet['request']??null)||!is_array($packet['scope']??null)||!is_array($packet['profile']??null)||!is_array($packet['applicability']??null))throw new \DomainException('An exact original-transition packet is required.');
        $o=$packet['original'];$request=$packet['request'];$scope=$packet['scope'];$sid=$o['studentId']??null;$key=$request['targetProgramKey']??null;
        if(Identity::hash($o)!==Identity::hash($captured['original']??null)||($scope['targetDatabase']??null)!==$database||($request['targetDatabase']??null)!==$database
            ||($scope['originalProfileHashes'][$sid]??null)!==($captured['profileHash']??null)||($scope['historicalAttemptHashes'][$sid]??null)!==($captured['historyHash']??null)
            ||($scope['assignmentStateHashes'][$sid]??null)!==($captured['assignmentStateHash']??null)||Identity::hash($scope['assignmentRows'][$sid]??null)!==Identity::hash($captured['assignments']??null)
            ||Identity::hash($scope['programs'][$key]??null)!==Identity::hash($metadata['target']??null))throw new \DomainException('The original student, profile, history, assignment or immutable metadata changed.');
        $p=$packet['profile'];if(($p['kind']??null)!=='graduate-original-transition-profile'||($p['studentId']??null)!==$sid||($p['programKey']??null)!==$key||($p['degreeLevel']??null)!==$o['degreeLevel']||($p['employment']??null)!==$o['employment']||($p['originalProfileHash']??null)!==$captured['profileHash']||($p['preserveRecordedProfile']??null)!==true||($p['firstYearInitialization']??null)!==false||($request['profileReview']['proposedProfileHash']??null)!==Identity::hash($p))throw new \DomainException('The additive graduate profile must preserve recorded identity and academic facts.');
        $synthetic=($scope['syntheticEngineering']??null)===true;
        foreach($metadata['sources']??[]as$source)if(!$source||!($source['review_Status']==='verified'&&in_array($source['authority'],['northbridge','official'],true)||$synthetic&&in_array($database,['northbridge_ow_rebuild_2026_134','northbridge_ow_rebuild_2026_1381'],true)&&$source['authority']==='synthetic'&&$source['review_Status']==='synthetic'))throw new \DomainException('Every target program, policy and course source requires independent approval.');
        $reviewedStatus=static fn($status)=>$status==='verified'||$synthetic&&in_array($database,['northbridge_ow_rebuild_2026_134','northbridge_ow_rebuild_2026_1381'],true)&&$status==='synthetic';if(!$reviewedStatus($metadata['policy']['review_Status']??null)||($metadata['policy']['degree_Level']??null)!==$o['degreeLevel'])throw new \DomainException('Exact reviewed degree-specific policy evidence is required.');
        $physicalVersions=[];foreach($metadata['courses']??[]as$c){if(!$reviewedStatus($c['review_Status']??null))throw new \DomainException('Every exact course version requires reviewed source status.');if(!isset($request['bindingAuthorization']))foreach(['prerequisites_JSON','corequisites_JSON']as$field)if(!is_string($c[$field]??null)||!self::graph(json_decode($c[$field],true),$metadata['courses']))throw new \DomainException('Exact prerequisite and corequisite evidence remains unresolved.');if(isset($physicalVersions[$c['relational_Course_ID']]))throw new \DomainException('A program term cannot ambiguously associate multiple versions of one physical course.');$physicalVersions[$c['relational_Course_ID']]=true;$physical=$metadata['physical'][$c['relational_Course_ID']]??null;if(!$physical||$physical['course_Type']!=='Graduate'||$c['degree_Level']!==$o['degreeLevel']||!CourseVersion::applies($c,$request['effectiveTerm'])||Policy::creditUnits($physical['course_Credits'])!==Policy::creditUnits($c['credits']))throw new \DomainException('The exact graduate physical course versions do not match this program and term.');}
        if(($packet['metadataHash']??null)!==Identity::hash($metadata))throw new \DomainException('All source, policy, physical course and mapping rows must match the reviewed metadata hash.');
        $requirements=json_decode($metadata['version']['requirements_JSON'],true,512,JSON_THROW_ON_ERROR);$residentOnly=$requirements['residentOnlyCourseKeys']??[];$capstone=$requirements['capstone']['courseKey']??null;if(is_string($capstone))$residentOnly[]=$capstone;$residentOnly=array_merge($residentOnly,$requirements['clinicalCourseKeys']??[]);foreach($packet['applicability']as$map)if(($map['targetCourseKey']??null)!==null&&in_array($map['targetCourseKey'],$residentOnly,true)&&($map['resident']??null)!==true)throw new \DomainException('Capstone and clinical applicability must be resident under the approved project rules.');
        $plan=OriginalTransition::plan($o,$request,$scope,$now);if($plan['reviewStatus']!=='ready-for-separate-execution-review')throw new \DomainException('This transition still requires reviewed academic authority: '.implode(' ',$plan['blockers']));
        $approval=$packet['approval']??null;$e=is_array($approval)?($approval['evidence']??null):null;
        if(!is_array($e)||!Evidence::approved($approval,$e,$key,$now)||($e['revoked']??null)!==false||($e['studentId']??null)!==$sid||($e['targetDatabase']??null)!==$database||($e['planHash']??null)!==$plan['planHash']||($e['requestHash']??null)!==Identity::hash($request)||($e['action']??null)!=='execute-additive-original-transition'||!is_string($e['expiresAt']??null)||strtotime($e['expiresAt'])===false||strtotime($e['expiresAt'])<=$now->getTimestamp()||!self::sha($e['authorityArtifactHash']??null))throw new \DomainException('A current, person-specific operator-reviewed execution approval is required.');
        self::validateApplicability($packet['applicability'],$captured['history'],$metadata['courses'],$request['effectiveTerm'],$o['degreeLevel'],$key,$now);
        if(($request['historyReview']['applicabilityHash']??null)!==Identity::hash($packet['applicability']))throw new \DomainException('The exact historical applicability sidecar was not independently approved.');
        return$plan;
    }
    /** Every original physical attempt remains distinct, including failures and career-only rows. */
    public static function validateApplicability(array $maps,array $history,array $courses,int $effectiveTerm,string $degree,string $program,\DateTimeImmutable $now):void
    {
        if(!in_array($degree,['Masters','PhD'],true)||$effectiveTerm<1||!array_is_list($maps)||count($maps)!==count($history))throw new \DomainException('Every recorded original attempt requires exactly one reviewed applicability decision.');
        $actual=[];foreach($history as$h){$hash=Identity::hash($h);if(isset($actual[$hash]))throw new \DomainException('Ambiguous duplicate original attempt.');$actual[$hash]=$h;}$seen=[];$transfers=[];$sourceTargets=[];
        foreach($maps as$m){$hash=$m['attemptHash']??null;$h=is_string($hash)?($actual[$hash]??null):null;$target=$m['targetCourseKey']??null;$term=isset($h['semester_Name'])?Repository::term($h['semester_Name']):null;
            if(!is_array($m)||$target!==null&&(!is_string($target)||$target==='')||!array_key_exists('targetCourseKey',$m)||!is_bool($m['careerIncluded']??null)||($m['careerCourseKey']??null)!==($h['course_ID']??null)||!is_bool($m['resident']??null)||!$h||isset($seen[$hash])||($m['courseId']??null)!==$h['course_ID']||($m['CRN']??null)!==(int)$h['CRN']||($m['semesterId']??null)!==(int)$h['semester_ID']||($m['term']??null)!==$term||($m['reviewed']??null)!==true||($m['revoked']??null)!==false)throw new \DomainException('An exact physical original attempt is missing, repeated or stale.');$seen[$hash]=true;
            if($target===null){if(($m['mode']??null)!=='career-only'||($m['appliedCredits']??null)!==0||($m['targetVersionHash']??null)!==null)throw new \DomainException('A career-only attempt cannot silently satisfy a degree requirement.');continue;}
            if(isset($sourceTargets[$h['course_ID']])&&$sourceTargets[$h['course_ID']]!==$target)throw new \DomainException('One original physical course cannot award two degree-course identities.');$sourceTargets[$h['course_ID']]=$target;
            $c=$courses[$target]??null;if(!$c||($m['targetVersionHash']??null)!==Identity::hash($c)||!in_array($m['mode']??null,['exact-version','approved-equivalency'],true))throw new \DomainException('Reviewed target course and immutable version are required.');
            $credit=Policy::creditUnits($m['appliedCredits']??null);if($credit<0||$credit>min(Policy::creditUnits($h['course_Credits']),Policy::creditUnits($c['credits'])))throw new \DomainException('Reviewed degree applicability cannot increase original course credit.');
            if($m['mode']==='exact-version'&&($c['relational_Course_ID']!==$h['course_ID']||$term===null||!CourseVersion::applies($c,$term)))throw new \DomainException('Historical exact-version applicability cannot be inferred from a later version.');
            if($m['mode']==='approved-equivalency'&&!CourseVersion::applies($c,$effectiveTerm))throw new \DomainException('Reviewed equivalency must target the exact effective program version.');
            if($h['Grade']==='TC'||!$m['resident']){$t=$m['transferApproval']??null;$e=is_array($t)?($t['evidence']??null):null;$completed=is_array($e)&&is_string($e['completedAt']??null)?strtotime($e['completedAt']):false;
                if(!is_array($e)||!Evidence::approved($t,$e,$program,$now)||($e['revoked']??null)!==false||($e['attemptHash']??null)!==$hash||($e['targetCourseKey']??null)!==$target||($e['studentId']??null)!==(int)$h['student_ID']||!is_numeric($e['sourceGradePoints']??null)||!is_finite((float)$e['sourceGradePoints'])||((float)$e['sourceGradePoints']<3.0||(float)$e['sourceGradePoints']>4.0)||$completed===false||$completed>$now->getTimestamp()||$completed<$now->modify('-5 years')->getTimestamp()||$m['resident'])throw new \DomainException('Transfer applicability needs independent exact B-minimum and five-year approval.');$transfers[$target]=max($transfers[$target]??0,$credit);
            }
            if($h['Grade']==='CR'){$cr=$m['creditApproval']??null;$e=is_array($cr)?($cr['evidence']??null):null;if(!is_array($e)||!Evidence::approved($cr,$e,$program,$now)||($e['revoked']??null)!==false||($e['attemptHash']??null)!==$hash||($e['studentId']??null)!==(int)$h['student_ID']||($e['targetCourseKey']??null)!==$target)throw new \DomainException('Credit-only coursework requires separate source approval.');}
        }
        if(array_sum($transfers)>Policy::creditUnits($degree==='Masters'?6:18))throw new \DomainException('Reviewed transfer credit exceeds the approved graduate maximum.');
    }
    /** Projection of already reviewed original attempts; career GPA keeps original physical credits. */
    public static function projectApplicability(array $maps,array $history,array $courses,int $asOfTerm):array
    {
        $byAttempt=[];foreach($maps as$m)$byAttempt[$m['attemptHash']]=$m;$degree=[];$career=[];$careerOnly=[];$handled=[];
        foreach($history as$h){$hash=Identity::hash($h);$map=$byAttempt[$hash]??null;$term=Repository::term($h['semester_Name']);if(!$map||$term===null||$term>=$asOfTerm)continue;
            $a=['courseKey'=>$map['careerCourseKey'],'attemptId'=>(string)$h['CRN'].':'.(string)$h['semester_ID'],'semesterId'=>(int)$h['semester_ID'],'crn'=>(int)$h['CRN'],'credits'=>$h['course_Credits'],'appliedCredits'=>$h['course_Credits'],'originalCourseId'=>$h['course_ID'],'originalGrade'=>$h['Grade'],'grade'=>$h['Grade'],'resident'=>$map['resident'],'status'=>'completed','term'=>$term,'order'=>$term*1000000+(int)$h['CRN']];
            if($map['careerIncluded'])$career[]=$a;$handled[$h['CRN'].':'.$h['semester_ID'].':'.$h['course_ID']]=true;
            if($map['targetCourseKey']===null){$careerOnly[]=$h;continue;}$c=$courses[$map['targetCourseKey']]??null;if(!$c||Identity::hash($c)!==$map['targetVersionHash'])throw new \DomainException('Reviewed degree attempt version changed.');
            $a['courseKey']=$map['targetCourseKey'];$a['appliedCredits']=$map['appliedCredits'];$degree[]=$a;
        }
        return['degreeAttempts'=>$degree,'careerAttempts'=>$career,'careerOnlyAttempts'=>$careerOnly,'handled'=>$handled];
    }
    private function reviewed(string $hash,bool $lock):array
    {
        $a=self::packet($this->pdo,$hash);$p=$a['packet'];$sid=$p['original']['studentId']??0;$capture=self::capture($this->pdo,$sid,$lock);$metadata=self::metadata($this->pdo,$p['request']['targetProgramKey']??'',$lock);
        if(isset($p['request']['bindingAuthorization']))BindingAuthorization::artifacts($p['request']['bindingAuthorization']);
        if(($p['scope']['syntheticEngineering']??null)===true&&!(FixtureScope::student($this->pdo,$sid,$metadata['version'])||isset($p['request']['bindingAuthorization'])&&FixtureScope::binding139($this->pdo,$sid,$metadata['version'])))throw new \DomainException('Synthetic transition authority is restricted to an exact disposable student.');
        $plan=self::validatePacket($p,$capture,$metadata,$a['database'],self::now());
        $artifact=$p['approval']['evidence']['authorityArtifact']??null;$digest=$p['approval']['evidence']['authorityArtifactHash']??null;$root=realpath(__DIR__.'/../..');$path=\evidence_artifact_path($artifact,$digest);
        if(!$path||str_starts_with($path,$root.'/')||!is_readable($path)||hash_file('sha256',$path)!==$digest)throw new \DomainException('The reviewed execution authority artifact is missing or changed.');
        return$a+compact('capture','metadata','plan');
    }
    public function inspect(string $hash):array
    {
        $this->authorize(false);
        $base=self::packet($this->pdo,$hash);$p=$base['packet'];$existing=self::one($this->pdo,'SELECT receipt_ID FROM NB_GraduateOriginalTransition WHERE request_Hash=?',[$hash]);
        if($existing){$binding=self::binding($this->pdo,$p['original']['studentId'],$p['request']['effectiveTerm']);if(!$binding||($binding['transitionReceipt']['packetHash']??null)!==$hash)throw new \DomainException('The recorded transition requires compatibility review.');$metadata=self::metadata($this->pdo,$p['request']['targetProgramKey']);$planHash=$binding['transitionReceipt']['planHash'];}
        else{$v=$this->reviewed($hash,false);$metadata=$v['metadata'];$planHash=$v['plan']['planHash'];}
        $canExecute=!$existing&&\admin_can_write($this->pdo,$this->actor)&&(!isset($p['request']['bindingAuthorization'])||$p['request']['bindingAuthorization']['actorId']===$this->actor);
        return['packetHash'=>$hash,'studentId'=>$p['original']['studentId'],'programKey'=>$p['request']['targetProgramKey'],'programName'=>$metadata['version']['program_Name'],'degreeLevel'=>$p['original']['degreeLevel'],'effectiveTerm'=>$p['request']['effectiveTerm'],'planHash'=>$planHash,'legacyMajorId'=>$p['original']['legacyMajorId'],'legacyDepartmentId'=>$p['original']['recordedDepartmentId'],'recordedDepartmentId'=>$p['original']['recordedDepartmentId'],'executable'=>$canExecute,'status'=>$existing?'additive-binding-recorded':'reviewed-additive-binding','receipt'=>$existing['receipt_ID']??null,'canExecute'=>$canExecute,'bindingOnly'=>isset($p['request']['bindingAuthorization']),'activationBoundaries'=>isset($p['request']['bindingAuthorization'])?BindingAuthorization::states($existing?['receiptId'=>$existing['receipt_ID']]:null):null,'registrationGranted'=>false,'graduationReady'=>false];
    }
    public function execute(string $hash,string $nonce,string $expectedPlanHash,?\Closure $fault=null):array
    {
        if(!self::sha($expectedPlanHash)||!preg_match('/^[a-f0-9]{48,64}$/D',$nonce)||$this->pdo->inTransaction())throw new \DomainException('A fresh exact reviewed form and independent transaction are required.');
        $this->authorize(true);
        $initial=self::packet($this->pdo,$hash);if(isset($initial['packet']['request']['bindingAuthorization'])&&$initial['packet']['request']['bindingAuthorization']['actorId']!==$this->actor)throw new \DomainException('This binding requires its exact authorized Write Admin operator.');$sid=$initial['packet']['original']['studentId']??0;$name='nb-grad-transition:'.substr(hash('sha256',$initial['database'].':'.$sid),0,40);$q=$this->pdo->prepare('SELECT GET_LOCK(?,5)');$q->execute([$name]);if((int)$q->fetchColumn()!==1)throw new \DomainException('Another transition is in progress. Reload before continuing.');
        try{$this->pdo->beginTransaction();$this->authorize(true);$v=$this->reviewed($hash,true);$p=$v['packet'];$plan=$v['plan'];if($plan['planHash']!==$expectedPlanHash)throw new \DomainException('The reviewed transition form is stale.');
            if(self::one($this->pdo,'SELECT receipt_ID FROM NB_GraduateOriginalTransition WHERE request_Hash=? FOR UPDATE',[$hash]))throw new \DomainException('This reviewed transition has already been executed.');
            $e=$p['approval']['evidence'];$evidence=['programKey'=>$p['request']['targetProgramKey'],'approvalId'=>$e['approvalId'],'approvedBy'=>$e['approvedBy'],'approvedAt'=>$e['approvedAt'],'studentId'=>$sid,'revoked'=>false,'originalTransitionPacket'=>$hash,'planHash'=>$plan['planHash']];
            $q=$this->pdo->prepare("INSERT INTO NB_GraduateAssignment(student_ID,program_Key,effective_Term,approval_Status,evidence_JSON) VALUES(?,?,?,'approved',?)");$q->execute([$sid,$evidence['programKey'],$p['request']['effectiveTerm'],json_encode($evidence,JSON_THROW_ON_ERROR)]);$assignment=(int)$this->pdo->lastInsertId();if($fault)$fault('assignment-inserted');
            $row=self::one($this->pdo,'SELECT * FROM NB_GraduateAssignment WHERE assignment_ID=?',[$assignment]);$receipt=bin2hex(random_bytes(16));$payload=['version'=>1,'kind'=>'graduate-original-transition-receipt','packetHash'=>$hash,'requestHash'=>Identity::hash($p['request']),'planHash'=>$plan['planHash'],'studentId'=>$sid,'assignmentId'=>$assignment,'assignmentHash'=>Identity::hash($row),'programKey'=>$evidence['programKey'],'programVersionHash'=>$p['request']['programVersionHash'],'mappingId'=>$v['metadata']['mapping']['mapping']['mapping_ID'],'metadataHash'=>Identity::hash($v['metadata']),'legacyMajorId'=>$p['original']['legacyMajorId'],'legacyDepartmentId'=>$p['original']['recordedDepartmentId'],'degreeLevel'=>$p['original']['degreeLevel'],'effectiveTerm'=>$p['request']['effectiveTerm'],'profile'=>$p['profile'],'applicability'=>$p['applicability'],'initialFacts'=>$v['capture']['facts'],'approvedAt'=>$e['approvedAt'],'actorId'=>$this->actor,'actorSecurityLevel'=>'Write','recordedAt'=>self::now()->format(DATE_ATOM),'registrationGranted'=>false,'graduationReady'=>false];
            $q=$this->pdo->prepare('INSERT INTO NB_GraduateOriginalTransition(receipt_ID,student_ID,assignment_ID,program_Key,effective_Term,mapping_ID,actor_ID,request_Hash,nonce_Hash,payload_Hash,evidence_JSON) VALUES(?,?,?,?,?,?,?,?,?,?,?)');$q->execute([$receipt,$sid,$assignment,$evidence['programKey'],$p['request']['effectiveTerm'],$payload['mappingId'],$this->actor,$hash,Identity::hash([$this->actor,$hash,$nonce]),Identity::hash($payload),json_encode($payload,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION)]);if($fault)$fault('receipt-inserted');
            // Recheck revocation/packet pins immediately before committing immutable evidence.
            $fresh=self::packet($this->pdo,$hash);if(isset($fresh['packet']['request']['bindingAuthorization'])){BindingAuthorization::artifacts($fresh['packet']['request']['bindingAuthorization']);BindingAuthorization::validate($fresh['packet']['request']['bindingAuthorization'],$fresh['packet']['original'],$fresh['packet']['request'],$fresh['packet']['scope'],self::now());if(strtotime($fresh['packet']['approval']['evidence']['expiresAt'])<=self::now()->getTimestamp())throw new \DomainException('Binding execution approval expired before commit.');}if($fresh['registry']['hash']!==$v['registry']['hash'])throw new \DomainException('Transition authority changed before commit.');$this->authorize(true);$this->pdo->commit();return['receiptId'=>$receipt,'assignmentId'=>$assignment,'studentId'=>$sid,'programKey'=>$evidence['programKey'],'effectiveTerm'=>$payload['effectiveTerm'],'status'=>'additive-binding-recorded','originalRecordsChanged'=>0,'registrationGranted'=>false,'graduationReady'=>false];
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw$e;}finally{$q=$this->pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$name]);}
    }
    /** Pure receipt validation replays authority checks against the pinned initial state, not a new admission. */
    public static function validateReceipt(array $row,?array $assignment,array $packet,array $current,array $metadata,\DateTimeImmutable $now):array
    {
        try{$e=json_decode($row['evidence_JSON']??'',true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new \DomainException('Graduate transition receipt is malformed.');}
        $o=$packet['original'];$sid=$o['studentId'];$request=$packet['request'];$hash=Identity::hash($packet);$facts=is_array($e)?($e['initialFacts']??null):null;
        if(!is_array($e)||!is_string($row['receipt_ID']??null)||!preg_match('/^[a-f0-9]{32}$/D',$row['receipt_ID'])||!self::sha($row['nonce_Hash']??null)||($e['version']??null)!==1||($e['kind']??null)!=='graduate-original-transition-receipt'||!is_array($facts)||Identity::hash($facts)!==$o['originalFactHash']
            ||($row['request_Hash']??null)!==$hash||($row['payload_Hash']??null)!==Identity::hash($e)||($e['packetHash']??null)!==$hash||($e['requestHash']??null)!==Identity::hash($request)
            ||($e['studentId']??null)!==$sid||(int)($row['student_ID']??0)!==$sid||($e['assignmentId']??null)!==(int)($row['assignment_ID']??0)||($e['assignmentHash']??null)!==Identity::hash($assignment)
            ||($e['programKey']??null)!==$request['targetProgramKey']||($row['program_Key']??null)!==$request['targetProgramKey']||($e['programVersionHash']??null)!==Identity::hash($metadata['version'])||($e['metadataHash']??null)!==Identity::hash($metadata)
            ||($e['mappingId']??null)!==$metadata['mapping']['mapping']['mapping_ID']||($row['mapping_ID']??null)!==$e['mappingId']||($e['effectiveTerm']??null)!==$request['effectiveTerm']||(int)($row['effective_Term']??0)!==$request['effectiveTerm']
            ||($e['legacyMajorId']??null)!==$o['legacyMajorId']||($e['legacyDepartmentId']??null)!==$o['recordedDepartmentId']||($e['degreeLevel']??null)!==$o['degreeLevel']
            ||($e['actorSecurityLevel']??null)!=='Write'||!is_int($e['actorId']??null)||$e['actorId']<1||(int)($row['actor_ID']??0)!==$e['actorId']||($e['registrationGranted']??null)!==false||($e['graduationReady']??null)!==false
            ||Identity::hash($e['profile']??null)!==Identity::hash($packet['profile'])||Identity::hash($e['applicability']??null)!==Identity::hash($packet['applicability'])||!is_string($e['recordedAt']??null)||strtotime($e['recordedAt'])===false||strtotime($e['recordedAt'])>$now->getTimestamp())throw new \DomainException('The graduate transition receipt contradicts its exact authority or original evidence.');
        $initial=['original'=>$o,'facts'=>$facts,'profile'=>$facts['NB_AcademicStudent'],'history'=>$facts['Student_History'],'assignments'=>$packet['scope']['assignmentRows'][$sid],
            'profileHash'=>Identity::hash($facts['NB_AcademicStudent']),'historyHash'=>Identity::hash($facts['Student_History']),'assignmentStateHash'=>Identity::hash($packet['scope']['assignmentRows'][$sid])];
        $reviewAt=isset($request['bindingAuthorization'])?new \DateTimeImmutable($e['recordedAt']):$now;
        if(isset($request['bindingAuthorization'])&&$request['bindingAuthorization']['actorId']!==$e['actorId'])throw new \DomainException('Receipt actor differs from the binding-only authority.');
        $plan=self::validatePacket($packet,$initial,$metadata,$request['targetDatabase'],$reviewAt);if(($e['planHash']??null)!==$plan['planHash'])throw new \DomainException('The original transition plan no longer matches its independent approvals.');
        foreach(['Student','Graduate_Student','Full_Time_Graduate','Part_Time_Graduate','NB_AcademicStudent']as$t)if(Identity::hash($facts[$t]??null)!==Identity::hash($current['facts'][$t]??null))throw new \DomainException('Recorded legacy identity or profile needs a new compatibility review.');
        $history=[];foreach($current['history']as$h)$history[Identity::hash($h)]=$h;foreach($facts['Student_History']as$h)if(!isset($history[Identity::hash($h)]))throw new \DomainException('Original physical academic evidence changed.');
        $ae=$assignment?json_decode($assignment['evidence_JSON'],true,512,JSON_THROW_ON_ERROR):null;if(!$assignment||!is_array($ae)||!Evidence::approved($assignment,$ae,$request['targetProgramKey'],$now)||($ae['originalTransitionPacket']??null)!==$hash||($ae['planHash']??null)!==$e['planHash']||($ae['studentId']??null)!==$sid||($ae['revoked']??null)!==false||$assignment['program_Key']!==$request['targetProgramKey']||(int)$assignment['assignment_ID']!==(int)$row['assignment_ID']||(int)$assignment['student_ID']!==$sid||(int)$assignment['effective_Term']!==$request['effectiveTerm'])throw new \DomainException('Approved transition assignment evidence differs.');
        $authority=$packet['approval']['evidence'];$expected=['programKey'=>$request['targetProgramKey'],'approvalId'=>$authority['approvalId'],'approvedBy'=>$authority['approvedBy'],'approvedAt'=>$authority['approvedAt'],'studentId'=>$sid,'revoked'=>false,'originalTransitionPacket'=>$hash,'planHash'=>$e['planHash']];if(Identity::hash($ae)!==Identity::hash($expected))throw new \DomainException('The exact original-transition assignment approval differs from the operator-reviewed authority.');
        return$e;
    }
    /** Read-only assessment of these two migrations, never permission to restore a database. */
    public static function recoveryDisposition(\PDO $pdo):array
    {
        $counts=['originalTransitions'=>null,'metadataRevisions'=>null];$duplicates=['program'=>null,'course'=>null];$checked=0;$invalid=0;$reasons=[];
        foreach(['originalTransitions'=>'NB_GraduateOriginalTransition','metadataRevisions'=>'NB_GraduateMetadataRevision']as$key=>$table){try{$counts[$key]=(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();}catch(\PDOException){$reasons[]='Exact '.$table.' evidence could not be inspected.';}}
        $queries=['program'=>"SELECT p.* FROM NB_GraduateProgramVersion p JOIN (SELECT program_Code,catalog_Version,track,MIN(program_Key) representative FROM NB_GraduateProgramVersion GROUP BY program_Code,catalog_Version,track HAVING COUNT(*)>1) g ON p.program_Key=g.representative",
            'course'=>"SELECT c.* FROM NB_GraduateCourseVersion c JOIN (SELECT relational_Course_ID,degree_Level,catalog_Version,MIN(course_Key) representative FROM NB_GraduateCourseVersion WHERE relational_Course_ID IS NOT NULL GROUP BY relational_Course_ID,degree_Level,catalog_Version HAVING COUNT(*)>1) g ON c.course_Key=g.representative"];
        foreach($queries as$type=>$sql){try{$rows=$pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC);$duplicates[$type]=count($rows);foreach($rows as$row){$checked++;try{MetadataRevision::assertReadable($pdo,$type,$row);}catch(\Throwable){$invalid++;}}}catch(\PDOException){$reasons[]='Native '.$type.' edition groups could not be inspected.';}}
        $empty=!in_array(null,array_values($counts),true)&&!in_array(null,array_values($duplicates),true)&&array_sum($counts)===0&&array_sum($duplicates)===0;
        if(!$empty)$reasons[]='Populated or unresolved transition/revision evidence requires preservation and forward recovery; a stale baseline must not replace it.';
        if($invalid)$reasons[]='At least one duplicate edition group lacks a valid immutable revision chain.';
        return['kind'=>'graduate134-migration-recovery-assessment','disposition'=>$empty?'owner-reviewed-empty-migration-reversal-only':'forward-only','receiptCounts'=>$counts,'nativeDuplicateGroups'=>$duplicates,'revisionChainGroupsChecked'=>$checked,'invalidRevisionChainGroups'=>$invalid,
            'restorationAllowed'=>false,'automaticRollbackAllowed'=>false,'ownerApprovalRequired'=>true,'writeQuiescenceRequired'=>true,'reasons'=>$reasons,'recordsChanged'=>0];
    }
    /** An empty assessment is necessary, never sufficient, for separately approved migration reversal. */
    public static function assertEmptyForMigrationReversal(\PDO $pdo):void
    {
        if(self::recoveryDisposition($pdo)['disposition']!=='owner-reviewed-empty-migration-reversal-only')throw new \DomainException('Graduate transition or revision evidence is populated or unresolved. Stale restoration and migration reversal are refused; preserve evidence and use reviewed forward recovery.');
    }
    /** Shared read validation; a self-asserted approved assignment is never enough. */
    public static function binding(\PDO $pdo,int $sid,int $term):?array
    {
        try{$rows=self::many($pdo,'SELECT * FROM NB_GraduateOriginalTransition WHERE student_ID=? AND effective_Term<=? ORDER BY effective_Term DESC LIMIT 2',[$sid,$term]);}catch(\PDOException $e){if((int)($e->errorInfo[1]??0)===1146)return null;throw$e;}
        if(!$rows)return null;if(isset($rows[1])&&(int)$rows[0]['effective_Term']===(int)$rows[1]['effective_Term'])throw new \DomainException('Ambiguous graduate transition receipt.');$r=$rows[0];$v=self::packet($pdo,$r['request_Hash']);$p=$v['packet'];$e=json_decode($r['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);
        $m=self::metadata($pdo,$r['program_Key']);if(($p['metadataHash']??null)!==Identity::hash($m))throw new \DomainException('Reviewed transition metadata or sources changed.');$assignment=self::one($pdo,'SELECT * FROM NB_GraduateAssignment WHERE assignment_ID=? AND student_ID=?',[(int)$r['assignment_ID'],$sid]);$state=self::capture($pdo,$sid);
        $e=self::validateReceipt($r,$assignment,$p,$state,$m,self::now());
        $authority=$p['approval']['evidence'];$artifact=$authority['authorityArtifact']??null;$path=\evidence_artifact_path($artifact,$authority['authorityArtifactHash']??null);$root=realpath(__DIR__.'/../..');if(!$path||str_starts_with($path,$root.'/')||!is_readable($path)||hash_file('sha256',$path)!==($authority['authorityArtifactHash']??null))throw new \DomainException('Current execution authority source artifact requires review.');
        if(isset($p['request']['bindingAuthorization']))BindingAuthorization::artifacts($p['request']['bindingAuthorization']);
        if(($p['scope']['syntheticEngineering']??null)===true&&!(FixtureScope::student($pdo,$sid,$m['version'])||isset($p['request']['bindingAuthorization'])&&FixtureScope::binding139($pdo,$sid,$m['version'])))throw new \DomainException('Synthetic transition read is outside its exact disposable scope.');
        return$m['mapping']+['transitionReceipt'=>$e,'recordedLegacy'=>['majorId'=>$e['legacyMajorId'],'departmentId'=>$e['legacyDepartmentId']]];
    }
}
