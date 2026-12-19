<?php
declare(strict_types=1);
require_once __DIR__.'/academic/degree-audit-view.php';

function student_program_label(string $key): string
{
    return ucfirst(trim(preg_replace('/(?<=[a-z0-9])(?=[A-Z])|[_-]/',' ',$key)));
}
/** Academic policy values belong in the catalog; source provenance stays in project records. */
function student_program_facts(array $facts): void
{
    $facts=array_diff_key($facts,['source'=>true]);
    if(!$facts)return;
    ?><dl class="program-facts"><?php foreach($facts as $key=>$value): ?><div><dt><?= e(is_int($key)?'Item '.($key+1):student_program_label($key)) ?></dt><dd><?php
    if(is_array($value)){if($value)student_program_facts($value);else echo 'None listed';}
    elseif(is_bool($value))echo $value?'Yes':'No';else echo e($value??'Needs review');
    ?></dd></div><?php endforeach; ?></dl><?php
}
function student_program_courses(array $courses,\Northbridge\Academic\DegreeAuditService|StudentProgramCatalogCourses $service,array $program=[],array $node=[]): void
{
    if(!$courses)return;
    ?><div class="program-table-scroll"><table class="program-table"><caption>Required or eligible courses</caption><thead><tr><th scope="col">Course</th><th scope="col">Course Name</th><th scope="col">Credits</th><th scope="col">Minimum Grade</th></tr></thead><tbody><?php
    foreach($courses as $course){$code=is_array($course)?$course['courseCode']:$course;$version=is_array($course)?($course['catalogVersion']??null):null;$details=$service->course($code,$version);$minimum=$node['minimumGrade']??$program['policies']['courseMinimumGrades'][$code]??$program['policies']['minimumGrade']??$program['policies']['biologyMinimumGrade']??null;
        ?><tr<?php if($details['catalogReadPhysical']??false):?> data-physical-course-id="<?=e($details['localCourseId']??'')?>" data-course-version="<?=e($details['catalogVersion']??'')?>"<?php endif;?> data-program-course="<?= e($code) ?>"><td><?= e($code) ?><?php if($details['catalogReadPhysical']??false):?><small class="program-course-identity">Course ID <?=e($details['localCourseId']??'requires review')?><?php if(isset($details['catalogVersion'])):?> · Version <?=e($details['catalogVersion'])?><?php endif;?></small><?php endif;?><?php if($version&&$version!=='2026-2027'): ?><br><small><?= e($version) ?> version</small><?php endif; ?></td><td><?= e($details['title']) ?></td><td><?= e($details['credits']??'Needs review') ?></td><td><?= e($minimum??'See program policies') ?></td></tr><?php
    }?></tbody></table></div><?php
}
/** A catalog outline, never a claim that the student's requirements are complete. */
function student_program_node(array $node,array $program,\Northbridge\Academic\DegreeAuditService|StudentProgramCatalogCourses $service): void
{
    $type=$node['type'];
    $title=match($type){'course-bundle'=>'Lecture/laboratory unit','approved-independent-study'=>'Approved independent study','minimum-lab-bearing-electives'=>'Laboratory electives',default=>\Northbridge\Academic\audit_requirement_title($node)};
    $text=match($type){'course-bundle'=>'Complete every course in this unit; its lecture and laboratory count together.','approved-independent-study'=>'Independent study requires recorded approval in the specified department and course range.','minimum-lab-bearing-electives'=>'Choose the required number of electives with reviewed laboratory evidence.',default=>\Northbridge\Academic\audit_requirement_text($node)};
    ?><section class="program-requirement" data-requirement-type="<?= e($type) ?>"><h3><?= e($title) ?></h3><p><?= e($text) ?></p><?php
    student_program_courses($node['courses']??$node['eligibleCourses']??[],$service,$program,$node);
    foreach($node['options']??[] as $index=>$option){?><details><summary>Option <?= e($index+1) ?></summary><?php
        if(is_string($option))student_program_courses([$option],$service,$program,$node);else student_program_node($option,$program,$service);
        ?></details><?php
    }
    foreach($type==='choose-by-selector'?[$node]:($node['selectors']??[]) as $selector){$fields=array_diff_key($selector,array_flip(['type','minimumCount','minimumCredits']));if($fields)student_program_facts($fields);$options=$service->eligibleOptions($selector,$program['catalogEdition']??'2026-2027');?><details><summary>Eligible catalog courses</summary><?php student_program_courses(array_map(static fn($o)=>['courseCode'=>$o['code'],'catalogVersion'=>$o['version']],$options),$service,$program,$node);if(!$options)echo '<p>Eligible course options require advisor review.</p>';?></details><?php }
    foreach($node['groups']??[] as $child)student_program_node($child,$program,$service);
    foreach($node['constraints']??[] as $constraint)student_program_node($constraint,$program,$service);
    foreach($node['paths']??[] as $name=>$path){?><details><summary><?= e($name) ?> · complete one path</summary><?php student_program_node($path,$program,$service);?></details><?php }
    if($type==='selected-concentration')foreach($program['concentrations']??[] as $name=>$concentration){?><details><summary><?= e($name) ?> concentration</summary><?php foreach(\Northbridge\Academic\audit_concentration_groups($program,$name) as $group)student_program_node($group,$program,$service);$facts=array_diff_key($concentration,['groups'=>true]);if($facts)student_program_facts($facts);?></details><?php }
    foreach($node['domains']??[] as $name=>$codes){?><details><summary><?= e(student_program_label($name)) ?></summary><?php student_program_courses($codes,$service,$program,$node);?></details><?php }
    $remaining=array_diff_key($node,array_flip(['type','courses','eligibleCourses','options','selectors','groups','paths','domains','constraints']));
    if($type!=='choose-by-selector'&&$remaining)student_program_facts($remaining);
    ?></section><?php
}
