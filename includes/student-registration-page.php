<?php
declare(strict_types=1);
require_once __DIR__.'/layout.php';
require_role(['Student']);
require_once __DIR__.'/student-registration.php';
require_once __DIR__.'/schedule-columns.php';
require_once __DIR__.'/student-university.php';
if(!isset($registrationAction)||!in_array($registrationAction,['register','drop'],true))throw new LogicException('Unknown registration page.');
header('Cache-Control: no-store, private');header('X-Robots-Tag: noindex, nofollow');
if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD','POST'],true)){http_response_code(405);header('Allow: GET, HEAD, POST');exit('Unsupported request method.');}
$title=$registrationAction==='register'?'Register for a Course Section':'Drop a Course Section';
$path='student/'.$registrationAction.'.php';$error='';$errorReasons=[];$attemptedCRN=0;$attemptedCourse='';$attemptedPrerequisites='';$student=null;$page=null;$sections=[];$groups=[];$windows=[];$courseRules=[];$terms=[];$departments=[];$credits=0;$limit=null;$pairOptions=[];$partnerCodes=[];$swappable=[];$selectionRequired=false;$matching=[];$termID=null;
$term=$_GET['term']??'next';$query=$_GET['q']??'';$pageNumber=$_GET['page']??'1';$department=$_GET['department']??'0';
if(!is_string($term)||!in_array($term,['current','next'],true)||!is_string($query)||mb_strlen($query)>100||!is_string($pageNumber)||!ctype_digit($pageNumber)||strlen($pageNumber)>6||!is_string($department)||!ctype_digit($department)||strlen($department)>9){http_response_code(400);exit('Invalid registration filters.');}
$department=(int)$department;
$filterURL=app_url($path).'?'.http_build_query(['term'=>$term,'department'=>$department,'q'=>$query,'page'=>max(1,(int)$pageNumber)]);
$_SESSION['student_registration_csrf']??=bin2hex(random_bytes(32));
try{
    $service=new StudentRegistration($pdo,(int)$_SESSION['user_id'],student_registration_policy());$student=$service->student();
    if(!$student){http_response_code(404);$error='Your student record could not be found.';}
    else{
        $departments=$pdo->query('SELECT dept_ID,dept_Name FROM Department ORDER BY dept_Name,dept_ID')->fetchAll();
        if($department&&!in_array($department,array_map('intval',array_column($departments,'dept_ID')),true)){http_response_code(400);exit('Invalid department.');}
        $timeline=require __DIR__.'/../config/academic-timeline.php';$terms=$service->semesters();$termName=$timeline[$term.'_semester'];$termID=null;
        $matching=array_values(array_filter($terms,static fn($entry)=>$entry['semester_Name']===$termName));$requestedID=$_GET['semester_ID']??null;
        if($requestedID!==null&&(!is_string($requestedID)||!ctype_digit($requestedID)||strlen($requestedID)>10))throw new StudentRegistrationDenied(['Select a valid semester ID.']);
        if($requestedID!==null){foreach($matching as$entry)if((int)$entry['semester_ID']===(int)$requestedID)$termID=(int)$entry['semester_ID'];if($termID===null)throw new StudentRegistrationDenied(['The semester ID does not match the selected term.']);}
        elseif(count($matching)===1)$termID=(int)$matching[0]['semester_ID'];elseif(count($matching)>1)$selectionRequired=true;
        if($termID!==null)$filterURL.='&semester_ID='.$termID;
        if(!$matching)throw new StudentRegistrationDenied(['No recorded semester is available for this term. The registrar must review its semester and calendar evidence before changes are available.']);
        if($selectionRequired&&$_SERVER['REQUEST_METHOD']==='POST')throw new StudentRegistrationDenied(['Select the exact semester record before requesting a registration or drop change.']);
        if($termID!==null)$swappable=array_values(array_filter($service->enrollments($termID),static fn($r)=>$r['Grade']===null));
        if($_SERVER['REQUEST_METHOD']==='POST'){
            $token=$_POST['csrf']??null;$nonce=$_POST['nonce']??null;$crn=$_POST['crn']??null;$companion=$_POST['companion_crn']??null;if($companion==='')$companion=null;$swap=$_POST['swap_crn']??null;if($swap==='')$swap=null;
            if(!is_string($token)||!hash_equals($_SESSION['student_registration_csrf'],$token)||!is_string($nonce)||!isset($_SESSION['student_registration_nonces'][$nonce])||$_SESSION['student_registration_nonces'][$nonce]!==$registrationAction.':'.$term.':'.$termID){http_response_code(403);$error='This form has expired. Refresh the page and try again.';}
            else{
                unset($_SESSION['student_registration_nonces'][$nonce]);
                if(($swap!==null&&($registrationAction!=='register'||!is_string($swap)||!ctype_digit($swap)||strlen($swap)>10||(int)$swap<1))||!is_string($crn)||!ctype_digit($crn)||strlen($crn)>10||($companion!==null&&(!is_string($companion)||!ctype_digit($companion)||strlen($companion)>10||(int)$companion<1))){http_response_code(400);$error='Invalid course section.';}
                else{
                    $attemptedCRN=(int)$crn;
                    $evaluation=$service->evaluate((int)$crn,$registrationAction,$companion!==null?(int)$companion:null);
                    $attemptedCourse=$evaluation['section']['course_Name']??'';
                    if($evaluation['section']){$ruleSql=Northbridge\Academic\CourseVersions::prerequisiteRuleSql();$q=$pdo->prepare("SELECT $ruleSql FROM NB_AcademicCourse n WHERE n.course_ID=?");$q->execute([$evaluation['section']['course_ID']]);$rule=$q->fetchColumn();if($rule!==false)$attemptedPrerequisites=student_university_prerequisite(json_decode($rule,true,512,JSON_THROW_ON_ERROR));}
                    if(!$evaluation['section']||(int)$evaluation['section']['semester_ID']!==$termID){http_response_code(400);$error='Select a section in the displayed semester.';}
                    else{
                        if($swap!==null)$service->swap((int)$swap,(int)$crn,$companion!==null?(int)$companion:null);else $service->change((int)$crn,$registrationAction,$companion!==null?(int)$companion:null);
                        $_SESSION['student_registration_flash']=$swap!==null?'Your registered course was replaced.':($registrationAction==='register'?'You are registered for the selected course section(s).':'The selected course section(s) were dropped.');
                        header('Location: '.$filterURL,true,303);exit;
                    }
                }
            }
        }
    }
}catch(StudentRegistrationDenied $e){http_response_code(422);$error=implode(' ',$e->reasons);$errorReasons=$e->reasons;$selectionRequired=$termID===null&&count($matching)>0;}
catch(GradeCorrectionReview $e){http_response_code(422);$error='Grade correction evidence requires registrar review before registration.';}catch(Throwable $e){http_response_code(503);$error='Registration is temporarily unavailable. Refresh before trying again, or contact the registrar.';}
if($student&&isset($termID)){
    try{
        // Listing is informational. Every attempted action is checked again under locks.
        $service=new StudentRegistration($pdo,(int)$_SESSION['user_id'],student_registration_policy());
        $credits=$service->credits($termID);$limit=$service->limit();
        $sections=schedule_sections($pdo,$termID);
        if($student['student_Type']==='Graduate'){
            require_once __DIR__.'/graduate/Catalog.php';require_once __DIR__.'/graduate/Repository.php';
            $graduateContext=(new \Northbridge\Graduate\Repository($pdo))->context((int)$_SESSION['user_id'],\Northbridge\Graduate\Repository::term($termName));
            $sections=\Northbridge\Graduate\Catalog::sections($sections,$graduateContext,\Northbridge\Graduate\Repository::term($termName));
        }
        $sections=schedule_filter_sections($sections,'',0,false);
        $allSections=$sections;
        if($registrationAction==='drop'){$own=array_column($service->enrollments($termID),'CRN');$sections=array_values(array_filter($sections,static fn($r)=>in_array($r['CRN'],$own,true)));}
        $sections=schedule_filter_sections($sections,$query,$department,false,$student['student_Type']);$page=schedule_page($sections,25,max(1,(int)$pageNumber));
        $pairs=require __DIR__.'/../config/transcript-course-pairs.php';$pairPolicy=json_decode(file_get_contents(__DIR__.'/../config/lecture-lab-pairs.json'),true,512,JSON_THROW_ON_ERROR);$optionalPairs=$pairPolicy['catalogOptionalPairs']??[];$byCode=[];foreach($allSections as$choice)$byCode[$choice['display_course_ID']??$choice['course_ID']][]=$choice;
        foreach($page['rows']as$row){$code=$row['display_course_ID']??$row['course_ID'];$partner=$pairs[$code]??array_search($code,$pairs,true);if($registrationAction==='drop'&&(in_array($code,$optionalPairs,true)||in_array($partner,$optionalPairs,true)))continue;if($partner!==false&&$partner!==null&&($registrationAction==='register'||array_filter($byCode[$partner]??[],static fn($choice)=>in_array($choice['CRN'],$own,true)))){$partnerCodes[$row['CRN']]=$partner;$pairOptions[$row['CRN']]=$byCode[$partner]??[];}}
        $groups=schedule_columns_meetings($pdo,$page['rows']);foreach($page['rows'] as $row)$windows[$row['CRN']]=student_registration_window(student_registration_policy(),$student,$termName,$groups[$row['CRN']]);
        $courseIDs=array_values(array_unique(array_column($page['rows'],'course_ID')));
        if($courseIDs){$ruleSql=Northbridge\Academic\CourseVersions::prerequisiteRuleSql();$q=$pdo->prepare("SELECT n.course_ID,$ruleSql AS rule_JSON FROM NB_AcademicCourse n WHERE n.course_ID IN(".implode(',',array_fill(0,count($courseIDs),'?')).')');$q->execute($courseIDs);foreach($q as$row)$courseRules[$row['course_ID']]=student_university_prerequisite(json_decode($row['rule_JSON'],true,512,JSON_THROW_ON_ERROR));}
    }catch(Throwable $e){http_response_code(503);$page=null;$error='Course sections are temporarily unavailable. Please try again later.';}
}
$nonce=bin2hex(random_bytes(24));$_SESSION['student_registration_nonces'][$nonce]=$registrationAction.':'.$term.':'.($termID??'unresolved');
while(count($_SESSION['student_registration_nonces'])>10)array_shift($_SESSION['student_registration_nonces']);
$flash=$_SESSION['student_registration_flash']??'';unset($_SESSION['student_registration_flash']);
page_start($title,'Student',$path);
?>
<link rel="stylesheet" href="<?= e(app_url('assets/css/student-registration.css')) ?>">
<div class="student-registration">
<?php if($error): ?><dialog open class="registration-feedback" data-registration-feedback data-crn="<?= e($attemptedCRN) ?>" role="alertdialog" aria-labelledby="registration-feedback-title" aria-describedby="registration-feedback-reasons">
<h2 id="registration-feedback-title"><?= $registrationAction==='register'?'Unable to register':'Unable to drop this class' ?></h2>
<?php if($attemptedCourse): ?><p><?= e($attemptedCourse) ?></p><?php endif; ?>
<ul id="registration-feedback-reasons"><?php foreach($errorReasons?:[$error] as$reason): ?><li><?= e($reason) ?></li><?php endforeach; ?></ul>
<?php if($attemptedPrerequisites&&array_filter($errorReasons,static fn($r)=>stripos($r,'prerequisite')!==false)): ?><p><strong>Prerequisites:</strong> <?= e($attemptedPrerequisites) ?></p><?php endif; ?>
<form method="dialog"><button type="submit" autofocus>Close</button></form></dialog><?php endif; ?>
<?php if($flash): ?><p class="registration-success" role="status"><?= e($flash) ?></p><?php endif; ?>
<?php if($student&&($page||$selectionRequired)): ?>
<?php if($selectionRequired):?><section class="registration-summary" data-semester-selection-required><h2><?=e($termName)?></h2><p role="status">Choose the exact recorded semester ID to view its sections. A semester name alone does not identify an academic record.</p></section><?php else:?>
<?php if(isset($graduateContext)&&$graduateContext['status']!=='configured'):?><p role="status">Graduate registration requires advisor review of your program assignment and academic policies. Browsing a section does not establish eligibility.</p><?php endif;?>
<?php if(($graduateContext['program']['authority']??null)==='synthetic'):?><p role="note">Isolated synthetic policy test; these are not official course offerings.</p><?php endif;?>
<section class="registration-summary"><h2><?= e($termName) ?></h2><p><strong><?= e($credits) ?> credits registered</strong> · <?= e($student['enrollment_Type']??'Enrollment type needs review') ?> · <?= $limit!==null?e($limit).' credit limit':'Credit limit needs review' ?></p>

<?php if($registrationAction==='drop'): ?><p>Dropping removes the class from your schedule.</p><?php endif; ?>
<a href="<?= e(app_url('student/schedule.php').'?'.http_build_query(['term'=>$term,'semester_id'=>$termID])) ?>">View your semester schedule</a></section>
<?php endif;?>
<form method="get" class="registration-filters"><?php if(count($matching)>1||$selectionRequired):?><label>Semester ID <select name="semester_ID" required><option value="">Select a semester ID</option><?php foreach($matching as$instance):?><option value="<?=e($instance['semester_ID'])?>"<?=(int)$instance['semester_ID']===($termID??null)?' selected':''?>><?=e($instance['semester_Name'].' · '.$instance['semester_ID'])?></option><?php endforeach;?></select></label><?php endif;?><label>Semester <select name="term"><option value="current"<?= $term==='current'?' selected':'' ?>><?= e($timeline['current_semester']) ?></option><option value="next"<?= $term==='next'?' selected':'' ?>><?= e($timeline['next_semester']) ?></option></select></label><label>Department <select name="department"><option value="0">All Departments</option><?php foreach($departments as $entry): ?><option value="<?= e($entry['dept_ID']) ?>"<?= $department===(int)$entry['dept_ID']?' selected':'' ?>><?= e($entry['dept_Name']) ?></option><?php endforeach; ?></select></label><label>Course or CRN <input name="q" maxlength="100" value="<?= e($query) ?>"></label><button type="submit">Search</button></form>
<?php if($page):?>
<p><?= e($page['total']) ?> section(s) · Showing <?= e($page['start']) ?>–<?= e($page['end']) ?></p>
<?php if(!$page['rows']): ?><p>No matching <?= $registrationAction==='drop'?'registered ':'' ?>sections for this semester.</p><?php endif; ?>
<div class="registration-table-scroll"><table class="registration-table"><caption><?= e($termName) ?> · <?= $registrationAction==='register'?'Course Sections':'Your Registered Sections' ?></caption><thead><tr><th>CRN</th><th>Course</th><th>Section</th><th>Credits</th><th>Meetings</th><th>Available / Total Seats</th><th class="registration-action">Action</th></tr></thead><tbody>
<?php foreach($page['rows'] as $row): $window=$windows[$row['CRN']]; ?>
<tr data-registration-crn="<?= e($row['CRN']) ?>"><td><?= e($row['display_CRN']??$row['CRN']) ?></td><td><strong><?= e($row['display_course_ID']??$row['course_ID']) ?></strong><br><?= e($row['course_Name']) ?>
<details class="registration-course-details"><summary>Course details</summary><dl><dt>Department</dt><dd><?= e($row['dept_Name']) ?></dd><?php if(isset($window['closes'])): ?><dt>Add/drop deadline</dt><dd><?= e($window['closes']) ?></dd><?php endif; ?><dt>Prerequisites</dt><dd><?= e($row['graduatePrerequisites']??$courseRules[$row['course_ID']]??'Contact the registrar to confirm prerequisites.') ?></dd><?php if(isset($row['graduateCorequisites'])):?><dt>Corequisites</dt><dd><?= e($row['graduateCorequisites']) ?></dd><?php endif;?></dl></details></td><td><?= e((int)$row['section_No']) ?><?php if($row['northbridge_created']??false):?><br><small>Northbridge-created</small><?php endif;?></td><td><?= e($row['course_Credits']) ?></td><td>
<?php foreach($groups[$row['CRN']] as $group): ?><div class="registration-meeting"><?= e($group['meeting_Days']) ?><br><?= e(meeting_schedule_interval($group)) ?><br><span class="muted"><?= e($group['meeting_Date_Range']??'Dates need review') ?><br><?= e($group['Bldg_Name']??'Building unassigned') ?> / <?= e($group['room_Number']??'Room unassigned') ?></span></div><?php endforeach; ?>
</td><td><?= e($row['available_Seats']) ?> / <?= e($row['maximum_Seats']) ?></td><td class="registration-action">
<form method="post" data-registration-action action="<?= e($filterURL) ?>"><input type="hidden" name="csrf" value="<?= e($_SESSION['student_registration_csrf']) ?>"><input type="hidden" name="nonce" value="<?= e($nonce) ?>"><input type="hidden" name="crn" value="<?= e($row['CRN']) ?>"><?php if($registrationAction==='register'&&isset($partnerCodes[$row['CRN']])): ?><label class="registration-pair-choice">Pair with <?= e($partnerCodes[$row['CRN']]) ?><select name="companion_crn" <?= in_array($row['display_course_ID']??$row['course_ID'],$optionalPairs,true)||in_array($partnerCodes[$row['CRN']],$optionalPairs,true)?'':'required' ?>><option value="">Select companion section</option><?php foreach($pairOptions[$row['CRN']] as$choice): ?><option value="<?= e($choice['CRN']) ?>"><?= e('Section '.(int)$choice['section_No'].' · CRN '.($choice['display_CRN']??$choice['CRN']).' · '.$choice['available_Seats'].' seats') ?></option><?php endforeach; ?></select></label><?php endif; ?><?php if($registrationAction==='register'&&$swappable): ?><label class="registration-pair-choice">Replace a registered course (optional)<select name="swap_crn"><option value="">Keep current courses</option><?php foreach($swappable as$old): if((int)$old['CRN']===(int)$row['CRN'])continue; ?><option value="<?= e($old['CRN']) ?>"><?= e($old['course_ID'].' · CRN '.$old['CRN']) ?></option><?php endforeach; ?></select></label><?php endif; ?><button type="submit"><?= $registrationAction==='register'?(isset($partnerCodes[$row['CRN']])&&!in_array($row['display_course_ID']??$row['course_ID'],$optionalPairs,true)&&!in_array($partnerCodes[$row['CRN']],$optionalPairs,true)?'Register Lecture + Lab':'Register'):(isset($partnerCodes[$row['CRN']])?'Drop Lecture + Lab':'Drop Section') ?></button></form>
</td></tr><?php endforeach; ?></tbody></table></div>
<nav class="registration-pages" aria-label="Section pages"><?php for($n=1;$n<=$page['pages'];$n++): ?><a href="<?= e(app_url($path).'?'.http_build_query(['term'=>$term,'department'=>$department,'q'=>$query,'page'=>$n,'semester_ID'=>$termID])) ?>"<?= $n===$page['page']?' aria-current="page"':'' ?>><?= e($n) ?></a><?php endfor; ?></nav>
<?php endif; endif; ?></div>
<script src="<?= e(app_url('assets/js/student-registration.js')) ?>" defer></script>
<?php page_end(); ?>
