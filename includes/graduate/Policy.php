<?php
declare(strict_types=1);
namespace Northbridge\Graduate;

/** Pure calculations; a missing policy is never replaced by undergraduate rules. */
final class Policy
{
    public static function validate(array $policy): void
    {
        if (!in_array($policy['degreeLevel'] ?? null, ['Masters','PhD'], true)
            || !in_array($policy['repeatGpa'] ?? null, ['latest','highest','all'], true)
            || !in_array($policy['repeatCredit'] ?? null, ['latest','highest'], true)
            || !is_bool($policy['transferInGpa'] ?? null)
            || !is_numeric($policy['minimumGpa'] ?? null)
            || !is_numeric($policy['minimumCoursePoints'] ?? null)
            || !is_array($policy['grades'] ?? null) || !$policy['grades']) {
            throw new \DomainException('Graduate grading and repeat policy requires review.');
        }
        foreach (['minimumGpa','minimumCoursePoints'] as $key) {
            if (!is_finite((float)$policy[$key]) || (float)$policy[$key] < 0 || (float)$policy[$key] > 4) throw new \DomainException('Invalid graduate GPA threshold.');
        }
        foreach ($policy['grades'] as $rule) {
            if (!array_key_exists('points', $rule) || ($rule['points'] !== null && (!is_numeric($rule['points']) || !is_finite((float)$rule['points']) || $rule['points'] < 0 || $rule['points'] > 4))
                || !is_bool($rule['earned'] ?? null) || !is_bool($rule['attempted'] ?? null)) {
                throw new \DomainException('Incomplete graduate grade scale.');
            }
        }
        $repeatable=self::courseCreditRules($policy['repeatableCourses']??[]);
        foreach($repeatable as$rule)if(!$rule['repeatable'])throw new \DomainException('Repeatable graduate course policy requires an exact repeatable rule.');
    }
    /** Exact version-bound rules only. No code pattern or research title implies repeatability. */
    public static function courseCreditRules(mixed $rules):array
    {
        if(!is_array($rules))throw new \DomainException('Graduate course credit rules require review.');
        foreach($rules as$key=>$r){
            if(!is_string($key)||trim($key)===''||!is_array($r)||!is_bool($r['repeatable']??null)||!is_int($r['maximumOccurrences']??null)||$r['maximumOccurrences']<1)throw new \DomainException('Exact graduate course credit rule required.');
            foreach(['minimum','maximum','default','maximumProgramCredits']as$field)self::creditUnits($r[$field]??null);
            if($r['minimum']>$r['default']||$r['default']>$r['maximum']||(!$r['repeatable']&&$r['maximumOccurrences']!==1))throw new \DomainException('Contradictory graduate course credit rule.');
        }
        return$rules;
    }
    public static function creditUnits(mixed $credits): int
    {
        if (!is_numeric($credits) || !is_finite((float)$credits) || $credits < 0) throw new \DomainException('Unsupported credit precision.');
        $units=(float)$credits*100;
        // Strictly below the integer bound: PHP rounds PHP_INT_MAX to an out-of-range float.
        if (!is_finite($units) || $units >= PHP_INT_MAX || abs($units-round($units)) > 0.00001) throw new \DomainException('Unsupported credit precision.');
        return (int)round($units);
    }
    public static function totals(array $attempts, array $policy): array
    {
        self::validate($policy); $groups=[]; $attempted=0; $unresolved=[];
        $repeatable=$policy['repeatableCourses']??[];$occurrences=[];$seenOccurrences=[];
        foreach ($attempts as $a) {
            if (($a['status'] ?? null) !== 'completed') continue;
            if (!is_string($a['courseKey'] ?? null) || !is_numeric($a['order'] ?? null) || !is_bool($a['resident'] ?? null)) throw new \DomainException('Invalid graduate attempt.');
            $units=self::creditUnits($a['credits'] ?? null); $rule=$policy['grades'][$a['grade'] ?? ''] ?? null;
            if(isset($repeatable[$a['courseKey']])){
                $r=$repeatable[$a['courseKey']];
                if(!is_string($a['attemptId']??null)||trim($a['attemptId'])===''||!is_int($a['semesterId']??null)||$a['semesterId']<1
                    ||isset($seenOccurrences['attempt:'.$a['attemptId']])||isset($seenOccurrences[$a['courseKey'].':'.$a['semesterId']])
                    ||$units<self::creditUnits($r['minimum'])||$units>self::creditUnits($r['maximum']))throw new \DomainException('Ambiguous, duplicate or out-of-range graduate research occurrence.');
                $seenOccurrences['attempt:'.$a['attemptId']]=true;$seenOccurrences[$a['courseKey'].':'.$a['semesterId']]=true;
                $occurrences[$a['courseKey']]=($occurrences[$a['courseKey']]??0)+1;
                if($occurrences[$a['courseKey']]>$r['maximumOccurrences'])throw new \DomainException('Graduate repeatable course occurrence limit exceeded.');
            }
            if ($rule === null) { $unresolved[]=$a['courseKey']; continue; }
            $a['units']=$units;$a['appliedUnits']=min($units,self::creditUnits($a['appliedCredits']??$a['credits'])); $a['rule']=$rule; $groups[$a['courseKey']][]=$a;
            if ($rule['attempted']) $attempted += $units;
        }
        $earned=0; $resident=0; $quality=0.0; $gpaUnits=0; $completed=[];$completedOccurrences=[];
        foreach ($groups as $key=>$rows) {
            usort($rows, static fn($a,$b)=>[$a['order'], $a['grade']] <=> [$b['order'], $b['grade']]);
            if (count(array_unique(array_column($rows,'order'))) !== count($rows)) throw new \DomainException('Ambiguous repeat attempt order.');
            if(isset($repeatable[$key])){
                $remaining=self::creditUnits($repeatable[$key]['maximumProgramCredits']);
                foreach($rows as$a){
                    if($a['rule']['earned']){
                        $earned+=$a['units'];if($a['resident'])$resident+=$a['units'];
                        $a['appliedUnits']=min($a['appliedUnits'],$remaining);$remaining-=$a['appliedUnits'];
                        $completedOccurrences[$key][]=$a;$completed[$key]=$a;
                    }
                    if($a['rule']['points']!==null&&($a['resident']||$policy['transferInGpa'])){$gpaUnits+=$a['units'];$quality+=(float)$a['rule']['points']*$a['units'];}
                }
                continue;
            }
            $best=$rows; usort($best, static fn($a,$b)=>[(float)($a['rule']['points'] ?? -1),$a['order']] <=> [(float)($b['rule']['points'] ?? -1),$b['order']]);
            $credit=$policy['repeatCredit']==='latest' ? end($rows) : end($best);
            if ($credit['rule']['earned']) { $earned+=$credit['units']; if ($credit['resident']) $resident+=$credit['units']; $completed[$key]=$credit; }
            $gpa=$policy['repeatGpa']==='all' ? $rows : [$policy['repeatGpa']==='latest' ? end($rows) : end($best)];
            foreach ($gpa as $a) if ($a['rule']['points'] !== null && ($a['resident'] || $policy['transferInGpa'])) { $gpaUnits+=$a['units']; $quality+=(float)$a['rule']['points']*$a['units']; }
        }
        return ['attemptedCredits'=>$attempted/100,'earnedCredits'=>$earned/100,'residentCredits'=>$resident/100,
            'gpaCredits'=>$gpaUnits/100,'gpa'=>$gpaUnits ? $quality/$gpaUnits : null,'completed'=>$completed,'completedOccurrences'=>$completedOccurrences,'unresolvedCourses'=>array_values(array_unique($unresolved))];
    }
}
