<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/GraduateDisposition.php';require_once __DIR__.'/BindingAuthorization.php';

/** Pure operator-scope planner. Request fields never create approval or execute a binding. */
final class OriginalTransition
{
    public const FORBIDDEN_MUTATIONS=['User','Login','Student','Graduate_Student','Full_Time_Graduate','Part_Time_Graduate','Student_History','Enrollment','Attendance','Student_Major','Student_Minor','Faculty_Advising','Major','Course','Course_Section','NB_GraduateProvisioningReceipt','existing graduate assignments and immutable evidence'];
    public const REVIEW_KINDS=['profileReview'=>'graduate-original-profile-review','historyReview'=>'graduate-original-history-review','compatibilityReview'=>'graduate-legacy-parent-compatibility','transitionApproval'=>'graduate-original-transition-approval'];
    private static function hash(mixed $value):bool{return is_string($value)&&preg_match('/^[a-f0-9]{64}$/D',$value)===1;}
    private static function positive(mixed $value):bool{return is_int($value)&&$value>0;}
    private static function review(?array $review,string $kind,array $pins,array $scope,\DateTimeImmutable $now):bool
    {
        if(!is_string($pins['programKey']??null)||$pins['programKey']===''||!self::hash($pins['programVersionHash']??null)||!$review||($review['version']??null)!==1||($review['kind']??null)!==$kind||($review['executable']??null)!==false||($review['academicActivationAllowed']??null)!==false
            ||!in_array(Identity::hash($review),$scope['reviewedPacketHashes'],true)||!self::hash($review['authorityArtifactHash']??null)||!self::hash($review['sourceArtifactHash']??null))return false;
        foreach($pins as$key=>$value)if(!array_key_exists($key,$review)||$review[$key]!==$value)return false;
        $proof=$review['proof']??null;$e=is_array($proof)?($proof['evidence']??null):null;
        if(!is_array($e)||!Evidence::approved($proof,$e,$pins['programKey'],$now)||($e['revoked']??null)!==false||($e['studentId']??null)!==$pins['studentId']||($e['snapshotHash']??null)!==$pins['snapshotHash'])return false;
        if(isset($e['expiresAt'])&&(!is_string($e['expiresAt'])||strtotime($e['expiresAt'])===false||strtotime($e['expiresAt'])<=$now->getTimestamp()))return false;
        return true;
    }
    /** Scope is independently assembled private evidence, never taken from an HTTP form. */
    public static function plan(array $original,array $request,array $scope,?\DateTimeImmutable $asOf=null):array
    {
        $now=$asOf??new \DateTimeImmutable('now');
        if(($request['version']??null)!==1||($request['kind']??null)!=='graduate-original-transition-request'||($request['studentId']??null)!==($original['studentId']??null)
            ||($request['snapshotHash']??null)!==Identity::hash($original)||($request['executable']??null)!==false||($request['academicActivationAllowed']??null)!==false)throw new \DomainException('Exact non-executable original-student transition request required.');
        foreach(self::REVIEW_KINDS as$field=>$kind)if(isset($request[$field])&&!is_array($request[$field]))throw new \DomainException('Transition review packets must be exact structured evidence.');
        if(isset($request['dispositionReview'])&&!is_array($request['dispositionReview']))throw new \DomainException('Exact original disposition review required.');
        $disposition=GraduateDisposition::classify($original,$request['dispositionReview']??null,$scope,$now);
        $blockers=[];$target=null;$key=$request['targetProgramKey']??null;$term=$request['effectiveTerm']??null;$database=$scope['targetDatabase']??null;
        if(!is_string($database)||preg_match('/^northbridge_ow_rebuild_2026_[1-9][0-9]*$/D',$database)!==1||($scope['isolatedTargetReviewed']??null)!==true||($scope['protectedTarget']??null)!==false)$blockers[]='An exact independently reviewed isolated target database is required.';
        if(($request['targetDatabase']??null)!==$database)$blockers[]='Request and reviewed database target must match.';
        if($key!==null&&(!is_string($key)||trim($key)===''))throw new \DomainException('Select an exact published graduate program version.');
        if($key!==null)$target=$scope['programs'][$key]??null;
        if(!is_array($target)||$disposition['disposition']!=='eligible-pending-authority'||$disposition['programKey']!==$key)$blockers[]='Exact positive program eligibility and a separately reviewed original-student disposition are required.';
        if(!self::positive($term)||$term<$scope['asOfTerm'])$blockers[]='An approved prospective effective term is required; original catalog rights cannot be changed retroactively.';
        $version=is_array($target)?($target['programVersion']??null):null;$mapping=is_array($target)?($target['identityMapping']??null):null;
        $mappingValid=false;
        if(is_array($version)&&is_array($mapping)&&is_array($mapping['identity']??null)&&is_array($mapping['mapping']??null)){
            $i=$mapping['identity'];$m=$mapping['mapping'];
            $mappingValid=($version['program_Key']??null)===$key&&is_string($version['program_Code']??null)&&trim($version['program_Code'])!==''&&is_string($version['track']??null)&&trim($version['track'])!==''
                &&is_array($mapping['program']??null)&&Identity::hash($mapping['program'])===Identity::hash($version)&&is_array($mapping['packet']??null)
                &&($mapping['packet']['kind']??null)==='mapping'&&($mapping['packet']['programKey']??null)===$key&&($mapping['packet']['versionHash']??null)===Identity::hash($version)
                &&($mapping['packet']['identityKey']??null)===($i['identity_Key']??null)&&($m['program_Key']??null)===$key&&self::positive($i['major_ID']??null)&&($m['major_ID']??null)===$i['major_ID']&&self::positive($i['dept_ID']??null)
                &&is_string($m['mapping_ID']??null)&&preg_match('/^[a-f0-9]{32}$/D',$m['mapping_ID'])===1&&($i['degree_Level']??null)===$original['degreeLevel']
                &&($i['program_Code']??null)===($version['program_Code']??null)&&($i['track']??null)===($version['track']??null)
                &&self::hash($i['identity_Key']??null)&&($target['identityMappingHash']??null)===Identity::hash($mapping);
        }
        if(!$mappingValid||($target['identityMappingReviewed']??null)!==true)$blockers[]='Exact approved Option B graduate identity/version mapping evidence is required; a legacy Major label is not a mapping.';
        if(is_array($version)){
            try{$requirements=json_decode($version['requirements_JSON']??'',true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){$requirements=null;}
            if(!is_array($requirements)||!self::positive($requirements['firstTerm']??null)||!self::positive($term)||$term<$requirements['firstTerm']||isset($requirements['lastTerm'])&&$requirements['lastTerm']!==null&&$term>$requirements['lastTerm'])$blockers[]='Exact target curriculum effective-term evidence is required.';
            // The immutable publication flag is never rewritten or promoted into operational authority.
            if(isset($request['bindingAuthorization'])){try{if(!is_array($request['bindingAuthorization']))throw new \DomainException('Structured binding authority required.');BindingAuthorization::validate($request['bindingAuthorization'],$original,$request,$scope,$now);}catch(\DomainException){$blockers[]='Exact separate person-specific binding-only authority requires review.';}}
            elseif(($requirements['academicActivationAllowed']??null)!==true)$blockers[]='Independent binding-only authority is required for this non-activating published curriculum.';
            if(($request['programVersionHash']??null)!==Identity::hash($version))$blockers[]='The exact immutable program version hash is missing or stale.';
        }
        foreach(['identityMappingHash','programCourseHash','policyHash']as$field)if(!is_array($target)||!self::hash($target[$field]??null)||($request[$field]??null)!==$target[$field])$blockers[]=$field.' must match exact reviewed metadata.';
        $profileHash=$scope['originalProfileHashes'][$original['studentId']]??null;$historyHash=$scope['historicalAttemptHashes'][$original['studentId']]??null;
        if(!self::hash($profileHash))$blockers[]='Exact recorded academic-profile state must be pinned, including a reviewed absent-profile state.';
        if(!self::hash($historyHash))$blockers[]='Exact original academic-attempt evidence must be pinned.';
        $pins=['studentId'=>$original['studentId'],'snapshotHash'=>Identity::hash($original),'originalFactHash'=>$original['originalFactHash'],'degreeLevel'=>$original['degreeLevel'],'legacyMajorId'=>$original['legacyMajorId'],
            'recordedDepartmentId'=>$original['recordedDepartmentId'],'employment'=>$original['employment'],'programKey'=>$key,'programVersionHash'=>$request['programVersionHash']??null,
            'identityMappingHash'=>$request['identityMappingHash']??null,'programCourseHash'=>$request['programCourseHash']??null,'policyHash'=>$request['policyHash']??null,'effectiveTerm'=>$term,'targetDatabase'=>$database,'assignmentStateHash'=>$request['assignmentStateHash']??null];
        $checks=[];foreach(self::REVIEW_KINDS as$field=>$kind)$checks[$field]=self::review($request[$field]??null,$kind,$pins,$scope,$now);
        $p=$request['profileReview']??[];
        if(!$checks['profileReview']||!self::hash($p['proposedProfileHash']??null)||($p['originalProfileHash']??null)!==$profileHash||($p['bindingMode']??null)!=='additive-original-transition'
            ||($p['preserveYears']??null)!==true||($p['preserveStoredCredits']??null)!==true||($p['preserveEmployment']??null)!==true||($p['firstYearInitialization']??null)!==false)$blockers[]='Independent exact profile compatibility review is required; first-year initialization is forbidden.';
        $h=$request['historyReview']??[];
        if(!$checks['historyReview']||($h['historyHash']??null)!==$historyHash||!self::hash($h['careerReviewHash']??null)||!self::hash($h['degreeReviewHash']??null)
            ||($h['preserveAllAttempts']??null)!==true||($h['exactPhysicalVersions']??null)!==true||($h['noAutomaticEquivalencies']??null)!==true||($h['transferAndPriorAwardReviewed']??null)!==true
            ||($h['allAttemptsReviewed']??null)!==true||($h['unresolvedCount']??null)!==0||!is_int($h['attemptCount']??null)||$h['attemptCount']<0||($h['attemptCount']??null)!==($original['recordedHistoryAttemptCount']??null))$blockers[]='All original attempts require exact independent career/degree, transfer and prior-award applicability review.';
        $c=$request['compatibilityReview']??[];
        if(!$checks['compatibilityReview']||($c['legacyParentPreserved']??null)!==true||($c['legacyDepartmentPreserved']??null)!==true||($c['priorDeclarationsPreserved']??null)!==true
            ||($c['activeAcademicBindingUsesAssignment']??null)!==true||($c['noNameEquivalence']??null)!==true||($c['noNewAdmissionAssumption']??null)!==true)$blockers[]='Explicit legacy-parent coexistence authority is required; engineering cannot define academic equivalence.';
        $a=$request['transitionApproval']??[];
        if(!$checks['transitionApproval']||($a['action']??null)!=='bind-existing-graduate'||($a['bindingExecutionAuthorized']??null)!==true||($a['profileReviewHash']??null)!==Identity::hash($p)
            ||($a['historyReviewHash']??null)!==Identity::hash($h)||($a['compatibilityReviewHash']??null)!==Identity::hash($c))$blockers[]='A separate person-specific original-student binding authorization must pin every reviewed compatibility packet.';
        $existing=$scope['assignmentRows'][$original['studentId']]??[];
        if(!is_array($existing)||!array_is_list($existing))throw new \DomainException('Exact existing assignment list required.');
        $assignmentHash=$scope['assignmentStateHashes'][$original['studentId']]??null;
        if(!self::hash($assignmentHash)||$assignmentHash!==Identity::hash($existing)||($request['assignmentStateHash']??null)!==$assignmentHash)$blockers[]='Existing assignment state must be freshly pinned before planning an additive transition.';
        foreach($existing as$row)if(!is_array($row)||($row['student_ID']??null)!==$original['studentId']||!self::positive($row['effective_Term']??null)||($row['effective_Term']??null)===$term)$blockers[]='An existing or ambiguous same-term assignment prevents a new additive transition.';
        $out=['version'=>1,'kind'=>'graduate-original-nonexecuting-transition-plan','studentId'=>$original['studentId'],'snapshotHash'=>Identity::hash($original),'originalFactHash'=>$original['originalFactHash'],
            'legacyMajorId'=>$original['legacyMajorId'],'recordedDepartmentId'=>$original['recordedDepartmentId'],'degreeLevel'=>$original['degreeLevel'],'employment'=>$original['employment'],'accountLocked'=>$original['accountLocked'],
            'accountAccessSeparate'=>true,'programKey'=>$key,'programVersionHash'=>$request['programVersionHash']??null,'identityMappingHash'=>$request['identityMappingHash']??null,'effectiveTerm'=>$term,'targetDatabase'=>$database,
            'requestHash'=>Identity::hash($request),'sourceArtifactHash'=>$scope['sourceArtifactHash'],'dispositionHash'=>$disposition['dispositionHash'],'reviewStatus'=>$blockers?'review-required':'ready-for-separate-execution-review','blockers'=>array_values(array_unique($blockers)),
            'reviewHashes'=>array_map(static fn($field)=>isset($request[$field])?Identity::hash($request[$field]):null,array_combine(array_keys(self::REVIEW_KINDS),array_keys(self::REVIEW_KINDS))),
            'proposedAdditiveIntent'=>['assignment'=>'New exact student/program/effective-term assignment and append-only transition evidence only; never a first-year provisioning receipt.','equivalencies'=>'Only independently approved per-assignment applicability; no automatic course or grade changes.','profile'=>'Preserve recorded profile; a compatible separately approved additive binding sidecar is required before any future writer.'],
            'requiredExecutionControls'=>['Independent operator-pinned packet membership and revocation recheck','Authorized Write Admin, CSRF and one-use request safeguards','Lock exact student and current assignments; reject changed snapshot or metadata','Insert-only unique student/effective-term binding and atomic approved equivalency/evidence','Immutable receipt replay protection and correction-aware shared reader validation','No stale-backup rollback after legitimate evidence commits; preserve forward recovery'],
            'forbiddenMutations'=>self::FORBIDDEN_MUTATIONS,'existingAcademicRulesChanged'=>false,'executable'=>false,'academicActivationAllowed'=>false,'registrationAllowed'=>false,'gradingAllowed'=>false,'graduationReady'=>false,'recordsChanged'=>0];
        $out['planHash']=Identity::hash($out);return$out;
    }
}
