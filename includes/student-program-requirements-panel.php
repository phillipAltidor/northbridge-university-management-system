<?php
if(!isset($programKind)){if(!headers_sent())http_response_code(404);return;}
// The controller owns 404/503 responses; a failed load legitimately has no selection.
if(!isset($selected))return;
?>
<?php if($selected): ?><section id="program-requirements" class="program-panel" data-program-id="<?= e($selected['id']) ?>"><h2><?= e($selected['versionMetadata']['displayName']??$selected['name']) ?></h2><p><?= e($selected['versionDepartmentName']??$selected['dept_Name']) ?></p>
<?php if($selected['definition']): $definition=$selected['definition']; ?>
<p>Catalog <?= e($definition['catalogEdition']) ?></p>
<?php foreach($definition['groups'] as $node)student_program_node($node,$definition,$details); ?>
<?php foreach(['policies'=>'Program policies','degreeRequirements'=>'Degree requirements','countingPolicy'=>'Course counting rules'] as $key=>$heading)if(!empty($definition[$key])): ?><details class="program-policy" open><summary><?= e($heading) ?></summary><?php student_program_facts($definition[$key]); ?></details><?php endif; ?>
<?php $notes=array_values(array_filter(array_map(static fn($note)=>match($note){
    'Supporting-course group label does not automatically classify every BU course as liberal arts; use approved classification evidence.'=>null,
    'Honor both the 24-credit floor and six-course minimum; eligible 3-credit electives may require an additional course.'=>'Electives must meet both the 24-credit and six-course minimums.',
    'EL3811 is retained as a source-listed option; insufficient metadata prevents automatic registration/credit evaluation for that option until reviewed.'=>'EL3811 requires advisor review.',
    'Mathematics is the initially offered concentration recommended for the isolated pilot; other official options remain in source evidence for later expansion. No existing student is reassigned.'=>null,
    'Use the supplied prerequisite definitions for progression; no additional policy PDF required.'=>null,
    'Science plan and advisor approval are reviewed evidence; raw source wording is preserved.'=>'A science plan and advisor approval are required.',
    'Historical ED4050/ED5925 versions remain explicit. Malformed ED5925 prerequisite text requires a logged advisor resolution, not an invented ED400 course.'=>'ED5925 prerequisites require advisor review.',
    'The explicit eight-core + three-elective + one-biology groups determine completion; loose minimum-11 wording does not remove a listed group.'=>null,
    'Count actual biology credits: an eligible 4-credit BS2100 is not reduced to 3.'=>null,
    'The 8-credit upper-division elective group uses approved Media Studies/Production categories; an arbitrary AS/MC course is not automatically eligible.'=>'Upper-division electives must be approved Media Studies or Media Production courses.',
    'With the published current credits these choices normally yield 19 credits; retain actual credits.'=>null,
    'HI3001 cannot count twice. A 3+1 lecture/lab bundle counts as one science elective unit with 4 earned credits. XX9990 is an approval-based placeholder, not a course to create.'=>'HI3001 counts once. A lecture/lab bundle is one four-credit science elective. Substitutions require approval.',
    'Astronomy lecture plus lab counts as one bundled elective unit, contributing its actual 4 credits; minimum degree/minor totals are not forced to exactly 17.'=>'An astronomy lecture/lab bundle is one four-credit elective.',
    'EL4800 prerequisites may require additional analysis courses beyond the minor group; do not waive prerequisites.'=>'EL4800 may require prerequisite courses beyond this minor.',
    'Only the listed minor production pool is automatically offered. The one-VA limit does not invent unlisted VA choices; substitutions need approval.'=>'Production electives are limited to the listed courses. Substitutions require approval.',
    default=>$note,
},$definition['notes']??[]))); ?>
<?php if($notes): ?><h3>Program notes</h3><ul><?php foreach($notes as $note): ?><li><?= e($note) ?></li><?php endforeach; ?></ul><?php endif; ?>
<?php elseif($selected['versionBindingReviewRequired']??false): ?><p class="program-notice">Program-version records exist. A reviewed effective catalog binding is required before these requirements can be applied to your degree audit or online declaration. Contact the registrar.</p><?php else: ?><p class="program-notice">This is a legacy program record. Its complete academic rules have not been reviewed for online declaration. The stored course requirements below are not a complete degree evaluation; contact the registrar.</p>
<?php if(!$legacy): ?><p>No course requirements are recorded for this program.</p><?php else: ?><div class="program-table-scroll"><table class="program-table"><thead><tr><th>Course</th><th>Course Name</th><th>Credits</th><th>Minimum Grade</th></tr></thead><tbody><?php foreach($legacy as $course): ?><tr><td><?= e($course['course_ID']) ?></td><td><?= e($course['course_Name']) ?></td><td><?= e($course['course_Credits']) ?></td><td><?= e($course['min_Grade_Req']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; endif; ?>
<p><a href="<?= e(app_url('student/'.$programKind.'s.php').'?'.http_build_query(['view'=>$view,'id'=>$selected['id']]).'#program-catalog') ?>">Add this <?= e($programKind) ?></a></p></section><?php endif; ?>
