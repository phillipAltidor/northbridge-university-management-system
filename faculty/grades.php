<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/layout.php';require_role(['Faculty']);
require_once __DIR__.'/../includes/faculty-rosters.php';require_once __DIR__.'/../includes/faculty-grades.php';require_once __DIR__.'/../includes/academic/grade-corrections.php';
header('Cache-Control: no-store, private');header('X-Robots-Tag: noindex, nofollow');
$method=$_SERVER['REQUEST_METHOD'];if(!in_array($method,['GET','HEAD','POST'],true)){http_response_code(405);header('Allow: GET, HEAD, POST');exit('Unsupported grading action.');}
$facultyID=(int)$_SESSION['user_id'];$semesters=faculty_roster_semesters($pdo,$facultyID);$timeline=require __DIR__.'/../config/academic-timeline.php';
$default=null;foreach($semesters as$s)if($s['semester_Name']===$timeline['current_semester']&&($default===null||$s['has_Assigned_Sections'])){$default=(int)$s['semester_ID'];if($s['has_Assigned_Sections'])break;}
$input=$method==='POST'?$_POST:$_GET;
if($method==='POST'&&(!isset($_POST['semester_id'])||!isset($_POST['crn']))){http_response_code(400);exit('Select a valid semester and section.');}
$parse=static function($v):?int{if(!is_string($v)||!ctype_digit($v)||strlen($v)>10||(int)$v<1||(int)$v>2147483647)return null;return(int)$v;};
$semesterID=$parse($input['semester_id']??(string)$default);$crnInput=$input['crn']??null;
if($semesterID===null||($crnInput!==null&&$parse($crnInput)===null)){http_response_code(400);exit('Select a valid semester and section.');}
$known=false;foreach($semesters as$s)if((int)$s['semester_ID']===$semesterID)$known=true;if(!$known){http_response_code(400);exit('Select a valid semester.');}
$q=$pdo->prepare('SELECT cs.CRN,cs.course_ID,cs.section_No,c.course_Name FROM Course_Section cs JOIN Course c ON c.course_ID=cs.course_ID WHERE cs.faculty_ID=? AND cs.semester_ID=?'.section_active_sql($pdo,'cs.').' ORDER BY cs.CRN');$q->execute([$facultyID,$semesterID]);$sections=academic_portal_source_labels($pdo,$q->fetchAll());
$crn=$crnInput===null?($sections[0]['CRN']??null):$parse($crnInput);$service=new FacultyGrades($pdo,$facultyID,null,(string)$_SESSION['auth_version']);$error='';$view=null;
$_SESSION['faculty_grades_csrf']??=bin2hex(random_bytes(32));
try{
    if($crn!==null)$view=$service->view((int)$crn,$semesterID);
    if($method==='POST'){
        $token=$_POST['csrf']??null;$nonce=$_POST['nonce']??null;
        if(!is_string($token)||!hash_equals($_SESSION['faculty_grades_csrf'],$token)||!is_string($nonce)||!isset($_SESSION['faculty_grades_nonces'][$nonce])||$_SESSION['faculty_grades_nonces'][$nonce]!==$semesterID.':'.$crn){http_response_code(403);$error='This grading form has expired. Reload the page before trying again.';}
        else{
            unset($_SESSION['faculty_grades_nonces'][$nonce]);
            $version=$_POST['record_version']??null;$marks=$_POST['grades']??null;$extra=array_diff(array_keys($_POST),['csrf','nonce','semester_id','crn','record_version','grades','confirm']);
            if(!$view||$extra||($_POST['confirm']??null)!=='yes'||!is_string($version)||!preg_match('/^[a-f0-9]{64}$/D',$version)||!is_array($marks)){http_response_code(400);$error='Invalid grading form. Reload before saving.';}
            else{
                $service->save((int)$crn,$semesterID,$version,$marks);
                $_SESSION['faculty_grades_notice']='Final grades submitted. Faculty corrections are not permitted. Students can view submitted final grades immediately. Academic totals update only under approved semester-completion rules.';
                header('Location: '.app_url('faculty/grades.php').'?'.http_build_query(['semester_id'=>$semesterID,'crn'=>$crn]),true,303);exit;
            }
        }
    }
}catch(FacultyGradesDenied $e){http_response_code($view===null?404:422);$error=$e->getMessage();}
catch(PDOException $e){http_response_code(503);$error='Submission could not be confirmed. Reload the roster to check its status before trying again.';}
if($view!==null){try{$view=$service->view((int)$crn,$semesterID);}catch(FacultyGradesDenied){$view=null;http_response_code(404);$error='Your section assignment changed. Reload the page.';}}
$nonce=bin2hex(random_bytes(24));$_SESSION['faculty_grades_nonces'][$nonce]=$semesterID.':'.$crn;while(count($_SESSION['faculty_grades_nonces'])>10)array_shift($_SESSION['faculty_grades_nonces']);
$notice=$_SESSION['faculty_grades_notice']??'';unset($_SESSION['faculty_grades_notice']);page_start('Assign Grades','Faculty','faculty/grades.php');
?>
<?php if($error):?><p class="alert error" role="alert" tabindex="-1" id="grading-error"><?=e($error)?></p><?php endif;?>
<?php if($notice):?><p role="status"><?=e($notice)?></p><?php endif;?>
<form method="get" class="student-schedule-filter"><label for="grade-semester">Semester</label><select name="semester_id" id="grade-semester"><?php foreach($semesters as$s):?><option value="<?=e($s['semester_ID'])?>"<?=(int)$s['semester_ID']===$semesterID?' selected':''?>><?=e($s['semester_Name'])?></option><?php endforeach;?></select><button type="submit">View Semester</button></form>
<form method="get" class="student-schedule-filter"><input type="hidden" name="semester_id" value="<?=e($semesterID)?>"><label for="grade-section">Assigned section</label><select name="crn" id="grade-section"<?=!$sections?' disabled':''?>><?php foreach($sections as$s):?><option value="<?=e($s['CRN'])?>"<?=(int)$s['CRN']===(int)$crn?' selected':''?>><?=e(($s['display_course_ID']??$s['course_ID']).' · CRN '.$s['CRN'].' · '.$s['course_Name'])?></option><?php endforeach;?></select><button type="submit">View Grades</button></form>
<?php if($view):$gradeValues=$view['window']['gradeValues']??FacultyGrades::GRADES;$graduateFixture=($view['window']['syntheticGraduate135']??false)===true||($view['window']['graduatePolicy']??false)===true;?>
<h2><?=e($view['term'])?> · CRN <?=e($crn)?></h2><p role="status"><?=e($view['window']['reason'])?></p>
<?php if($view['window']['syntheticOperationalGrading']??false):?><p role="note">Synthetic grading scenario time: <?=e($view['window']['gradingClock'])?> · New York. Applies only to the tagged test roster.</p><?php endif;?>
<p>Submit final grades for selected students. Submitted grades cannot be changed here. Students can view submitted final grades immediately. Academic totals update only under approved semester-completion rules.</p>
<?php if(!$view['roster']):?><p>No students are currently enrolled in this section.</p><?php else:?>
<form method="post" id="grading-form">
<input type="hidden" name="csrf" value="<?=e($_SESSION['faculty_grades_csrf'])?>"><input type="hidden" name="nonce" value="<?=e($nonce)?>"><input type="hidden" name="semester_id" value="<?=e($semesterID)?>"><input type="hidden" name="crn" value="<?=e($crn)?>"><input type="hidden" name="record_version" value="<?=e($view['version'])?>">
<div class="table-scroll"><table><caption>Final grades for current enrollment</caption><thead><tr><th scope="col">Student ID</th><th scope="col">Name</th><th scope="col">Final grade</th></tr></thead><tbody>
<?php $eligible=false;foreach($view['roster']as$r):$sid=(int)$r['student_ID'];$correction=grade_correction_states($pdo,$sid)[$crn]??null;?><tr><th scope="row"><?=e($sid)?></th><td><?=e(implode(' ',array_filter([$r['first_Name'],$r['middle_Name'],$r['last_Name']])))?><?php if(isset($r['recorded_Credits'])):?><br><small data-recorded-credit-student="<?=e($sid)?>" data-recorded-credits="<?=e($r['recorded_Credits'])?>">Recorded credits: <?=e($r['recorded_Credits'])?></small><?php endif;?></td><td><?php if(($correction['state']??null)==='review-required'):?>Registrar review required<?php elseif($r['Grade']!==null):?><?=e($r['Grade'])?><?= $correction?' — corrected by Admin; original Faculty submission: '.e($correction['baseGrade']):' — submitted' ?><?php elseif($r['history_ID']!==null||$r['receipt_ID']!==null||!($r['student_Type']==='Undergraduate'||$graduateFixture&&$r['student_Type']==='Graduate')):?>Registrar review required<?php else:$eligible=true;$selected=$_POST['grades'][$sid]??'';if(!is_string($selected)||!in_array($selected,$gradeValues,true))$selected='';?><label for="grade-<?=e($sid)?>">Final grade for student <?=e($sid)?></label><select id="grade-<?=e($sid)?>" name="grades[<?=e($sid)?>]"<?=!$view['window']['allowed']?' disabled':''?>><option value="">Not selected</option><?php foreach($gradeValues as$g):?><option value="<?=e($g)?>"<?=$selected===$g?' selected':''?>><?=e($g)?></option><?php endforeach;?></select><?php endif;?></td></tr><?php endforeach;?></tbody></table></div>
<label><input type="checkbox" name="confirm" value="yes" required<?=!$view['window']['allowed']||!$eligible?' disabled':''?>> I confirm these are final grades for the selected students.</label>
<button type="submit" id="submit-grades"<?=!$view['window']['allowed']||!$eligible?' disabled':''?>>Submit Final Grades</button></form>
<dialog id="grade-confirm" aria-labelledby="grade-confirm-title"><h2 id="grade-confirm-title">Submit selected final grades?</h2><p>Faculty cannot correct these grades after submission.</p><button type="button" id="confirm-grades">Submit Grades</button><button type="button" id="cancel-grades">Review Grades</button></dialog>
<script>
(()=>{const form=document.querySelector('#grading-form'),dialog=document.querySelector('#grade-confirm'),submit=document.querySelector('#submit-grades');if(form&&dialog&&typeof dialog.showModal==='function'){let approved=false;form.addEventListener('submit',event=>{if(!approved){event.preventDefault();dialog.showModal();document.querySelector('#cancel-grades').focus();}});const close=()=>{dialog.close();submit.focus();};document.querySelector('#cancel-grades').addEventListener('click',close);dialog.addEventListener('cancel',event=>{event.preventDefault();close();});document.querySelector('#confirm-grades').addEventListener('click',()=>{approved=true;dialog.close();form.requestSubmit(submit);});}document.querySelector('#grading-error')?.focus();})();
</script>
<?php endif;elseif(!$error):?><p>No assigned section is available.</p><?php endif;?>
<?php page_end();?>
