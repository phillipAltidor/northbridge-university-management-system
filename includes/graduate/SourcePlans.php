<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/CurriculumDesign.php';
require_once __DIR__.'/MilestoneGraph.php';
require_once __DIR__.'/CourseVersion.php';
/** Source-backed proposals only. Never a Repository assignment or publication registry. */
final class SourcePlans
{
    public static function catalogue():array
    {
        $base=__DIR__.'/../../database/graduate/selected-catalogues132.json';
        $raw=@file_get_contents($base);
        if(!is_string($raw))throw new \DomainException('Graduate source catalogue is unavailable.');
        $book=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        foreach([133,134]as$revision){
            $next=__DIR__.'/../../database/graduate/selected-catalogues'.$revision.'.json';
            if(!is_file($next))break;
            $nextRaw=file_get_contents($next);$child=json_decode($nextRaw,true,512,JSON_THROW_ON_ERROR);
            if(($child['kind']??null)!=='selected-graduate-catalogue-design'.$revision||($child['parentBookSha256']??null)!==hash('sha256',$raw))throw new \DomainException('Graduate source revision differs from its reviewed parent.');
            $book=$child;$raw=$nextRaw;
        }
        if(($book['version']??null)!==1||!in_array($book['kind']??null,['selected-graduate-catalogue-design132','selected-graduate-catalogue-design133','selected-graduate-catalogue-design134'],true)||($book['metadataPublicationAuthorized']??null)!==false||($book['operationallyApproved']??null)!==false||count($book['programs']??[])!==22)throw new \DomainException('The reviewed source catalogue requires review.');
        return $book;
    }
    public static function selection(array $book,?string $code=null,?string $degree=null):array
    {
        if($degree!==null&&!in_array($degree,['Masters','PhD'],true))throw new \DomainException('Select a recorded degree level.');
        $rows=array_values(array_filter($book['programs'],fn($p)=>$degree===null||$p['program']['degreeLevel']===$degree));
        if($code!==null){$rows=array_values(array_filter($rows,fn($p)=>$p['program']['code']===$code));if(count($rows)!==1)throw new \DomainException('Select an exact proposed program.');}
        return $rows;
    }
    public static function compile(array $plan,array $ledger):array
    {
        $result=CurriculumDesign::compile($plan,$ledger);$graph=$plan['milestoneGraph']??null;
        if(!is_array($graph))throw new \DomainException('An exact program-bound milestone design is required.');
        MilestoneGraph::validate($graph);$version=$plan['proposedVersionKey']??null;
        if(!is_string($version)||trim($version)===''||$graph['programKey']!==$version||$graph['programVersion']!==$version||$graph['degreeLevel']!==($plan['program']['degreeLevel']??null))throw new \DomainException('Milestone program, degree and proposed version must match the source plan.');
        $sources=[];foreach($ledger as$id=>$row){$key=$row['id']??(is_string($id)?$id:null);if(is_string($key))$sources[$key]=$row;}
        $refs=[];foreach($plan['sourceRefs']??[]as$ref){$id=$ref['sourceId'];if(!isset($refs[$id]))$refs[$id]=['sha256'=>$ref['sha256'],'pages'=>[]];foreach($ref['pages']as$page)$refs[$id]['pages'][$page]=true;}
        foreach($graph['sourcePins']as$id=>$pin){$ref=$refs[$id]??null;$source=$sources[$id]??null;
            if(!$ref||!$source||$pin['sha256']!==$ref['sha256']||$pin['sha256']!==($source['sha256']??null))throw new \DomainException('Milestone source must belong to this program source packet.');
            foreach($pin['pageHashes']as$page=>$hash)if(!isset($ref['pages'][$page])||($source['pageHashes'][$page]??null)!==$hash)throw new \DomainException('Milestone page hash must match an exact permitted program source page.');
        }
        return$result;
    }
}
