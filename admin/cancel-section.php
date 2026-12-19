<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/layout.php';require_role(['Admin']);require_once __DIR__.'/../includes/admin.php';require_admin($pdo);require_once __DIR__.'/../includes/section-cancellation.php';
if (isset($_GET['staffing_batch'])) {
 require_once __DIR__.'/../includes/spring-staffing-page.php';
 spring_staffing_page($pdo); exit;
}
header('Cache-Control: no-store, private');$path='admin/cancel-section.php';$service=new SectionCancellation($pdo,(int)$_SESSION['user_id']);$crn=0;$preview=null;$error='';$_SESSION['cancel_csrf']??=bin2hex(random_bytes(32));
try{
 if(isset($_GET['crn'])){$v=$_GET['crn'];if(!is_string($v)||!preg_match('/^[1-9][0-9]{0,9}$/D',$v)||(int)$v>2147483647)throw new InvalidArgumentException('Choose an exact valid section CRN.');$crn=(int)$v;}
 if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD','POST'],true)){http_response_code(405);exit;}
 if($_SERVER['REQUEST_METHOD']==='POST'){
  $n=$_POST['nonce']??null;$scope=is_string($n)?($_SESSION['cancel_nonces'][$n]??null):null;if(is_string($n))unset($_SESSION['cancel_nonces'][$n]);
  if(!is_array($scope)||$scope['crn']!==$crn||!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['cancel_csrf'],$_POST['csrf'])){http_response_code(403);throw new DomainException('This cancellation form expired or was already used. Review a fresh form.');}
  if(array_diff(array_keys($_POST),['csrf','nonce','version','reason','confirm'])||!is_string($_POST['version']??null)||!hash_equals($scope['version'],$_POST['version'])||!is_string($_POST['reason']??null))throw new DomainException('Complete the reviewed cancellation form.');
  $r=$service->save($crn,$_POST['version'],$_POST['reason'],($_POST['confirm']??null)==='1',$scope['key']);$_SESSION['cancel_notice']='Section cancelled. '.$r['notices'].' high-importance notification(s) queued for durable delivery.';header('Location: '.app_url($path).'?crn='.$crn,true,303);exit;
 }
 if($crn)$preview=$service->preview($crn);
}catch(InvalidArgumentException$e){http_response_code(400);$error=$e->getMessage();}catch(DomainException$e){if(http_response_code()!==403)http_response_code(422);$error=$e->getMessage();}catch(Throwable){http_response_code(503);$error='The cancellation could not be completed. Review a fresh form; no partial action was committed.';}
$notice=$_SESSION['cancel_notice']??'';unset($_SESSION['cancel_notice']);page_start('Cancel Under-Enrolled Section','Admin',$path);if($error)echo'<p role="alert">'.e($error).'</p>';if($notice)echo'<p role="status">'.e($notice).'</p>';
?>
<p>Before a semester starts, a Write Admin may cancel a section with fewer than five registered students. This removes only eligible ungraded registrations, preserves the section and cancellation evidence, and queues high-importance notices. No replacement registration is made.</p>
<form method="get"><label for="cancel-crn">Exact section CRN</label><input id="cancel-crn" name="crn" inputmode="numeric" required value="<?=e($crn?:'')?>"><button>Review Section</button></form>
<?php if($preview):$s=$preview['context']['section'];?><h2><?=e($s['course_ID'].' · CRN '.$crn.' · '.$preview['context']['term'])?></h2><p><?=e(count($preview['enrollments']))?> registered student(s). Approved semester start: <?=e($preview['calendar']['start'])?>.</p><?php foreach($preview['issues']as$i):?><p role="note"><?=e($i)?></p><?php endforeach;?>
<?php $q=$pdo->prepare("SELECT delivery_State,COUNT(*) n FROM NB_NotificationOutbox o JOIN NB_SectionCancellation c USING(cancellation_ID) WHERE c.CRN=? GROUP BY delivery_State");$q->execute([$crn]);foreach($q as$n):?><p>Notification <?=e($n['delivery_State'])?>: <?=e($n['n'])?></p><?php endforeach;?>
<?php if(!$preview['issues']):$nonce=bin2hex(random_bytes(24));$_SESSION['cancel_nonces'][$nonce]=['crn'=>$crn,'version'=>$preview['version'],'key'=>bin2hex(random_bytes(16))];while(count($_SESSION['cancel_nonces'])>10)array_shift($_SESSION['cancel_nonces']);?>
<form method="post" data-section-cancellation><fieldset<?=admin_can_write($pdo,(int)$_SESSION['user_id'])?'':' disabled'?>><legend>Confirm pre-semester cancellation</legend><?php foreach(['csrf'=>$_SESSION['cancel_csrf'],'nonce'=>$nonce,'version'=>$preview['version']]as$k=>$v):?><input type="hidden" name="<?=e($k)?>" value="<?=e($v)?>"><?php endforeach;?>
<label for="cancel-reason">Reason and authorization reference</label><textarea id="cancel-reason" name="reason" maxlength="1000" required></textarea><label><input type="checkbox" name="confirm" value="1" required>I confirm cancellation of this exact under-enrolled section and notification of all enrolled students.</label><button>Cancel Section and Queue Notices</button></fieldset></form>
<?php endif;endif;page_end();?>
