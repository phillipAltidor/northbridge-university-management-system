<?php
declare(strict_types=1);
require_once __DIR__.'/layout.php';require_role(['Admin']);require_once __DIR__.'/admin.php';require_admin($pdo);
require_once __DIR__.'/admin-grade-management.php';$pdo->exec("SET time_zone='+00:00'");header('Cache-Control: no-store, private');
if(!in_array($gradeCase??null,[76,85],true)){http_response_code(404);exit;}if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD','POST'],true)){http_response_code(405);exit;}
$path=$gradeCase===76?'admin/update-student-grade.php':'admin/change-recorded-grade.php';$title='Manage Student Grades';
$service=new AdminGradeManagement($pdo,(int)$_SESSION['user_id']);$_SESSION['grade_correction_csrf']??=bin2hex(random_bytes(32));$sid=0;$crn=0;$preview=null;$error='';$query='';$students=[];$attempts=[];$level='';$program='';$page=1;$directory=null;
require_once __DIR__.'/admin-enrollment.php';$picker=new AdminEnrollment($pdo,(int)$_SESSION['user_id']);
$id=static function($v):int{if(!is_string($v)||!preg_match('/^[1-9][0-9]{0,9}$/D',$v)||(int)$v>2147483647)throw new InvalidArgumentException('Choose exact valid identifiers.');return(int)$v;};
try{
    if(isset($_GET['student_id']))$sid=$id($_GET['student_id']);if(isset($_GET['crn'])&&($gradeCase!==76||$_GET['crn']!==''))$crn=$id($_GET['crn']);$query=$_GET['q']??'';if(!is_string($query)||mb_strlen($query)>100)throw new InvalidArgumentException('Use a search of at most 100 characters.');
    if($gradeCase===76){$level=$_GET['level']??'';$program=$_GET['program']??'';if(!is_string($level)||!is_string($program))throw new InvalidArgumentException('Select valid student filters.');if(isset($_GET['page']))$page=$id($_GET['page']);}
    if($sid)$selectedStudent=$picker->student($sid,true);
    if($_SERVER['REQUEST_METHOD']==='POST'){
        $nonce=$_POST['nonce']??null;$scope=is_string($nonce)?($_SESSION['grade_correction_nonces'][$nonce]??null):null;if(is_string($nonce))unset($_SESSION['grade_correction_nonces'][$nonce]);
        if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['grade_correction_csrf'],$_POST['csrf'])||!is_array($scope)||$scope['path']!==$path||$scope['sid']!==$sid||$scope['crn']!==$crn){http_response_code(403);$error='This correction form expired or was already used. Review a fresh form.';}
        else{
            if(array_diff(array_keys($_POST),['nonce','csrf','version','grade','reason','confirm','attest'])||($_POST['confirm']??null)!=='1'||($_POST['attest']??null)!=='1')throw new InvalidArgumentException('Confirm the exact correction and reviewed academic authorization.');
            foreach(['version','grade','reason']as$k)if(!is_string($_POST[$k]??null))throw new InvalidArgumentException('Complete the required correction fields.');if(!hash_equals($scope['version'],$_POST['version']))throw new InvalidArgumentException('The reviewed version does not match this form.');
            $result=$service->save($sid,$crn,$gradeCase,$_POST['version'],$_POST['grade'],$_POST['reason'],'operation://admin-grade-correction/'.$scope['key'],true,$scope['key']);$_SESSION['grade_correction_notice']=$result['changed']?'Grade correction committed and released.':'This grade is already recorded. No correction was made.';
            header('Location: '.app_url($path).'?student_id='.$sid.'&crn='.$crn.'#grade-review',true,303);exit;
        }
    }
    if($sid){$q=$pdo->prepare('SELECT h.*,c.course_Name,se.semester_Name FROM Student_History h JOIN Course c USING(course_ID) JOIN Semester se USING(semester_ID) WHERE h.student_ID=? ORDER BY h.semester_ID,h.course_ID,h.CRN');$q->execute([$sid]);$attempts=$q->fetchAll();}
    if($sid&&$crn)$preview=$service->preview($sid,$crn);
    if($gradeCase===76){if(!$sid){$directory=$picker->studentDirectory($query,$level,$program,$page,$crn?:null,true);$students=$directory['rows'];}}else{
    $q=$pdo->prepare("SELECT u.user_ID,u.first_Name,u.last_Name,l.user_Email FROM User u JOIN Student s ON s.student_ID=u.user_ID JOIN Login l ON l.user_ID=u.user_ID WHERE u.user_Type='Student' AND l.user_Type='Student' AND ".AdminEnrollment::CURRENT_STUDENT_SQL." AND (CAST(u.user_ID AS CHAR)=? OR CONCAT_WS(' ',u.first_Name,u.last_Name) LIKE ? ESCAPE '!' OR l.user_Email LIKE ? ESCAPE '!') ORDER BY u.last_Name,u.user_ID LIMIT 25");$like='%'.str_replace(['!','%','_'],['!!','!%','!_'],$query).'%';if($query!==''){$q->execute([$query,$like,$like]);$students=$q->fetchAll();}
    }
}catch(InvalidArgumentException$e){http_response_code(400);$error=$e->getMessage();}catch(DomainException$e){http_response_code(422);$error=$e->getMessage();}catch(PDOException$e){http_response_code(503);$error='The correction could not be processed. No changes were committed. Review a fresh form.';}
$readonly=($GLOBALS['admin_security_level']??null)==='Read-Only';$notice=$_SESSION['grade_correction_notice']??'';unset($_SESSION['grade_correction_notice']);page_start($title,'Admin',$path);
?>
<link rel="stylesheet" href="<?=e(app_url('assets/css/admin-program-tabs.css'))?>">
<nav class="program-editor-tabs" aria-label="Grade management workflows">
<?php foreach([76=>['By Course Section','admin/update-student-grade.php'],85=>['By Student History','admin/change-recorded-grade.php']]as$case=>[$label,$route]):
    $selection=$sid?['student_id'=>$sid]:($query!==''?['q'=>$query]:[]);
    if($sid&&$crn)$selection['crn']=$crn;
    $target=app_url($route).($selection?'?'.http_build_query($selection):'');
?><a href="<?=e($target)?>"<?=$gradeCase===$case?' aria-current="page"':''?>><?=e($label)?></a><?php endforeach;?>
</nav>
<?php
if($error)echo '<p id="grade-review" role="alert" tabindex="-1" autofocus>'.e($error).'</p>';if($notice)echo '<p role="status">'.e($notice).'</p>';
?>
<?php if($gradeCase===76):?>
<link rel="stylesheet" href="<?=e(app_url('assets/css/admin-user-directory.css'))?>">
<?php if(!$sid):?><form method="get" class="users-directory-filters">
<div class="portal-field users-search-field"><label for="enrollment-student">Student name, ID or email</label><input id="enrollment-student" type="search" name="q" maxlength="100" value="<?=e($query)?>"></div>
<div class="portal-field"><label for="enrollment-level">Student Level</label><select id="enrollment-level" name="level"><?php foreach([''=>'All Students','Undergraduate'=>'Undergraduate','Masters'=>"Master’s",'PhD'=>'PhD']as$key=>$label):?><option value="<?=e($key)?>"<?=$level===$key?' selected':''?>><?=e($label)?></option><?php endforeach;?></select></div>
<div class="portal-field"><label for="enrollment-program">Major / Program</label><select id="enrollment-program" name="program"><option value="">All Majors and Programs</option><?php foreach($directory['options']??[]as$option):?><option value="<?=e($option['program_ID'])?>"<?=$program===$option['program_ID']?' selected':''?>><?=e($option['program_Name'])?></option><?php endforeach;?></select></div>
<div class="portal-field"><label for="section-search">Section CRN (optional)</label><input id="section-search" name="crn" inputmode="numeric" value="<?=e($crn?:'')?>"></div>
<div class="users-directory-actions"><button type="submit">Search Students</button><a href="<?=e(app_url($path))?>">Clear Filters</a></div>
</form><?php else:?><p><a href="<?=e(app_url($path))?>">Choose Another Student</a></p><?php endif;?>
<?php if(!$sid&&$directory):?>
<p role="status" data-student-total="<?=e($directory['total'])?>"><?=e($directory['total'])?> <?=$directory['total']===1?'student':'students'?> · Page <?=e($directory['page'])?> of <?=e($directory['pages'])?></p>
<div class="portal-table-scroll" role="region" aria-label="Student selection" tabindex="0"><table><caption>Students</caption><thead><tr><th scope="col">Student ID</th><th scope="col">Full Name</th><th scope="col">University Email</th><th scope="col">Student Level</th><th scope="col">Major / Program</th><th scope="col">Action</th></tr></thead><tbody>
<?php foreach($students as$s):?><tr><td><?=e($s['student_ID'])?></td><td><?=e(implode(' ',array_filter([$s['first_Name'],$s['middle_Name'],$s['last_Name']],static fn($v)=>$v!==null&&$v!=='')))?></td><td class="users-directory-email"><?=e($s['user_Email'])?></td><td><?=e(['Masters'=>"Master’s",'PhD'=>'PhD','Undergraduate'=>'Undergraduate'][$s['degree_Level']]??'Review required')?></td><td><?=e($s['program_Name'])?></td><td><a href="?student_id=<?=e($s['student_ID'])?><?=$crn?'&amp;crn='.e($crn):''?>">Select Student</a></td></tr><?php endforeach;?>
<?php if(!$students):?><tr><td colspan="6">No matching students. Change or clear the filters.</td></tr><?php endif;?></tbody></table></div>
<?php if($directory['pages']>1):?><nav aria-label="Student list pages"><?php foreach(['Previous'=>$directory['page']-1,'Next'=>$directory['page']+1]as$label=>$number):if($number<1||$number>$directory['pages'])continue;$pageQuery=http_build_query(['q'=>$query,'level'=>$level,'program'=>$program,'page'=>$number,'crn'=>$crn?:'']);?><a href="?<?=e($pageQuery)?>"><?=e($label)?></a> <?php endforeach;?></nav><?php endif;?>
<?php endif;?>
<?php if($sid&&isset($selectedStudent)):?><h2><?=e($selectedStudent['student_ID'].' · '.$selectedStudent['first_Name'].' '.$selectedStudent['last_Name'])?></h2><?php if(!$attempts):?><p>No recorded course attempts for this student.</p><?php endif;endif;?>
<?php else:?>
<form method="get"><label for="user-search">Student name, ID or university email</label><input id="user-search" name="q" maxlength="100" value="<?=e($query)?>"><?php if($gradeCase===76):?><label for="section-search">Exact Northbridge section CRN</label><input id="section-search" name="crn" inputmode="numeric" value="<?=e($crn?:'')?>"><?php endif;?><button>Search</button></form>
<?php if($students):?><ul><?php foreach($students as$s):?><li><a href="<?=e(app_url($path).'?student_id='.$s['user_ID'].($crn?'&crn='.$crn:''))?>"><?=e($s['user_ID'].' · '.$s['first_Name'].' '.$s['last_Name'])?></a></li><?php endforeach;?></ul><?php endif;?>
<?php endif;?>
<?php if($attempts):?><table><caption>Choose the exact recorded course attempt</caption><thead><tr><th>Semester</th><th>Physical course</th><th>Course name</th><th>CRN</th><th>Recorded grade</th><th>Action</th></tr></thead><tbody><?php foreach($attempts as$a):?><tr><td><?=e($a['semester_Name'])?></td><td><?=e($a['course_ID'])?></td><td><?=e($a['course_Name'])?></td><td><?=e($a['CRN'])?></td><td><?=e($a['Grade']??'Not recorded')?></td><td><a href="<?=e(app_url($path).'?student_id='.$sid.'&crn='.$a['CRN'].'#grade-review')?>">Review attempt</a></td></tr><?php endforeach;?></tbody></table><?php endif;?>
<?php if($preview):$nonce=bin2hex(random_bytes(24));$_SESSION['grade_correction_nonces'][$nonce]=['path'=>$path,'sid'=>$sid,'crn'=>$crn,'version'=>$preview['version'],'key'=>bin2hex(random_bytes(16))];while(count($_SESSION['grade_correction_nonces'])>10)array_shift($_SESSION['grade_correction_nonces']);?>
<h2<?=$error?'':' id="grade-review" tabindex="-1"'?>><?=e($preview['row']['first_Name'].' '.$preview['row']['last_Name'])?> · <?=e($preview['row']['semester_Name'])?></h2><p>CRN <?=e($crn)?> · Course <?=e($preview['row']['course_ID'])?> · Current grade <strong><?=e($preview['row']['Grade'])?></strong></p>
<?php if(!$preview['enabled']):?><p role="note">Grade changes are unavailable until the required correction authorization is active.</p><?php endif;?>

<details><summary>Preview GPA and credits</summary><p>These results use the reviewed attempt above. Graduation clearance is never granted by a correction.</p><table><caption>Projected results by corrected grade</caption><thead><tr><th>Corrected grade</th><th>Earned credits</th><th>GPA</th><th>Academic year</th></tr></thead><tbody><?php foreach((!empty($preview['graduate'])?array_keys(\Northbridge\Graduate\ProjectPolicy::definition()['gradePoints']):array_keys(Northbridge\Academic\Transcript::POINTS))as$impactGrade):$impact=$service->project($preview,$crn,$impactGrade);$review=$impact['creditReview']||$impact['gradeReview'];?><tr><th scope="row"><?=e($impactGrade)?></th><td><?=e($review?'Requires review':$impact['earnedCredits'])?></td><td><?=e($review?'Requires review':($impact['gpa']===null?'Not available':number_format($impact['gpa'],2)))?></td><td><?=e($review?'Requires review':($preview['phase']==='Completed'&&empty($preview['graduate'])?AdminGradeManagement::year((float)$impact['earnedCredits']):$preview['row']['student_Year']))?></td></tr><?php endforeach;?></tbody></table></details>
<form method="post" action="<?=e(app_url($path).'?student_id='.$sid.'&crn='.$crn)?>" data-grade-correction><fieldset<?=$readonly||!$preview['enabled']?' disabled':''?>><legend>Change Grade</legend>
<?php foreach(['csrf'=>$_SESSION['grade_correction_csrf'],'nonce'=>$nonce,'version'=>$preview['version']]as$k=>$v):?><input type="hidden" name="<?=e($k)?>" value="<?=e($v)?>"><?php endforeach;?>
<label for="corrected-grade">New final grade</label><select id="corrected-grade" name="grade" required><?php foreach((!empty($preview['graduate'])?array_keys(\Northbridge\Graduate\ProjectPolicy::definition()['gradePoints']):array_keys(Northbridge\Academic\Transcript::POINTS))as$g):?><option<?=$g===$preview['row']['Grade']?' selected':''?>><?=e($g)?></option><?php endforeach;?></select>
<label for="correction-reason">Reason</label><textarea id="correction-reason" name="reason" rows="3" maxlength="1000" required></textarea>
<label for="correction-attest"><input id="correction-attest" name="attest" value="1" type="checkbox" required>I have authorization to make this correction.</label><label for="correction-confirm"><input id="correction-confirm" name="confirm" value="1" type="checkbox" required>I confirm the student, course and new grade.</label><button>Save Grade Change</button></fieldset></form>
<h2>Correction history</h2><?php $q=$pdo->prepare('SELECT corrected_At,original_Grade,corrected_Grade,admin_ID FROM NB_AdminGradeCorrection WHERE student_ID=? AND CRN=? ORDER BY revision_No');$q->execute([$sid,$crn]);foreach($q as$c):?><p><?=e($c['corrected_At'].' UTC · Admin '.$c['admin_ID'].' · '.$c['original_Grade'].' → '.$c['corrected_Grade'])?></p><?php endforeach;endif;page_end();?>
