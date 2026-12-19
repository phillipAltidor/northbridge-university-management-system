<?php
require __DIR__.'/../includes/admin-users-page.php';
require_once __DIR__.'/../includes/graduate/IdentityWriter.php';
if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD','POST'],true)){http_response_code(405);exit;}
$error='';$notice='';$reader=new Northbridge\Graduate\Identity($pdo);$packets=$reader->packets();$scope=['action'=>'graduate-identity','approvalDigest'=>Northbridge\Graduate\Identity::hash($packets)];
try{if($_SERVER['REQUEST_METHOD']==='POST'){users84_take($scope);$users->authorize(true);if(array_diff(array_keys($_POST),['form_token','user_nonce','confirm','identity','mapping'])||($_POST['confirm']??null)!=='1'||!is_string($_POST['identity']??null)||!is_string($_POST['mapping']??null))throw new AdminUsersDenied('Confirm the exact approved identity and version packets.');$result=(new Northbridge\Graduate\IdentityWriter($pdo,(int)$_SESSION['user_id']))->publish($_POST['identity'],$_POST['mapping']);$notice='Approved graduate identity/version mapping recorded. No student was assigned and no academic policy was activated.';}}catch(Throwable$e){$error=users84_error($e);}
page_start('Graduate Identity Approvals','Admin','admin/create-user.php');
?>
<p>Execute operator-reviewed identity and version packets only. This does not approve a curriculum, create an account or migrate an existing student.</p>
<p><a href="<?=e(app_url('admin/computing-plan.php'))?>">Review Computer Science curriculum planning</a> — no publication or student-assignment authority.</p>
<?php if($error):?><p role="alert" tabindex="-1" autofocus><?=e($error)?></p><?php endif;?>
<?php if($notice):?><p role="status"><?=e($notice)?></p><?php endif;?>
<?php if(!$packets):?><p>No operator-approved graduate identity packets are available.</p><?php endif;?>
<?php if($userWrite&&$packets):?><form method="post" data-graduate-identity><?php users84_tokens(users84_nonce($scope));?>
<?php foreach(['identity','mapping']as$kind):?><label for="graduate-<?=e($kind)?>"><?=e(ucfirst($kind))?> approval packet</label><select name="<?=e($kind)?>" id="graduate-<?=e($kind)?>" required><option value="">Select exact packet</option><?php foreach($packets as$key=>$packet):if(($packet['payload']['kind']??null)!==$kind)continue;?><option value="<?=e($key)?>"><?=e(($packet['payload']['name']??$packet['payload']['programKey']??'Reviewed packet').' · '.$key)?></option><?php endforeach;?></select><?php endforeach;?>
<label><input type="checkbox" name="confirm" value="1" required>I reviewed the exact source-approved identity and version mapping.</label><button>Record Approved Identity Mapping</button></form><?php endif;?>
<a href="<?=e(app_url('admin/create-user.php'))?>">Create User</a>
<?php page_end();?>
