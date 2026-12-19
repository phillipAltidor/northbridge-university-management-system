<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/Policy.php';

final class Audit
{
    /** Each course may satisfy at most one allocation; academic evidence remains separate. */
    public static function evaluate(array $requirements, array $attempts, ?array $policy, array $milestones=[], bool $reviewed=false): array
    {
        $review=[]; $checks=[]; $allocated=[]; $applicable=0; $resident=0;$allocatedOccurrences=[];
        $creditRules=Policy::courseCreditRules($requirements['courseCreditRules']??[]);
        $known=$requirements['required']??[];foreach($requirements['electives']??[]as$pool)$known=array_merge($known,$pool['courses']??[]);
        $research=$requirements['researchRequirements']??[];$researchKeys=[];
        if(!is_array($research)||!array_is_list($research))throw new \DomainException('Graduate research requirements need review.');
        $researchIds=[];
        foreach($research as$group){
            if(!is_string($group['id']??null)||trim($group['id'])===''||isset($researchIds[$group['id']])||!is_array($group['courses']??null)||!array_is_list($group['courses'])||!$group['courses']||!is_int($group['minimumOccurrences']??null)||$group['minimumOccurrences']<1)throw new \DomainException('Invalid graduate research requirement.');
            $researchIds[$group['id']]=true;
            foreach(['minimumCredits','maximumCredits']as$field)Policy::creditUnits($group[$field]??null);
            if($group['minimumCredits']>$group['maximumCredits'])throw new \DomainException('Contradictory graduate research credit requirement.');
            foreach($group['courses']as$key){
                if(!is_string($key)||trim($key)===''||isset($researchKeys[$key])||in_array($key,$known,true)||!isset($creditRules[$key]))throw new \DomainException('Research must reserve distinct exact course/version identities and credit rules.');
                $researchKeys[$key]=true;
            }
        }
        $known=array_merge($known,array_keys($researchKeys));
        $minimums=$requirements['courseMinimumPoints']??[];
        if(!is_array($minimums))throw new \DomainException('Graduate exact-course grade minimums require review.');
        foreach($minimums as$key=>$minimum)if(!is_string($key)||(!in_array($key,$known,true)&&!isset($creditRules[$key]))||!is_numeric($minimum)||!is_finite((float)$minimum)||$minimum<0||$minimum>4)throw new \DomainException('Graduate exact-course grade minimum requires review.');
        if($policy!==null){
            $derived=array_filter($creditRules,static fn($r)=>$r['repeatable']);
            foreach($derived as$key=>$rule)if(isset($policy['repeatableCourses'][$key])&&$policy['repeatableCourses'][$key]!==$rule)throw new \DomainException('Programme and policy research credit rules differ.');
            $policy['repeatableCourses']=array_replace($policy['repeatableCourses']??[],$derived);
            foreach($attempts as$a)if(($a['status']??null)==='completed'&&isset($creditRules[$a['courseKey']??''])){
                $u=Policy::creditUnits($a['credits']??null);$rule=$creditRules[$a['courseKey']];
                if($u<Policy::creditUnits($rule['minimum'])||$u>Policy::creditUnits($rule['maximum']))throw new \DomainException('Recorded course credits differ from exact approved range.');
            }
        }
        if ($policy === null) { $totals=null; $review[]='Graduate grading and completion policy is unverified.'; }
        else { $totals=Policy::totals($attempts,$policy); if ($totals['unresolvedCourses']) $review[]='Unrecognized grades need advisor review.'; }
        $eligible=[];
        foreach ($totals['completed'] ?? [] as $key=>$a) {
            if ($a['rule']['points'] === null || (float)$a['rule']['points'] >= (float)($minimums[$key]??$policy['minimumCoursePoints'])) $eligible[$key]=$a;
        }
        foreach ($requirements['required'] ?? [] as $key) {
            if (isset($allocated[$key])) throw new \DomainException('Duplicate required course allocation.');
            $checks['course:'.$key]=isset($eligible[$key]) ? 'completed' : ($policy ? 'incomplete':'review-required');
            if (isset($eligible[$key])) { $allocated[$key]=$eligible[$key]; }
        }
        $pools=$requirements['electives']??[];
        $slots=[];
        if (!is_array($requirements['residentOnlyCourseKeys']??[])) throw new \DomainException('Resident-only requirements need exact distinct program course identities.');
        foreach ($pools as $i=>$pool) {
            if (!is_int($pool['count'] ?? null) || $pool['count'] < 1 || !is_array($pool['courses'] ?? null)
                || !array_is_list($pool['courses']) || count(array_filter($pool['courses'],static fn($k)=>is_string($k)&&trim($k)!==''))!==count($pool['courses'])
                || count(array_unique($pool['courses']))!==count($pool['courses']) || $pool['count']>count($pool['courses'])) throw new \DomainException('Invalid graduate elective definition.');
            $candidates=array_values(array_filter($pool['courses'],static fn($key)=>isset($eligible[$key]) && !isset($allocated[$key])
                && (!in_array($key,$requirements['residentOnlyCourseKeys']??[],true) || $eligible[$key]['resident'])));
            for ($j=0;$j<$pool['count'];$j++) $slots[]=['pool'=>$i,'candidates'=>$candidates];
        }
        // Reassign an earlier elective when needed to satisfy overlapping pools.
        // Required courses remain reserved; each physical/version key can own one slot only.
        $owners=[];$matched=[];
        $assign=function(int $slot,array &$seen)use(&$assign,&$owners,&$matched,$slots):bool {
            foreach ($slots[$slot]['candidates'] as $key) {
                if (isset($seen[$key])) continue;
                $seen[$key]=true;
                if (!isset($owners[$key]) || $assign($owners[$key],$seen)) {
                    $owners[$key]=$slot;$matched[$slot]=$key;return true;
                }
            }
            return false;
        };
        foreach (array_keys($slots) as $slot) { $seen=[];$assign($slot,$seen); }
        foreach ($pools as $i=>$pool) {
            $selected=[];
            foreach ($matched as $slot=>$key) if ($slots[$slot]['pool']===$i) $selected[$key]=true;
            foreach ($pool['courses'] as $key) if (isset($selected[$key])) $allocated[$key]=$eligible[$key];
            $checks['elective:'.$i]=count($selected)===$pool['count'] ? 'completed' : ($policy ? 'incomplete':'review-required');
        }
        foreach ($allocated as $a) { $applicable+=$a['appliedUnits']; if ($a['resident']) $resident+=$a['appliedUnits']; }
        foreach($research as$group){
            $rows=[];
            foreach($group['courses']as$key){
                $candidates=$totals['completedOccurrences'][$key]??(isset($eligible[$key])?[$eligible[$key]]:[]);
                $courseRemaining=Policy::creditUnits($creditRules[$key]['maximumProgramCredits']);
                foreach($candidates as$a)if(($a['rule']['points']===null||(float)$a['rule']['points']>=(float)($minimums[$key]??$policy['minimumCoursePoints']))&&(!in_array($key,$requirements['residentOnlyCourseKeys']??[],true)||$a['resident'])){
                    // An inapplicable grade/nonresident occurrence cannot consume the
                    // degree cap before a later eligible resident occurrence.
                    $a['appliedUnits']=min($a['units'],Policy::creditUnits($a['appliedCredits']??$a['credits']),$courseRemaining);
                    $courseRemaining-=$a['appliedUnits'];$rows[]=$a;
                }
            }
            usort($rows,static fn($a,$b)=>[$a['order'],$a['courseKey']]<=>[$b['order'],$b['courseKey']]);
            $remaining=Policy::creditUnits($group['maximumCredits']);$units=0;
            foreach($rows as$a){$u=min($a['appliedUnits'],$remaining);$remaining-=$u;$units+=$u;$applicable+=$u;if($a['resident'])$resident+=$u;$allocatedOccurrences[$a['courseKey']][]=$a+['allocatedUnits'=>$u];$allocated[$a['courseKey']]=$a;}
            $checks['research:'.$group['id']]=$policy?(count($rows)>=$group['minimumOccurrences']&&$units>=Policy::creditUnits($group['minimumCredits'])?'completed':'incomplete'):'review-required';
        }
        $requiredUnits=Policy::creditUnits($requirements['credits'] ?? null);
        $checks['credits']=$policy ? ($applicable >= $requiredUnits ? 'completed':'incomplete'):'review-required';
        $gpa=$totals['gpa'] ?? null;
        $checks['gpa']=$policy ? ($gpa!==null && $gpa >= $policy['minimumGpa'] ? 'completed':'incomplete'):'review-required';
        if (array_key_exists('residentCredits',$requirements)) $checks['residency']=$policy ? ($resident >= Policy::creditUnits($requirements['residentCredits'])?'completed':'incomplete'):'review-required';
        if (array_key_exists('residentOnlyCourseKeys',$requirements)) {
            $residentOnly=$requirements['residentOnlyCourseKeys'];
            if (!is_array($residentOnly)||!array_is_list($residentOnly)
                || count(array_filter($residentOnly,static fn($key)=>is_string($key)&&trim($key)!==''))!==count($residentOnly)
                || count(array_unique($residentOnly))!==count($residentOnly)||array_diff($residentOnly,$known)) throw new \DomainException('Resident-only requirements need exact distinct program course identities.');
            foreach($residentOnly as$key) {
                if(!in_array($key,$requirements['required']??[],true)&&!isset($allocated[$key]))continue;
                $checks['resident-course:'.$key]=$policy
                    ? (isset($allocated[$key])&&$allocated[$key]['resident']?'completed':'incomplete'):'review-required';
            }
        }
        if (isset($requirements['capstone'])) {
            $cap=$requirements['capstone'];$courseComplete=isset($allocated[$cap['courseKey'] ?? '']);
            $evidence=$cap['evidence'] ?? null;
            $checks['capstone']=!$courseComplete ? ($policy?'incomplete':'review-required')
                : ($evidence===null?'review-required':($evidence==='course-only'||($milestones[$evidence]??null)==='approved'?'completed':'review-required'));
        }
        foreach ($requirements['milestones'] ?? [] as $code) {$m=$milestones[$code]??null;$checks['milestone:'.$code]=$m==='approved'||(is_array($m)&&($m['status']??null)==='approved') ? 'completed':'review-required';}
        // Rich constraints are checked against the actual distinct elective allocation,
        // never against unallocated transcript rows or an unscoped "approved" label.
        $constraints=$requirements['constraints']??[];
        if(!is_array($constraints)||!array_is_list($constraints))throw new \DomainException('Graduate requirement constraints need review.');
        $constraintIds=[];
        foreach($constraints as$constraint){
            $id=$constraint['id']??null;
            if(!is_string($id)||trim($id)===''||isset($constraintIds[$id]))throw new \DomainException('Exact distinct graduate constraint identity required.');
            $constraintIds[$id]=true;$state='review-required';
            $selection=($constraint['allocationRole']??null)==='elective'?array_keys($owners):null;
            if($selection!==null&&($constraint['type']??null)==='category-count'){
                $attribute=$constraint['attribute']??null;$min=$constraint['minimumDistinct']??null;$max=$constraint['maximumPerCategory']??null;
                if(!is_string($attribute)||trim($attribute)===''||!is_int($min)||$min<1||!is_int($max)||$max<1)throw new \DomainException('Graduate category constraint requires exact limits.');
                $categories=[];$missing=false;
                foreach($selection as$key){$category=$requirements['courseAttributes'][$key][$attribute]??null;if(!is_string($category)||trim($category)===''){$missing=true;continue;}$categories[$category]=($categories[$category]??0)+1;}
                if(!$missing)$state=count($categories)>=$min&&(!$categories||max($categories)<=$max)?'completed':'incomplete';
            }elseif($selection!==null&&($constraint['type']??null)==='reviewed-course-selection'){
                $min=$constraint['minimumCourses']??null;$evidence=$constraint['evidence']??null;
                if(!is_int($min)||$min<1||!is_string($evidence)||trim($evidence)==='')throw new \DomainException('Graduate thematic constraint requires exact evidence.');
                $proof=$milestones[$evidence]??null;$keys=is_array($proof)?($proof['courseKeys']??null):null;
                if(is_array($proof)&&($proof['status']??null)==='approved'&&is_array($keys)&&array_is_list($keys)&&count($keys)===count(array_unique($keys))&&count(array_filter($keys,static fn($key)=>is_string($key)&&trim($key)!==''))===count($keys)&&!array_diff($keys,$selection))$state=count($keys)>=$min?'completed':'incomplete';
            }
            if($state==='review-required')$review[]='Requirement constraint '.$id.' needs exact reviewed allocation evidence.';
            $checks['constraint:'.$id]=$policy?$state:'review-required';
        }
        if (!$reviewed) $review[]='Catalog edition, program and source approvals require review.';
        if ($review) $checks['academic-evidence']='review-required';
        $ready=$reviewed && $policy!==null && !$review && !array_diff(array_values($checks),['completed']);
        return ['status'=>$ready?'completed':(in_array('review-required',$checks,true)?'review-required':'incomplete'),
            'academicRequirementsComplete'=>$ready,'graduationReady'=>false,'formalClearance'=>'review-required','checks'=>$checks,'reviewReasons'=>$review,'totals'=>$totals,
            'degreeApplicableCredits'=>$applicable/100,'degreeResidentCredits'=>$resident/100,'allocatedCourses'=>array_keys($allocated),'allocatedOccurrences'=>$allocatedOccurrences];
    }
}
