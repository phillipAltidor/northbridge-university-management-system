<?php
declare(strict_types=1);
require_once __DIR__.'/layout.php';require_role(['Admin']);require_once __DIR__.'/admin.php';require_admin($pdo);
require_once __DIR__.'/section-management.php';$pdo->exec("SET time_zone = '+00:00'");header('Cache-Control: no-store, private');
$mode=$sectionAction??'section';$assigningFaculty=$mode==='faculty';$path=$assigningFaculty?'admin/update-faculty-section.php':'admin/edit-section.php';$title=$assigningFaculty?'Assign / Update Faculty':'Update Course Section';
$method=$_SERVER['REQUEST_METHOD'];if(!in_array($method,['GET','HEAD','POST'],true)){http_response_code(405);header('Allow: GET, HEAD, POST');exit('Unsupported section action.');}
$parse=static fn($v)=>is_string($v)&&ctype_digit($v)&&strlen($v)<=10&&(int)$v>0&&(int)$v<=2147483647?(int)$v:null;
$input=$method==='POST'?$_POST:$_GET;$crn=isset($input['crn'])?$parse($input['crn']):null;
$facultyAction=$assigningFaculty?($input['faculty_action']??(($sectionEntry??'')==='add'?'add':'update')):null;
if($assigningFaculty&&(!is_string($facultyAction)||!in_array($facultyAction,['add','update'],true))){http_response_code(400);exit('Select a valid Faculty action.');}
$formScope=$path.($assigningFaculty?':'.$facultyAction:'');
if(isset($input['crn'])&&$crn===null){http_response_code(400);exit('Select a valid course section.');}
if($method==='POST'&&$crn===null){http_response_code(400);exit('Select a valid course section.');}
$_SESSION['section_management_csrf']??=bin2hex(random_bytes(32));$service=new SectionManagement($pdo,(int)$_SESSION['user_id']);$error='';$context=null;
if($crn!==null){try{if(section_cancelled($pdo,$crn))throw new DomainException('This section is not offered and is unavailable for changes.');$context=$service->context($crn);}catch(DomainException$e){http_response_code(404);$error=$e->getMessage();}}
if($method==='POST'&&$context){
    $token=$_POST['form_token']??null;$nonce=$_POST['nonce']??null;
    if(!is_string($token)||!hash_equals($_SESSION['section_management_csrf'],$token)||!is_string($nonce)||($_SESSION['section_management_nonces'][$nonce]??null)!==$formScope.':'.$crn){http_response_code(403);$error='This form has expired. Reload before saving.';}
    else{
        unset($_SESSION['section_management_nonces'][$nonce]);$version=$_POST['record_version']??null;
        try{
            if(!is_string($version)||!preg_match('/^[a-f0-9]{64}$/D',$version))throw new DomainException('Invalid section version. Reload before saving.');
            $fields=$mode==='faculty'?['faculty_ID']:['faculty_ID','room_ID','course_ID','section_No','time_Slot_ID'];$changes=[];
            foreach($fields as$field){if(!array_key_exists($field,$_POST))throw new DomainException('Complete all required section fields.');$changes[$field]=$_POST[$field];}
            if($mode==='faculty')foreach(['room_ID','course_ID','section_No','time_Slot_ID','semester_ID']as$field)if(array_key_exists($field,$_POST))throw new DomainException('Only the Faculty assignment can be changed in this form.');
            if($assigningFaculty&&($_POST['confirm_assignment']??null)!=='1')throw new DomainException('Confirm the Faculty assignment before saving. Selecting different Faculty replaces the current assignment.');
            $service->update($crn,$version,$changes,$mode);$_SESSION['section_management_notice']=$assigningFaculty?'Faculty assignment saved successfully.':'Course section updated successfully.';
            header('Location: '.app_url($path).'?crn='.$crn.($assigningFaculty?'&faculty_action='.$facultyAction:''),true,303);exit;
        }catch(DomainException$e){http_response_code(422);$error=$e->getMessage();}catch(PDOException$e){http_response_code(503);$error='The section could not be saved. No changes were committed. Reload and try again.';}
        $context=$service->context($crn);
    }
}
$notice=$_SESSION['section_management_notice']??'';unset($_SESSION['section_management_notice']);page_start($title,'Admin',$path);
echo '<link rel="stylesheet" href="'.e(app_url('assets/css/section-search.css')).'">';
if($error)echo '<p role="alert" tabindex="-1" autofocus>'.e($error).'</p>';if($notice)echo '<p role="status">'.e($notice).'</p>';
?>
<?php if($assigningFaculty):?><form method="get" action="<?=e(app_url($path))?>" class="faculty-action-switch" aria-label="Faculty assignment action">
<?php if($crn!==null):?><input type="hidden" name="crn" value="<?=e($crn)?>"><?php elseif(isset($_GET['semester_id'])&&$parse($_GET['semester_id'])!==null):?><input type="hidden" name="semester_id" value="<?=e($parse($_GET['semester_id']))?>"><?php endif;?>
<?php foreach(['add'=>'Add Faculty','update'=>'Update Faculty']as$action=>$label):?><button type="submit" name="faculty_action" value="<?=e($action)?>" aria-pressed="<?=$facultyAction===$action?'true':'false'?>"><?=e($label)?></button><?php endforeach;?></form><?php endif;?>
<?php if(!$assigningFaculty):?><p><a href="<?=e(app_url('admin/master-schedule.php'))?>">Master Schedule</a></p><?php endif;?>
<?php if(!$context||$assigningFaculty):
$term=$context?(int)$context['section']['semester_ID']:$parse($_GET['semester_id']??'');$terms=$pdo->query("SELECT semester_ID,semester_Name FROM Semester WHERE semester_Name IN ('Fall 2026','Spring 2027') ORDER BY semester_ID")->fetchAll();if(!$term&&$terms)$term=(int)$terms[0]['semester_ID'];
$q=$pdo->prepare("SELECT cs.CRN,cs.course_ID,cs.section_No,c.course_Name,s.semester_Name FROM Course_Section cs JOIN Course c USING(course_ID) JOIN Semester s USING(semester_ID) WHERE cs.semester_ID=? AND s.semester_Name IN ('Fall 2026','Spring 2027')".section_active_sql($pdo,'cs.')." ORDER BY cs.CRN");$q->execute([$term]);$sections=academic_portal_source_labels($pdo,$q->fetchAll());?>
<form method="get"><?php if($assigningFaculty):?><input type="hidden" name="faculty_action" value="<?=e($facultyAction)?>"><?php endif;?><label for="semester_id">Semester</label><select id="semester_id" name="semester_id"><?php foreach($terms as$t):?><option value="<?=e($t['semester_ID'])?>"<?=(int)$t['semester_ID']===$term?' selected':''?>><?=e($t['semester_Name'])?></option><?php endforeach;?></select><button>View Sections</button></form>
<form method="get" data-section-selection data-course-selection><?php if($assigningFaculty):?><input type="hidden" name="faculty_action" value="<?=e($facultyAction)?>"><?php endif;?><label for="crn">Course Section</label><select id="crn" name="crn"><?php foreach($sections as$s):?><option value="<?=e($s['CRN'])?>"<?=(int)$s['CRN']===$crn?' selected':''?>><?=e('CRN '.$s['CRN'].' · '.($s['display_course_ID']??$s['course_ID']).' · '.$s['course_Name'].' · Section '.$s['section_No'])?></option><?php endforeach;?></select><button<?=!$sections?' disabled':''?>>Open Section</button></form>
<?php endif;if($context):$s=$context['section'];$version=SectionManagement::version($context);$nonce=bin2hex(random_bytes(24));$_SESSION['section_management_nonces'][$nonce]=$formScope.':'.$crn;while(count($_SESSION['section_management_nonces'])>10)array_shift($_SESSION['section_management_nonces']);
$faculty=$pdo->query('SELECT f.faculty_ID,u.first_Name,u.last_Name FROM Faculty f JOIN User u ON u.user_ID=f.faculty_ID ORDER BY u.last_Name,u.first_Name')->fetchAll();$rooms=$pdo->query("SELECT r.room_ID,r.room_Number,b.Bldg_Name FROM Room r JOIN Building b USING(Bldg_ID) WHERE r.room_Type IN ('Lecture','Lab') ORDER BY b.Bldg_Name,r.room_Number")->fetchAll();$readonly=($GLOBALS['admin_security_level']??null)==='Read-Only';?>
<h2><?=e($context['term'])?> · CRN <?=e($crn)?></h2>
<p>Course <?=e(schedule_course_label($s['course_ID']))?> · Section <?=e($s['section_No'])?>. Course identity and reviewed meeting times are protected.</p>
<?php if($assigningFaculty):$currentFaculty=array_values(array_filter($faculty,static fn($f)=>(int)$f['faculty_ID']===(int)$s['faculty_ID']))[0]??null;?><p><strong>Current Faculty:</strong> <?=e($currentFaculty?$currentFaculty['faculty_ID'].' · '.$currentFaculty['first_Name'].' '.$currentFaculty['last_Name']:'Assignment requires review')?></p><?php endif;?>
<form method="post" action="<?=e(app_url($path))?>" data-section-management data-section-selection data-faculty-selection><fieldset<?=$readonly?' disabled':''?>><legend><?=e($assigningFaculty?($facultyAction==='add'?'Add Faculty to Course Section':'Update Faculty for Course Section'):$title)?></legend>
<?php foreach(['crn'=>$crn]+($assigningFaculty?['faculty_action'=>$facultyAction]:[])+['form_token'=>$_SESSION['section_management_csrf'],'nonce'=>$nonce,'record_version'=>$version]as$k=>$v):?><input type="hidden" name="<?=e($k)?>" value="<?=e($v)?>"><?php endforeach;?>
<?php if($mode==='section'):foreach(['course_ID','section_No','time_Slot_ID']as$k):?><input type="hidden" name="<?=e($k)?>" value="<?=e($s[$k])?>"><?php endforeach;endif;?>
<label for="faculty_ID">Assigned Faculty</label><select id="faculty_ID" name="faculty_ID" required><?php foreach($faculty as$f):?><option value="<?=e($f['faculty_ID'])?>"<?=(int)$f['faculty_ID']===(int)$s['faculty_ID']?' selected':''?>><?=e($f['faculty_ID'].' · '.$f['first_Name'].' '.$f['last_Name'])?></option><?php endforeach;?></select>
<?php if($mode==='section'):?><label for="room_ID">Teaching Room</label><select id="room_ID" name="room_ID" required><?php foreach($rooms as$room):?><option value="<?=e($room['room_ID'])?>"<?=$room['room_ID']===$s['room_ID']?' selected':''?>><?=e($room['Bldg_Name'].' / '.$room['room_Number'].' · '.$room['room_ID'])?></option><?php endforeach;?></select><?php endif;?>
<p>Available / Total Seats: <?=e($context['capacity']-schedule_enrolled_count($pdo,(int)$s['semester_ID'],$crn))?> / <?=e($context['capacity'])?></p>
<?php if($assigningFaculty):?><label for="confirm_assignment"><input id="confirm_assignment" type="checkbox" name="confirm_assignment" value="1" required> Confirm this assignment. A different Faculty selection replaces the current assignment.</label><?php endif;?>
<button type="submit"><?= $assigningFaculty?($facultyAction==='add'?'Add Faculty':'Update Faculty'):'Save Changes' ?></button></fieldset></form>
<h2>Section History</h2>
<?php $q=$pdo->prepare('SELECT admin_ID,updated_At,before_Data,after_Data FROM Course_Section_Update_Log WHERE CRN=? ORDER BY log_ID DESC LIMIT 20');$q->execute([$crn]);$history=$q->fetchAll();if(!$history):?><p>No section changes recorded.</p><?php endif;?>
<?php foreach($history as$entry):$before=json_decode($entry['before_Data'],true);$after=json_decode($entry['after_Data'],true);?>
<details><summary><?=e($entry['updated_At'])?> UTC · Admin ID <?=e($entry['admin_ID'])?></summary><table><caption>Recorded section changes</caption><thead><tr><th scope="col">Field</th><th scope="col">Before</th><th scope="col">After</th></tr></thead><tbody>
<?php if(is_array($before)&&is_array($after)):foreach(['course_ID','section_No','faculty_ID','time_Slot_ID','room_ID','available_Seats']as$field):if(($before[$field]??null)===($after[$field]??null))continue;?><tr><th scope="row"><?=e($field)?></th><td><?=e($before[$field]??'None')?></td><td><?=e($after[$field]??'None')?></td></tr><?php endforeach;else:?><tr><td colspan="3">Historical change details require review.</td></tr><?php endif;?></tbody></table></details>
<?php endforeach;endif;?><script src="<?=e(app_url('assets/js/section-search.js'))?>" defer></script><?php page_end(); ?>
