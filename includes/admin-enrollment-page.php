<?php
declare(strict_types=1);
require_once __DIR__.'/layout.php';require_role(['Admin']);
require_once __DIR__.'/admin.php';require_admin($pdo);
require_once __DIR__.'/admin-enrollment.php';
if (!in_array($enrollmentAction??null,['register','drop'],true)) {http_response_code(404);exit;}
header('Cache-Control: no-store, private');header('X-Robots-Tag: noindex, nofollow');
if (!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD','POST'],true)) {http_response_code(405);header('Allow: GET, HEAD, POST');exit('Unsupported request.');}
function admin_enrollment_id(mixed $v): int {
    if (!is_string($v)||!preg_match('/^[1-9][0-9]{0,9}$/D',$v)||(int)$v>2147483647) throw new InvalidArgumentException('Select a valid student or section identifier.');
    return (int)$v;
}
$path='admin/'.($enrollmentAction==='register'?'add':'drop').'-student-section.php';
$title=($enrollmentAction==='register'?'Add a Student to':'Drop a Student from').' a Course Section';
$service=new AdminEnrollment($pdo,(int)$_SESSION['user_id']);
$_SESSION['enrollment_csrf']??=bin2hex(random_bytes(32));
$student=0;$crn=0;$companion=null;$person=null;$preview=null;$students=[];$sections=[];$error='';$q='';$course='';$level='';$program='';$page=1;$directory=null;$status='all';
try {
    $q=$_GET['q']??'';$course=$_GET['course']??'';
    if (!is_string($q)||!is_string($course)||mb_strlen($q)>100||mb_strlen($course)>100) throw new InvalidArgumentException('Enter a search of at most 100 characters.');
    $level=$_GET['level']??'';$program=$_GET['program']??'';
    if(!is_string($level)||!is_string($program))throw new InvalidArgumentException('Select valid student filters.');
    if ($enrollmentAction==='register') {
        $status=$_GET['student_status']??'current';
        if(!is_string($status)||!array_key_exists($status,StudentDirectoryStatus::LABELS))throw new InvalidArgumentException('Select a valid student status.');
    }
    if(isset($_GET['page']))$page=admin_enrollment_id($_GET['page']);
    if (isset($_GET['student_id'])) $student=admin_enrollment_id($_GET['student_id']);
    if (isset($_GET['crn'])) $crn=admin_enrollment_id($_GET['crn']);
    if (isset($_GET['companion'])&&$_GET['companion']!=='') $companion=admin_enrollment_id($_GET['companion']);
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        if (!$student||!$crn) throw new InvalidArgumentException('Select the student and section before saving.');
        $n=$_POST['nonce']??null;$scope=is_string($n)?($_SESSION['enrollment_nonces'][$n]??null):null;
        if (is_string($n)) unset($_SESSION['enrollment_nonces'][$n]);
        if (!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['enrollment_csrf'],$_POST['csrf'])||!is_array($scope)) {http_response_code(403);$error='This form expired or was already submitted. Review a fresh form before saving.';}
        else {
            if (array_diff(array_keys($_POST),['csrf','nonce','version','confirm'])) throw new InvalidArgumentException('Only the reviewed enrollment action may be submitted.');
            if ($scope['student']!==$student||$scope['crn']!==$crn||$scope['companion']!==$companion||$scope['action']!==$enrollmentAction
                || !is_string($_POST['version']??null)||!hash_equals($scope['version'],$_POST['version'])||($_POST['confirm']??null)!=='1') throw new InvalidArgumentException('Review and confirm the selected student, section and action.');
            $service->change($student,$crn,$enrollmentAction,$companion,$_POST['version']);
            $_SESSION['enrollment_notice']='Student '.($enrollmentAction==='register'?'added to':'dropped from').' the reviewed section(s).';
            header('Location: '.app_url($path).'?student_id='.$student,true,303);exit;
        }
    }
    if ($student) {
        $person=$service->student($student);$sections=$service->sections($student,$course,$enrollmentAction);
        if ($crn) $preview=$service->preview($student,$crn,$enrollmentAction,$companion);
    } else {$directory=$service->studentDirectory($q,$level,$program,$page,academicStatus:$status);$students=$directory['rows'];}
} catch (InvalidArgumentException $e) {http_response_code(400);$error=$e->getMessage();}
catch (DomainException $e) {http_response_code(str_contains($e->getMessage(),'could not be found')?404:409);$error=$e->getMessage();}
catch (Throwable $e) {http_response_code(503);$error='The enrollment change could not be confirmed. Reload and check the schedule before retrying.';}
$notice=$_SESSION['enrollment_notice']??null;unset($_SESSION['enrollment_notice']);
page_start($title,'Admin',$path);
?>
<link rel="stylesheet" href="<?=e(app_url('assets/css/admin-user-directory.css'))?>">
<?php if(!$student):?><form method="get" class="users-directory-filters">
<div class="portal-field users-search-field"><label for="enrollment-student">Student name, ID or email</label><input id="enrollment-student" type="search" name="q" maxlength="100" value="<?=e($q)?>"></div>
<?php if($enrollmentAction==='register'): ?>
<div class="portal-field"><label for="enrollment-student-status">Student Status</label><select id="enrollment-student-status" name="student_status">
<?php foreach(StudentDirectoryStatus::LABELS as $value=>$label): ?><option value="<?=e($value)?>"<?=$status===$value?' selected':''?>><?=e($label)?></option><?php endforeach; ?>
</select></div>
<?php endif; ?>
<div class="portal-field"><label for="enrollment-level">Student Level</label><select id="enrollment-level" name="level"><?php foreach([''=>'All Students','Undergraduate'=>'Undergraduate','Masters'=>"Master’s",'PhD'=>'PhD']as$key=>$label):?><option value="<?=e($key)?>"<?=$level===$key?' selected':''?>><?=e($label)?></option><?php endforeach;?></select></div>
<div class="portal-field"><label for="enrollment-program">Major / Program</label><select id="enrollment-program" name="program"><option value="">All Majors and Programs</option><?php foreach($directory['options']??[]as$option):?><option value="<?=e($option['program_ID'])?>"<?=$program===$option['program_ID']?' selected':''?>><?=e($option['program_Name'])?></option><?php endforeach;?></select></div>
<div class="users-directory-actions"><button type="submit">Search Students</button><a href="<?=e(app_url($path))?>">Clear Filters</a></div>
</form><?php else:?><p><a href="<?=e(app_url($path))?>">Choose Another Student</a></p><?php endif;?>
<?php if($error):?><p id="enrollment-error" role="alert" tabindex="-1" autofocus><?=e($error)?></p><?php endif;?>
<?php if($notice):?><p role="status"><?=e($notice)?></p><?php endif;?>
<?php if(!$student&&$directory):?>
<p role="status" data-student-total="<?=e($directory['total'])?>"><?=e($directory['total'])?> <?=$directory['total']===1?'student':'students'?> · Page <?=e($directory['page'])?> of <?=e($directory['pages'])?></p>
<div class="portal-table-scroll" role="region" aria-label="Student selection" tabindex="0"><table><caption>Students</caption><thead><tr><th scope="col">Student ID</th><th scope="col">Full Name</th><th scope="col">University Email</th><th scope="col">Student Level</th><th scope="col">Major / Program</th><th scope="col">Action</th></tr></thead><tbody>
<?php foreach($students as$s):?><tr><td><?=e($s['student_ID'])?></td><td><?=e(implode(' ',array_filter([$s['first_Name'],$s['middle_Name'],$s['last_Name']],static fn($v)=>$v!==null&&$v!=='')))?></td><td class="users-directory-email"><?=e($s['user_Email'])?></td><td><?=e(['Masters'=>"Master’s",'PhD'=>'PhD','Undergraduate'=>'Undergraduate'][$s['degree_Level']]??'Review required')?></td><td><?=e($s['program_Name'])?></td><td><?php if($enrollmentAction==='register'&&!empty($s['is_Former'])): ?><a href="<?=e(app_url('admin/user-profile.php').'?'.http_build_query(['user_id'=>$s['student_ID']]))?>">View Profile</a><?php else: ?><a href="?student_id=<?=e($s['student_ID'])?>">Select Student</a><?php endif; ?></td></tr><?php endforeach;?>
<?php if(!$students):?><tr><td colspan="6">No matching students. Change or clear the filters.</td></tr><?php endif;?></tbody></table></div>
<?php if($directory['pages']>1):?><nav aria-label="Student list pages"><?php foreach(['Previous'=>$directory['page']-1,'Next'=>$directory['page']+1]as$label=>$number):if($number<1||$number>$directory['pages'])continue;$params=['q'=>$q,'level'=>$level,'program'=>$program,'page'=>$number];if($enrollmentAction==='register')$params['student_status']=$status;$query=http_build_query($params);?><a href="?<?=e($query)?>"><?=e($label)?></a> <?php endforeach;?></nav><?php endif;?>
<?php endif;?>
<?php if($person):?><h2><?=e($person['student_ID'].' · '.$person['first_Name'].' '.$person['last_Name'])?></h2>
<form method="get"><input type="hidden" name="student_id" value="<?=e($student)?>"><label for="enrollment-course"><?=$enrollmentAction==='drop'?'Find an enrolled course':'Course name, code or Northbridge CRN'?></label><input id="enrollment-course" name="course" maxlength="100" value="<?=e($course)?>"><button type="submit"><?=$enrollmentAction==='drop'?'Search':'Search Sections'?></button></form>
<div class="portal-table-scroll" role="region" aria-label="Course sections" tabindex="0"><table><caption><?=$enrollmentAction==='drop'?'Enrolled Courses':'Current and next semester sections · up to 25 results'?></caption><thead><tr><th scope="col">CRN</th><th scope="col">Course</th><th scope="col">Semester</th><?php if($enrollmentAction!=='drop'):?><th scope="col">Available seats</th><?php endif;?><th scope="col">Action</th></tr></thead><tbody><?php foreach($sections as$s):?><tr><td><?=e($s['CRN'])?></td><td><?=e($s['course_ID'].' · '.$s['course_Name'])?><?php if(isset($s['credit_Receipt'])):?><br><small data-recorded-credit-crn="<?=e($s['CRN'])?>" data-recorded-credits="<?=e($s['course_Credits'])?>">Recorded credits: <?=e($s['course_Credits'])?></small><?php endif;?></td><td><?=e($s['semester_Name'].($enrollmentAction==='drop'?'':' · '.$s['semester_ID']))?></td><?php if($enrollmentAction!=='drop'):?><td><?=e($s['available_Seats'])?></td><?php endif;?><td><a href="?student_id=<?=e($student)?>&amp;crn=<?=e($s['CRN'])?>#enrollment-review"<?=$enrollmentAction==='drop'?' aria-label="'.(($GLOBALS['admin_security_level']??null)==='Write'?'Drop from section ':'View section ').e($s['CRN']).'"':''?>><?=$enrollmentAction==='drop'?(($GLOBALS['admin_security_level']??null)==='Write'?'Drop':'View'):'Review Section'?></a></td></tr><?php endforeach;?></tbody></table></div><?php if(!$sections):?><p><?=$enrollmentAction==='drop'?'No enrolled courses match your search.':'No matching sections.'?></p><?php endif;endif;?>
<?php if($preview):$ev=$preview['evaluation'];?><section id="enrollment-review"><h2><?=$enrollmentAction==='drop'?'Confirm Drop':'Review Enrollment Action'?></h2><ul><?php foreach($ev['bundleSections']as$s):if(!$s)continue;?><li><?=e($enrollmentAction==='drop'?$s['course_ID'].' · '.$s['course_Name'].' · '.$s['semester_Name'].' · CRN '.$s['CRN']:$s['CRN'].' · '.$s['course_Name'].' · '.$s['semester_Name'].' · semester ID '.$s['semester_ID'])?><?php if(isset($s['credit_Receipt'])):?> · Recorded credits: <?=e($s['course_Credits'])?><?php endif;?></li><?php endforeach;?></ul>
<?php if(!$ev['allowed']):?><ul role="status"><?php foreach($ev['reasons']as$reason):?><li><?=e($reason)?></li><?php endforeach;?></ul><?php endif;?>
<?php if($enrollmentAction==='register'):?>
<form method="get"><input type="hidden" name="student_id" value="<?=e($student)?>"><input type="hidden" name="crn" value="<?=e($crn)?>"><label for="enrollment-companion">Companion lecture/lab CRN, when required</label><input id="enrollment-companion" name="companion" inputmode="numeric" value="<?=e($companion??'')?>"><button type="submit">Review Companion Selection</button></form>
<p>Existing academic requirements and approved registration windows apply.</p>
<?php endif;?>
<?php if(($GLOBALS['admin_security_level']??null)!=='Write'):?><p>Read-only Admin: enrollment actions are unavailable.</p>
<?php elseif($ev['allowed']):$nonce=bin2hex(random_bytes(24));$_SESSION['enrollment_nonces'][$nonce]=['student'=>$student,'crn'=>$crn,'companion'=>$companion,'action'=>$enrollmentAction,'version'=>$preview['version']];while(count($_SESSION['enrollment_nonces'])>10)array_shift($_SESSION['enrollment_nonces']);?>
<form method="post" data-admin-enrollment><input type="hidden" name="csrf" value="<?=e($_SESSION['enrollment_csrf'])?>"><input type="hidden" name="nonce" value="<?=e($nonce)?>"><input type="hidden" name="version" value="<?=e($preview['version'])?>"><label><input type="checkbox" name="confirm" value="1" required><?=$enrollmentAction==='drop'?'I confirm dropping this student from the course(s) listed above.':'I confirm the selected student and all listed course sections.'?></label><button type="submit"><?=$enrollmentAction==='register'?'Add Student':'Confirm Drop'?></button><?php if($enrollmentAction==='drop'):?> <a href="?student_id=<?=e($student)?>">Cancel</a><?php endif;?></form>
<?php endif;?></section><?php endif;page_end();?>
