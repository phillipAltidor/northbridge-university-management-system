<?php

// Student use cases 5-27; unsuccessful outcomes belong within each workflow.
function student_nav_groups(): array
{
    return [
        'records' => ['My Records', [
            ['Student Information', 'student/information.php'],
            ['Holds', 'student/holds.php'], ['Unofficial Transcript', 'student/transcript.php'],
            ['Degree Audit', 'student/degree-audit.php'], ['Advisors', 'student/advisors.php'],
        ]],
        'schedules' => ['Schedules & Registration', [
            ['Semester Schedule', 'student/schedule.php'],
            ['Register for a Course Section', 'student/register.php'], ['Drop a Course Section', 'student/drop.php'],
        ]],
        'programs' => ['Majors & Minors', [
            ['Majors', 'student/majors.php'], ['Minors', 'student/minors.php'],
        ]],
        'university' => ['University Information', [
            ['Departments', 'student/departments.php'], ['Courses in a Department', 'student/courses.php'],
            ['Course Prerequisites', 'student/course-prerequisites.php'], ['Semesters', 'student/semesters.php'], ['Buildings', 'student/buildings.php'],
        ]],
    ];
}

function student_navigation(string $active): void
{
    global $pdo;
    $groups=student_nav_groups();
    $q=$pdo->prepare('SELECT student_Type FROM Student WHERE student_ID=?');$q->execute([(int)($_SESSION['user_id']??0)]);
    if($q->fetchColumn()==='Graduate')$groups['programs']=['Graduate Program', [['Program & Curriculum','student/graduate-program.php'],['Academic Review','student/academic-status.php'],['Source Curriculum Proposals','student/graduate-source-plans.php'],['Milestone Reviews','student/graduate-milestone-review.php']]];
    $current = parse_url($active, PHP_URL_PATH);
    $current=match($current){'student/program-change.php'=>str_contains($active,'kind=minor')?'student/minors.php':'student/majors.php','student/add-major.php'=>'student/majors.php','student/add-minor.php'=>'student/minors.php','student/major-requirements.php'=>'student/majors.php','student/minor-requirements.php'=>'student/minors.php',default=>$current};
    ?>
    <nav class="admin-navigation student-navigation" aria-label="Student navigation"
         data-storage-key="<?= e(app_url('student-navigation') . ':collapsed-v2:' . (int) ($_SESSION['user_id'] ?? 0)) ?>">
        <a href="<?= e(app_url('home.php')) ?>" <?= $current === 'home.php' ? 'class="active" aria-current="page"' : '' ?>>Home</a>
        <?php foreach ($groups as $key => [$label, $items]): ?>
            <details class="admin-nav-group" data-nav-group="<?= e($key) ?>">
                <summary><?= e($label) ?></summary>
                <div class="admin-nav-items">
                    <?php foreach ($items as [$itemLabel, $path]): ?>
                        <?php if ($path !== null): ?>
                            <a href="<?= e(app_url($path)) ?>" <?= $current === $path ? 'class="active" aria-current="page"' : '' ?>><?= e($itemLabel) ?></a>
                        <?php else: ?>
                            <span class="admin-nav-disabled" aria-disabled="true"><?= e($itemLabel) ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </details>
        <?php endforeach; ?>
    </nav>
    <?php
}
