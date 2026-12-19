<?php
require_once __DIR__.'/../includes/layout.php';require_role(['Admin']);require_once __DIR__.'/../includes/admin.php';require_admin($pdo);require_once __DIR__.'/../includes/graduate/OperationalPlans.php';
use Northbridge\Graduate\{OperationalPlans,SourcePlans};
header('Cache-Control: no-store, private');header('X-Robots-Tag: noindex, nofollow');if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)){http_response_code(405);header('Allow: GET, HEAD');exit('Graduate operations review is read-only.');}
if(($_GET['crn']??null)==='')unset($_GET['crn']);
if(array_diff(array_keys($_GET),['student_id','crn'])||isset($_GET['student_id'])&&(!is_string($_GET['student_id'])||!preg_match('/^[1-9][0-9]{0,9}$/D',$_GET['student_id']))||isset($_GET['crn'])&&(!is_string($_GET['crn'])||!preg_match('/^[1-9][0-9]{0,9}$/D',$_GET['crn']))||isset($_GET['crn'])&&!isset($_GET['student_id'])){http_response_code(400);exit('Select exact reviewed student and section identifiers.');}
$recorded=null;$recordedError=false;
try {
    $curated=OperationalPlans::curatedInventory($pdo);
    if ($curated) {
        $recorded=array_map(static fn(array $row):array=>array_merge($row,['review_Status'=>$row['published']?'verified':'review-required']),$curated['programs']);
    } elseif (!isset($_GET['student_id']) && runtime_value('NORTHBRIDGE_GRADUATE_OPERATIONS_FILE','')==='') {
        $recorded=OperationalPlans::recordedInventory($pdo);
    }
} catch (Throwable) {
    $recordedError=true;
}
if ($recordedError) {
    http_response_code(503);
    page_start('Graduate Operations and Enrollment Plans','Admin','admin/graduate-operations.php');
    echo '<p role="alert">The recorded graduate inventory is temporarily unavailable.</p>';
    page_end();
    return;
}
if($recorded!==null){
 page_start('Graduate Operations and Enrollment Plans','Admin','admin/graduate-operations.php'); ?>
 <p>Recorded graduate assignments and provisioning receipts. Registration, grading and degree clearance require separate review.</p>
 <section class="portal-card"><h2>Recorded graduate programs</h2>
 <div class="table-wrap" role="region" aria-label="Curated graduate programs" tabindex="0"><table><caption>Exact published program bindings</caption><thead><tr><th scope="col">Program</th><th scope="col">Degree</th><th scope="col">Version</th><th scope="col">Students</th><th scope="col">Curriculum</th></tr></thead><tbody>
 <?php foreach($recorded as $r):?><tr><th scope="row"><?=e($r['program_Name'])?></th><td><?=e($r['degree_Level'])?></td><td><?=e($r['catalog_Version'])?></td><td><?=e($r['studentCount'])?></td><td><?=$r['review_Status']==='verified'?'Published; academic operations pending review':'Review required'?></td></tr><?php endforeach;?>
 </tbody></table></div></section><p><a href="<?=e(app_url('admin/users.php').'?role=Student')?>">Inspect students</a> · <a href="<?=e(app_url('admin/graduate-readiness.php'))?>">Academic readiness and restrictions</a></p>
 <?php page_end();return;
}
$metrics=null;$selected=null;$preview=null;$error='';try{$packet=OperationalPlans::packet($pdo);$metrics=OperationalPlans::metrics($pdo,$packet,SourcePlans::catalogue());if(isset($_GET['student_id'])){$sid=(int)$_GET['student_id'];$selected=$packet['dispositions'][$sid]??null;if(!$selected)throw new DomainException('Select an original graduate student from the reviewed cohort.');if(isset($_GET['crn']))$preview=OperationalPlans::enrollmentPreview($pdo,$packet,$sid,(int)$_GET['crn']);}}catch(DomainException $e){http_response_code(422);$error=$e->getMessage();}catch(Throwable){http_response_code(503);$error='Graduate operations review is temporarily unavailable.';}
page_start('Graduate Operations and Enrollment Plans','Admin','admin/graduate-operations.php');?>
<p>Recorded enrollments and published metadata are separate from approved academic eligibility. This page inspects reviewed facts and prepares no executable academic action.</p>
<?php if($error):?><p role="alert"><?=e($error)?></p><?php endif;?>
<?php if($metrics):?><section class="portal-card"><h2>Completion counts</h2><div class="table-wrap" role="region" aria-label="Graduate completion counts" tabindex="0"><table><caption>Original graduate academic operations; synthetic tests are excluded</caption><thead><tr><th scope="col">Measure</th><th scope="col">Recorded result</th></tr></thead><tbody><?php foreach($metrics['counts']as$key=>$value):?><tr><th scope="row"><?=e(preg_replace('/(?<!^)[A-Z]/',' $0',ucfirst($key)))?></th><td><?=e($value===null?'Review required':$value)?></td></tr><?php endforeach;?></tbody></table></div><p>Published project curricula are distinct from external catalog-edition certification and original student eligibility. A zero for newly authorized enrollment does not erase existing recorded enrollments. Account locks do not establish inactive academic status.</p></section>
<form method="get" class="portal-filter-form"><label for="graduate-student-id">Original graduate Student ID</label><input id="graduate-student-id" name="student_id" inputmode="numeric" pattern="[1-9][0-9]*" value="<?=e($_GET['student_id']??'')?>" required><label for="graduate-crn">Recorded graduate CRN (optional inspection)</label><input id="graduate-crn" name="crn" inputmode="numeric" pattern="[1-9][0-9]*" value="<?=e($_GET['crn']??'')?>"><button class="btn" type="submit">Inspect review plan</button><a class="btn light" href="<?=e(app_url('admin/graduate-operations.php'))?>">Clear</a></form>
<?php if($selected):?><section class="portal-card"><h2>Exact student disposition</h2><p>Student <?=e($selected['studentId'])?> · <?=e($selected['degreeLevel'])?> · Recorded major ID <?=e($selected['legacyMajorId'])?></p><p><strong>Disposition:</strong> <?=e($selected['disposition'])?></p><ul><?php foreach($selected['reasons']as$reason):?><li><?=e($reason)?></li><?php endforeach;?></ul><p>This preserves the recorded program, years, account status, history and credits. A reviewed snapshot is not a new program assignment.</p></section><?php endif;?>
<?php if($preview):?><section class="portal-card"><h2>Enrollment inspection</h2><p>CRN <?=e($preview['CRN'])?> · Physical course <?=e($preview['physicalCourseId'])?> · Semester ID <?=e($preview['semesterId'])?></p><p><?=e($preview['reason'])?></p><ul><?php foreach($preview['existingRegistrationServiceReasons']as$reason):?><li><?=e($reason)?></li><?php endforeach;?></ul><p><strong>No enrollment was changed.</strong></p></section><?php endif;?>
<div class="table-wrap" role="region" aria-label="Selected graduate program review" tabindex="0"><table><caption>All 22 selected programs; exact immutable definitions are not inferred from names</caption><thead><tr><th scope="col">Program</th><th scope="col">Approved metadata published</th><th scope="col">Course associations verified</th><th scope="col">Original student binding certified</th></tr></thead><tbody><?php foreach($metrics['programs']as$p):?><tr><th scope="row"><?=e($p['name'])?></th><td><?=$p['publishedApprovedMetadata']?'Published Northbridge project curriculum':'No'?></td><td><?=$p['verifiedCourseAssociations']?'Verified published associations':'Review required'?></td><td>Separate person-specific approval required</td></tr><?php endforeach;?></tbody></table></div><?php endif;page_end();?>
