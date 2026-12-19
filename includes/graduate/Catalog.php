<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/CourseVersion.php';
require_once __DIR__.'/Policy.php';
require_once __DIR__.'/CreditRecording.php';

/** Presentation only: no display label authorizes registration or changes source identities. */
final class Catalog
{
    public static function rule(mixed $rule, array $courses, int $depth=0): string
    {
        if (!is_array($rule)||$depth>64) return 'Advisor review required: academic rule is not verified.';
        $fields=match($rule['type']??null){'none'=>['type'],'permission'=>['type','code'],'course'=>['type','courseKey','minimumPoints'],'all','any'=>['type','items'],default=>[]};
        if(!$fields||array_diff(array_keys($rule),$fields))return 'Advisor review required: unsupported academic rule.';
        if(($rule['type']??null)==='course'&&(!is_string($rule['courseKey']??null)||$rule['courseKey']===''||!is_numeric($rule['minimumPoints']??null)||!is_finite((float)$rule['minimumPoints'])||(float)$rule['minimumPoints']<0||(float)$rule['minimumPoints']>4))return 'Advisor review required: incomplete academic rule.';
        if(($rule['type']??null)==='permission'&&(!is_string($rule['code']??null)||trim($rule['code'])===''))return 'Advisor review required: incomplete academic rule.';
        return match ($rule['type'] ?? null) {
            'none' => 'No requirement under the reviewed policy.',
            'permission' => 'Reviewed approval required: '.($rule['code'] ?? 'unspecified approval'),
            'course' => ($courses[$rule['courseKey'] ?? '']['course_Code'] ?? 'Unverified course')
                .(isset($rule['minimumPoints']) ? ' (minimum grade points '.(string)$rule['minimumPoints'].')' : ' (minimum grade requires review)'),
            'all', 'any' => isset($rule['items']) && is_array($rule['items']) && array_is_list($rule['items']) && $rule['items']
                ? '('.implode($rule['type']==='all'?' AND ':' OR ',array_map(fn($r)=>self::rule($r,$courses,$depth+1),$rule['items'])).')'
                : 'Advisor review required: incomplete academic rule.',
            default => 'Advisor review required: unsupported academic rule.',
        };
    }

    public static function label(string $key, array $courses): string
    {
        $course=$courses[$key]??null;
        return $course ? $course['course_Code'].' — '.$course['title'] : 'Course requirement requires review';
    }

    public static function requirement(string $key, array $context): string
    {
        $courses=$context['courses']??[];
        if(str_starts_with($key,'course:'))return self::label(substr($key,7),$courses);
        if(str_starts_with($key,'resident-course:'))return 'Resident course: '.self::label(substr($key,strlen('resident-course:')),$courses);
        if(str_starts_with($key,'elective:')){
            $pool=$context['requirements']['electives'][(int)substr($key,9)]??null;
            return $pool ? 'Elective: choose '.$pool['count'].' from '.implode(', ',array_map(fn($c)=>$courses[$c]['course_Code']??'Unverified course',$pool['courses'])) : 'Elective requirements need review';
        }
        return match($key){'credits'=>'Degree-applicable credits','gpa'=>'Graduate GPA','residency'=>'Resident credits','capstone'=>'Capstone and supervised project evidence','academic-evidence'=>'Academic source and policy evidence',default=>str_starts_with($key,'milestone:')?'Milestone: '.substr($key,10):$key};
    }

    public static function sections(array $rows, array $context, int $term): array
    {
        foreach($rows as&$row){
            if(($row['course_Type']??'Graduate')!=='Graduate')continue;
            $matches=array_values(array_filter($context['courses']??[],fn($c)=>$c['relational_Course_ID']===$row['course_ID'] && CourseVersion::applies($c,$term)));
            if(count($matches)!==1)continue;
            $c=$matches[0];
            try{
                if(Policy::creditUnits($c['credits'])!==Policy::creditUnits($row['physical_Credits']??$row['course_Credits']))continue;
                if(isset($row['credit_Receipt'])){
                    if(($row['credit_Review']??null)!=='recorded-approved'||($row['credit_Receipt']['kind']??null)!=='section'||($row['credit_Receipt']['courseKey']??null)!==$c['course_Key']||Policy::creditUnits($row['credit_Receipt']['credits']??null)!==Policy::creditUnits($row['course_Credits']))continue;
                    CreditRecording::validateAmount($row['course_Credits'],CreditRecording::range($context['requirements']??[],$c['course_Key'],$c));
                }elseif(Policy::creditUnits($c['credits'])!==Policy::creditUnits($row['course_Credits']))continue;
            }catch(\DomainException){continue;}
            $row['display_course_ID']=$c['course_Code'];
            $row['graduatePrerequisites']=self::rule($c['prerequisites_JSON']===null?null:json_decode($c['prerequisites_JSON'],true,512,JSON_THROW_ON_ERROR),$context['courses']);
            $row['graduateCorequisites']=self::rule($c['corequisites_JSON']===null?null:json_decode($c['corequisites_JSON'],true,512,JSON_THROW_ON_ERROR),$context['courses']);
        }unset($row);
        return $rows;
    }
}
