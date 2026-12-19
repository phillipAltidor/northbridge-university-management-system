<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/layout.php';
require_role(['Student']);
require_once __DIR__.'/../includes/graduate/Registrar.php';
use Northbridge\Graduate\{Repository,Catalog};
require_once __DIR__.'/../includes/student-profile.php';
header('Cache-Control: no-store, private');header('X-Robots-Tag: noindex, nofollow');
if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)){http_response_code(405);header('Allow: GET, HEAD');exit('Graduate curriculum is read-only.');}
$key=$_GET['program']??'';
if(!is_string($key)||strlen($key)>160){http_response_code(400);exit('Invalid program selection.');}
$program=null;$courses=[];$context=null;$options=[];$error='';$planningCS=false;$prospective=['bindings'=>[], 'reviewRequired'=>false];
try{
    $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
    $q=$pdo->prepare("SELECT g.Program,s.major_ID,m.major_Name,d.dept_Name FROM Student s JOIN Graduate_Student g USING(student_ID) LEFT JOIN Major m USING(major_ID) LEFT JOIN Department d ON d.dept_ID=g.dept_ID WHERE s.student_ID=? AND s.student_Type='Graduate'");$q->execute([(int)$_SESSION['user_id']]);
    $recorded=$q->fetch();$planningCS=$recorded&&(int)$recorded['major_ID']===1;
    $level=match($recorded['Program']??null){"Master's"=>'Masters','PhD'=>'PhD',default=>null};
    if($level===null){http_response_code(403);$error='This page is available only to graduate students.';}
    else{
        $repo=new Repository($pdo);$timeline=require __DIR__.'/../config/academic-timeline.php';$context=$repo->context((int)$_SESSION['user_id'],Repository::term($timeline['current_semester']));
        $prospective=student_profile_graduate_prospective($pdo,(int)$_SESSION['user_id'],Repository::term($timeline['current_semester']));
        $options=array_values(array_filter($repo->programs(),fn($p)=>$p['degree_Level']===$level));
        if($key==='')$key=$context['program']['program_Key']??'';
        if($key!==''){
            $program=$repo->program($key);
            if(!$program||$program['degree_Level']!==$level){http_response_code(404);$error='No curriculum is available for that program at your degree level.';$program=null;}
            else $courses=$repo->curriculum($key);
        }
    }
}catch(Throwable $e){http_response_code(503);$error='Graduate curriculum is temporarily unavailable. Please contact the registrar.';}
finally{if($pdo->inTransaction())$pdo->rollBack();}
page_start('Graduate Program & Curriculum','Student','student/graduate-program.php');
?>
<link rel="stylesheet" href="<?=e(app_url('assets/css/student-programs.css'))?>">
<div class="student-programs">
<?php if($planningCS):?><p><a href="<?=e(app_url('student/computing-plan.php'))?>">Review the proposed Computer Science curriculum</a> — planning only; your recorded program is unchanged.</p><?php endif;?>
<?php if($error):?><p role="alert"><?=e($error)?></p><?php else:?>
<section class="program-panel" aria-labelledby="graduate-assignment-title">
<h2 id="graduate-assignment-title">Your graduate program</h2>
<dl><dt>Recorded degree level</dt><dd><?=e($recorded['Program'])?></dd><dt>Recorded legacy program label (unreviewed)</dt><dd><?=e($recorded['major_Name']??'Identity review required')?></dd><dt>Recorded department</dt><dd><?=e($recorded['dept_Name']??'Department review required')?></dd></dl>
<?php if($context['assignment']&&$context['program']):?><p><?=e($context['program']['program_Name'])?> · <?=e($context['program']['catalog_Version'])?></p>
<?php else:?><p role="status">Your graduate program assignment requires advisor review. Viewing a curriculum does not declare or change your program.</p><?php endif;?>
<?php foreach($prospective['bindings']as$future):?><p data-prospective-graduate-binding><strong>Approved prospective program:</strong> <?=e($future['name'])?> · Effective <?=e(Northbridge\Graduate\CourseVersion::termLabel($future['effectiveTerm']))?>. Recorded legacy declarations remain preserved. Registration and graduation require separate evidence.</p><?php endforeach;?>
<?php if($prospective['reviewRequired']):?><p role="status">A prospective graduate assignment requires renewed approval review. Recorded academic information remains available.</p><?php endif;?>
<p><a href="<?=e(app_url('student/information.php'))?>">Recorded Student Information</a> · <a href="<?=e(app_url('student/academic-status.php'))?>">Graduate Academic Review</a></p>
<p><a href="<?=e(app_url('student/degree-audit.php'))?>">Degree Audit</a> · <a href="<?=e(app_url('student/transcript.php'))?>">Unofficial Transcript</a> · <a href="<?=e(app_url('student/register.php'))?>">Find Course Sections</a></p>
</section>
<?php if($options):?><form method="get" class="program-picker"><label for="graduate-program">Curriculum to view</label><select id="graduate-program" name="program"><option value="">Select a curriculum to inspect</option><?php foreach($options as$o):?><option value="<?=e($o['program_Key'])?>"<?=$key===$o['program_Key']?' selected':''?>><?=e($o['program_Name'].' · '.$o['catalog_Version'].' · '.$o['track'].' · '.($o['review_Status']==='verified'?'Reviewed':ucfirst($o['review_Status'])))?></option><?php endforeach;?></select><button type="submit">View Curriculum</button></form><?php endif;?>
<?php if(!$program):?><p>No approved program version is assigned here. Available catalog entries may be inspected explicitly; they are not your declared curriculum or registration authority. Your recorded profile, transcript and schedules remain available.</p><?php else:$requirements=json_decode($program['requirements_JSON'],true,512,JSON_THROW_ON_ERROR);?>
<section class="program-panel" aria-labelledby="graduate-curriculum-title" data-graduate-curriculum>
<h2 id="graduate-curriculum-title"><?=e($program['program_Name'])?></h2>
<p><?=e($program['award'])?> · Catalog <?=e($program['catalog_Version'])?> · <?=e($requirements['credits']??'Unverified')?> credits</p>
<?php if($program['authority']==='synthetic'):?><p role="note">Isolated synthetic policy test. This curriculum and its policies are not official academic certification.</p>
<?php elseif($program['authority']==='northbridge'):?><p role="status">Owner-approved Northbridge project curriculum. Official 2026–2027 Old Westbury applicability is not certified. Admission, registration and graduation clearance remain restricted pending separate evidence.</p>
<?php elseif($program['review_Status']!=='verified'||$program['source_Status']!=='verified'):?><p role="status">Provisional curriculum. Catalog-edition applicability and academic policies require advisor review. This display does not authorize registration or graduation.</p><?php endif;?>
<?php if(str_starts_with($program['source_URL'],'https://')):?><p><a href="<?=e($program['source_URL'])?>" rel="noopener noreferrer">Academic source</a> · Evidence edition: <?=e($program['edition'])?></p><?php endif;?>
<?php if(($context['program']['program_Key']??null)===$program['program_Key']&&$context['policy']!==null):?>
<dl class="program-facts"><div><dt>Minimum graduate GPA</dt><dd><?=e(number_format((float)$context['policy']['minimumGpa'],2))?></dd></div><div><dt>Minimum graded-course points</dt><dd><?=e(number_format((float)$context['policy']['minimumCoursePoints'],2))?></dd></div><div><dt>Repeat GPA treatment</dt><dd><?=e(match($context['policy']['repeatGpa']){'latest'=>'Most recent attempt','highest'=>'Highest attempt','all'=>'All attempts'})?></dd></div></dl>
<?php elseif($program['authority']==='northbridge'):?><p>Northbridge graduate project policies G01–G18 are approved separately. Viewing these requirements does not assign a program or authorize academic activation.</p><?php else:?><p>Grading, minimum grades, repeats, transfer, residency and completion policies require reviewed catalog evidence.</p><?php endif;?>
<?php if(isset($requirements['firstTerm'])):?><p>First Northbridge effective term: <?=e(Northbridge\Graduate\CourseVersion::termLabel((int)$requirements['firstTerm']))?>. No course offerings or meeting dates are established by this curriculum.</p><?php endif;?>
<?php foreach(['Required'=>$requirements['required']??[],'Elective options'=>array_values(array_unique(array_merge([], ...array_map(fn($p)=>$p['courses']??[],$requirements['electives']??[]))))]as$title=>$keys):?>
<h3><?=e($title)?></h3>
<?php if($title==='Elective options'):foreach($requirements['electives']??[]as$pool):?><p>Choose <?=e($pool['count'])?> from <?=e(implode(', ',array_map(fn($c)=>$courses[$c]['course_Code']??'Unverified',$pool['courses'])))?>.</p><?php endforeach;endif;?>
<div class="program-table-scroll"><table class="program-table"><caption><?=e($title)?></caption><thead><tr><th scope="col">Course</th><th scope="col">Course Name</th><th scope="col">Credits</th><th scope="col">Academic rules</th></tr></thead><tbody>
<?php foreach($keys as$courseKey):$c=$courses[$courseKey]??null;if(!$c)continue;?><tr><th scope="row"><?=e($c['course_Code'])?></th><td><?=e($c['title'])?></td><td><?=e($c['credits'])?></td><td>Prerequisites: <?=e(Catalog::rule($c['prerequisites_JSON']===null?null:json_decode($c['prerequisites_JSON'],true,512,JSON_THROW_ON_ERROR),$courses))?><br>Corequisites: <?=e(Catalog::rule($c['corequisites_JSON']===null?null:json_decode($c['corequisites_JSON'],true,512,JSON_THROW_ON_ERROR),$courses))?><br><a href="<?=e(app_url('student/register.php').'?'.http_build_query(['term'=>'next','q'=>$c['course_Code']]))?>">Find sections</a></td></tr><?php endforeach;?>
</tbody></table></div><?php endforeach;?>
<?php if(isset($requirements['capstone'])):?><p><strong>Capstone:</strong> <?=e(Catalog::label($requirements['capstone']['courseKey'],$courses))?>. Supervised project evidence and final clearance are evaluated separately from course credit.</p><?php endif;?>
<p>Course availability is term-specific. A curriculum listing is not an offering or a seat reservation. Full-time registration is limited to 16 credits; part-time registration is limited to 8 credits under the approved Northbridge project rules.</p>
</section><?php endif;endif;?>
</div>
<?php page_end();?>
