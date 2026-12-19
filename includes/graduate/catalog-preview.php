<?php
// Rendered by the authenticated graduate audit view.
$requirements=$catalogPreview['requirements'];
$courses=$catalogPreview['courses'];
$assignmentTerm=\Northbridge\Graduate\CourseVersion::termLabel((int)$recordedProgram['effective_Term']);
?>
<p>Catalog <?= e($catalogPreview['edition']) ?> · Effective <?= e($assignmentTerm) ?> · <?= e($requirements['credits']) ?> credits required</p>
<p role="status">Degree progress and graduation clearance are pending academic review.</p>

<section aria-labelledby="graduate-catalog-requirements" data-graduate-catalog-preview>
<h3 id="graduate-catalog-requirements">Catalog requirements</h3>
<?php if ($requirements['required']): ?>
<div class="portal-table-scroll">
<table>
<caption>Required courses</caption>
<thead><tr><th scope="col">Course</th><th scope="col">Title</th><th scope="col">Credits</th></tr></thead>
<tbody>
<?php foreach ($requirements['required'] as $key): $course=$courses[$key]; ?>
<tr><th scope="row"><?= e($course['course_Code']) ?></th><td><?= e($course['title']) ?></td><td><?= e(0+$course['credits']) ?></td></tr>
<?php endforeach; ?>
</tbody></table>
</div>
<?php endif; ?>
<?php if ($requirements['electives']): ?>
<h4>Electives</h4>
<?php foreach ($requirements['electives'] as $pool): ?>
<p>Choose <?= e($pool['count']) ?> from the following courses.</p>
<ul>
<?php foreach ($pool['courses'] as $key): ?>
<li><?= e(\Northbridge\Graduate\Catalog::label($key,$courses)) ?></li>
<?php endforeach; ?>
</ul>
<?php endforeach; ?>
<?php endif; ?>
<?php if (isset($requirements['residentCredits'])): ?>
<p>Minimum resident credits: <?= e($requirements['residentCredits']) ?>.</p>
<?php endif; ?>
<?php if (isset($requirements['capstone']['courseKey'])): ?>
<p>Capstone: <?= e(\Northbridge\Graduate\Catalog::label($requirements['capstone']['courseKey'],$courses)) ?>.</p>
<?php endif; ?>
<?php if (!empty($requirements['researchRequirements'])): ?>
<h4>Research requirements</h4>
<ul>
<?php foreach ($requirements['researchRequirements'] as $group): ?>
<li><?= e(implode(', ',array_map(static fn($key)=>\Northbridge\Graduate\Catalog::label($key,$courses),$group['courses']))) ?>
(<?= e($group['minimumCredits']) ?>–<?= e($group['maximumCredits']) ?> credits, minimum <?= e($group['minimumOccurrences']) ?> course registrations)</li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</section>

<section aria-labelledby="graduate-recorded-coursework">
<h3 id="graduate-recorded-coursework">In-progress and preregistered coursework</h3>
<?php if (!isset($catalogPreview['enrollments'])): ?>
<p>Recorded coursework is temporarily unavailable.</p>
<?php elseif (!$catalogPreview['enrollments']): ?>
<p>No in-progress or preregistered graduate courses are recorded.</p>
<?php else: ?>
<div class="portal-table-scroll">
<table>
<thead><tr><th scope="col">Semester</th><th scope="col">Course</th><th scope="col">Credits</th><th scope="col">Status</th></tr></thead>
<tbody>
<?php foreach ($catalogPreview['enrollments'] as $row): ?>
<tr><td><?= e($row['semester_Name']) ?></td><th scope="row"><?= e($row['display_course_ID'].' — '.$row['course_Name']) ?></th>
<td><?= e(0+$row['course_Credits']) ?></td><td><?= e($row['termStatus']==='Upcoming'?'Preregistered':'In progress') ?></td></tr>
<?php endforeach; ?>
</tbody></table>
</div>
<?php endif; ?>
</section>
