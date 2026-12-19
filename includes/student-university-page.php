<?php
declare(strict_types=1);
require_once __DIR__.'/layout.php';$audience=isset($universityAudience)&&$universityAudience==='Faculty'?'Faculty':'Student';require_role([$audience]);if($audience==='Faculty'){require_once __DIR__.'/faculty-access.php';require_faculty_identity($pdo);}if($audience==='Faculty'&&!in_array($universityKind??null,['courses','prerequisites','departments'],true))throw new LogicException('Unsupported Faculty catalog page.');
require_once __DIR__.'/student-university.php';
if($audience==='Student'&&in_array($universityKind??null,['courses','prerequisites'],true)){require __DIR__.'/student-course-catalog-page.php';return;}
$titles=['departments'=>'Departments','courses'=>'Courses in a Department','prerequisites'=>'Course Prerequisites','semesters'=>'Semesters','buildings'=>'Buildings'];
if(!isset($universityKind,$titles[$universityKind]))throw new LogicException('Unknown university page.');
header('Cache-Control: no-store, private');header('X-Robots-Tag: noindex, nofollow');
if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)){http_response_code(405);header('Allow: GET, HEAD');exit('University information is read-only.');}
$isCourseCatalog=in_array($universityKind,['courses','prerequisites'],true);
$edition=($isCourseCatalog?($_GET['edition']??'2026-2027'):'2026-2027'); /* Only course views have catalog editions. */
if(!is_string($edition)||!preg_match('/^20[0-9]{2}-20[0-9]{2}$/D',$edition)){http_response_code(400);exit('Select a valid catalog edition.');}
$department='0';$view='current';$query='';$number='1';$level=null;$courseID=null;
if($isCourseCatalog){
$department=$_GET['department']??'0';$view=$_GET['view']??'current';$query=$_GET['q']??'';$number=$_GET['page']??'1';$level=$_GET['level']??null;$courseID=$_GET['course']??null;
if(!is_string($department)||!ctype_digit($department)||strlen($department)>9||!is_string($view)||!in_array($view,['current','all'],true)||!is_string($query)||mb_strlen($query)>100||!is_string($number)||!ctype_digit($number)||strlen($number)>6||($level!==null&&(!is_string($level)||!in_array($level,['Undergraduate','Graduate','all'],true)))||($courseID!==null&&(!is_string($courseID)||!preg_match('/^[A-Za-z0-9_.@-]{1,20}$/D',$courseID)))){http_response_code(400);exit('Invalid university information filters.');}
}
$reader=new StudentUniversity($pdo);$student=null;$error='';$rows=[];$departments=[];$page=null;$selected=null;$legacy=[];
try{
    $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();$student=$audience==='Student'?$reader->identity((int)$_SESSION['user_id']):null;if($audience==='Faculty'){$f=$pdo->prepare('SELECT faculty_ID FROM Faculty WHERE faculty_ID=?');$f->execute([(int)$_SESSION['user_id']]);if($f->fetchColumn())$student=['student_Type'=>'all'];}
    if(!$student){http_response_code(404);$error='Your student record could not be found.';}
    elseif(in_array($universityKind,['courses','prerequisites'],true)){
        $level??=$student['student_Type'];$departments=$reader->departments();
        if((int)$department&&!in_array((int)$department,array_map('intval',array_column($departments,'dept_ID')),true)){http_response_code(404);$error='The selected department could not be found.';}
        else{
            $scope=$reader->filter($reader->courses(),(int)$department,$level,$view,'',$edition);
            if($courseID!==null){foreach($scope as $candidate)if($candidate['course_ID']===$courseID){$selected=$candidate;break;}if(!$selected){http_response_code(404);$error='The selected course is not available in this catalog view.';}elseif(!$selected['rule'])$legacy=$reader->legacyPrerequisites($courseID);}
            $filtered=$reader->filter($scope,0,'all','all',$query);$page=schedule_page($filtered,25,max(1,(int)$number));
        }
    }else $rows=$reader->{$universityKind}();
}catch(Throwable $e){http_response_code(503);$error='University information is temporarily unavailable. Please try again later.';$page=null;$rows=[];$selected=null;}
finally{if($pdo->inTransaction())$pdo->rollBack();}
$path=strtolower($audience).'/'.($universityKind==='prerequisites'?'course-prerequisites':$universityKind).'.php';
$link=static function(array $params)use($path,$department,$level,$view,$query,$edition):string{return app_url($path).'?'.http_build_query(array_replace(['department'=>$department,'level'=>$level,'view'=>$view,'q'=>$query,'edition'=>$edition],$params));};
page_start($titles[$universityKind],$audience,$path);
?>
<link rel="stylesheet" href="<?= e(app_url('assets/css/student-university.css')) ?>">
<div class="student-university">
<?php if($isCourseCatalog): ?><form method="get"><label for="catalog-edition">Catalog edition</label><select id="catalog-edition" name="edition"><?php $editions=$pdo->query("SELECT DISTINCT definition_JSON->>'$.catalogVersion' edition FROM NB_AcademicCourse ORDER BY edition")->fetchAll(PDO::FETCH_COLUMN);foreach($editions as$ed):?><option value="<?=e($ed)?>"<?=$ed===$edition?' selected':''?>><?=e($ed)?></option><?php endforeach;?></select><button>Select Catalog</button></form><?php endif; ?>
<?php if($error): ?><p class="error-message" role="alert"><?= e($error) ?></p><?php elseif($student): ?>
<?php if($universityKind==='departments'): ?>
<div class="university-scroll"><table class="university-table"><caption>University departments</caption><thead><tr><th scope="col">Department ID</th><th scope="col">Department</th><th scope="col">Office</th><th scope="col">Contact</th><th scope="col">Chair / Manager</th><th scope="col">Courses</th></tr></thead><tbody>
<?php foreach($rows as $row): ?><tr data-department-id="<?= e($row['dept_ID']) ?>"><td><?= e($row['dept_ID']) ?></td><td><?= e($row['dept_Name']) ?></td><td><?= e($row['Bldg_Name']??'Not provided') ?><?= $row['room_Number']!==null?' / '.e($row['room_Number']):'' ?></td><td><?= e($row['Email']) ?><br><?= e($row['Phone_No']) ?></td><td>Chair: <?= e($row['chair_Name']?:'Not provided') ?><br>Manager: <?= e($row['dept_Manager'] ?: 'Not assigned') ?></td><td><a href="<?= e(app_url(strtolower($audience).'/courses.php').'?department='.$row['dept_ID']) ?>">View Courses</a></td></tr><?php endforeach; ?></tbody></table></div>
<?php elseif($universityKind==='semesters'): ?>
<div class="university-scroll"><table class="university-table"><caption>Recorded semesters · chronological order</caption><thead><tr><th scope="col">Semester ID</th><th scope="col">Semester</th><th scope="col">Academic Timeline</th></tr></thead><tbody><?php foreach($rows as $row): ?><tr data-semester-id="<?= e($row['semester_ID']) ?>"><td><?= e($row['semester_ID']) ?></td><td><?= e($row['semester_Name']) ?></td><td><?= e($row['status']) ?></td></tr><?php endforeach; ?></tbody></table></div>
<?php elseif($universityKind==='buildings'): ?>
<div class="university-scroll"><table class="university-table"><caption>Campus buildings</caption><thead><tr><th scope="col">Building ID</th><th scope="col">Building</th><th scope="col">Usage</th><th scope="col">Recorded Rooms</th></tr></thead><tbody><?php foreach($rows as $row): ?><tr data-building-id="<?= e($row['Bldg_ID']) ?>"><td><?= e($row['Bldg_ID']) ?></td><td><?= e($row['Bldg_Name']) ?></td><td><?= e($row['building_Usage']) ?></td><td><?= e($row['room_Count']) ?></td></tr><?php endforeach; ?></tbody></table></div>
<?php else: ?>
<form method="get" class="university-filters"><input type="hidden" name="edition" value="<?=e($edition)?>"><label>Department <select name="department"><option value="0">All departments</option><?php foreach($departments as $row): ?><option value="<?= e($row['dept_ID']) ?>"<?= (int)$department===(int)$row['dept_ID']?' selected':'' ?>><?= e($row['dept_Name']) ?></option><?php endforeach; ?></select></label><label>Academic level <select name="level"><?php foreach(['Undergraduate','Graduate','all'] as $option): ?><option value="<?= e($option) ?>"<?= $level===$option?' selected':'' ?>><?= e($option==='all'?'All levels':$option) ?></option><?php endforeach; ?></select></label><label>Catalog view <select name="view"><option value="current"<?= $view==='current'?' selected':'' ?>>Current catalog / graduate records</option><option value="all"<?= $view==='all'?' selected':'' ?>>All recorded versions</option></select></label><label>Course code or name <input name="q" maxlength="100" value="<?= e($query) ?>"></label><button type="submit">Search</button></form>

<?php if($universityKind==='prerequisites'&&$selected): ?>
<section class="university-panel" data-selected-course="<?= e($selected['course_ID']) ?>"><h2><?= e($selected['code'].' · '.$selected['course_Name']) ?></h2><p><?= e($selected['dept_Name'].' · '.$selected['course_Type'].' · '.$selected['course_Credits'].' credits') ?><?= $selected['version']?' · Catalog '.e($selected['version']):' · Legacy course record' ?></p>
<?php if(in_array($selected['definition']['origin']??null,['northbridge-created','northbridge-version'],true)):?><p>Northbridge-created course · no official SUNY Old Westbury offering is implied.</p><?php endif;?>
<p><?= e($selected['definition']['description']??$selected['course_DSC']) ?></p><h3>Prerequisites and corequisites</h3>
<?php if($selected['course_Type']==='Graduate'&&($selected['metadataReviewed']??false)): ?><p><?=e($selected['sourceLabel'])?></p><p class="university-rule"><?=e($selected['ruleText'])?></p><p class="university-notice">Published curriculum does not establish admissions, course offerings or academic activation.</p>
<?php elseif($selected['rule']): ?><p class="university-rule"><?= e(student_university_prerequisite($selected['rule'])) ?></p>
<?php elseif($audience==='Faculty'&&!$legacy): ?>
<p>No prerequisites are recorded for this course. Confirm catalog requirements with the registrar.</p>
<?php else: ?>
<?php if($audience==='Faculty'): ?><p class="university-notice">These prerequisites come from the original course record. Confirm current requirements with the registrar.</p>
<?php else: ?><p class="university-notice">These are stored legacy prerequisite links. Complete prerequisite and approval rules have not been reviewed for online registration. Confirm requirements with the registrar.</p><?php endif; ?>
<?php if(!$legacy): ?><p>No prerequisite links are recorded. This does not confirm that the course has no prerequisites.</p><?php else: ?><div class="university-scroll"><table class="university-table"><thead><tr><th>Prerequisite Course</th><th>Course Name</th><th>Minimum Grade</th></tr></thead><tbody><?php foreach($legacy as $r): ?><tr><td><?= e($r['prerequisite_course_ID']) ?></td><td><?= e($r['course_Name']) ?></td><td><?= e($r['min_Grade_Req']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; endif; ?></section>
<?php elseif($universityKind==='prerequisites'): ?><p>Select a course below to view its prerequisites.</p><?php endif; ?>
<?php if($page): ?><p><?= e($page['total']) ?> course(s) · Showing <?= e($page['start']) ?>–<?= e($page['end']) ?></p>
<?php if(!$page['rows']): ?><p>No courses match these filters.</p><?php else: ?><div class="university-scroll"><table class="university-table"><caption>Courses in the selected catalog view</caption><thead><tr><th scope="col">Course</th><th scope="col">Course Name</th><th scope="col">Department</th><th scope="col">Credits</th><th scope="col">Level / Catalog</th><th scope="col">Prerequisites</th></tr></thead><tbody>
<?php foreach($page['rows'] as $row): ?><tr data-course-id="<?= e($row['course_ID']) ?>"><td><?= e($row['code']) ?></td><td><?= e($row['course_Name']) ?><?php if(in_array($row['definition']['origin']??null,['northbridge-created','northbridge-version'],true)):?><br>Northbridge-created<?php endif;?></td><td><?= e($row['dept_Name']) ?></td><td><?= e($row['course_Credits']) ?></td><td><?= e($row['course_Type']) ?><br><?= e($row['version']??'Legacy record') ?><?php if($row['course_Type']==='Graduate'&&($row['metadataReviewed']??false)):?><small class="university-course-identity"><?=e($row['sourceLabel'])?></small><?php endif;?></td><td><a href="<?= e(app_url(strtolower($audience).'/course-prerequisites.php').'?'.http_build_query(['course'=>$row['course_ID'],'department'=>$department,'level'=>$level,'view'=>$view])) ?>">View Prerequisites</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<nav class="university-pages" aria-label="Course pages"><?php for($n=1;$n<=$page['pages'];$n++): ?><a href="<?= e($link(['page'=>$n])) ?>"<?= $n===$page['page']?' aria-current="page"':'' ?>><?= e($n) ?></a><?php endfor; ?></nav>
<?php endif; endif; endif; ?></div>
<?php page_end(); ?>
