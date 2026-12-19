<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/OriginalTransitionService.php';
/** Private non-executable evidence packets. Never an approval registry or public download. */
final class MappingReview
{
    public const CLASSES=['source-supported-exact-match','ambiguous-owner-review','unsupported-insufficient-evidence','incompatible-do-not-transition'];
    public static function classify(array $e):string
    {
        if(($e['provenIncompatible']??false)===true)return self::CLASSES[3];
        $targets=$e['supportedTargetKeys']??[];
        if(!is_array($targets)||!array_is_list($targets)||count(array_unique($targets))!==count($targets))throw new \DomainException('Exact reviewed mapping evidence required.');
        if(count($targets)>1)return self::CLASSES[1];
        if(count($targets)===1&&($e['personProgramEvidenceReviewed']??false)===true&&($e['catalogApplicabilityReviewed']??false)===true&&($e['allHistoryApplicabilityReviewed']??false)===true)return self::CLASSES[0];
        return self::CLASSES[2];
    }
    public static function packet(\PDO $pdo):array
    {
        $path=realpath(getenv('NORTHBRIDGE_GRADUATE_MAPPING_REVIEW_FILE')?:'');$root=realpath(__DIR__.'/../..');$hash=getenv('NORTHBRIDGE_GRADUATE_MAPPING_REVIEW_SHA256');
        if(!$path||!is_readable($path)||str_starts_with($path,$root.'/')||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||!hash_equals($hash,hash_file('sha256',$path)))throw new \DomainException('The private mapping review is unavailable.');
        $p=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        if(($p['kind']??null)!=='graduate-student-mapping-review138'||($p['database']??null)!==$pdo->query('SELECT DATABASE()')->fetchColumn()||($p['executable']??null)!==false||($p['academicActivationAllowed']??null)!==false||!is_array($p['students']??null)||count($p['students'])!==1138)throw new \DomainException('The mapping review does not match this candidate.');
        return$p;
    }
    public static function student(\PDO $pdo,array $packet,int $sid):array
    {
        $s=$packet['students'][(string)$sid]??null;if(!$s||($s['studentId']??null)!==$sid||!in_array($s['classification']??null,self::CLASSES,true))throw new \DomainException('Select an exact reviewed original graduate student.');
        $c=OriginalTransitionService::capture($pdo,$sid);
        foreach(['originalFactHash','historyHash','profileHash','assignmentStateHash']as$k){$actual=$k==='originalFactHash'?$c['original'][$k]:$c[$k];if(($s[$k]??null)!==$actual)throw new \DomainException('Recorded student facts changed; renew the private mapping review.');}
        if(($s['packetHash']??null)!==Identity::hash(array_diff_key($s,['packetHash'=>true])))throw new \DomainException('The exact student review packet changed.');
        return$s;
    }
}
