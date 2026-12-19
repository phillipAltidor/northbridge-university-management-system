<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/layout.php';require_role(['Admin']);require_once __DIR__.'/../includes/admin.php';require_admin($pdo);
require_once __DIR__.'/../includes/program-changes.php';require_once __DIR__.'/../includes/program-change-ui.php';require_once __DIR__.'/../includes/academic/degree-worksheet.php';
header('Cache-Control: no-store, private');header('X-Robots-Tag: noindex, nofollow');
if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD','POST'],true)){http_response_code(405);header('Allow: GET, HEAD, POST');exit('Unsupported request method.');}
$_SESSION['program_change_csrf']??=bin2hex(random_bytes(32));$id=0;$r=null;$queue=null;$error='';$reviewError='';$selection=null;$advisors=[];$preview=null;$status='Pending';$page=1;
try{
    $changes=new ProgramChanges($pdo);$status=$_GET['status']??'Pending';if(!is_string($status)||!in_array($status,['Pending','Approved','Rejected','Applied'],true))throw new InvalidArgumentException('Invalid status.');
    if(isset($_GET['page']))$page=program_change_id($_GET['page']);if(isset($_GET['id']))$id=program_change_id($_GET['id']);
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!$id)throw new InvalidArgumentException('Select a request.');
        if(!program_change_form_valid('admin:'.$id)){http_response_code(403);$error='This form has expired. Refresh the page and try again.';}
        else{
            $decision=$_POST['decision']??null;if(!is_string($decision))throw new InvalidArgumentException('Choose a decision.');
            $note=program_change_text($_POST['note']??null);$advisor=isset($_POST['advisor'])&&$_POST['advisor']!==''?program_change_id($_POST['advisor']):null;
            $concentration=$_POST['concentration']??null;if($concentration!==null&&!is_string($concentration))throw new InvalidArgumentException('Invalid concentration.');
            $changes->decide($id,(int)$_SESSION['user_id'],$decision,$note,$advisor,$concentration?:null,($_POST['requirements_reviewed']??null)==='1');
            $_SESSION['program_change_admin_flash']='Request '.$id.' '.strtolower($decision).'.';header('Location: '.app_url('admin/program-change-requests.php').'?id='.$id,true,303);exit;
        }
    }
}catch(InvalidArgumentException $e){http_response_code(400);$error=$e->getMessage();}
catch(StudentProgramDenied $e){http_response_code(422);$error=$e->getMessage();}
catch(Throwable $e){http_response_code(503);$error='Program change requests are temporarily unavailable.';}
try{
    if(isset($changes)&&http_response_code()!==403){
        if($id){$r=$changes->get($id);if(!$r){http_response_code(404);$error='Request not found.';}elseif($r['status']==='Pending'){
            try{$selection=$changes->reviewSelection($r);$advisors=$selection['primary']?$changes->advisors((int)$selection['to']['dept_ID'],(int)$r['student_ID']):[];$preview=$changes->preview($selection);}
            catch(StudentProgramDenied $e){$reviewError=$e->getMessage();}
        }}elseif(!$error)$queue=$changes->queue($status,$page);
    }
}catch(Throwable $e){http_response_code(503);$error='Request review is temporarily unavailable.';$selection=null;}
$flash=$_SESSION['program_change_admin_flash']??'';unset($_SESSION['program_change_admin_flash']);$nonce=$id?program_change_nonce('admin:'.$id):'';
page_start('Program Change Requests','Admin','admin/program-change-requests.php');
?>
<link rel="stylesheet" href="<?=e(app_url('assets/css/student-programs.css'))?>"><link rel="stylesheet" href="<?=e(app_url('assets/css/degree-audit.css'))?>">
<div class="student-programs">
<?php if($error):?><p class="error-message" role="alert"><?=e($error)?></p><?php endif;?><?php if($flash):?><p class="program-success" role="status"><?=e($flash)?></p><?php endif;?>
<?php if($r):?>
<p><a href="<?=e(app_url('admin/program-change-requests.php'))?>">Back to requests</a></p>
<section class="program-panel"><h2>Request <?=e($r['request_ID'])?> · <?=e($r['status'])?></h2><p><strong><?=e($r['student_Name'])?></strong> · Student <?=e($r['student_ID'])?></p><p><?=e(program_change_label($r,true))?></p><p><strong>Student reason:</strong> <?=e($r['student_Reason'])?></p><p>Submitted <?=e($r['submitted_At'])?> UTC</p>
<?php if($r['status']==='Applied'):?><p>Applied by Student <?=e($r['student_ID'])?> · <?=e($r['reviewed_At'])?> UTC. No Admin approval was required.</p><?php elseif($r['reviewed_At']):?><p><strong>Decision:</strong> <?=e($r['decision_Note'])?></p><p>Reviewed by <?=e($r['reviewer_Name'])?> · <?=e($r['reviewed_At'])?> UTC</p>
<?php else:?>
<?php if($reviewError):?><p class="error-message" role="alert"><?=e($reviewError)?></p><?php endif;?>
<form method="post" action="<?=e(app_url('admin/program-change-requests.php').'?id='.$id)?>" class="program-change-form">
<fieldset style="border:0;padding:0;margin:0;min-width:0" <?= ($GLOBALS['admin_security_level'] ?? null) === 'Read-Only' ? 'disabled' : '' ?>>
<input type="hidden" name="csrf" value="<?=e($_SESSION['program_change_csrf'])?>"><input type="hidden" name="nonce" value="<?=e($nonce)?>">
<?php if($selection&&($selection['initialMajor']??false)):?><p>Approval records the student's first major and its department using the reviewed catalog. Existing advisors and academic records remain unchanged.</p><?php elseif($selection&&$selection['operation']==='add'):?><p>Approval adds this <?=e($r['program_Kind'])?> alongside the current programs. The primary major, department and advisor stay unchanged. The degree audit will evaluate the approved programs and course-sharing requirements.</p><?php endif;?>
<?php if($selection&&$selection['operation']==='remove'):?><p>Approval removes only this <?=e($r['program_Kind'])?>. The primary major, department and advisor stay unchanged. All courses, grades and earned credits are retained; the degree audit and registration eligibility are reevaluated for the remaining programs.</p><?php endif;?>
<?php if($selection&&$selection['primary']):?>
<p>New department: <?=e($selection['to']['dept_Name'])?>. Approval replaces the current advisor assignments with the advisor selected below.</p>
<label>Advisor in new department<select name="advisor"><option value="">Select an advisor for approval</option><?php foreach($advisors as$a):?><option value="<?=e($a['faculty_ID'])?>"><?=e($a['name'])?></option><?php endforeach;?></select></label>
<?php endif;?>
<?php if($selection&&($selection['primary']||($selection['initialMajor']??false))):?>
<?php if($options=$selection['to']['definition']['concentrations']??[]):?><label>New concentration<select name="concentration"><option value="">Select a concentration for approval</option><?php foreach($options as$key=>$option):?><option value="<?=e($key)?>"><?=e($option['name']??$key)?></option><?php endforeach;?></select></label><?php endif;?>
<?php endif;?>
<label class="program-checkbox"><input type="checkbox" name="requirements_reviewed" value="1">I reviewed the proposed requirements, admission restrictions, and advisor assignment. This approval does not waive academic requirements.</label>
<label>Decision note<textarea name="note" maxlength="1000" rows="3" required></textarea></label>
<div><button type="submit" name="decision" value="Approved" <?=$selection?'':'disabled'?>><?=($r['request_Action']??'replace')==='remove'?'Approve Removal':'Approve Request'?></button> <button type="submit" name="decision" value="Rejected">Reject Request</button></div>
</fieldset>
</form><?php endif;?></section>
<?php if($preview)program_change_audit($preview,new Northbridge\Academic\DegreeAuditService($pdo));?>
<?php elseif($queue):?>
<form method="get" class="program-picker"><label>Status<select name="status"><?php foreach(['Pending','Approved','Rejected','Applied'] as$option):?><option <?=$status===$option?'selected':''?>><?=e($option)?></option><?php endforeach;?></select></label><button type="submit">Show Requests</button></form>
<p><?=e($queue['total'])?> request(s)</p><div class="program-table-scroll"><table class="program-table"><thead><tr><th scope="col">Student</th><th scope="col">Change</th><th scope="col">Submitted (UTC)</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead><tbody><?php foreach($queue['rows'] as$row):?><tr data-program-request="<?=e($row['request_ID'])?>"><td><?=e($row['student_Name'])?><br><?=e($row['student_ID'])?></td><td><?=e(program_change_label($row,true))?></td><td><?=e($row['submitted_At'])?></td><td><?=e($row['status'])?></td><td><a href="<?=e(app_url('admin/program-change-requests.php').'?id='.$row['request_ID'])?>"><?=e($row['status']==='Applied'?'View Record':'Review')?></a></td></tr><?php endforeach;?></tbody></table></div>
<?php if(!$queue['rows']):?><p>No <?=e(strtolower($status))?> requests.</p><?php endif;?>
<nav aria-label="Request pages"><?php if($queue['page']>1):?><a href="?<?=e(http_build_query(['status'=>$status,'page'=>$queue['page']-1]))?>">Previous</a><?php endif;?> <span>Page <?=e($queue['page'])?> of <?=e($queue['pages'])?></span> <?php if($queue['page']<$queue['pages']):?><a href="?<?=e(http_build_query(['status'=>$status,'page'=>$queue['page']+1]))?>">Next</a><?php endif;?></nav>
<?php endif;?></div><?php page_end();?>
