<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/layout.php';
require_role(['Faculty']);
require_once __DIR__.'/../includes/faculty-access.php';
faculty_readonly();$faculty=require_faculty_identity($pdo);
$filters=[];foreach(['q','level','program','page','student_status']as$key){$value=$_GET[$key]??match($key){'page'=>'1','student_status'=>'current',default=>''};if(!is_string($value)){http_response_code(400);exit('Select valid student search filters.');}$filters[$key]=$value;}
if(!preg_match('/^[1-9][0-9]{0,6}$/D',$filters['page'])){http_response_code(400);exit('Select a valid page.');}
try{$directory=faculty_student_directory($pdo,$filters['q'],$filters['level'],$filters['program'],(int)$filters['page'],$filters['student_status']);}catch(InvalidArgumentException $error){http_response_code(400);exit(e($error->getMessage()));}
$q=$filters['q'];$matches=$directory['rows'];
$link=static function(int $page)use($filters):string{return '?'.http_build_query(['q'=>$filters['q'],'level'=>$filters['level'],'program'=>$filters['program'],'student_status'=>$filters['student_status'],'page'=>$page]);};
page_start('Student Academic Information','Faculty','faculty/students.php');?>
<form method="get">
<label for="student-search">Student name, ID or university email</label><input type="search" id="student-search" name="q" value="<?=e($q)?>" maxlength="100">
<label for="student-status">Student Status</label><select id="student-status" name="student_status">
<?php foreach(StudentDirectoryStatus::LABELS as $value=>$label): ?><option value="<?=e($value)?>"<?=$filters['student_status']===$value?' selected':''?>><?=e($label)?></option><?php endforeach; ?>
</select>
<label for="student-level">Student Level</label><select id="student-level" name="level"><?php foreach([''=>'All Levels','Undergraduate'=>'Undergraduate','Masters'=>"Master’s",'PhD'=>'PhD']as$value=>$label):?><option value="<?=e($value)?>" <?=$filters['level']===$value?'selected':''?>><?=e($label)?></option><?php endforeach;?></select>
<label for="student-program">Major / Program</label><select id="student-program" name="program"><option value="">All Programs</option><?php foreach($directory['options']as$option):?><option value="<?=e($option['major_ID'])?>" <?=$filters['program']===(string)$option['major_ID']?'selected':''?>><?=e($option['major_Name'])?></option><?php endforeach;?></select>
<button>Search Students</button><a href="students.php">Clear Filters</a></form>
<p>Academic information only. Personal addresses, birth dates and credentials are not available.</p>
<p role="status"><?=e($directory['total'])?> <?= $directory['total']===1?'student':'students' ?> · Page <?=e($directory['page'])?> of <?=e($directory['pages'])?></p>
<div class="table-wrap" role="region" aria-label="Student academic search results" tabindex="0"><table><thead><tr><th scope="col">Student</th><th scope="col">Level / classification</th><th scope="col">Program / Major</th><th scope="col">Academic records</th></tr></thead><tbody><?php foreach($matches as$s):?><tr data-student-id="<?=e($s['student_ID'])?>"><td><?=e($s['student_ID'].' · '.implode(' ',array_filter([$s['first_Name'],$s['middle_Name'],$s['last_Name']])))?></td><td><?=e($s['student_Type'].' · '.$s['student_Year'])?></td><td><?=e($s['student_Type']==='Graduate'?($s['graduate_Program']??'Program assignment requires review'):$s['major_Name'])?><?php foreach($s['graduate_Prospective']??[]as$future):?><br><small>Approved prospective program: <?=e($future)?></small><?php endforeach;?></td><td><a href="transcript.php?student_id=<?=e($s['student_ID'])?>">Unofficial Transcript</a> · <a href="degree-audit.php?student_id=<?=e($s['student_ID'])?>">Degree Audit</a></td></tr><?php endforeach;?></tbody></table></div>
<?php if(!$matches):?><p>No matching students.</p><?php endif;?>
<nav aria-label="Student result pages"><?php if($directory['page']>1):?><a href="<?=e($link($directory['page']-1))?>">Previous</a><?php endif;?><?php if($directory['page']<$directory['pages']):?> <a href="<?=e($link($directory['page']+1))?>">Next</a><?php endif;?></nav>
<?php page_end();?>
