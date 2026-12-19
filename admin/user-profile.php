<?php
require __DIR__.'/../includes/admin-users-page.php';
require_once __DIR__.'/../includes/account/AdminUnlock.php';
require_once __DIR__.'/../includes/account/AdminPasswordRecovery.php';
if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD','POST'],true)){http_response_code(405);header('Allow: GET, HEAD, POST');exit('Unsupported request.');}
$record=null;$error='';$version=null;$notice='';$unlockDenied='';$recoveryVersion=null;$recoveryDenied='';$id=0;
$unlocker=new AdminAccountUnlock($pdo,(int)$_SESSION['user_id']);
try{
    $id=AdminUsers::id(users84_query('user_id'));
    if($_SERVER['REQUEST_METHOD']==='POST'){
        $action=$_POST['action']??null;
        $recoveryAction=$action==='send-reset-code';
        $confirmation=$recoveryAction?'confirm_send':'confirm_unlock';
        if(!$userWrite||!in_array($action,['unlock','send-reset-code'],true)||($_POST['user_id']??null)!==(string)$id
            ||array_diff(array_keys($_POST),['action','user_id','version',$confirmation,'form_token','user_nonce']))throw new AdminUsersDenied('Use a fresh authorized profile form.');
        $postedVersion=$_POST['version']??null;
        if(!is_string($postedVersion))throw new AdminUsersDenied('Reload this profile before continuing.');
        users84_take(['action'=>$recoveryAction?'profile-reset-code':'profile-unlock','user_id'=>$id,'version'=>$postedVersion]);
        if($recoveryAction){
            if(($_POST['confirm_send']??null)!=='1')throw new AdminUsersDenied('Confirm sending the password reset code.');
            if(!(new AdminPasswordRecovery($pdo,(int)$_SESSION['user_id']))->send($id,$postedVersion,$_SERVER['REMOTE_ADDR']??'unknown'))throw new AdminUsersDenied('Please wait before requesting another code. Reset requests are limited for protection.');
            $_SESSION['profile_recovery_notice']=$id;
        }else{
            $unlocker->unlock($id,$postedVersion,($_POST['confirm_unlock']??null)==='1');$_SESSION['profile_unlock_notice']=$id;
        }
        header('Location: '.app_url('admin/user-profile.php').'?user_id='.$id,true,303);exit;
    }
    $record=$users->profile($id);
    $review=users84_query('unlock_review','',1);
    if($review!==''){
        if($review!=='1')throw new AdminUsersDenied('Select a valid profile action.');
        if(!$userWrite){http_response_code(403);throw new AdminUsersDenied('Only Write Admins may request an account unlock.');}
        if((int)($record['lock_var']??0)===1)$version=$unlocker->offer($id);
        if($version===null)$unlockDenied=AdminAccountUnlock::denialMessage();
    }
    $recoveryReview=users84_query('recovery_review','',1);
    if($recoveryReview!==''){
        if($recoveryReview!=='1'||!$userWrite){http_response_code(403);throw new AdminUsersDenied('Only Write Admins may request account recovery.');}
        $recoveryVersion=(new AdminPasswordRecovery($pdo,(int)$_SESSION['user_id']))->offer($id);
        if($recoveryVersion===null)$recoveryDenied=AdminPasswordRecovery::denialMessage();
    }
    if(($_SESSION['profile_recovery_notice']??null)===$id){$notice='A password reset code has been queued for the student’s registered email. The student must verify the code and choose a new password; the account remains locked until then.';unset($_SESSION['profile_recovery_notice']);}
    if(($_SESSION['profile_unlock_notice']??null)===$id){$notice='Account unlocked. Its password is unchanged.';unset($_SESSION['profile_unlock_notice']);}
}catch(AdminAccountUnlockIneligible $e){$unlockDenied='';if(($_POST['action']??null)==='send-reset-code')$recoveryDenied=AdminPasswordRecovery::denialMessage();else $unlockDenied=$e->getMessage();$record=$users->profile($id);}catch(Throwable $e){$error=users84_error($e);}
page_start('User Profile','Admin','admin/users.php');
?>
<link rel="stylesheet" href="<?=e(app_url('assets/css/admin-user-profile.css'))?>">
<div class="user-profile-page">
<a class="user-profile-back" href="<?=e(app_url('admin/users.php'))?>">All Users</a>
<?php if($error):?><p id="user-profile-error" role="alert" tabindex="-1" autofocus><?=e($error)?></p><?php endif;?>
<?php if($notice):?><p role="status"><?=e($notice)?></p><?php endif;?>
<?php if($record):$r=$record;
$groups=[
    'personal'=>['user_ID'=>'User ID','user_Email'=>'University Email','user_Type'=>'Role'],
    'academic'=>['student_Type'=>'Student Type','student_Year'=>'Stored Student Classification','Program'=>'Graduate Degree Type','undergraduate_student_Type'=>'Undergraduate Enrollment Type','graduate_Student_Type'=>'Graduate Enrollment Type','graduate_Program'=>'Current Graduate Program','graduate_Recorded_Program'=>'Recorded Graduate Program','graduate_Prospective_Programs'=>'Approved Prospective Graduate Program','major_Name'=>'Legacy Primary Major','dept_Name'=>'Recorded Student Department','faculty_Type'=>'Faculty Appointment Type','faculty_Rank'=>'Faculty Rank','Specialty'=>'Specialty','office_ID'=>'Faculty Office','statistics_Employment'=>'Statistics Employment','statistics_Review'=>'Employment Review'],
    'security'=>['login_Role'=>'Login Role','security_Level'=>'Admin Security Level','statistics_Security'=>'Statistics Security']
];
?>
<h2 class="user-profile-name"><?=e(implode(' ',array_filter([$r['first_Name'],$r['middle_Name'],$r['last_Name']])))?></h2>
<div class="user-profile-grid">
<?php foreach(['personal'=>'Personal Information','academic'=>'Academic Information','security'=>'Account Security']as$section=>$heading):?>
<section class="user-profile-card user-profile-<?=e($section)?>" aria-labelledby="profile-<?=e($section)?>-title">
<h3 id="profile-<?=e($section)?>-title"><?=e($heading)?></h3>
<dl class="user-profile-facts">
<?php foreach($groups[$section]as$key=>$label):if(($r[$key]??null)===null)continue;?><div class="user-profile-fact"><dt><?=e($label)?></dt><dd><?=e($key==='user_Type'?(AdminUsers::ROLES[$r[$key]]??'Requires review'):$r[$key])?></dd></div><?php endforeach;?>
<?php if($section==='security'):?>
<div class="user-profile-fact"><dt>Account Status</dt><dd><span class="user-profile-status"><?=e($r['login_Role']!==$r['user_Type']?'Identity review required':($r['lock_var']?'Locked':'Unlocked'))?></span></dd></div>
<div class="user-profile-fact"><dt>Failed Login Attempts</dt><dd><?=e($r['no_Of_Tries']??'Not configured')?></dd></div>
<?php endif;?>
</dl>
<?php if($section==='personal'&&$userWrite):?><div class="user-profile-card-footer"><a href="<?=e(app_url('admin/update-user.php'))?>?user_id=<?=e($r['user_ID'])?>">Update Requested User Information</a></div><?php endif;?>
<?php if($section==='academic'):?>
<?php if($r['student_Type']==='Graduate'):?><p class="user-profile-note">Legacy records are preserved. A degree-type label does not establish a reviewed academic program assignment.</p><?php endif;?>
<?php if($r['departments']):?><h4>Faculty Departments</h4><ul><?php foreach($r['departments']as$d):?><li><?=e($d['dept_Name'].' · Appointment '.$d['date_Of_Appointment'])?></li><?php endforeach;?></ul><?php endif;?>
<?php if($r['user_Type']==='StatStaff'):?><div class="user-profile-card-footer"><a href="<?=e(app_url('admin/statistics-access.php'))?>?member_id=<?=e($r['user_ID'])?>">Review Statistics Employment</a></div><?php endif;?>
<?php endif;?>
<?php if($section==='security'):?>
<?php if($unlockDenied):?><p role="alert"><?=e($unlockDenied)?></p><?php endif;?>
<?php if($userWrite&&(int)($r['lock_var']??0)===1&&$version===null):?>
<form method="get" class="user-profile-unlock" aria-label="Review account unlock">
<input type="hidden" name="user_id" value="<?=e($id)?>"><button type="submit" name="unlock_review" value="1">Unlock Account</button>
</form>
<?php endif;?>
<?php if($version!==null):?>
<form method="post" class="user-profile-unlock" aria-label="Unlock account">
<?php users84_tokens(users84_nonce(['action'=>'profile-unlock','user_id'=>$id,'version'=>$version]));?>
<input type="hidden" name="action" value="unlock"><input type="hidden" name="user_id" value="<?=e($id)?>"><input type="hidden" name="version" value="<?=e($version)?>">
<label><input type="checkbox" name="confirm_unlock" value="1" required><span>Confirm unlock for user <?=e($id)?></span></label>
<button type="submit">Confirm Unlock Account</button>
</form>
<?php endif;?>
<?php if($recoveryDenied):?><p role="alert"><?=e($recoveryDenied)?></p><?php endif;?>
<?php if($userWrite&&$r['user_Type']==='Student'&&(int)($r['lock_var']??0)===1):?>
<?php if($recoveryVersion===null):?>
<form method="get" class="user-profile-unlock"><input type="hidden" name="user_id" value="<?=e($id)?>"><button type="submit" name="recovery_review" value="1">Send Password Reset Code</button></form>
<?php else:?>
<form method="post" class="user-profile-unlock" aria-label="Send password reset code">
<?php users84_tokens(users84_nonce(['action'=>'profile-reset-code','user_id'=>$id,'version'=>$recoveryVersion]));?>
<input type="hidden" name="action" value="send-reset-code"><input type="hidden" name="user_id" value="<?=e($id)?>"><input type="hidden" name="version" value="<?=e($recoveryVersion)?>">
<label><input type="checkbox" name="confirm_send" value="1" required><span>Send a code to this student’s registered email. This does not unlock the account.</span></label>
<button type="submit">Send Password Reset Code</button>
</form>
<?php endif;endif;?>
<?php if(!$userWrite):?><p class="user-profile-note">Read-only Admin: account changes are unavailable.</p><?php endif;?>
<?php endif;?>
</section>
<?php endforeach;?>
</div>
<?php foreach($r['integrity_Notes']as$issue):?><p class="user-profile-note" role="status"><?=e($issue)?></p><?php endforeach;?>
<?php endif;?>
</div>
<?php page_end();?>
