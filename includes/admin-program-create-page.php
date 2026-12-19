<?php
require __DIR__.'/admin-users-page.php';require_once __DIR__.'/program-management.php';
ProgramManagement::kind($programKind);$label=ucfirst($programKind);$route='admin/create-'.$programKind.'.php';
if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD','POST'],true)){http_response_code(405);header('Allow: GET, HEAD, POST');exit('Unsupported request.');}
$pdo->exec("SET time_zone='+00:00'");$service=new ProgramManagement($pdo,(int)$_SESSION['user_id']);$state=$service->creationState($programKind);$flowStore=$programKind==='major'?'major193_flows':'minor202_flows';[$identityTable,,$identityName]=ProgramManagement::kind($programKind);$creditChoices=$service->creationCreditChoices($programKind);$step='requirements';$flowID='';$flow=null;$error='';$name='';$department='';$selection=['minimumGrade'=>'','credits'=>'','groups'=>[['type'=>'all-courses','courseIDs'=>[''],'minimumGrade'=>'','minimumCredits'=>'','minimumCount'=>'']]];
$notice=$_SESSION['program192_notice'][$programKind]??null;unset($_SESSION['program192_notice'][$programKind]);
try{
 {
  $step=users84_query('step','details',20);$flowID=users84_query('flow','',64);if(!in_array($step,['details','requirements'],true))throw new DomainException('Select a valid '.$programKind.' creation step.');
  foreach($_SESSION[$flowStore]??[]as$id=>$saved)if(($saved['expires']??0)<time())unset($_SESSION[$flowStore][$id]);
  if($flowID!==''){$flow=$_SESSION[$flowStore][$flowID]??null;if(!preg_match('/^[a-f0-9]{48}$/D',$flowID)||!is_array($flow)||($flow['actor']??null)!==(int)$_SESSION['user_id']||($flow['database']??null)!==$pdo->query('SELECT DATABASE()')->fetchColumn())throw new DomainException('This '.$programKind.' creation step expired. Start again from Create '.$label.'.');$name=$flow['name'];$department=(string)$flow['department'];$selection=$flow['selection'];}
  if($step==='requirements'&&!$flow)throw new DomainException('Enter the '.$programKind.' details before selecting requirements.');
 }
}catch(DomainException$e){http_response_code(409);page_start('Create '.$label,'Admin',$route);?><p role="alert"><?=e($e->getMessage())?></p><a href="<?=e(app_url($route))?>">Create <?=e($label)?></a><?php page_end();return;}
$scope=['program193'=>$programKind,'step'=>$step,'flow'=>$flowID,'state'=>$flow['state']??$state,'credits'=>ProgramManagement::hash($creditChoices)];
try{if($_SERVER['REQUEST_METHOD']==='POST'){
 users84_take($scope);
 if($step==='details'){
  $users->authorize(true);if(array_diff(array_keys($_POST),['form_token','user_nonce','name','department','credits']))throw new DomainException('Unsupported '.$programKind.' detail fields.');
  if(!is_string($_POST['name']??null)||!is_string($_POST['department']??null)||!is_string($_POST['credits']??null))throw new DomainException('Enter valid '.$programKind.' details.');
  $name=trim($_POST['name']);$department=$_POST['department'];$selection['credits']=$_POST['credits'];if($name===''||mb_strlen($name)>100||preg_match('/[\x00-\x1f\x7f]/u',$name))throw new DomainException('Enter a '.$label.' Name of at most 100 characters.');$dept=ProgramManagement::id($department);$q=$pdo->prepare('SELECT dept_ID FROM Department WHERE dept_ID=?');$q->execute([$dept]);if(!$q->fetchColumn())throw new DomainException('Select an existing department.');if(!in_array($selection['credits'],$creditChoices,true))throw new DomainException('Select a reviewed '.$label.' Credits value.');$q=$pdo->prepare("SELECT 1 FROM `$identityTable` WHERE `$identityName`=?");$q->execute([$name]);if($q->fetchColumn())throw new DomainException('This '.$programKind.' already exists. Use Update '.$label.'.');
  if($flowID!=='')unset($_SESSION[$flowStore][$flowID]);$flowID=bin2hex(random_bytes(24));$_SESSION[$flowStore][$flowID]=['actor'=>(int)$_SESSION['user_id'],'database'=>$pdo->query('SELECT DATABASE()')->fetchColumn(),'name'=>$name,'department'=>$dept,'selection'=>$selection,'state'=>$state,'expires'=>time()+1800];while(count($_SESSION[$flowStore])>8)array_shift($_SESSION[$flowStore]);header('Location: '.app_url($route).'?step=requirements&flow='.$flowID,true,303);exit;
 }
 $allowed=['form_token','user_nonce','requirements','confirm'];if(array_diff(array_keys($_POST),$allowed))throw new DomainException('Unsupported program fields.');
 if(!is_array($_POST['requirements']??null)||strlen(json_encode($_POST['requirements'],JSON_THROW_ON_ERROR))>150000)throw new DomainException('Enter bounded program requirements.');$selection=$_POST['requirements'];
 {if(array_key_exists('credits',$selection)){$selection['credits']=$flow['selection']['credits'];throw new DomainException('Change '.$label.' Credits on the details step.');}$selection['credits']=$flow['selection']['credits'];if(!in_array($selection['credits'],$creditChoices,true))throw new DomainException('The reviewed credit choices changed. Return to '.$label.' Details.');$_SESSION[$flowStore][$flowID]['selection']=$selection;}
 if(($_POST['confirm']??null)!=='1')throw new DomainException('Confirm the program and its requirements before publishing.');
 $result=$service->publishWithRequirements($programKind,$name,ProgramManagement::id($department),$selection,$flow['state']);unset($_SESSION[$flowStore][$flowID]);$_SESSION['program192_notice'][$programKind]=(int)$result['programID'];header('Location: '.app_url($route),true,303);exit;
}}catch(Throwable$e){$error=users84_error($e);}
[$table,$idColumn]=ProgramManagement::kind($programKind);$nextID=(string)$pdo->query("SELECT COALESCE(MAX(`$idColumn`),0)+1 FROM `$table`")->fetchColumn();$departments=$pdo->query('SELECT dept_ID,dept_Name FROM Department ORDER BY dept_Name')->fetchAll();$courses=$service->creationCourses();$grades=['A','A-','B+','B','B-','C+','C','C-','D+','D','D-'];
// All displayed values remain untrusted until the shared service validates them.
$value=static fn($v)=>is_string($v)||is_int($v)||is_float($v)?(string)$v:'';
$gradeSelect=function($name,$id,$selected)use($grades,$value){?><select name="<?=e($name)?>" id="<?=e($id)?>" required><option value="">Select Minimum Grade</option><?php foreach($grades as$grade):?><option value="<?=e($grade)?>"<?=$selected===$grade?' selected':''?>><?=e($grade)?></option><?php endforeach;?></select><?php };
$courseRow=function($gi,$ci,$selected='')use($courses,$value){?><div class="program-course-row" data-program-course><label for="course-<?=e($gi)?>-<?=e($ci)?>">Course<select id="course-<?=e($gi)?>-<?=e($ci)?>" name="requirements[groups][<?=e($gi)?>][courseIDs][]" required><option value="">Select Course</option><?php foreach($courses as$c):?><option value="<?=e($c['id'])?>" data-department="<?=e($c['department'])?>"<?=$selected===$c['id']?' selected':''?>><?=e($c['code'].' · '.$c['title'].' · '.$c['credits'].' credits · '.$c['catalog'].' · ID '.$c['id'])?></option><?php endforeach;?></select></label><button type="button" class="secondary" data-remove-course>Remove Course</button></div><?php };
$groupBlock=function($gi,$g)use($gradeSelect,$courseRow,$value){if(!is_array($g))$g=[];$ids=$g['courseIDs']??[''];if(!is_array($ids)||!$ids)$ids=[''];?><fieldset class="program-requirement-group" data-program-group data-group-index="<?=e($gi)?>"><legend>Course Requirement</legend><div class="program-requirement-fields"><label for="type-<?=e($gi)?>">Requirement Type<select id="type-<?=e($gi)?>" name="requirements[groups][<?=e($gi)?>][type]" data-requirement-type required><?php foreach(['all-courses'=>'Complete All Courses','choose-distinct-courses'=>'Choose a Number of Courses','choose-credits'=>'Choose Credits from Courses']as$k=>$v):?><option value="<?=e($k)?>"<?=($g['type']??'all-courses')===$k?' selected':''?>><?=e($v)?></option><?php endforeach;?></select></label><label for="grade-<?=e($gi)?>">Minimum Course Grade<?php $gradeSelect('requirements[groups]['.$gi.'][minimumGrade]','grade-'.$gi,$g['minimumGrade']??'');?></label><label for="credits-<?=e($gi)?>">Required Credits<input id="credits-<?=e($gi)?>" name="requirements[groups][<?=e($gi)?>][minimumCredits]" type="number" min="0" step="any" required value="<?=e($value($g['minimumCredits']??''))?>"></label><label for="count-<?=e($gi)?>" data-course-count>Required Course Count<input id="count-<?=e($gi)?>" name="requirements[groups][<?=e($gi)?>][minimumCount]" type="number" min="1" step="1" value="<?=e($value($g['minimumCount']??''))?>"></label></div><div data-program-courses><?php foreach(array_values($ids)as$ci=>$id)$courseRow($gi,$ci,$value($id));?></div><div class="program-requirement-actions"><button type="button" class="secondary" data-add-course>Add Course</button><button type="button" class="secondary" data-remove-group>Remove Requirement</button></div></fieldset><?php };
page_start('Create '.$label,'Admin',$route);
?>
<link rel="stylesheet" href="<?=e(app_url('assets/css/admin-program-create.css'))?>">
<?php if(is_int($notice)):?><p role="status"><?=e($label.' and requirements published successfully. '.$label.' ID: '.$notice.'.')?></p><?php endif;?>
<?php if($error):?><p id="program-create-error" role="alert" tabindex="-1" autofocus><?=e($error)?></p><?php endif;?>
<?php if(!$userWrite):?><p>Read-only Admin: program creation is unavailable.</p><?php endif;?>
<form method="post" action="<?=e(app_url($route).('?step='.$step.($flowID!==''?'&flow='.$flowID:'')))?>" class="program-create-page" data-program-create data-program-department="<?=e($department)?>"><fieldset class="portal-edit-form"<?=!$userWrite?' disabled':''?>><?php users84_tokens(users84_nonce($scope));?>
<?php if($step==='details'):?>
<h2><?=e($label)?> Details</h2>
<label for="program-id"><?=e($label)?> ID<input id="program-id" value="<?=e($nextID)?>" readonly aria-label="<?=e($label)?> ID, generated automatically"></label>
<label for="program-name"><?=e($label)?> Name<input id="program-name" name="name" maxlength="100" required value="<?=e($name)?>"></label>
<label for="program-department">Department<select id="program-department" name="department" required><option value="">Select Department</option><?php foreach($departments as$d):?><option value="<?=e($d['dept_ID'])?>"<?=$department===(string)$d['dept_ID']?' selected':''?>><?=e($d['dept_Name'])?></option><?php endforeach;?></select></label>
<?php endif;?>
<?php if($step==='details'):?>
<label for="program-credits">Total <?=e($label)?> Credits<select id="program-credits" name="credits" required><option value="">Select <?=e($label)?> Credits</option><?php foreach($creditChoices as$credit):?><option value="<?=e($credit)?>"<?=($selection['credits']??'')===$credit?' selected':''?>><?=e($credit.' credits')?></option><?php endforeach;?></select></label>
<button>Continue to <?=e($label)?> Requirements</button>
<?php else:?>
<h2><?=e($label)?> Requirements</h2>
<p><?=e($name)?> · <?=e($selection['credits']??'')?> credits</p><a href="<?=e(app_url($route).'?step=details&flow='.$flowID)?>">Back to <?=e($label)?> Details</a>
<label for="program-grade">Program Minimum Grade<?php $gradeSelect('requirements[minimumGrade]','program-grade',$selection['minimumGrade']??'');?></label>
<div data-program-groups><?php $groups=$selection['groups']??[];if(!is_array($groups)||!$groups)$groups=[[]];foreach(array_values($groups)as$gi=>$g)$groupBlock($gi,$g);?></div>
<button type="button" class="secondary" data-add-group>Add Requirement</button>
<label><input type="checkbox" name="confirm" value="1" required>I confirm this <?=e($programKind)?> and its selected requirements.</label>
<button>Publish <?=e($label)?> and Requirements</button>
<?php endif;?>
</fieldset></form>
<?php if($step==='requirements'):?>
<template id="program-course-departments"><option value="">All Departments</option><?php foreach($departments as$d):?><option value="<?=e($d['dept_ID'])?>"><?=e($d['dept_Name'])?></option><?php endforeach;?></template>
<template id="program-group-template"><?php $groupBlock('__GROUP__',[]);?></template>
<template id="program-course-template"><?php $courseRow('__GROUP__','__COURSE__');?></template>
<script src="<?=e(app_url('assets/js/program-create.js'))?>" defer></script>
<?php endif;page_end();?>
