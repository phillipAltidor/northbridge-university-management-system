<?php
declare(strict_types=1);
require_once __DIR__.'/../layout.php';
require_role([$planRole]);
require_once __DIR__.'/CurriculumPlan.php';
require_once __DIR__.'/CourseVersion.php';
require_once __DIR__.'/ProjectWorkflow.php';
use Northbridge\Graduate\{CurriculumPlan,CourseVersion};
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
if (!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)) {
    http_response_code(405);header('Allow: GET, HEAD');exit('Curriculum planning is read-only.');
}
if (array_diff(array_keys($_GET),['design'])) {http_response_code(400);exit('Select a supported design without a student identifier.');}
$options=['cs-ms-b'=>"Computer Science M.S. — Option B",'cs-phd'=>'Computer Science PhD — working proposal'];
if ($planRole==='Admin') {require_once __DIR__.'/../admin.php';require_admin($pdo);}
if ($planRole==='Faculty') {require_once __DIR__.'/../faculty-access.php';require_faculty_identity($pdo);}
$error='';$result=null;$packet=null;
try {
    $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
    if ($planRole==='Student') {
        $q=$pdo->prepare("SELECT g.Program FROM Student s JOIN Graduate_Student g USING(student_ID) WHERE s.student_ID=? AND s.student_Type='Graduate' AND s.major_ID=1");
        $q->execute([(int)$_SESSION['user_id']]);$degree=$q->fetchColumn();
        if (!in_array($degree,["Master's",'PhD'],true)) {http_response_code(403);$error='This design review is available only for your recorded graduate Computer Science group.';}
        else $options=array_intersect_key($options,[$degree==="Master's"?'cs-ms-b':'cs-phd'=>true]);
    }
    $key=$_GET['design']??array_key_first($options);
    if (!is_string($key)||!isset($options[$key])) {http_response_code(400);$error='Select a design available for your degree level.';}
    if ($error==='') {
        $packet=CurriculumPlan::load($key);
        $result=CurriculumPlan::compile($packet,CurriculumPlan::physicalSnapshot($pdo),CurriculumPlan::publishedKeys($pdo));
    }
} catch (Throwable) {http_response_code(503);$error='The curriculum plan needs review because recorded identities or version evidence could not be confirmed.';}
finally {if ($pdo->inTransaction()) $pdo->rollBack();}
page_start('Computer Science Curriculum Planning',$planRole,strtolower($planRole).'/computing-plan.php');
?>
<link rel="stylesheet" href="<?=e(app_url('assets/css/student-programs.css'))?>">
<div class="student-programs">
<?php if($error):?><p role="alert"><?=e($error)?></p><?php else:?>
<section class="program-panel" aria-labelledby="planning-status"><h2 id="planning-status">Design review only</h2>
<p role="status">This is not your assigned curriculum or an eligibility decision. No program, credit, enrollment or graduation authorization is created by viewing this plan.</p>
<p><?= $result['degreeLevel']==='Masters'?'The owner selected Option B for implementation planning. Immutable publication is not authorized.':'The 72-credit doctoral structure and its governance rules remain proposals awaiting owner approval.' ?></p></section>
<form method="get" class="program-picker"><label for="design">Design to review</label><select name="design" id="design"><?php foreach($options as$id=>$label):?><option value="<?=e($id)?>"<?=$id===$key?' selected':''?>><?=e($label)?></option><?php endforeach;?></select><button type="submit">View Design</button></form>
<section class="program-panel" aria-labelledby="planning-courses" data-curriculum-plan="<?=e($key)?>" data-plan-hash="<?=e($result['planHash'])?>"><h2 id="planning-courses"><?=e($options[$key])?></h2>
<p><?=e($packet['credits'])?> proposed credits. Host: Computer Science, Department 1. First term proposed: <?=e(CourseVersion::termLabel($packet['implementationPlan']['firstTermProposal']))?>; term approval is pending.</p>
<?php foreach($packet['requirements']['electives'] as$pool):?><p>Choose exactly <?=e($pool['count'])?> distinct approved electives. One attempt cannot fill two choices or receive duplicate degree credit.</p><?php endforeach;?>
<div class="portal-table-scroll" role="region" aria-label="Proposed Computer Science curriculum" tabindex="0"><table><caption>Recorded physical courses and unapproved identity proposals</caption><thead><tr><th scope="col">Identity</th><th scope="col">Course</th><th scope="col">Credits</th><th scope="col">Department</th><th scope="col">Allocation</th><th scope="col">Academic evidence</th></tr></thead><tbody>
<?php foreach($result['courses'] as$c):?><tr><th scope="row"><?=e($c['physicalIdProposal'])?><?= $c['existingPhysicalIdentity']?'':' (proposed new)' ?></th><td><?=e($c['title'])?></td><td><?=e($c['credits'])?></td><td><?=e($c['department'])?></td><td><?=e($c['category'])?></td><td>Version, prerequisites and corequisites: review required.</td></tr><?php endforeach;?></tbody></table></div></section>
<section class="program-panel" aria-labelledby="planning-milestones"><h2 id="planning-milestones">Supervision and completion evidence</h2><ul><?php foreach($result['milestones'] as$m):?><li><?=e($m['code'])?> — proposed; exact eligible Faculty and approval evidence required.</li><?php endforeach;?></ul>
<?php if($result['degreeLevel']==='Masters'):$projectReview=Northbridge\Graduate\ProjectWorkflow::review();?><h3>Supervised project evidence workflow</h3><p role="status"><?=e($projectReview['message'])?></p><ol data-project-contract><?php foreach($projectReview['projectStages']as$stage):?><li><?=e(str_replace('-',' ',$stage))?> — review required</li><?php endforeach;?></ol><p>Recording a project grade, earning resident credit and final degree clearance remain separate authorized actions. No supervisor or project proposal can be approved here.</p><?php endif;?>
<p>Approved G01–G18 policies remain separate from these pending program definitions. Career and degree GPA, transfer, residency, registrar completion and final graduation clearance require their own exact evidence.</p>
<?php if($result['degreeLevel']==='PhD'):?><p>Previously passed Master's courses cannot simply be retaken or counted again. Prior-degree applicability, transfer or academically distinct substitutions require explicit review. Proposed doctoral qualifying, committee and candidacy rules are not active.</p><?php else:?><p>Both supervised projects remain required and resident-only. Project II following Project I and its milestone is a proposal, not an approved prerequisite graph.</p><?php endif;?>
<p>No admissions, student assignments, offerings, meeting dates or final-clearance authority are supplied by this plan. Final-grade entry uses the separate Northbridge project policy with Faculty ownership and academic evidence checks; no grading date window is required.</p></section>
<?php endif;?></div><?php page_end(); ?>
