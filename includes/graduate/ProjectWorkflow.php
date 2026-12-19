<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/Evidence.php';
require_once __DIR__.'/Identity.php';

/** Proposed project contract projection; no operational authorizations or database writes. */
final class ProjectWorkflow
{
    public const STAGES=['supervisor-assigned','department-approved','proposal-submitted','proposal-recommended','proposal-approved','progress-recommended','progress-approved','completion-recommended','completion-approved'];
    public static function review(): array
    {
        return ['status'=>'review-required','projectStages'=>self::STAGES,'academicActivationAllowed'=>false,'recordsChanged'=>0,
            'message'=>'Exact program/course versions, qualified supervisor, department authority, student proposal and separate Faculty recommendation/Admin approval evidence are required. No project is approved by this view.'];
    }
    /** Explicit isolated inputs test the contract, never a real approval or grade. */
    public static function simulate(array $context,array $evidence,\DateTimeImmutable $now): array
    {
        if (($context['mode']??null)!=='isolated-synthetic-contract' || !str_starts_with($context['programKey']??'','SYN128:')
            || !is_int($context['studentId']??null)||!is_int($context['assignmentId']??null)
            || !in_array($context['project']??null,['CS6901','CS6902'],true)
            || !preg_match('/^[a-f0-9]{64}$/D',$context['versionHash']??'')) throw new \DomainException('Exact isolated project context required.');
        $hash=Identity::hash($context);$checks=[];$blocked=false;$usedReceipts=[];$priorReceipt=null;
        $supervisor=$context['supervisor']??[];
        $eligible=($supervisor['type']??null)==='Full-Time' && ($supervisor['department']??null)===1
            && ($supervisor['appointmentReviewed']??null)===true && ($supervisor['researchEligibilityReviewed']??null)===true
            && is_int($supervisor['id']??null) && !empty($context['programGraphReviewed']);
        if($context['project']==='CS6902')$eligible=$eligible&&($context['projectICompleted']??null)===true
            &&is_numeric($context['projectIGradePoints']??null)&&(float)$context['projectIGradePoints']>=2.0
            &&($context['projectIMilestone']??null)==='approved';
        $checks['eligibility']=$eligible?'satisfied':'review-required';$blocked=!$eligible;
        foreach(self::STAGES as$stage){
            $matches=[];
            foreach($evidence as$e){
                if(($e['stage']??null)!==$stage)continue;
                $role=$stage==='proposal-submitted'?'Student':(str_ends_with($stage,'recommended')?'Faculty':'Admin');
                $actor=$role==='Student'?$context['studentId']:($role==='Faculty'?($supervisor['id']??null):($context['adminId']??null));
                if(($e['scopeHash']??null)!==$hash||($e['courseKey']??null)!==($context['courseKey']??null)
                    ||($e['assignmentId']??null)!==$context['assignmentId']||($e['studentId']??null)!==$context['studentId']
                    ||($e['versionHash']??null)!==$context['versionHash']||($e['revoked']??null)!==false
                    ||($e['actorRole']??null)!==$role||($e['actorId']??null)!==$actor
                    ||($e['eventType']??null)!==($stage==='proposal-submitted'?'submission-receipt':'milestone-approval')
                    ||($role==='Admin'&&($e['securityLevel']??null)!=='Write')
                    ||!preg_match('/^[a-f0-9]{64}$/D',$e['artifactHash']??'')
                    ||!Evidence::approved(['approval_Status'=>'approved'],$e,$context['programKey'],$now))continue;
                $matches[]=$e;
            }
            $valid=count($matches)===1&&!$blocked;
            if($valid&&(!array_key_exists('previousReceiptHash',$matches[0])
                ||$matches[0]['previousReceiptHash']!==($priorReceipt===null?null:Identity::hash($priorReceipt))
                ||isset($usedReceipts[$matches[0]['approvalId']])))$valid=false;
            if($valid&&in_array($stage,['proposal-approved','progress-approved','completion-approved'],true)
                &&$matches[0]['artifactHash']!==$priorReceipt['artifactHash'])$valid=false;
            if($valid&&isset($priorAt)&&strtotime($matches[0]['approvedAt'])<$priorAt)$valid=false;
            if($valid){$priorAt=strtotime($matches[0]['approvedAt']);$usedReceipts[$matches[0]['approvalId']]=true;$priorReceipt=$matches[0];}
            $checks[$stage]=$valid?'satisfied':'review-required';if(!$valid)$blocked=true;
        }
        return ['status'=>$blocked?'review-required':'synthetic-contract-complete','simulationOnly'=>true,'checks'=>$checks,
            'projectEvidenceComplete'=>!$blocked,'earnedCreditsGranted'=>0,'gpaChanged'=>false,'gradingAllowed'=>false,
            'registrarCompletion'=>($context['registrarCompleted']??false)===true?'synthetic-reviewed':'review-required',
            'graduationReady'=>false,'operationalPermission'=>false,'recordsChanged'=>0];
    }
}
