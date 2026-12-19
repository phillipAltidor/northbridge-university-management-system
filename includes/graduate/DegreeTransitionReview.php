<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/CurriculumPlan.php';

/** Diagnostic alternatives only: preserves every attempt and grants zero credit. */
final class DegreeTransitionReview
{
    public static function evaluate(array $plan, array $priorAttempts): array
    {
        if (($plan['designId']??null)!=='cs-phd' || ($plan['degreeLevel']??null)!=='PhD' || ($plan['publicationAuthorized']??null)!==false
            || ($plan['registrationAllowed']??null)!==false) throw new \DomainException('Nonactivating doctoral plan required.');
        $target=[];
        foreach ($plan['courses'] as $course) if ($course['existingPhysicalIdentity']) $target[$course['physicalIdProposal']]=$course;
        $policy=ProjectPolicy::calculation('Masters');$conflicts=[];$seen=[];$unknown=[];$qualifying=0;
        foreach ($priorAttempts as $attempt) {
            $id=$attempt['physicalCourseId']??null;$reference=$attempt['attemptRef']??null;
            if (!is_string($id) || !is_string($reference) || $reference==='' || isset($seen[$reference])
                || !is_string($attempt['definitionHash']??null) || !preg_match('/^[a-f0-9]{64}$/D',$attempt['definitionHash'])
                || !is_int($attempt['term']??null) || !is_int($attempt['order']??null) || !is_numeric($attempt['credits']??null)
                || Policy::creditUnits($attempt['credits'])<1) throw new \DomainException('Distinct exact recorded attempt evidence required.');
            $seen[$reference]=true;
            if (!isset($target[$id])) continue;
            if ($attempt['definitionHash']!==$target[$id]['physicalDefinitionHash']) throw new \DomainException('Historical physical definition needs an exact reviewed version or equivalency.');
            if (($attempt['status']??null)!=='completed' || ($attempt['careerScope']??null)!=='prior-Masters') {
                $unknown[]=$reference;continue;
            }
            $rule=$policy['grades'][$attempt['grade']??'']??null;
            if ($rule===null) {$unknown[]=$reference;continue;}
            if (!$rule['earned']) continue;
            $units=Policy::creditUnits($attempt['credits']);
            if ($units!==Policy::creditUnits($target[$id]['credits'])) {$unknown[]=$reference;continue;}
            $conflicts[$id]=['physicalCourseId'=>$id,'reenrollmentAllowed'=>false,
                'doctoralDefaultMinimumMet'=>false,'transferApproved'=>false,'degreeCreditGranted'=>0,
                'review'=>'Exact prior-award applicability/transfer or an academically distinct approved substitution is required.'];
        }
        // Revisit all final attempts, including a later failure; any prior pass still blocks reenrollment.
        foreach ($conflicts as $id=>&$conflict) {
            $rows=array_values(array_filter($priorAttempts,static fn($a)=>$a['physicalCourseId']===$id
                && ($a['status']??null)==='completed' && ($a['careerScope']??null)==='prior-Masters'));
            if (count(array_unique(array_column($rows,'order')))!==count($rows)) throw new \DomainException('Ambiguous prior-career repeat ordering.');
            usort($rows,static fn($a,$b)=>$a['order']<=>$b['order']);$last=end($rows);
            $points=$policy['grades'][$last['grade']]['points']??null;
            $conflict['doctoralDefaultMinimumMet']=$points!==null && $points>=3.0;
            if ($conflict['doctoralDefaultMinimumMet']) $qualifying+=Policy::creditUnits($target[$id]['credits']);
        }
        unset($conflict);
        // Four-credit grid + proposed54 residence => practical16, without changing G06 cap18.
        $residency=Policy::creditUnits($plan['requirements']['residentCredits']??null);
        if ($residency!==5400) throw new \DomainException('This transition diagnostic requires the exact proposed doctoral residency.');
        $ceiling=min(1800,7200-$residency);$wholeCourseCeiling=intdiv($ceiling,400)*400;
        return ['status'=>'review-required','priorAttemptHash'=>Identity::hash($priorAttempts),
            'conflicts'=>array_values($conflicts),'unknownScopeAttempts'=>$unknown,'qualifyingGradeCandidateCredits'=>$qualifying/100,
            'approvedTransferMaximum'=>18,'proposedResidency'=>54,'conditionalWholeCourseTransferCeiling'=>$wholeCourseCeiling/100,
            'minimumConflictingCreditsNeedingAnotherRoute'=>max(0,count($conflicts)*4-min($qualifying,$wholeCourseCeiling)/100),
            'alternatives'=>[
                'exact-reviewed-advanced-standing'=>'Person/version/grade/age/equivalency/residency approval; at most18 by G06 and ordinarily16 in the proposed four-credit grid. Remaining passed identities need a separate approved route.',
                'distinct-doctoral-coursework'=>'Approve genuinely different advanced doctoral learning outcomes and new physical identities; no mere renaming, repeat bypass or automatic credit from the original Master’s work.',
                'mixed-reviewed-substitutions'=>'Exact person-specific advanced standing plus approved distinct coursework/substitutions; same total72, no duplicate allocations, unchanged historical/career evidence.'
            ],'careerGpaTreatment'=>'Retain all approved career attempts under G03/G04; do not silently drop prior attempts.',
            'degreeGpaTreatment'=>'Exact reviewed program/career scope; approved transfers have no GPA points under G06. No automatic reuse of prior-degree grades.',
            'reviewOnly'=>true,'originalAttemptsChanged'=>false,'recordsChanged'=>0,'creditsGranted'=>0,
            'registrationAllowed'=>false,'graduationReady'=>false];
    }
}
