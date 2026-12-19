<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/layout.php';
require_role(['Admin']);
require_once __DIR__.'/../includes/admin.php';
require_admin($pdo);
require_once __DIR__.'/../includes/graduate/OriginalTransitionService.php';
use Northbridge\Graduate\OriginalTransitionService;
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
$method=$_SERVER['REQUEST_METHOD']??'GET';
if(!in_array($method,['GET','HEAD','POST'],true)){http_response_code(405);header('Allow: GET, HEAD, POST');exit('Unsupported transition action.');}
$input=$method==='POST'?$_POST:$_GET;
$allowed=$method==='POST'?['request','plan_hash','csrf','nonce','confirm']:['request'];
$hash=$input['request']??'';$view=null;$error='';$notice=$_SESSION['graduate_transition_notice']??'';unset($_SESSION['graduate_transition_notice']);
if(array_diff(array_keys($input),$allowed)||!is_string($hash)||($hash!==''&&!preg_match('/^[a-f0-9]{64}$/D',$hash))){http_response_code(400);exit('Select an exact reviewed transition approval.');}
$_SESSION['graduate_transition_csrf']??=bin2hex(random_bytes(32));
$service=new OriginalTransitionService($pdo,(int)$_SESSION['user_id']);
try{
    if($hash!=='')$view=$service->inspect($hash);
    if($method==='POST'){
        $nonce=$input['nonce']??null;$csrf=$input['csrf']??null;$plan=$input['plan_hash']??null;
        if($hash===''||!is_string($csrf)||!hash_equals($_SESSION['graduate_transition_csrf'],$csrf)||!is_string($nonce)||!is_string($plan)||!preg_match('/^[a-f0-9]{64}$/D',$plan)||($_SESSION['graduate_transition_nonces'][$nonce]??null)!==[$hash,$plan]){
            http_response_code(403);$error='This transition form expired. Reload before trying again.';
        }else{
            unset($_SESSION['graduate_transition_nonces'][$nonce]);
            if(($input['confirm']??null)!=='1')throw new DomainException('Confirm the exact reviewed prospective assignment.');
            $service->execute($hash,$nonce,$plan);
            $_SESSION['graduate_transition_notice']='The reviewed prospective assignment was recorded. Original academic records and account access were preserved.';
            header('Location: '.app_url('admin/graduate-transitions.php').'?'.http_build_query(['request'=>$hash]),true,303);exit;
        }
    }
}catch(DomainException $e){http_response_code($method==='POST'?422:403);$error=$e->getMessage();}
catch(Throwable){http_response_code(503);$error='Graduate transition review is unavailable. No changes were committed.';}
$security=admin_security_level($pdo,(int)$_SESSION['user_id']);
page_start('Graduate Program Transitions','Admin','admin/graduate-transitions.php');
?>
<p>A prospective graduate assignment preserves the student's recorded legacy major, department, years and academic history. It does not authorize registration, grading or graduation.</p>
<?php if($error):?><p class="alert error" role="alert"><?=e($error)?></p><?php endif;?>
<?php if($notice):?><p class="alert success" role="status"><?=e($notice)?></p><?php endif;?>
<form method="get" class="portal-form portal-card">
<label for="transition-approval">Reviewed transition approval hash</label>
<input id="transition-approval" name="request" value="<?=e($hash)?>" pattern="[a-f0-9]{64}" maxlength="64" required autocomplete="off">
<button class="btn" type="submit">Review Transition</button>
</form>
<?php if($hash===''&&!$error):?><p>No transition selected. An operator-reviewed, person-specific approval packet is required. This form cannot create academic authority.</p><?php endif;?>
<?php if($view):$summary=$view['summary']??$view;$plan=$view['plan']??[];?>
<section class="portal-card" aria-labelledby="transition-summary">
<h2 id="transition-summary">Reviewed prospective assignment</h2>
<dl>
<dt>Student ID</dt><dd><?=e($summary['studentId']??$plan['studentId']??'Requires review')?></dd>
<dt>Target program</dt><dd><?=e($summary['programName']??'Requires review')?></dd>
<dt>Immutable program version</dt><dd><?=e($summary['programKey']??$plan['programKey']??'Requires review')?></dd>
<dt>Effective academic term</dt><dd><?=e(isset($summary['effectiveTerm'])?Northbridge\Graduate\CourseVersion::termLabel((int)$summary['effectiveTerm']):'Requires review')?></dd>
<dt>Recorded legacy major ID</dt><dd><?=e($summary['legacyMajorId']??$plan['legacyMajorId']??'Requires review')?> — preserved</dd>
<dt>Recorded department ID</dt><dd><?=e($summary['recordedDepartmentId']??$plan['recordedDepartmentId']??'Requires review')?> — preserved</dd>
</dl>
<?php if(!empty($view['bindingOnly'])):?><p role="note">This person-specific approval permits program binding only. Admission, registration, progression, grading and graduation clearance remain separately restricted. The published curriculum is unchanged.</p><?php endif;?>
<?php if(!empty($view['receipt'])):?><p role="status">This approved transition has already been recorded. Duplicate execution is unavailable.</p>
<?php elseif($security==='Write'&&is_string($view['planHash']??null)):$nonce=bin2hex(random_bytes(24));$_SESSION['graduate_transition_nonces'][$nonce]=[$hash,$view['planHash']];while(count($_SESSION['graduate_transition_nonces'])>10)array_shift($_SESSION['graduate_transition_nonces']);?>
<form method="post" class="portal-form" data-graduate-transition-form>
<input type="hidden" name="request" value="<?=e($hash)?>"><input type="hidden" name="plan_hash" value="<?=e($view['planHash'])?>"><input type="hidden" name="csrf" value="<?=e($_SESSION['graduate_transition_csrf'])?>"><input type="hidden" name="nonce" value="<?=e($nonce)?>">
<label><input type="checkbox" name="confirm" value="1" required> Confirm only this exact approved prospective assignment.</label>
<button class="btn" type="submit">Record Approved Transition</button>
</form>
<?php elseif($security==='Read-Only'):?><p>Read-Only Admin access. Assignment changes are unavailable.</p><?php endif;?>
</section>
<?php endif;page_end();?>
