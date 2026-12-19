<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/BindingAuthorization.php';
require_once __DIR__.'/Identity.php';
require_once __DIR__.'/Evidence.php';

/** Private snapshot/review contracts only. Never transitions a Student or executes enrollment. */
final class GraduateDisposition
{
    public const DISPOSITIONS=['approved-bound','eligible-pending-authority','historical-inactive','unresolved'];
    public const BINDING_CHECKS=['program-source','curriculum-version','historical-applicability'];
    public const ELIGIBILITY_CHECKS=['program-source','curriculum-version','course-graphs','historical-applicability','career-and-degree-policy','registrar-completion','standing-review'];
    public const ENROLLMENT_CHECKS=['program-binding','academic-level','prerequisites','corequisites','holds','credit-limit','capacity','passed-repeat','schedule-conflict','meeting-evidence','faculty-eligibility','registration-calendar','ownership','grade-evidence-preservation','authorization'];
    private static function hash(mixed $v):bool {return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;}
    private static function positive(mixed $v):bool {return is_int($v)&&$v>0;}
    private static function snapshot(array $s,array $scope):string
    {
        $sid=$s['studentId']??null;
        if(!self::positive($sid)||!in_array($s['degreeLevel']??null,['Masters','PhD'],true)||!self::positive($s['legacyMajorId']??null)
            ||!self::positive($s['recordedDepartmentId']??null)||!in_array($s['employment']??null,['Full-Time','Part-Time'],true)
            ||!is_bool($s['accountLocked']??null)||($s['credentialValuesIncluded']??null)!==false||!self::hash($s['originalFactHash']??null))throw new \DomainException('Exact private original graduate facts required.');
        $hash=Identity::hash($s);
        if(($scope['snapshotHashes'][$sid]??null)!==$hash)throw new \DomainException('Original graduate snapshot is stale or outside reviewed scope.');
        return$hash;
    }
    private static function scope(array $scope):void
    {
        if(($scope['version']??null)!==1||($scope['kind']??null)!=='graduate-original-readiness-scope'||($scope['readOnly']??null)!==true
            ||!self::hash($scope['sourceArtifactHash']??null)||!self::positive($scope['asOfTerm']??null)
            ||!is_array($scope['originalStudentIds']??null)||!array_is_list($scope['originalStudentIds'])||!$scope['originalStudentIds']||count($scope['originalStudentIds'])>10000
            ||count(array_unique($scope['originalStudentIds'],SORT_REGULAR))!==count($scope['originalStudentIds'])
            ||count(array_filter($scope['originalStudentIds'],[self::class,'positive']))!==count($scope['originalStudentIds'])
            ||!is_array($scope['snapshotHashes']??null)||!is_array($scope['reviewedPacketHashes']??null)||!array_is_list($scope['reviewedPacketHashes']))throw new \DomainException('Exact original-cohort, read-only scope required.');
        foreach($scope['reviewedPacketHashes']as$hash)if(!self::hash($hash))throw new \DomainException('Independent exact packet review hashes required.');
    }
    private static function target(?array $d,array $scope,string $degree,array $original,\DateTimeImmutable $now):?array
    {
        $key=$d['programKey']??null;$t=is_string($key)?($scope['programs'][$key]??null):null;
        if(!is_array($t)||!is_array($t['programVersion']??null)||($t['programVersion']['program_Key']??null)!==$key
            ||($t['programVersion']['degree_Level']??null)!==$degree||!(($t['programVersion']['review_Status']??null)==='verified'||($scope['syntheticEngineering']??null)===true&&((($scope['targetDatabase']??null)==='northbridge_ow_rebuild_2026_134'&&str_starts_with($key,'synthetic134:'))||(($scope['targetDatabase']??null)==='northbridge_ow_rebuild_2026_1381'&&str_starts_with($key,'synthetic1381:')))&&($t['programVersion']['review_Status']??null)==='synthetic')
            ||($t['sourceReviewed']??null)!==true||($t['academicRulesReviewed']??null)!==true)return null;
        foreach(['identityMappingHash','programCourseHash','policyHash']as$f)if(!self::hash($t[$f]??null)||($d[$f]??null)!==$t[$f])return null;
        if(($d['programVersionHash']??null)!==Identity::hash($t['programVersion']))return null;
        try{$requirements=json_decode($t['programVersion']['requirements_JSON']??'',true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){return null;}
        if(!is_array($requirements)||!self::positive($requirements['firstTerm']??null)||$requirements['firstTerm']>$scope['asOfTerm'])return null;
        if(($requirements['academicActivationAllowed']??null)!==true){
            $g=$scope['bindingOnlyAuthorizations'][$original['studentId']]??null;
            if(!is_array($g)||($d['eligibilityScope']??null)!=='binding-only'||($d['bindingAuthorizationHash']??null)!==Identity::hash($g))return null;
            $r=['targetProgramKey'=>$key,'programVersionHash'=>$d['programVersionHash'],'identityMappingHash'=>$d['identityMappingHash'],'programCourseHash'=>$d['programCourseHash'],'policyHash'=>$d['policyHash'],'targetDatabase'=>$scope['targetDatabase']??null,'effectiveTerm'=>$scope['asOfTerm'],'assignmentStateHash'=>$scope['assignmentStateHashes'][$original['studentId']]??null];
            try{BindingAuthorization::validate($g,$original,$r,$scope,$now);}catch(\DomainException){return null;}
        }
        return$t;
    }
    private static function decision(array $s,array $d,array $scope,string $snapshotHash,\DateTimeImmutable $now):bool
    {
        if(($d['version']??null)!==1||($d['kind']??null)!=='graduate-student-disposition-review'||($d['executable']??null)!==false||($d['academicActivationAllowed']??null)!==false
            ||($d['studentId']??null)!==$s['studentId']||($d['snapshotHash']??null)!==$snapshotHash||($d['degreeLevel']??null)!==$s['degreeLevel']||($d['legacyMajorId']??null)!==$s['legacyMajorId']
            ||!in_array($d['disposition']??null,self::DISPOSITIONS,true)||!in_array(Identity::hash($d),$scope['reviewedPacketHashes'],true)
            ||!is_string($d['programKey']??null)||!is_array($d['proof']??null)||!is_array($d['proof']['evidence']??null))return false;
        $e=$d['proof']['evidence'];
        return Evidence::approved($d['proof'],$e,$d['programKey'],$now)&&($e['revoked']??null)===false
            &&($e['studentId']??null)===$s['studentId']&&($e['snapshotHash']??null)===$snapshotHash&&($e['type']??null)===$d['disposition']
            &&($e['degreeLevel']??null)===$s['degreeLevel']&&($e['legacyMajorId']??null)===$s['legacyMajorId'];
    }
    /** No status is inferred from locks, missing policy, years, credits or empty enrollment. */
    public static function classify(array $s,?array $d,array $scope,?\DateTimeImmutable $asOf=null):array
    {
        self::scope($scope);$snapshotHash=self::snapshot($s,$scope);
        if(!in_array($s['studentId'],$scope['originalStudentIds'],true))throw new \DomainException('Student is outside original cohort.');
        $status='unresolved';$reasons=['Exact program, historical applicability and person-specific authority remain unresolved.'];$target=null;
        if($d!==null&&self::decision($s,$d,$scope,$snapshotHash,$asOf??new \DateTimeImmutable('now'))){
            $e=$d['proof']['evidence'];$candidate=$d['disposition'];
            if($candidate==='historical-inactive'){
                if(($e['accessDecision']??null)==='historical-inactive'&&($e['preserveHistoricalReads']??null)===true
                    &&is_string($e['reason']??null)&&trim($e['reason'])!==''&&self::hash($e['authorityArtifactHash']??null)){
                    $status=$candidate;$reasons=['Explicit reviewed historical-access decision; facts and permitted historical reads preserved.'];
                }
            }elseif(in_array($candidate,['approved-bound','eligible-pending-authority'],true)){
                $target=self::target($d,$scope,$s['degreeLevel'],$s,$asOf);
                if($target){
                    $complete=true;foreach((($d['eligibilityScope']??null)==='binding-only'?self::BINDING_CHECKS:self::ELIGIBILITY_CHECKS)as$f)if(($e['eligibilityChecks'][$f]??null)!=='verified')$complete=false;
                    if($complete&&$candidate==='eligible-pending-authority'&&($e['bindingExecutionAuthorized']??null)===false){$status=$candidate;$reasons=['Positive exact eligibility review exists; binding/execution authority remains pending.'];}
                    if($complete&&$candidate==='approved-bound'&&($s['approvedAssignment']??null)===true){
                        $rows=array_values(array_filter($scope['assignmentRows'][$s['studentId']]??[],fn($a)=>is_array($a)&&($a['student_ID']??null)===$s['studentId']&&($a['approval_Status']??null)==='approved'&&self::positive($a['effective_Term']??null)&&$a['effective_Term']<=$scope['asOfTerm']));
                        usort($rows,static fn($a,$b)=>$b['effective_Term']<=>$a['effective_Term']);$a=$rows[0]??null;
                        if($a&&(!isset($rows[1])||$a['effective_Term']!==$rows[1]['effective_Term'])&&($a['program_Key']??null)===$d['programKey']
                            &&self::positive($a['assignment_ID']??null)&&($d['assignmentHash']??null)===Identity::hash($a)&&($e['assignmentHash']??null)===Identity::hash($a)){
                            try{$ae=json_decode($a['evidence_JSON']??'',true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){$ae=null;}
                            if(is_array($ae)&&Evidence::approved($a,$ae,$d['programKey'],$asOf)&&(!isset($ae['studentId'])||$ae['studentId']===$s['studentId'])&&($ae['revoked']??false)===false){$status=$candidate;$reasons=['Exact current assignment row and independent eligibility review match immutable program scope.'];}
                        }
                    }
                }
            }
        }elseif($d!==null)$reasons[]='Provided decision is unreviewed, stale, cross-person, revoked or outside its exact scope.';
        $out=['studentId'=>$s['studentId'],'degreeLevel'=>$s['degreeLevel'],'legacyMajorId'=>$s['legacyMajorId'],'disposition'=>$status,'snapshotHash'=>$snapshotHash,'originalFactHash'=>$s['originalFactHash'],
            'sourceArtifactHash'=>$scope['sourceArtifactHash'],'decisionHash'=>$d===null?null:Identity::hash($d),'programKey'=>$target?$d['programKey']:null,'programVersionHash'=>$target?Identity::hash($target['programVersion']):null,
            'accountLocked'=>$s['accountLocked'],'accountLockIsNotInactiveDecision'=>true,'reasons'=>$reasons,'executable'=>false,'academicActivationAllowed'=>false,'registrationAllowed'=>false,'graduationReady'=>false,'recordsChanged'=>0];
        $out['dispositionHash']=Identity::hash($out);return$out;
    }
    public static function population(array $snapshots,array $decisions,array $scope,?\DateTimeImmutable $asOf=null):array
    {
        self::scope($scope);if(!array_is_list($snapshots)||!array_is_list($decisions))throw new \DomainException('Exact snapshot/decision lists required.');
        $byId=[];foreach($snapshots as$s){if(!is_array($s)||!self::positive($s['studentId']??null)||isset($byId[$s['studentId']]))throw new \DomainException('Duplicate or invalid original snapshot.');$byId[$s['studentId']]=$s;}
        $ids=array_keys($byId);$expected=$scope['originalStudentIds'];sort($ids);sort($expected);if($ids!==$expected)throw new \DomainException('Original population differs from exact reviewed cohort.');
        $review=[];foreach($decisions as$d){if(!is_array($d)||!self::positive($d['studentId']??null)||!isset($byId[$d['studentId']])||isset($review[$d['studentId']]))throw new \DomainException('Duplicate or out-of-cohort decision.');$review[$d['studentId']]=$d;}
        $rows=[];$counts=array_fill_keys(self::DISPOSITIONS,0);$groups=[];$locked=0;
        foreach($scope['originalStudentIds']as$sid){$r=self::classify($byId[$sid],$review[$sid]??null,$scope,$asOf);$rows[]=$r;$counts[$r['disposition']]++;$locked+=(int)$r['accountLocked'];$key=$r['degreeLevel'].':'.$r['legacyMajorId'];$groups[$key]??=['degreeLevel'=>$r['degreeLevel'],'legacyMajorId'=>$r['legacyMajorId'],'students'=>0,'dispositions'=>array_fill_keys(self::DISPOSITIONS,0)];$groups[$key]['students']++;$groups[$key]['dispositions'][$r['disposition']]++;}
        return['version'=>1,'kind'=>'graduate-original-disposition-review','privateStudentRows'=>$rows,'summary'=>['students'=>count($rows),'dispositions'=>$counts,'lockedAccountsPreserved'=>$locked,'programGroups'=>array_values($groups)],'sourceArtifactHash'=>$scope['sourceArtifactHash'],'executable'=>false,'academicActivationAllowed'=>false,'recordsChanged'=>0];
    }
    /** Scope and existing service results are reviewed evidence, not a new registration engine. */
    public static function enrollmentPlan(array $student,array $disposition,array $sections,array $request,array $scope):array
    {
        self::scope($scope);$snapshotHash=self::snapshot($student,$scope);$copy=$disposition;unset($copy['dispositionHash']);
        if(($disposition['studentId']??null)!==$student['studentId']||($disposition['snapshotHash']??null)!==$snapshotHash||($disposition['dispositionHash']??null)!==Identity::hash($copy)
            ||($request['studentId']??null)!==$student['studentId']||($request['studentSnapshotHash']??null)!==$snapshotHash||($request['dispositionHash']??null)!==$disposition['dispositionHash']
            ||!in_array($request['action']??null,['register','drop','swap'],true)||!self::positive($request['semesterId']??null))throw new \DomainException('Exact Student, disposition, action and semester scope required.');
        $keys=match($request['action']){'register'=>['targetCRN'],'drop'=>['sourceCRN'],'swap'=>['sourceCRN','targetCRN']};$selected=[];
        foreach($keys as$f){$crn=$request[$f]??null;$s=self::positive($crn)?($sections[$crn]??null):null;if(!$s||($s['CRN']??null)!==$crn||($s['semesterId']??null)!==$request['semesterId']||!is_string($s['courseId']??null)||($s['courseType']??null)!=='Graduate'||($scope['sectionHashes'][$crn]??null)!==Identity::hash($s))throw new \DomainException('Exact physical graduate section and current evidence hash required.');$selected[$f]=['CRN'=>$crn,'courseId'=>$s['courseId'],'semesterId'=>$s['semesterId'],'sectionHash'=>Identity::hash($s)];}
        if($request['action']==='swap'&&$request['sourceCRN']===$request['targetCRN'])throw new \DomainException('Swap must use distinct exact sections.');
        $blockers=[];$result=$request['serviceReview']??null;$verified=is_array($result)&&in_array(Identity::hash($result),$scope['reviewedPacketHashes'],true)
            &&($result['studentId']??null)===$student['studentId']&&($result['studentSnapshotHash']??null)===$snapshotHash&&($result['dispositionHash']??null)===$disposition['dispositionHash']
            &&($result['action']??null)===$request['action']&&($result['selectedSectionsHash']??null)===Identity::hash($selected)
            &&($result['programKey']??null)===$disposition['programKey']&&($result['programVersionHash']??null)===$disposition['programVersionHash']&&($result['revoked']??null)===false;
        foreach(self::ENROLLMENT_CHECKS as$f)if(!$verified||($result['checks'][$f]??null)!=='verified')$blockers[]=$f.' requires current approved service evidence.';
        if($disposition['disposition']!=='approved-bound')$blockers[]='An exact approved current student-program binding is required.';
        if($student['accountLocked'])$blockers[]='Account access remains restricted; an enrollment plan cannot unlock it.';
        return['version'=>1,'kind'=>'graduate-nonexecuting-enrollment-plan','studentId'=>$student['studentId'],'studentSnapshotHash'=>$snapshotHash,'dispositionHash'=>$disposition['dispositionHash'],'action'=>$request['action'],'semesterId'=>$request['semesterId'],'selectedSections'=>$selected,
            'programKey'=>$disposition['programKey'],'programVersionHash'=>$disposition['programVersionHash'],'reviewStatus'=>$blockers?'review-required':'ready-for-separate-authorization','blockers'=>$blockers,'requestHash'=>Identity::hash($request),'executable'=>false,'academicActivationAllowed'=>false,'registrationAllowed'=>false,'recordsChanged'=>0];
    }
}
