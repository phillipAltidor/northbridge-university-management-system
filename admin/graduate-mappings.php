<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/layout.php';require_role(['Admin']);require_once __DIR__.'/../includes/admin.php';require_admin($pdo);
require_once __DIR__.'/../includes/graduate/MappingReview.php';
use Northbridge\Graduate\MappingReview;
header('Cache-Control: no-store, private');header('X-Robots-Tag: noindex, nofollow');
if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)){http_response_code(405);header('Allow: GET, HEAD');exit('Graduate mapping review is read-only.');}
$id=$_GET['student']??'';
if(array_diff(array_keys($_GET),['student'])||!is_string($id)||($id!==''&&(!preg_match('/^[1-9][0-9]{0,9}$/D',$id)||(int)$id>2147483647))){http_response_code(400);exit('Select an exact student ID.');}
$packet=null;$selected=null;$error='';
$mappingConfigured=runtime_value('NORTHBRIDGE_GRADUATE_MAPPING_REVIEW_FILE','')!=='';
try {
    if ($mappingConfigured || $id!=='') {
        $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
        $packet=MappingReview::packet($pdo);
        if($id!=='')$selected=MappingReview::student($pdo,$packet,(int)$id);
    }
}
catch(DomainException $e){http_response_code(422);$error=$e->getMessage();}catch(Throwable){http_response_code(503);$error='Graduate mapping review is temporarily unavailable.';}finally{if($pdo->inTransaction())$pdo->rollBack();}
page_start('Graduate Student Mapping Review','Admin','admin/graduate-readiness.php');
?>
<section class="portal-card"><h2>Review only — no student transitions authorized</h2><p>Published curricula do not prove a student's admission, program equivalence or historical degree applicability. Private review packets cannot execute transitions. Original identities, years, grades and catalog rights remain preserved.</p></section>
<?php if($error):?><p role="alert"><?=e($error)?></p>
<?php elseif (!$mappingConfigured): ?><p role="status">No original-student mapping review packet is configured here.</p>
<?php endif;?>
<?php if($packet):?><div class="table-wrap"><table><caption>Original graduate mapping evidence coverage</caption><thead><tr><th scope="col">Classification</th><th scope="col">Students</th></tr></thead><tbody><?php foreach($packet['summary']['classifications']as$kind=>$count):?><tr><th scope="row"><?=e(str_replace('-',' ',$kind))?></th><td><?=e($count)?></td></tr><?php endforeach;?></tbody></table></div>
<form method="get" class="portal-filter-form"><label for="mapping-student">Exact Student ID</label><input id="mapping-student" name="student" inputmode="numeric" pattern="[1-9][0-9]*" value="<?=e($id)?>" required><button type="submit" class="btn">Review Student</button></form>
<?php endif;?>
<?php if($selected):?><section class="portal-card"><h2>Student <?=e($selected['studentId'])?></h2><dl><dt>Mapping classification</dt><dd><?=e(str_replace('-',' ',$selected['classification']))?></dd><dt>Recorded degree and legacy parent</dt><dd><?=e($selected['degreeLevel'])?> · <?=e($selected['recordedLegacyLabel'])?> · Major <?=e($selected['original']['legacyMajorId'])?> · Department <?=e($selected['original']['recordedDepartmentId'])?></dd><dt>Recorded career / program year</dt><dd><?=e($selected['recordedCareerYear'])?> / <?=e($selected['recordedProgramYear'])?><?= $selected['yearDifferencePreserved']?' — original difference preserved; separate review required':''?></dd><dt>Proposed target / effective term</dt><dd>No evidence-supported target selected; owner/advisor review required.</dd><dt>Historical course applicability</dt><dd><?=e($selected['historyApplicability'])?></dd></dl><h3>Missing person-specific decisions</h3><ul><?php foreach($selected['unresolved']as$reason):?><li><?=e($reason)?></li><?php endforeach;?></ul><p>No private approval artifacts or complete academic histories are downloadable from this page.</p></section><?php endif;?>
<p><a href="<?=e(app_url('admin/graduate-readiness.php'))?>">Graduate Academic Readiness</a> · <a href="<?=e(app_url('admin/graduate-transitions.php'))?>">Separately approved transition execution</a></p>
<?php page_end();?>
