<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/Identity.php';
/** Person/version binding authority only; never an admission or academic-operation permit. */
final class BindingAuthorization
{
    public const PERMISSIONS=['binding'=>true,'admission'=>false,'registration'=>false,'progression'=>false,'grading'=>false,'graduationClearance'=>false];
    private static function sha(mixed $v):bool{return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;}
    public static function validate(array $a,array $original,array $request,array $scope,\DateTimeImmutable $now):void
    {
        if(($a['version']??null)!==1||($a['kind']??null)!=='graduate-binding-only-authorization'||($a['revoked']??null)!==false||!is_array($a['permissions']??null)||Identity::hash($a['permissions'])!==Identity::hash(self::PERMISSIONS)
            ||Identity::hash($a)!==Identity::hash($scope['bindingOnlyAuthorizations'][$original['studentId']]??null)||!is_int($a['actorId']??null)||$a['actorId']<1||!is_bool($a['synthetic']??null)||!in_array(Identity::hash($a),$scope['reviewedPacketHashes']??[],true))throw new \DomainException('Exact independently reviewed binding-only authority is required.');
        $pins=['studentId'=>$original['studentId'],'originalFactHash'=>$original['originalFactHash'],'programKey'=>$request['targetProgramKey']??null,'programVersionHash'=>$request['programVersionHash']??null,'identityMappingHash'=>$request['identityMappingHash']??null,'programCourseHash'=>$request['programCourseHash']??null,'policyHash'=>$request['policyHash']??null,'targetDatabase'=>$request['targetDatabase']??null,'effectiveTerm'=>$request['effectiveTerm']??null,'assignmentStateHash'=>$request['assignmentStateHash']??null,'originalProfileHash'=>$scope['originalProfileHashes'][$original['studentId']]??null,'originalHistoryHash'=>$scope['historicalAttemptHashes'][$original['studentId']]??null];
        foreach($pins as$k=>$v)if($v===null||($a[$k]??null)!==$v)throw new \DomainException('Binding authority does not match the exact student, version, term, target or original state.');
        foreach(['programVersionHash','identityMappingHash','programCourseHash','policyHash','originalFactHash','assignmentStateHash','originalProfileHash','originalHistoryHash','ownerArtifactHash','operatorArtifactHash']as$k)if(!self::sha($a[$k]??null))throw new \DomainException('Binding evidence hashes require review.');
        foreach(['ownerDecisionId','operatorApprovalId','ownerName','operatorName']as$k)if(!is_string($a[$k]??null)||trim($a[$k])==='')throw new \DomainException('Separate owner and operator evidence is required.');
        $at=is_string($a['approvedAt']??null)?strtotime($a['approvedAt']):false;$expires=is_string($a['expiresAt']??null)?strtotime($a['expiresAt']):false;
        if($at===false||$expires===false||$at>$now->getTimestamp()||$expires<=$now->getTimestamp()||$expires<=$at)throw new \DomainException('The binding execution authority is expired or not yet valid.');
        if($a['synthetic']&&(($scope['syntheticEngineering']??null)!==true||($scope['targetDatabase']??null)!=='northbridge_ow_rebuild_2026_1391'))throw new \DomainException('Synthetic binding approval is restricted to the exact disposable target.');
    }
    public static function artifacts(array $a):void
    {
        $root=realpath(__DIR__.'/../..');foreach(['owner','operator']as$kind){$path=\evidence_artifact_path($a[$kind.'Artifact']??null,$a[$kind.'ArtifactHash']??null);if(!$path||str_starts_with($path,$root.'/')||!is_readable($path)||hash_file('sha256',$path)!==($a[$kind.'ArtifactHash']??null))throw new \DomainException('The private owner/operator binding evidence is missing or changed.');}
    }
    public static function states(?array $receipt):array
    {
        return ['curriculumPublication'=>'published','studentBinding'=>$receipt?'approved-binding-only':'review-required','admissionEligibility'=>'separate-approval-required','registrationEligibility'=>'separate-approval-required','progressionEligibility'=>'separate-approval-required','gradingAvailability'=>'separate-approval-required','graduationClearance'=>'separate-approval-required'];
    }
}
