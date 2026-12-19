<?php
declare(strict_types=1);
require_once __DIR__.'/layout.php';require_role(['Student']);
if(in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)){require __DIR__.'/student-program-catalog-page.php';return;}
require_once __DIR__.'/student-program-feedback.php';require_once __DIR__.'/program-changes.php';
require_once __DIR__.'/student-programs.php';require_once __DIR__.'/student-program-requirements.php';
if(!isset($programKind,$programMode)||!in_array($programMode,['list','requirements','add'],true))throw new LogicException('Invalid program page.');
StudentPrograms::kind($programKind);
// Old Add URLs are compatibility entrances to the consolidated management page.
$programMode=$programMode==='requirements'?'requirements':'list';$canAdd=$programMode==='list';
$plural=$programKind==='major'?'Majors':'Minors';$title=$canAdd?$plural:ucfirst($programKind).' Requirements';
$path='student/'.($canAdd?strtolower($plural):$programKind.'-requirements').'.php';
header('Cache-Control: no-store, private');header('X-Robots-Tag: noindex, nofollow');
$methods=$canAdd?['GET','HEAD','POST']:['GET','HEAD'];
if(!in_array($_SERVER['REQUEST_METHOD'],$methods,true)){http_response_code(405);header('Allow: '.implode(', ',$methods));exit('Unsupported request method.');}
$view=$_GET['view']??'current';
if(!is_string($view)||!in_array($view,['current','all'],true)){http_response_code(400);exit('Invalid catalog view.');}
$id=$_GET['id']??null;
if($id!==null&&(!is_string($id)||!ctype_digit($id)||strlen($id)>9||(int)$id<1)){http_response_code(400);exit('Invalid program selection.');}
$student=null;$catalog=[];$declared=[];$selected=null;$error='';$legacy=[];$details=null;$programConflicts=[];$attemptedProgram=0;$attemptedName='';
$_SESSION['student_programs_csrf']??=bin2hex(random_bytes(32));
try{
    $service=new StudentPrograms($pdo,(int)$_SESSION['user_id']);$student=$service->student();
    if(!$student){http_response_code(404);$error='Your student record could not be found.';}
    else{
        if($_SERVER['REQUEST_METHOD']==='POST'){
            $token=$_POST['csrf']??null;$nonce=$_POST['nonce']??null;$posted=$_POST['program_id']??null;
            if(!is_string($token)||!hash_equals($_SESSION['student_programs_csrf'],$token)||!is_string($nonce)||($_SESSION['student_programs_nonces'][$nonce]??null)!==$programKind){http_response_code(403);$error='This form has expired. Refresh the page and try again.';}
            else{
                unset($_SESSION['student_programs_nonces'][$nonce]);
                if(!is_string($posted)||!ctype_digit($posted)||strlen($posted)>9||(int)$posted<1){http_response_code(400);$error='Invalid program selection.';}
                else{
                    $attemptedProgram=(int)$posted;$attemptedName=$service->program($programKind,$attemptedProgram)['name']??'';
                    {
                        if($reason=$service->reason($programKind,(int)$posted))throw new StudentProgramDenied($reason);
                        if($reason=(new ProgramChanges($pdo))->availability((int)$student['student_ID']))throw new StudentProgramDenied($reason);
                        header('Location: '.app_url('student/program-change.php').'?'.http_build_query(['kind'=>$programKind,'operation'=>'add','new_id'=>(int)$posted]),true,303);exit;
                    }

                }
            }
        }
        $catalog=$service->catalog($programKind);$declared=$service->declarations($programKind);$programConflicts=$service->conflicts();
        if($id===null&&in_array($programMode,['requirements','list'],true)){$reviewed=array_values(array_filter($catalog,static fn($p)=>$p['definition']!==null));$id=$programKind==='major'?(string)$student['major_ID']:(string)($declared[0]['id']??$reviewed[0]['id']??$catalog[0]['id']??0);}
        if($id!==null){$selected=$service->program($programKind,(int)$id);if(!$selected){http_response_code(404);$error='The selected program could not be found.';}}
    }
}catch(StudentProgramDenied $e){http_response_code(422);$error=$e->getMessage();}
catch(Throwable $e){http_response_code(503);$error='Program information is temporarily unavailable. Please contact the registrar if this continues.';$selected=null;$catalog=[];}
// Finish database/catalog work before page output so a failed load cannot leak a fatal error.
try{
    if($student&&$canAdd){
        if(!$catalog){$catalog=$service->catalog($programKind);$declared=$service->declarations($programKind);}
        if($id!==null&&!$selected)$selected=$service->program($programKind,(int)$id);
    }
    if($student&&in_array($programMode,['requirements','list'],true)&&$selected){
        if($selected['definition'])$details=new \Northbridge\Academic\DegreeAuditService($pdo);
        else $legacy=$service->legacyRequirements($programKind,(int)$selected['id']);
    }
}catch(Throwable $e){http_response_code(503);$error='Program information is temporarily unavailable. Please contact the registrar if this continues.';$selected=null;$catalog=[];}

$nonce=bin2hex(random_bytes(24));if($canAdd){$_SESSION['student_programs_nonces'][$nonce]=$programKind;while(count($_SESSION['student_programs_nonces'])>10)array_shift($_SESSION['student_programs_nonces']);}
$feedback=$_SERVER['REQUEST_METHOD']==='POST'&&$error!=='';
$flash=$_SESSION['student_programs_flash']??'';unset($_SESSION['student_programs_flash']);
page_start($title,'Student',$path);
?>
<link rel="stylesheet" href="<?= e(app_url('assets/css/student-programs.css')) ?>">
<script src="<?= e(app_url('assets/js/student-program-feedback.js')) ?>" defer></script>
<div class="student-programs">
<?php if($feedback): student_program_feedback($error,$programKind==='major'?'Unable to select this major':'Unable to select this minor',$attemptedProgram,$attemptedName); elseif($error): ?><p class="error-message" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if($flash): ?><p class="program-success" role="status"><?= e($flash) ?></p><?php endif; ?>
<?php if($student): ?>
<?php foreach($programConflicts as$conflict): ?><p class="program-notice" role="alert"><?= e('Program conflict: '.$conflict['subject'].' is declared as both a major and minor. Change the conflicting program or contact the registrar.') ?></p><?php endforeach; ?>
<section class="program-panel" aria-label="Your declarations"><h2>Your declared <?= e(strtolower($plural)) ?></h2>
<?php if(!$declared): ?><p>No <?= e($programKind) ?> declarations are recorded.</p><?php else: ?><ul><?php foreach($declared as $own): ?><li data-declared-program="<?= e($own['id']) ?>"><?= e($own['name']) ?><?= $programKind==='major'&&(int)$own['id']===(int)$student['major_ID']?' · Primary major':'' ?> <span class="muted">· Declared <?= e($own['date_Of_Choice']) ?></span> · <a href="<?= e(app_url('student/'.strtolower($plural).'.php').'?'.http_build_query(['view'=>$view,'id'=>$own['id']]).'#program-requirements') ?>">Requirements</a></li><?php endforeach; ?></ul><?php endif; ?>
<details class="program-management">
<summary>Manage <?= e(ucfirst($programKind)) ?></summary>
<div class="program-management-options">
<a href="<?= e(app_url('student/program-change.php').'?kind='.$programKind) ?>">Change <?= e(ucfirst($programKind)) ?></a>
<?php if($programKind==='major'): ?><?php if(count($declared)>=2): ?><a href="<?= e(app_url('student/program-change.php').'?kind=major&operation=remove') ?>">Remove Major</a><?php else: ?><span class="program-management-disabled" aria-disabled="true" title="You must have at least two declared majors.">Remove Major</span><?php endif; ?><?php else: ?><?php if($declared): ?><a href="<?= e(app_url('student/program-change.php').'?kind=minor&operation=remove') ?>">Remove Minor</a><?php else: ?><span class="program-management-disabled" aria-disabled="true">Remove Minor</span><?php endif; ?><?php endif; ?>
<a href="<?= e(app_url('student/program-change.php').'?kind='.$programKind.'#program-change-history') ?>">View Program History</a>
</div>
</details>
<p><a href="<?= e(app_url('student/degree-audit.php')) ?>">View your degree audit</a></p></section>
<?php if($programMode==='requirements'): ?>
<form method="get" class="program-picker"><label>Choose a <?= e($programKind) ?> <select name="id"><?php foreach($catalog as $row): ?><option value="<?= e($row['id']) ?>"<?= (int)$id===(int)$row['id']?' selected':'' ?>><?= e($row['name']) ?></option><?php endforeach; ?></select></label><button type="submit">View Requirements</button></form>
<?php require __DIR__.'/student-program-requirements-panel.php'; ?>
<?php else: ?>
<form method="get" class="program-picker"><?php if($programMode==='list'&&$selected): ?><input type="hidden" name="id" value="<?= e($selected['id']) ?>"><?php endif; ?><label>Programs to display <select name="view"><option value="current"<?= $view==='current'?' selected':'' ?>>Current undergraduate catalog</option><option value="all"<?= $view==='all'?' selected':'' ?>>All recorded programs</option></select></label><button type="submit">Show Programs</button></form>
<div class="program-table-scroll" id="program-catalog"><table class="program-table"><caption><?= e(($view==='current'?'Current catalog ':'All recorded ').strtolower($plural)) ?></caption><thead><tr><th scope="col"><?= e(ucfirst($programKind)) ?></th><th scope="col">Department</th><th scope="col">Requirements</th><?php if($canAdd): ?><th scope="col">Declaration</th><?php endif; ?></tr></thead><tbody>
<?php foreach($catalog as $row): if($view==='current'&&!$row['definition'])continue; ?><tr data-catalog-program="<?= e($row['id']) ?>"<?= $selected&&(int)$selected['id']===(int)$row['id']?' class="program-selected"':'' ?>><td><?= e($row['name']) ?></td><td><?= e($row['dept_Name']) ?></td><td><a href="<?= e(app_url('student/'.strtolower($plural).'.php').'?'.http_build_query(['view'=>$view,'id'=>$row['id']]).'#program-requirements') ?>"><?= $row['definition']?'View catalog requirements':'View legacy requirements' ?></a></td>
<?php if($canAdd): ?><td><form method="post" action="<?= e(app_url($path).'?'.http_build_query(['view'=>$view]+($selected?['id'=>$selected['id']]:[]))) ?>"><input type="hidden" name="csrf" value="<?= e($_SESSION['student_programs_csrf']) ?>"><input type="hidden" name="nonce" value="<?= e($nonce) ?>"><input type="hidden" name="program_id" value="<?= e($row['id']) ?>"><button type="submit"><?= $programKind==='major'?'Add Major':'Add Minor' ?></button></form></td><?php endif; ?></tr><?php endforeach; ?></tbody></table></div>
<?php if($programMode==='list')require __DIR__.'/student-program-requirements-panel.php'; ?>
<?php endif; endif; ?></div>
<?php page_end(); ?>
