<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/Identity.php';
/** First-year identity/admission authority only. No academic-operation permission. */
final class AdmissionAuthorization
{
    public const PERMISSIONS=['admission'=>true,'initialBinding'=>true,'registration'=>false,'progression'=>false,'grading'=>false,'supervision'=>false,'graduationClearance'=>false];
    public static function registryPacket(\PDO $pdo,array $packet):void
    {
        $a=$packet['admissionAuthorization']??null;if(!is_array($a))throw new \DomainException('Structured admission authority required.');$db=$pdo->query('SELECT DATABASE()')->fetchColumn();$root=realpath(__DIR__.'/../..');
        $file=realpath(getenv('NORTHBRIDGE_GRADUATE_APPROVAL_FILE')?:'');$pin=getenv('NORTHBRIDGE_GRADUATE_ADMISSION_REGISTRY_SHA256');
        if(!$file||str_starts_with($file,$root.'/')||!is_string($pin)||!preg_match('/^[a-f0-9]{64}$/D',$pin)||!hash_equals($pin,hash_file('sha256',$file)))throw new \DomainException('The private admission registry requires an independent deployment pin.');
        $registry=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);$hash=Identity::hash($packet);
        if(($registry['admissionTargets'][$db]['reviewed']??null)!==true||in_array($hash,$registry['admissionRevoked']??[],true)||in_array(Identity::hash($a),$registry['admissionRevoked']??[],true))throw new \DomainException('Admission target or person approval is missing or revoked.');
    }
    public static function validate(\PDO $pdo,array $packet,array $mapping,array $person,?int $actor):array
    {
        $a=$packet['admissionAuthorization']??null;$db=$pdo->query('SELECT DATABASE()')->fetchColumn();$now=time();
        if(!is_array($a)||($a['version']??null)!==1||($a['kind']??null)!=='graduate-admission-only-authorization'||($a['revoked']??null)!==false||!is_bool($a['synthetic']??null)||!is_array($a['permissions']??null)||Identity::hash($a['permissions'])!==Identity::hash(self::PERMISSIONS)||!is_int($actor)||$actor<1||($a['actorId']??null)!==$actor)throw new \DomainException('Exact admission-only owner/operator authority and its named Write Admin are required.');
        require_once __DIR__.'/../admin-users.php';(new \AdminUsers($pdo,$actor))->authorize(true);
        self::registryPacket($pdo,$packet);
        $root=realpath(__DIR__.'/../..');require_once __DIR__.'/OriginalTransitionService.php';$metadata=OriginalTransitionService::metadata($pdo,$mapping['program']['program_Key']);$v=$mapping['program'];$r=json_decode($v['requirements_JSON'],true,512,JSON_THROW_ON_ERROR);
        $pins=['targetDatabase'=>$db,'personHash'=>Identity::hash($person),'programKey'=>$v['program_Key'],'programVersionHash'=>Identity::hash($v),'identityMappingHash'=>Identity::hash($mapping),'metadataHash'=>Identity::hash($metadata),'mappingId'=>$mapping['mapping']['mapping_ID'],'term'=>$packet['term']??null,'employment'=>$packet['employment']??null,'admissionRequirementsHash'=>Identity::hash($r['admissionRequirements']??null),'policyHash'=>$packet['policyHash']??null];
        foreach($pins as$k=>$value)if($value===null||($a[$k]??null)!==$value)throw new \DomainException('Admission authority does not match the exact person, programme, term, target or policy.');
        foreach(['ownerDecisionId','operatorApprovalId','ownerName','operatorName']as$k)if(!is_string($a[$k]??null)||trim($a[$k])==='')throw new \DomainException('Separate owner/operator admission evidence is required.');
        $at=is_string($a['approvedAt']??null)?strtotime($a['approvedAt']):false;$end=is_string($a['expiresAt']??null)?strtotime($a['expiresAt']):false;if($at===false||$end===false||$at>$now||$end<=$now||$end<=$at)throw new \DomainException('Admission execution authority expired or is not yet valid.');
        foreach(['owner','operator']as$kind){$p=\evidence_artifact_path($a[$kind.'Artifact']??null,$a[$kind.'ArtifactHash']??null);if(!$p||str_starts_with($p,$root.'/')||!is_readable($p)||hash_file('sha256',$p)!==($a[$kind.'ArtifactHash']??null))throw new \DomainException('Admission owner/operator source evidence is missing or stale.');}
        if($a['synthetic']&&FixtureScope::admission140($pdo,$packet,$person,$v)===null)throw new \DomainException('Synthetic admission is restricted to the exact tagged disposable profile.');
        return ['version'=>1,'scope'=>'admission-only','authorizationHash'=>Identity::hash($a),'permissions'=>self::PERMISSIONS,'targetDatabase'=>$db,'actorId'=>$actor];
    }
}
