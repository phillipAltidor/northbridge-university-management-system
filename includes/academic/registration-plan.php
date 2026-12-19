<?php
declare(strict_types=1);
namespace Northbridge\Academic;
require_once __DIR__.'/rebuild-prerequisites.php';

/** Registration planning reservations are never grades, credit, or prerequisite evidence. */
final class RegistrationPlan
{
    private array $held=[];
    private array $goals=[];
    private array $choices=[];
    private array $unknown=[];
    private array $reviewCourses=[];
    private ?array $result=null;
    public function __construct(private array $courses,private array $programs,private array $ge,private array $student,private int $term,private int $minimumGECredits=30,private string $edition='2026-2027') {}
    private static function key(mixed $course): string
    {
        if(is_string($course))return $course;
        return $course['courseCode'].(($course['catalogVersion']??'2026-2027')==='2026-2027'?'':'@'.$course['catalogVersion']);
    }
    private function credits(array $keys): float {return array_sum(array_map(fn($k)=>(float)($this->courses[$k]['credits']??0),array_unique($keys)));}
    private function available(array $unit): bool {return $unit&&!array_diff($unit,array_keys($this->courses));}
    private function selector(array $selector): array
    {
        $keys=[];foreach($this->courses as$key=>$c){if($c['catalogVersion']!==$this->edition)continue;preg_match('/^([A-Z]+)(\d+)/',$c['courseCode'],$m);$level=(int)($c['level']??$m[2]??0);
            if(!in_array($m[1],(array)($selector['subject']??[]),true)||in_array($key,$selector['excludeCourses']??[],true))continue;
            if(isset($selector['minimumLevel'])&&$level<$selector['minimumLevel'])continue;
            if(isset($selector['levels'])&&!in_array((int)(floor($level/1000)*1000),$selector['levels'],true))continue;
            if(isset($selector['classification'])&&!in_array($selector['classification'],$c['classifications']??[],true))continue;
            $keys[]=$key;
        }sort($keys);return $keys;
    }
    private function units(array $node): array
    {
        $keys=$node['eligibleCourses']??[];$units=[];
        foreach(($node['type']==='choose-by-selector'?[$node]:($node['selectors']??[]))as$selector)$keys=array_merge($keys,$this->selector($selector));
        foreach(array_unique($keys)as$key)if(isset($this->courses[$key]))$units[]=[$key];
        if($node['type']==='choose-distinct-units')foreach($node['options']as$option){$unit=is_string($option)?[$option]:(($option['type']??'')==='course-bundle'?$option['courses']:[]);if($this->available($unit))$units[]=$unit;}
        return $units;
    }
    private function references(array $node,array $program,?string $concentration): array
    {
        $keys=[];if(in_array($node['type'],['all-courses','all-course-versions','course-bundle'],true))$keys=array_map(self::key(...),$node['courses']);
        foreach($this->units($node)as$unit)$keys=array_merge($keys,$unit);
        foreach(array_merge($node['groups']??[],array_values($node['paths']??[]))as$child)$keys=array_merge($keys,$this->references($child,$program,$concentration));
        foreach($node['domains']??[]as$codes)$keys=array_merge($keys,$codes);
        if($node['type']==='selected-concentration')foreach($program['concentrations'][$concentration??'']['groups']??[]as$child)$keys=array_merge($keys,$this->references($child,$program,$concentration));
        return array_values(array_unique($keys));
    }
    private function qualifies(string $key,array $goal): bool
    {
        $a=$this->held[$key]??null;if(!$a)return false;
        // Pending work reserves a slot for planning only. The prerequisite service
        // still demands actual completed work before admitting another course.
        if(($goal['localOnly']??false)&&$a['origin']!=='local')return false;
        if($a['status']!=='completed')return true;
        $minimum=$goal['grades'][$a['courseCode']]??$goal['minimumGrade'];
        return Transcript::meets($a,$minimum)===true;
    }
    private function compile(array $node,array $program,?string $concentration,string $id,?string $parent=null): void
    {
        $type=$node['type'];$policy=$program['policies'];$minimum=$node['minimumGrade']??$policy['minimumGrade']??$policy['biologyMinimumGrade']??null;
        $add=function(array $units,int $count=1,float $credits=0,bool $fixed=false)use($program,$id,$parent,$minimum,$policy,$node):void{
            if(!$units&&($count>0||$credits>0))$this->unknown[]='program-options';
            $this->goals[$program['program']][]=['id'=>$id,'parent'=>$parent,'units'=>$units,'count'=>$count,'credits'=>$credits,'fixed'=>$fixed,'minimumGrade'=>$minimum,'grades'=>$policy['courseMinimumGrades']??[],'localOnly'=>$node['localCourseRequired']??false,'shared'=>$node['_sharedReservation']??false,'subjectCaps'=>$node['maximumSubjectCourses']??[],'program'=>$program['program'],'kind'=>$program['kind']];
        };
        if(in_array($type,['all-courses','all-course-versions'],true)){
            foreach($node['courses']as$i=>$c){$key=self::key($c);$child=$node;$child['type']='course-bundle';$child['courses']=[$c];$child['minimumCredits']=0;$this->compile($child,$program,$concentration,$id.'/'.$i,$parent);}return;
        }
        if($type==='course-bundle'){$unit=array_map(self::key(...),$node['courses']);$add($this->available($unit)?[$unit]:[],1,(float)($node['minimumCredits']??0),true);return;}
        if($type==='selected-concentration'){
            $c=$program['concentrations'][$concentration??'']??null;if(!$c){$this->unknown[]='concentration';return;}
            $groups=$c['groups'];if(isset($c['minimumGrade']))foreach($groups as&$g)$g['minimumGrade']=$c['minimumGrade'];unset($g);
            $this->compile(['type'=>'allocation-group','groups'=>$groups,'minimumCredits'=>$c['minimumCredits']??$node['minimumCredits']??0],$program,$concentration,$id.'/concentration',$parent);return;
        }
        if($type==='choose-one-path'){
            $paths=[];foreach($node['paths']as$name=>$path){$refs=$this->references($path,$program,$concentration);$paths[]=['name'=>$name,'node'=>$path,'held'=>count(array_intersect($refs,array_keys($this->held)))];}
            usort($paths,static fn($a,$b)=>$b['held']<=>$a['held']);if($paths)$this->compile($paths[0]['node'],$program,$concentration,$id.'/path/'.$paths[0]['name'],$parent);return;
        }
        if($type==='allocation-group'){
            foreach($node['groups']as$i=>$g)$this->compile($g,$program,$concentration,$id.'/'.$i,$id);
            $add(array_map(static fn($k)=>[$k],array_filter($this->references($node,$program,$concentration),fn($k)=>isset($this->courses[$k]))),(int)($node['minimumCount']??$node['minimumUnitCount']??0),(float)($node['minimumCredits']??0));
            foreach($node['constraints']??[]as$i=>$constraint){if($constraint['type']!=='minimum-lab-bearing-electives'||($constraint['scope']??'')!=='additional-electives'){$this->unknown[]=$constraint['type'];continue;}$children=$node['groups'];$keys=$this->references(end($children),$program,$concentration);$keys=array_values(array_filter($keys,fn($k)=>($this->courses[$k]['labBearing']??false)===true));$this->compile(['type'=>'choose-distinct-courses','eligibleCourses'=>$keys,'minimumCount'=>$constraint['minimum'],'_sharedReservation'=>true],$program,$concentration,$id.'/lab/'.$i);}
            return;
        }
        if($type==='choose-distinct-domain-courses'){
            $domains=[];foreach($node['domains']as$name=>$codes)$domains[]=['name'=>$name,'codes'=>$codes,'held'=>count(array_intersect($codes,array_keys($this->held)))];usort($domains,static fn($a,$b)=>$b['held']<=>$a['held']);
            foreach(array_slice($domains,0,$node['minimumDomains'])as$d)$this->compile(['type'=>'choose-distinct-courses','eligibleCourses'=>$d['codes'],'minimumCount'=>$node['coursesPerDomain']??1],$program,$concentration,$id.'/'.$d['name'],$parent);return;
        }
        if(in_array($type,['choose-distinct-courses','choose-credits','choose-from-union','choose-by-selector','choose-distinct-units'],true)){$units=$this->units($node);$add($units,(int)($node['minimumCount']??($type==='choose-credits'?0:1)),(float)($node['minimumCredits']??0));if(isset($node['minimumUpperDivisionUnits'])){$upper=array_values(array_filter($units,fn($u)=>count(array_filter($u,fn($k)=>($this->courses[$k]['upperDivision']??false)===true))===count($u)));$this->goals[$program['program']][]=['id'=>$id.'/upper','parent'=>null,'units'=>$upper,'count'=>$node['minimumUpperDivisionUnits'],'credits'=>0,'fixed'=>false,'minimumGrade'=>$minimum,'grades'=>$policy['courseMinimumGrades']??[],'localOnly'=>$node['localCourseRequired']??false,'shared'=>true,'subjectCaps'=>$node['maximumSubjectCourses']??[],'program'=>$program['program'],'kind'=>$program['kind']];}return;}
        if($type==='reviewed-evidence'){
            if($node['key']==='psychology-bs-math-science-plan')foreach(['MA2090','BS2400','BS2401','BS2410','BS2411','CP2120','CP2121','CP2130','CP2131']as$key)$this->compile(['type'=>'course-bundle','courses'=>[$key]],$program,$concentration,$id.'/'.$key,$parent);
            return;
        }
        $this->unknown[]=$type;
    }
    private function reservations(array $goals): array
    {
        $used=[];$assigned=[];$assignedCounts=[];$open=[];$parents=array_filter(array_column($goals,'parent'));
        usort($goals,static fn($a,$b)=>[(int)!$a['fixed'],(int)in_array($a['id'],$parents,true),count($a['units'])]<=>[(int)!$b['fixed'],(int)in_array($b['id'],$parents,true),count($b['units'])]);
        foreach($goals as$g){$covered=[];$count=0;foreach($goals as$child)if($child['parent']===$g['id']){$covered=array_merge($covered,$assigned[$child['id']]??[]);$count+=$assignedCounts[$child['id']]??0;}$covered=array_values(array_unique($covered));
            foreach($g['units']as$unit){if($count>=$g['count']&&$this->credits($covered)>=$g['credits'])break;if(!$g['shared']&&array_intersect($unit,$used))continue;if(count(array_filter($unit,fn($k)=>$this->qualifies($k,$g)))!==count($unit))continue;$covered=array_values(array_unique(array_merge($covered,$unit)));if(!$g['shared'])$used=array_merge($used,$unit);$count++;}
            $assigned[$g['id']]=$covered;$assignedCounts[$g['id']]=$count;if($count<$g['count']||$this->credits($covered)<$g['credits'])$open[]=$g;
        }return [$open,$assigned];
    }
    private function propose(string $key,string $purpose,string $program=''): void
    {
        if(!isset($this->courses[$key])||isset($this->held[$key])||isset($this->choices[$key]))return;
        $this->choices[$key]=['purpose'=>$purpose,'program'=>$program];
    }
    private function route(array $rule,string $root,array $preferred): ?array
    {
        $properties=[];foreach($this->courses as$c)if(isset($c['properties']))$properties[$c['courseCode']]=$c['properties'];
        $v=(new RebuildPrerequisiteEvaluator($this->student,$properties,$this->term,$root))->evaluate($rule);
        if(in_array($v['status'],['satisfied','conditional'],true))return [];
        $type=$rule['type'];if($type==='course'){$key=self::key($rule);return isset($this->courses[$key])?[$key]:null;}
        if(in_array($type,['and','or'],true)){$paths=[];foreach($rule['rules']as$r){$path=$this->route($r,$root,$preferred);if($path===null){if($type==='and')return null;continue;}$paths[]=$path;}if(!$paths)return null;if($type==='and')return array_values(array_unique(array_merge(...$paths)));usort($paths,static fn($a,$b)=>[count(array_diff($a,$preferred)),count($a),implode(',',$a)]<=>[count(array_diff($b,$preferred)),count($b),implode(',',$b)]);return $paths[0];}
        if(isset($rule['rule']))return $this->route($rule['rule'],$root,$preferred);
        if(in_array($type,['proficiency','completed-writing-proficiency','completed-or-concurrent-proficiency'],true))return match($rule['key']??'EMS'){'ECI','CompositionI'=>['EL1000'],'ECII','CompositionII'=>['EL2216'],'EMS','writing'=>['EL1000','EL2216'],default=>null};
        return null;
    }
    private function prepare(string $root,array $preferred,string $program,array $seen=[]): void
    {
        if(isset($seen[$root])||count($seen)>12)return;$seen[$root]=true;
        foreach($this->route($this->courses[$root]['rule']??['type'=>'review-required'],$root,$preferred)??[]as$key){$this->propose($key,'prerequisite-preparation',$program);$this->prepare($key,$preferred,$program,$seen);}
    }
    private function bound(array $goals,array $assigned): float
    {
        $values=[];foreach($goals as$g){$options=[];$applied=$assigned[$g['id']]??[];$count=0;foreach($g['units']as$unit){if(!array_diff($unit,$applied))$count++;else$options[]=$this->credits(array_diff($unit,array_keys($this->held)));}$values[$g['id']]=max(0,$g['credits']-$this->credits($applied),max(0,$g['count']-$count)*max($options?:[0]));}
        $subtree=function(array $g)use(&$subtree,$goals,$values):float{$children=0;foreach($goals as$c)if($c['parent']===$g['id'])$children+=$subtree($c);return max($values[$g['id']],$children);};$sum=0;$ids=array_column($goals,'id');foreach($goals as$g)if(!in_array($g['parent'],$ids,true))$sum+=$subtree($g);return $sum;
    }
    public function choices(): array
    {
        if($this->result!==null)return $this->result;
        $attempts=array_values(array_filter($this->student['attempts'],fn($a)=>$a['termOrder']<=$this->term));
        foreach((new Transcript($attempts))->latest()as$a)if(Transcript::meets($a,null)===true&&isset($this->courses[self::key($a)]))$this->held[self::key($a)]=$a;
        foreach($attempts as$a)if($a['status']!=='completed'&&isset($this->courses[self::key($a)]))$this->held[self::key($a)]=$a;
        $openAll=[];$assignedAll=[];$required=[];$majorCodes=[];
        foreach($this->programs as$p){foreach($p['groups']as$i=>$node)$this->compile($node,$p,$p['selectedConcentration']??null,$p['program'].'/'.$i);$goals=$this->goals[$p['program']]??[];[$open,$assigned]=$this->reservations($goals);$openAll=array_merge($openAll,$open);$assignedAll+=$assigned;
            foreach($goals as$g)if($g['fixed'])foreach($g['units']as$unit)$required=array_merge($required,$unit);
            if($p['kind']==='major')foreach($assigned as$keys)$majorCodes=array_merge($majorCodes,$keys);
            foreach($open as$g)foreach($g['units']as$unit)foreach($unit as$key){$capped=false;foreach($g['subjectCaps']as$subject=>$max){$count=count(array_filter($assigned[$g['id']]??[],static fn($k)=>str_starts_with($k,$subject)));if(str_starts_with($key,$subject)&&$count>=$max)$capped=true;}if($capped)continue;if(isset($p['policies']['maximumVACourses'])&&str_starts_with($key,'VA')){$va=[];foreach($assigned as$keys)foreach($keys as$k)if(str_starts_with($k,'VA'))$va[$k]=true;if(count($va)>=$p['policies']['maximumVACourses'])continue;}$this->propose($key,$p['kind'].'-requirement',$p['program']);if($g['fixed'])$this->prepare($key,$required,$p['program']);}
            foreach($open as$g){if($g['fixed'])continue;$units=$g['units'];usort($units,fn($a,$b)=>[count(array_diff($a,$required)),$this->credits($a),implode(',',$a)]<=>[count(array_diff($b,$required)),$this->credits($b),implode(',',$b)]);foreach($units[0]??[]as$key)$this->prepare($key,$required,$p['program']);}
            if($p['kind']==='minor'&&isset($p['policies']['minimumCreditsOutsideMajor'])){$minorKeys=[];foreach($goals as$g)foreach($g['units']as$unit)$minorKeys=array_merge($minorKeys,$unit);$outside=array_diff(array_intersect(array_keys($this->held),$minorKeys),$majorCodes,$required);if($this->credits($outside)<$p['policies']['minimumCreditsOutsideMajor'])foreach($goals as$g)if(!$g['fixed'])foreach($g['units']as$unit)if(!array_intersect($unit,array_merge($majorCodes,$required)))foreach($unit as$key)$this->propose($key,'minor-outside-major',$p['program']);}
        }
        $covered=[];$geKeys=[];foreach($this->held as$key=>$a)if(!empty($this->ge[$a['courseCode']])&&!str_contains($a['attributeReviewStatus']??'','identity-or-credit-difference')){$covered=array_merge($covered,$this->ge[$a['courseCode']]);$geKeys[]=$key;}$domains=[];foreach($this->ge as$codes)$domains=array_merge($domains,$codes);$missing=array_diff(array_unique($domains),$covered);
        foreach($this->ge as$key=>$mapped)if(array_intersect($mapped,$missing)||$this->credits($geKeys)<$this->minimumGECredits){if(str_contains($this->courses[$key]['attributeReviewStatus']??'','identity-or-credit-difference'))$this->reviewCourses[$key]=true;else $this->propose($key,'general-education');}
        foreach(['EL1000','EL2216']as$key)if(!isset($this->held[$key]))$this->propose($key,'college-writing');
        $heldCredits=$this->credits(array_keys($this->held));$writing=0;foreach(['EL1000','EL2216']as$key)if(!isset($this->held[$key]))$writing+=(float)($this->courses[$key]['credits']??0);
        $requiredBound=$this->bound($openAll,$assignedAll)+$writing+max(4*count($missing),$this->minimumGECredits-$this->credits($geKeys));$minimum=0;
        foreach($this->programs as$p)if($p['kind']==='major'){$degree=$p['degreeRequirements'];$minimum=max($minimum,$degree['minimumTotalCredits']);if($heldCredits>=57)foreach(['liberalArts'=>'minimumLiberalArtsCredits','upperDivision'=>'minimumUpperDivisionCredits']as$flag=>$floor){$have=$this->credits(array_keys(array_filter($this->held,fn($a)=>($a[$flag]??null)===true)));if($have<$degree[$floor])foreach($this->courses as$key=>$c)if(($c[$flag]??null)===true)$this->propose($key,'degree-distribution',$p['program']);elseif(($c[$flag]??null)===null&&!isset($this->held[$key]))$this->reviewCourses[$key]=true;}}
        $gap=$this->unknown?0.0:max(0.0,$minimum-$heldCredits-$requiredBound);
        if($gap>0)foreach($this->courses as$key=>$c)if($c['catalogVersion']===$this->edition&&$c['credits']<=max(4,$gap)&&(($c['level']??9999)<3000||$heldCredits>=57))$this->propose($key,'degree-elective');
        return $this->result=['courses'=>$this->choices,'reviewCourses'=>$this->reviewCourses,'evidenceReviewRequired'=>(bool)array_filter($this->held,static fn($a)=>!isset($a['liberalArts'],$a['upperDivision'])),'unreviewedNodes'=>array_values(array_unique($this->unknown)),'reservedCredits'=>$heldCredits,'outstandingRequiredCreditBound'=>$requiredBound,'electiveCreditBudget'=>$gap];
    }
}
