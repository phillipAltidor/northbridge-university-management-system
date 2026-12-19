<?php
// Included only after the permitted Student-owner or Faculty academic-reader authorization checks.
$recordedProgram=$audit['readiness']['recordedProgram']??null;
$catalogPreview=$audit['readiness']['catalogPreview']??null;
?>
<section class="program-panel" aria-labelledby="graduate-audit-title" data-graduate-audit>
<h2 id="graduate-audit-title"><?=e($audit['program']['program_Name']??($catalogPreview!==null?$recordedProgram['program_Name']:'Graduate Degree Audit'))?></h2>
<?php if ($catalogPreview!==null): ?>
    <?php require __DIR__.'/catalog-preview.php'; ?>
<?php else: ?>
<?php if($audit['syntheticPolicy']??false):?><p role="note">Isolated synthetic policy test. This is not official academic certification.</p><?php endif;?>
<?php if(isset($audit['projection']['evaluatedAt'])):?><p role="note">Academic projection evaluated at <?=e($audit['projection']['evaluatedAt'])?>. <?=e($audit['syntheticPolicy']?'Isolated test clock; not a live academic outcome.':'Reviewed term-completion evidence applies.')?></p><?php endif;?>
<p>Formal graduation clearance: <?=e($audit['formalClearance']??'review-required')?>.</p>
<p role="status"><?=e(match($audit['status']){'completed'=>'Requirements complete under the reviewed policy.','incomplete'=>'Requirements incomplete.',default=>'Advisor review required. Graduate academic evidence is incomplete.'})?></p>
<?php if(!empty($audit['readiness']['programReview'])):$review=$audit['readiness']['programReview'];?><aside role="note" data-program-completion-review><h3><?=e($review['heading'])?></h3><p><?=e($review['message'])?></p></aside><?php endif;?>
<?php if ($recordedProgram!==null): ?>
<p>Academic policies and course applicability require review before this audit can confirm degree progress.</p>
<?php else: ?>
<?php foreach($audit['reviewReasons']??[] as$reason):?><p><?=e($reason)?></p><?php endforeach;?>
<?php endif; ?>
<?php foreach($audit['clearanceReviewReasons']??[] as$reason):?><p><?=e($reason)?></p><?php endforeach;?>
<?php endif; ?>
<?php if ($catalogPreview!==null): ?>
<details>
<summary>Academic review details</summary>
<?php endif; ?>
<?php if (!empty($audit['readiness']['facts'])): $facts=$audit['readiness']['facts']; ?>
<section aria-labelledby="graduate-review-heading">
<h3 id="graduate-review-heading">Academic review checklist</h3>
<dl>
    <dt>Recorded degree level</dt><dd><?= e($facts['Program']) ?></dd>
    <?php if ($recordedProgram!==null): ?>
        <dt>Recorded graduate program</dt>
        <dd><?= e($recordedProgram['program_Name']) ?> (effective <?= e(\Northbridge\Graduate\CourseVersion::termLabel((int)$recordedProgram['effective_Term'])) ?>)</dd>
    <?php endif; ?>
    <?php if ($facts['major_Name']!==($recordedProgram['program_Name']??null)): ?>
        <dt><?= e(!empty($facts['programIdentityReviewed'])?'Reviewed graduate program identity':'Recorded legacy major label (unreviewed)') ?></dt>
        <dd><?= e($facts['major_Name']) ?></dd>
    <?php endif; ?>
    <dt>Recorded department</dt><dd><?= e($facts['dept_Name']) ?></dd>
</dl>
<div class="portal-table-scroll" role="region" aria-label="Graduate academic review status" tabindex="0"><table><thead><tr><th scope="col">Review item</th><th scope="col">Status</th></tr></thead><tbody><?php foreach($audit['readiness']['checks']as$label=>$state):?><tr><th scope="row"><?=e($label)?></th><td><?=e($state)?></td></tr><?php endforeach;?></tbody></table></div></section><?php endif;?>
<?php if ($catalogPreview!==null): ?></details><?php endif; ?>
<?php if($audit['totals']!==null):?><dl>
<?php foreach(['attemptedCredits'=>'Attempted credits','earnedCredits'=>'Earned credits','residentCredits'=>'Resident credits','gpa'=>'Graduate GPA']as$key=>$label):?><dt><?=e($label)?></dt><dd><?=e($audit['totals'][$key]===null?'Not available':number_format((float)$audit['totals'][$key],2))?></dd><?php endforeach;?>
<?php if(isset($audit['projection'])):?><dt>Degree GPA</dt><dd><?=e($audit['degreeGpa']===null?'Requires review':number_format($audit['degreeGpa'],2))?></dd><dt>Standing review</dt><dd><?=e($audit['projection']['standing']['status'])?></dd><?php endif;?>
<dt>Degree-applicable credits</dt><dd><?=e(number_format((float)$audit['degreeApplicableCredits'],2))?></dd></dl><?php endif;?>
<?php if($audit['checks']??[]):?><table><thead><tr><th scope="col">Requirement</th><th scope="col">Status</th></tr></thead><tbody><?php foreach($audit['checks']as$key=>$status):?><tr><th scope="row"><?=e($audit['requirementLabels'][$key]??$key)?></th><td><?=e($status)?></td></tr><?php endforeach;?></tbody></table><?php endif;?>
</section>
