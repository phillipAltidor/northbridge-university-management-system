<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/layout.php';require_role(['Student']);
require_once __DIR__.'/../includes/student-program-feedback.php';require_once __DIR__.'/../includes/program-changes.php';require_once __DIR__.'/../includes/program-change-ui.php';require_once __DIR__.'/../includes/academic/degree-worksheet.php';
header('Cache-Control: no-store, private');header('X-Robots-Tag: noindex, nofollow');
if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD','POST'],true)){http_response_code(405);header('Allow: GET, HEAD, POST');exit('Unsupported request method.');}
$kind=$_GET['kind']??'major';if(!is_string($kind)||!in_array($kind,['major','minor'],true)){http_response_code(400);exit('Invalid program kind.');}
$operation=$_GET['operation']??'replace';
if(!is_string($operation)||!in_array($operation,['replace','add','remove'],true)){http_response_code(400);exit('Invalid program request.');}
$addition=$operation==='add';$removal=$operation==='remove';$pageTitle=$addition?($kind==='major'?'Select Major':'Add Minor'):($removal?'Remove '.ucfirst($kind):'Change '.ucfirst($kind));
$_SESSION['program_change_csrf']??=bin2hex(random_bytes(32));$scope='student:'.$kind.($operation==='replace'?'':':'.$operation);$sid=(int)$_SESSION['user_id'];$error='';$history=[];$declared=[];$catalog=[];$student=null;$old=0;$new=0;$reason='';$availability='';$removable=[];
try{
    $changes=new ProgramChanges($pdo);$programs=new StudentPrograms($pdo,$sid);$student=$programs->student();
    if(!$student){http_response_code(404);$error='Your student record could not be found.';}
    else{
        $availability=$changes->availability($sid);if($removal&&isset($_GET['old_id']))$old=program_change_id($_GET['old_id']);if($addition&&isset($_GET['new_id']))$new=program_change_id($_GET['new_id']);$declared=$programs->declarations($kind);$removable=$kind==='minor'?$declared:array_values(array_filter($declared,static fn($p)=>(int)$p['id']!==(int)$student['major_ID']));$catalog=array_values(array_filter($programs->catalog($kind),static fn($p)=>$p['definition']!==null));
        if($_SERVER['REQUEST_METHOD']==='POST'){
            if(!program_change_form_valid($scope)){http_response_code(403);$error='This form has expired. Refresh the page and try again.';}
            else{
                $old=$addition?0:program_change_id($_POST['old_id']??null);$new=$removal?0:program_change_id($_POST['new_id']??null);$reason=program_change_text($_POST['reason']??'');$action=$_POST['action']??null;
                if(!is_string($action)||!in_array($action,['submit'],true))throw new InvalidArgumentException('Invalid action.');
                $selection=match($operation){'add'=>$changes->additionSelection($sid,$new,$kind),'remove'=>$changes->removalSelection($sid,$old,$kind),default=>$changes->selection($sid,$kind,$old,$new)};
                if($action==='submit'){if(($_POST['confirm']??null)!=='1')throw new StudentProgramDenied('Confirm your program selection.');$version=$_POST['record_version']??null;if(!is_string($version))throw new StudentProgramDenied('Reload before confirming.');$concentration=$_POST['concentration']??null;if($concentration!==null&&!is_string($concentration))throw new StudentProgramDenied('Select a valid concentration.');$changes->applyStudent($sid,$kind,$operation,$addition?null:$old,$removal?null:$new,$version,$concentration?:null,$reason);$_SESSION['program_change_flash']='Your '.$kind.' was '.($addition?'added':($removal?'removed':'changed')).' successfully. Your profile and degree audit are updated.';header('Location: '.app_url('student/program-change.php').'?kind='.$kind,true,303);exit;}
            }
        }
        $history=$changes->history($sid,$kind);$recordVersion=$changes->selectionVersion($sid,$kind);
    }
}catch(InvalidArgumentException $e){http_response_code(400);$error=$e->getMessage();}
catch(StudentProgramDenied $e){http_response_code(422);$error=$e->getMessage();}
catch(Throwable $e){http_response_code(503);$error='Program selection is temporarily unavailable. Please contact the registrar.';}
$nonce=program_change_nonce($scope);$flash=$_SESSION['program_change_flash']??'';unset($_SESSION['program_change_flash']);
page_start($pageTitle,'Student','student/program-change.php?kind='.$kind);
?>
<link rel="stylesheet" href="<?=e(app_url('assets/css/student-programs.css'))?>"><link rel="stylesheet" href="<?=e(app_url('assets/css/degree-audit.css'))?>">
<script src="<?=e(app_url('assets/js/student-program-feedback.js'))?>" defer></script><script src="<?=e(app_url('assets/js/student-program-selection.js'))?>" defer></script>
<div class="student-programs">
<?php if($error&&$_SERVER['REQUEST_METHOD']==='POST'):student_program_feedback($error,'Unable to save selection');elseif($error):?><p class="error-message" role="alert"><?=e($error)?></p><?php endif;?>
<?php if($flash):?><p class="program-success" role="status"><?=e($flash)?></p><?php endif;?>
<p><a href="<?=e(app_url('student/'.$kind.'s.php'))?>">Back to <?=e($kind.'s')?></a></p>
<?php if($student):?>
<section class="program-panel"><h2><?=e($addition?'Select a '.$kind:($removal?'Remove a '.$kind:'Change a declared '.$kind))?></h2><p>Your eligible selection takes effect immediately after confirmation. Your academic history and advisor relationships are preserved.</p>
<?php if(($addition||$declared)&&!$availability&&(!$removal||$removable)):?>
<form method="post" class="program-change-form" data-student-program-selection data-kind="<?=e($kind)?>" data-operation="<?=e($operation)?>" data-primary-major="<?=e($student['major_ID']??0)?>">
<input type="hidden" name="record_version" value="<?=e($recordVersion??'')?>"><input type="hidden" name="csrf" value="<?=e($_SESSION['program_change_csrf'])?>"><input type="hidden" name="nonce" value="<?=e($nonce)?>">
<?php if(!$addition):?><label><?=e($removal?ucfirst($kind).' to remove':'Current '.$kind.' to replace')?><select name="old_id" required><?php foreach($removal?$removable:$declared as$p):?><option value="<?=e($p['id'])?>" <?=(int)$p['id']===$old?'selected':''?>><?=e($p['name'])?><?=$kind==='major'&&(int)$p['id']===(int)$student['major_ID']?' · Primary':''?></option><?php endforeach;?></select></label><?php endif;?>
<?php if(!$removal):?><label>New <?=e($kind)?><select name="new_id" required><option value="">Select a program</option><?php foreach($catalog as$p):?><option data-concentrations="<?=e(json_encode(array_keys($p['definition']['concentrations']??[]),JSON_THROW_ON_ERROR))?>" value="<?=e($p['id'])?>" <?=(int)$p['id']===$new?'selected':''?>><?=e($p['name'])?></option><?php endforeach;?></select></label><?php endif;?>
<label data-concentration-field hidden>Concentration<select name="concentration" disabled><option value="">Select a concentration</option></select></label>
<label>Note (optional)<textarea name="reason" maxlength="1000" rows="3"><?=e($reason)?></textarea></label>
<label><input type="checkbox" name="confirm" value="1" required>I confirm this program selection.</label><div><button type="submit" name="action" value="submit"><?=e($addition?'Confirm Selection':($removal?'Confirm Removal':'Confirm Change'))?></button></div>
</form><?php else:?><p><?=e($availability?:($removal?$kind==='major'?'You must have at least two declared majors to remove a major.':'You have no minor declaration to remove.':'You have no '.$kind.' declaration to replace.'))?></p><?php endif;?></section>
<section class="program-panel" id="program-change-history"><h2>Your <?=e($kind)?> history</h2><?php if(!$history):?><p>No program changes recorded.</p><?php else:?><div class="program-table-scroll"><table class="program-table"><thead><tr><th scope="col">Record</th><th scope="col">Change</th><th scope="col">Status</th><th scope="col">Submitted (UTC)</th><th scope="col">Action</th></tr></thead><tbody><?php foreach($history as$r):?><tr data-program-request="<?=e($r['request_ID'])?>"><td><?=e($r['request_ID'])?></td><td><?=e(program_change_label($r))?><br><small>Reason: <?=e($r['student_Reason'])?></small></td><td><?=e($r['status'])?></td><td><?=e($r['submitted_At'])?></td><td><?php if($r['status']==='Applied'):?>Applied by you · <?=e($r['reviewed_At'])?> UTC<?php elseif($r['reviewed_At']):?><?=e($r['decision_Note'])?><br><small><?=e($r['reviewer_Name'])?> · <?=e($r['reviewed_At'])?> UTC</small><?php else:?>Awaiting Admin review<?php endif;?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
<?php endif;?></div><?php page_end();?>
