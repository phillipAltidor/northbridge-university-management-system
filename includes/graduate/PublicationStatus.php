<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/OriginalTransitionService.php';
/** Publication is a metadata fact, never a student eligibility decision. Read-only. */
final class PublicationStatus
{
    public static function program(\PDO $pdo,string $key):array
    {
        try {
            $m=OriginalTransitionService::metadata($pdo,$key);$v=$m['version'];$r=json_decode($v['requirements_JSON'],true,512,JSON_THROW_ON_ERROR);
            if($v['review_Status']!=='verified'||!is_int($r['firstTerm']??null)||!$m['links'])throw new \DomainException('Publication evidence requires review.');
            foreach($m['sources']as$s)if(!$s||$s['review_Status']!=='verified'||!in_array($s['authority'],['northbridge','official'],true))throw new \DomainException('Publication source requires review.');
            foreach($m['courses']as$c){$p=$m['physical'][$c['relational_Course_ID']]??null;if(!$p||$p['course_Type']!=='Graduate'||$c['review_Status']!=='verified'||$c['degree_Level']!==$v['degree_Level']||Policy::creditUnits($c['credits'])!==Policy::creditUnits($p['course_Credits'])||!CourseVersion::applies($c,$r['firstTerm']))throw new \DomainException('Exact published course applicability requires review.');}
            return ['published'=>true,'programKey'=>$key,'programHash'=>Identity::hash($v),'code'=>$v['program_Code'],'degree'=>$v['degree_Level'],'name'=>$v['program_Name'],'version'=>$v['catalog_Version'],'majorId'=>(int)$m['mapping']['identity']['major_ID'],'departmentId'=>(int)$m['mapping']['identity']['dept_ID'],'mappingReceiptId'=>$m['mapping']['mapping']['mapping_ID'],'firstTerm'=>$r['firstTerm'],'lastTerm'=>$r['lastTerm']??null,'associations'=>count($m['links']),'curriculum'=>'Curriculum published','studentAssignment'=>'Person-specific approval required','admission'=>'Separate person-specific admission authority required','grading'=>'Assigned Faculty and reviewed course/section evidence required; no grading date window under the Northbridge project policy','registration'=>'Separate offering, calendar and student eligibility evidence required','progression'=>'Approved binding and completed-attempt applicability required','graduation'=>'Separate milestone and final clearance authorization required','academicActivationAllowed'=>false];
        }catch(\Throwable){return ['published'=>false,'programKey'=>$key,'curriculum'=>'Publication evidence requires review','academicActivationAllowed'=>false];}
    }
    public static function inventory(\PDO $pdo):array
    {
        $out=[];$keys=$pdo->query('SELECT v.program_Key FROM NB_GraduateProgramVersion v JOIN NB_GraduateProgramIdentityVersion i USING(program_Key) ORDER BY v.program_Code,v.catalog_Version,v.program_Key')->fetchAll(\PDO::FETCH_COLUMN);
        foreach($keys as$key)$out[$key]=self::program($pdo,$key);return$out;
    }
    /** A historical design can have a published successor; do not label the old text as adopted. */
    public static function design(array $inventory,array $design):array
    {
        $p=$inventory[$design['programKey']]??null;
        if(!$p||!$p['published'])return ['label'=>'Design reference; publication evidence requires review','published'=>false];
        $exact=$p['version']===$design['catalogVersion']&&$p['firstTerm']===$design['firstTerm']&&$p['departmentId']===$design['departmentId'];
        return $p+['label'=>$exact?'Curriculum published; normalized immutable definition is authoritative':'Published version available; this historical design is a reference'];
    }
}
