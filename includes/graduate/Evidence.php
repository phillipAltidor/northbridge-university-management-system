<?php
declare(strict_types=1);
namespace Northbridge\Graduate;

/** Evidence is scoped to immutable program/assignment versions, never inferred from titles. */
final class Evidence
{
    public static function approved(array $row, array $e, string $program, ?\DateTimeImmutable $asOf=null): bool
    {
        return ($row['approval_Status']??null)==='approved' && ($e['programKey']??null)===$program
            && is_string($e['approvalId']??null) && trim($e['approvalId'])!==''
            && is_string($e['approvedBy']??null) && trim($e['approvedBy'])!==''
            && is_string($e['approvedAt']??null) && strtotime($e['approvedAt'])!==false && strtotime($e['approvedAt'])<=($asOf?->getTimestamp()??time());
    }
    public static function equivalency(array $rows,array $courses,array $history,string $program,int $term): ?array
    {
        $matches=[];
        foreach($rows as$r){$e=json_decode($r['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);$target=$courses[$r['target_Course_Key']]??null;
            if(!$target || $r['source_Course_ID']!==$history['course_ID'] || $term<(int)$r['first_Term'] || $term>(int)$r['last_Term']
                || !self::approved($r,$e,$program) || ($e['sourceCourseId']??null)!==$history['course_ID']
                || ($e['targetCourseKey']??null)!==$r['target_Course_Key'] || !isset($e['originalCredits'])
                || Policy::creditUnits($e['originalCredits'])!==Policy::creditUnits($history['original_Credits']))continue;
            $matches[]=['course'=>$target,'appliedCredits'=>min((float)$history['original_Credits'],(float)$target['credits'],(float)$r['applied_Credit_Limit'])];
        }
        return count($matches)===1?$matches[0]:null;
    }
    public static function digest(array $audit,array $context): string
    {
        $data=[$audit,$context['program'],$context['policy'],$context['assignment']['assignment_ID'],$context['attempts'],$context['milestones']];
        $sort=function(&$v)use(&$sort){if(!is_array($v))return;foreach($v as&$x)$sort($x);unset($x);if(!array_is_list($v))ksort($v);};$sort($data);
        return hash('sha256',json_encode($data,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION));
    }
    public static function clearance(array $audit,array $context,array $rows): array
    {
        $review=[];$required=$context['requirements']['clearances']??null;$digest=self::digest($audit,$context);
        if(!is_array($required)||!$required || !in_array('graduation',$required,true))$review[]='Formal clearance policy requires review.';
        else foreach($required as$type){$valid=false;foreach($rows as$r){$e=json_decode($r['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);
            if($r['clearance_Type']===$type && self::approved($r,$e,$context['program']['program_Key']) && ($e['auditDigest']??null)===$digest){$valid=true;break;}}
            if(!$valid)$review[]='Reviewed '.$type.' approval is required for the current academic audit.';
        }
        if(!($audit['academicRequirementsComplete']??false))$review[]='Academic requirements and evidence are not complete.';
        return ['formalClearance'=>$review?'review-required':'approved','graduationReady'=>!$review,'clearanceReviewReasons'=>$review,'auditDigest'=>$digest];
    }
}
