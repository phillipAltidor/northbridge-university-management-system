<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/Policy.php';
/** Owner-approved Northbridge project rules, never a programme/source approval. */
final class ProjectPolicy  {
    public const VERSION='nb-graduate-owner-20261120-r1';
    public static function definition():array {
        return json_decode(file_get_contents(__DIR__.'/../../database/graduate/northbridge-policy-approval116.json'),true,512,JSON_THROW_ON_ERROR);
    }
    public static function calculation(string $degree,?float $minimum=null):array  {
        $d=self::definition();
        if(!in_array($degree,['Masters','PhD'],true))throw new \DomainException('Select a graduate degree.');
        $minimum??=(float)$d['minimumPoints'][$degree];
        if(!is_finite($minimum)||$minimum<=0||$minimum>4)throw new \DomainException('Reviewed programme grade override requires review.');
        $grades=[];
        foreach($d['gradePoints']as$g=>$v)$grades[$g]=['points'=>$v,'earned'=>$v>=$minimum,'attempted'=>true];
        $grades+=['CR'=>['points'=>null,'earned'=>true,'attempted'=>true],'NC'=>['points'=>null,'earned'=>false,'attempted'=>true],'I'=>['points'=>null,'earned'=>false,'attempted'=>true],'W'=>['points'=>null,'earned'=>false,'attempted'=>false],'TC'=>['points'=>null,'earned'=>true,'attempted'=>false],'NR'=>['points'=>null,'earned'=>false,'attempted'=>false]];
        $p=['degreeLevel'=>$degree,'repeatGpa'=>'latest','repeatCredit'=>'latest','transferInGpa'=>false,'minimumGpa'=>3.0,'minimumCoursePoints'=>$minimum,'grades'=>$grades];
        Policy::validate($p);
        return$p;
    }
}
