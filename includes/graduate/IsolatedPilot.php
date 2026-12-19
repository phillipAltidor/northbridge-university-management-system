<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
/** Explicit117-only engineering gate. Never permits official/provisional source activation. */
final class IsolatedPilot
{
    public const PROGRAM='synthetic117:fa-ms:2026-2027:r1';
    public const SOURCE='synthetic117:fa-ms:source';
    public static function gate(\PDO $pdo):?array
    {
        if(getenv('NORTHBRIDGE_FA117_TEST_FIXTURES')!=='1'||$pdo->query('SELECT DATABASE()')->fetchColumn()!=='northbridge_ow_rebuild_2026_117')return null;
        $path=realpath(getenv('NORTHBRIDGE_FA117_TEST_GATE')?:'');
        if(!$path||!is_readable($path)||str_starts_with($path,realpath(__DIR__.'/../..').'/'))return null;
        $g=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        return ($g['version']??null)===1&&($g['enabled']??null)===true&&($g['database']??null)==='northbridge_ow_rebuild_2026_117'&&($g['program']??null)===self::PROGRAM&&($g['source']??null)===self::SOURCE?$g:null;
    }
    public static function allows(\PDO $pdo,string $source):bool{return $source===self::SOURCE&&self::gate($pdo)!==null;}
    public static function allowsPacket(\PDO $pdo,array $p):bool
    {
        if(!self::allows($pdo,$p['sourceId']??''))return false;
        return match($p['kind']??null){
            'identity'=>($p['code']??null)==='SYN117-FA-MS'&&($p['degree']??null)==='Masters'&&($p['track']??null)==='engineering-only'&&($p['department']??null)===2&&($p['name']??null)==='Synthetic117 Forensic Accounting, M.S.',
            'mapping','admission'=>($p['programKey']??null)===self::PROGRAM,
            default=>false,
        };
    }
    public static function studentGate(\PDO $pdo,int $student):?array
    {
        if(in_array($pdo->query('SELECT DATABASE()')->fetchColumn(),['northbridge_ow_rebuild_2026_135','northbridge_ow_rebuild_2026_136','northbridge_ow_rebuild_2026_1401','northbridge_ow_rebuild_2026_147'],true)){
            require_once __DIR__.'/FixtureScope.php';return FixtureScope::studentJourney135($pdo,$student);
        }
        $g=self::gate($pdo);if(!$g)return null;
        $q=$pdo->prepare('SELECT 1 FROM NB_GraduateProvisioningReceipt r JOIN NB_GraduateAssignment a USING(assignment_ID) JOIN NB_GraduateProgramVersion p USING(program_Key) WHERE r.student_ID=? AND p.program_Key=? AND p.source_ID=? AND p.review_Status=\'synthetic\'');$q->execute([$student,self::PROGRAM,self::SOURCE]);return$q->fetchColumn()?$g:null;
    }
    public static function clock(\PDO $pdo,int $student):?\DateTimeImmutable
    {
        $g=FixtureScope::engineering($pdo)!==null?FixtureScope::studentJourney135($pdo,$student):self::studentGate($pdo,$student);if(!$g||empty($g['clock']))return null;
        if(!is_string($g['clock'])||!preg_match('/^20\d\d-\d\d-\d\dT\d\d:\d\d:\d\d(?:-04:00|-05:00)$/D',$g['clock']))throw new \DomainException('Synthetic clock requires review.');
        return new \DateTimeImmutable($g['clock']);
    }
    public static function term(\PDO $pdo,int $student,int $term):int
    {
        $g=self::studentGate($pdo,$student);if(!$g||empty($g['clock']))return$term;
        if(!is_int($g['evaluationTerm']??null))throw new \DomainException('Synthetic evaluation term requires review.');return$g['evaluationTerm'];
    }
}
