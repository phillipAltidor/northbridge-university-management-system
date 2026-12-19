<?php
require __DIR__.'/../includes/admin-users-page.php';
require_once __DIR__.'/../includes/admin-user-directory.php';
if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD','POST'],true)){http_response_code(405);exit('Unsupported request.');}
$pdo->exec("SET time_zone='+00:00'");$error='';$snapshot=null;$record=null;$id=0;$values=[];$history=[];$note='';$notice=$_SESSION['update_user_notice']??'';unset($_SESSION['update_user_notice']);
try{
 $raw=$_SERVER['REQUEST_METHOD']==='POST'?($_POST['user_id']??null):($_GET['user_id']??null);
 if($raw!==null){$id=AdminUsers::id($raw);$snapshot=$users->editable($id);$record=$snapshot['record'];$values=$record;}
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!$record)throw new AdminUsersDenied('Select a valid user record.');$version=$_POST['record_version']??null;if(!is_string($version))throw new AdminUsersDenied('Review a fresh user record.');users84_take(['action'=>'update','id'=>$id,'version'=>$version]);
  if(($_POST['confirm']??null)!=='1')throw new AdminUsersDenied('Confirm that the user requested these changes.');$note=is_string($_POST['request_note']??null)?$_POST['request_note']:'';$input=array_diff_key($_POST,array_flip(['user_id','form_token','user_nonce','record_version','request_note','confirm']));$users->update($id,$input,$version,$note);
  if($id===(int)$_SESSION['user_id']){$_SESSION['email']=$input['user_Email'];$_SESSION['name']=$input['first_Name'].' '.$input['last_Name'];}$_SESSION['update_user_notice']='User information updated successfully.';header('Location: '.app_url('admin/update-user.php').'?user_id='.$id,true,303);exit;
 }
}catch(Throwable$e){$error=users84_error($e);}
if($record){$q=$pdo->prepare('SELECT log_ID,admin_ID,updated_At,request_Note,before_Data,after_Data FROM User_Update_Log WHERE user_ID=? ORDER BY log_ID DESC LIMIT 20');$q->execute([$id]);$history=$q->fetchAll();}
$search='';$scope='';$searchError='';$results=null;
if(in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true))try{
 $search=users84_query('q','',255);$scope=users84_query('scope');
 if(!array_key_exists($scope,AdminUserDirectory::SCOPES))throw new AdminUsersDenied('Select a valid user role.');
 if(isset($_GET['q'])||isset($_GET['scope'])){
  [$searchRole,$searchLevel]=array_pad(explode(':',$scope,2),2,'');
  $results=$users->directory($search,$searchRole,$searchLevel,AdminUsers::id(users84_query('page','1')));
 }
}catch(Throwable$e){$searchError=users84_error($e);}
page_start('Update User Information','Admin','admin/update-user.php');
?>
<link rel="stylesheet" href="<?=e(app_url('assets/css/admin-user-directory.css'))?>">
<link rel="stylesheet" href="<?=e(app_url('assets/css/admin-update-user.css'))?>">
<div class="update-user-page">
<?php if($record):?><p><a href="<?=e(app_url('admin/user-profile.php'))?>?user_id=<?=e($id)?>">View Profile</a></p><?php endif;?>
<?php if($error):?><p id="update-user-error" role="alert" tabindex="-1" autofocus><?=e($error)?></p><?php endif;?><?php if($notice):?><p role="status"><?=e($notice)?></p><?php endif;?>
<?php if($searchError):?><p role="alert"><?=e($searchError)?></p><?php endif;?>
<form method="get" class="users-directory-filters">
 <div class="portal-field users-search-field"><label for="update-user-search">Name, user ID or university email</label><input id="update-user-search" type="search" name="q" maxlength="255" value="<?=e($search)?>"></div>
 <div class="portal-field"><label for="update-user-role">Role / Student level</label><select id="update-user-role" name="scope"><?php foreach(AdminUserDirectory::SCOPES as$key=>$label):?><option value="<?=e($key)?>"<?=$scope===$key?' selected':''?>><?=e($label)?></option><?php endforeach;?></select></div>
 <div class="users-directory-actions"><button type="submit">Search Users</button><a href="<?=e(app_url('admin/update-user.php'))?>">Clear Search</a></div>
</form>
<?php if($results):?>
<p role="status" data-update-search-total="<?=e($results['total'])?>"><?=e($results['total'])?> users · Page <?=e($results['page'])?> of <?=e($results['pages'])?></p>
<?php if($results['rows']):?><div class="portal-table-scroll" role="region" aria-label="User search results" tabindex="0"><table><caption>Select a user to review requested changes</caption><thead><tr><th scope="col">User ID</th><th scope="col">Full Name</th><th scope="col">University Email</th><th scope="col">Role</th><th scope="col">Action</th></tr></thead><tbody>
<?php foreach($results['rows']as$r):?><tr data-update-search-id="<?=e($r['user_ID'])?>"><td><?=e($r['user_ID'])?></td><td><?=e(implode(' ',array_filter([$r['first_Name'],$r['middle_Name'],$r['last_Name']])))?></td><td><?=e($r['user_Email']??'Not configured')?></td><td><?=e(AdminUsers::ROLES[$r['user_Type']]??$r['user_Type'])?></td><td><a aria-label="<?=e('Select user '.$r['user_ID'])?>" href="<?=e(app_url('admin/update-user.php').'?'.http_build_query(['user_id'=>$r['user_ID'],'q'=>$search,'scope'=>$scope,'page'=>$results['page']]))?>">Select User</a></td></tr><?php endforeach;?></tbody></table></div>
<nav aria-label="User search pages"><?php foreach(['Previous'=>$results['page']-1,'Next'=>$results['page']+1]as$label=>$page):if($page<1||$page>$results['pages'])continue;?><a href="<?=e(app_url('admin/update-user.php').'?'.http_build_query(['q'=>$search,'scope'=>$scope,'page'=>$page]))?>"><?=e($label)?></a> <?php endforeach;?></nav>
<?php else:?><p>No matching users. Try another name, user ID or university email.</p><?php endif;endif;?>
<?php if($record):?>
<section class="update-user-heading"><h2>User <?=e($id)?> · <?=e(AdminUsers::ROLES[$record['user_Type']]??$record['user_Type'])?></h2></section>
<?php if(!$userWrite):?><p class="update-user-readonly">Read-only Admin: requested changes cannot be saved.</p><?php endif;?>
<form method="post" class="update-user-form" data-update-user>
<?php users84_tokens(users84_nonce(['action'=>'update','id'=>$id,'version'=>$snapshot['version']]));?><input type="hidden" name="user_id" value="<?=e($id)?>"><input type="hidden" name="record_version" value="<?=e($snapshot['version'])?>">
<?php $fieldLabels=['first_Name'=>'First Name','middle_Name'=>'Middle Name','last_Name'=>'Last Name','gender'=>'Gender','DOB'=>'Date of Birth','street'=>'Street Address','city'=>'City','state'=>'State','zip_Code'=>'ZIP Code','user_Email'=>'University Email'];
foreach(['Personal Information'=>['first_Name','middle_Name','last_Name','gender','DOB'],'Contact Information'=>['street','city','state','zip_Code','user_Email']] as $title=>$fields):?>
<fieldset class="update-user-card"<?=$userWrite?'':' disabled'?>><legend><?=e($title)?></legend><div class="update-user-fields">
<?php foreach($fields as$key):if(!array_key_exists($key,AdminUsers::EDIT))continue;$max=AdminUsers::EDIT[$key];?><div class="portal-field"><label for="edit-<?=e($key)?>"><?=e($fieldLabels[$key])?><?=$key==='middle_Name'?' (optional)':''?></label><input id="edit-<?=e($key)?>" name="<?=e($key)?>" type="<?=$key==='DOB'?'date':($key==='user_Email'?'email':'text')?>" maxlength="<?=e($max)?>" value="<?=e($values[$key]??'')?>"<?=$key==='middle_Name'?'':' required'?>></div><?php endforeach;?>
</div></fieldset><?php endforeach;?>
<fieldset class="update-user-card update-user-request"<?=$userWrite?'':' disabled'?>><legend>Requested Changes</legend>
<div class="portal-field"><label for="request-note">User’s Requested Change</label><textarea id="request-note" name="request_note" maxlength="1000" rows="4" required><?=e($note)?></textarea></div>
<label class="update-user-confirm"><input type="checkbox" name="confirm" value="1" required><span>I confirm this user requested the changes. User ID, role, security level and academic records remain protected.</span></label>
<button type="submit">Save Update</button></fieldset></form>
<section class="update-user-card update-user-history" aria-labelledby="update-history-title"><h2 id="update-history-title">Update History</h2>
<?php if(!$history):?><p class="update-user-empty">No updates recorded.</p><?php endif;?>
<?php foreach($history as$log):$before=json_decode($log['before_Data'],true);$after=json_decode($log['after_Data'],true);?><details><summary><?=e($log['updated_At'].' UTC · Admin '.$log['admin_ID'])?></summary><p><?=e($log['request_Note'])?></p><div class="portal-table-scroll"><table><caption>Requested Changes</caption><thead><tr><th scope="col">Field</th><th scope="col">Before</th><th scope="col">After</th></tr></thead><tbody><?php foreach(AdminUsers::EDIT as$key=>$max):if(($before[$key]??null)===($after[$key]??null))continue;?><tr><th scope="row"><?=e($fieldLabels[$key]??str_replace('_',' ',$key))?></th><td><?=e($before[$key]??'')?></td><td><?=e($after[$key]??'')?></td></tr><?php endforeach;?></tbody></table></div></details><?php endforeach;?></section><?php endif;?>
</div><?php page_end();?>
