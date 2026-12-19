<?php

require_once __DIR__ . '/../includes/layout.php';
require_role(['Faculty']);
require_once __DIR__.'/../includes/faculty-access.php';require_faculty_identity($pdo);faculty_readonly();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/faculty-schedule.php';
require_once __DIR__.'/../includes/faculty-rosters.php';
require_once __DIR__ . '/../includes/schedule-columns.php';
header('Cache-Control: no-store');
$term = $_GET['term'] ?? 'current';
if (!is_string($term) || !in_array($term, ['current', 'next'], true)) {
    http_response_code(400);
    exit('Invalid semester selection.');
}
$timeline = require __DIR__ . '/../config/academic-timeline.php';
$semesterName=$timeline[$term==='current'?'current_semester':'next_semester'];
$semesters=faculty_roster_semesters($pdo,(int)$_SESSION['user_id']);$selected=null;$selectionRequired=false;
$requested=$_GET['semester_id']??null;
if($requested!==null){
    if(!is_string($requested)||!ctype_digit($requested)||strlen($requested)>10||(int)$requested<1){http_response_code(400);exit('Select a valid semester ID.');}
    foreach($semesters as$option)if((int)$option['semester_ID']===(int)$requested)$selected=$option;
    if(!$selected){http_response_code(400);exit('Select a semester available in your schedule.');}
}else{
    $matching=array_values(array_filter($semesters,fn($o)=>$o['semester_Name']===$semesterName));
    $assigned=array_values(array_filter($matching,fn($o)=>(bool)$o['has_Assigned_Sections']));
    if(count($matching)===1)$selected=$matching[0];elseif(count($assigned)===1)$selected=$assigned[0];elseif(count($matching)>1)$selectionRequired=true;
}
$semester=$selected['semester_Name']??$semesterName;
$meetings=$selected?meeting_schedule_group_sections(faculty_schedule_meetings($pdo,(int)$_SESSION['user_id'],$semester,(int)$selected['semester_ID'])):[];
page_start('Semester Schedule', 'Faculty', 'faculty/schedule.php');
?>
<div class="student-schedule faculty-schedule">
    <?php if($selectionRequired):?><p role="status">Choose the exact semester ID; this semester name identifies multiple records.</p><?php endif;?>
    <form class="student-schedule-filter" method="get">
        <label for="semester-id">Semester</label>
        <select id="semester-id" name="semester_id" required>
            <?php if(!$selected):?><option value="">Select an exact semester</option><?php endif;?>
            <?php foreach($semesters as$option):?>
            <option value="<?=e($option['semester_ID'])?>"<?= $selected&&(int)$option['semester_ID']===(int)$selected['semester_ID']?' selected':''?>><?=e($option['semester_Name'].' · ID '.$option['semester_ID'])?><?=$option['semester_Name']===$timeline['current_semester']?' — Current':($option['semester_Name']===$timeline['next_semester']?' — Next':'')?></option>
            <?php endforeach;?>
        </select>
        <button class="btn" type="submit">View Schedule</button>
    </form>
    <h2><?= e($semester) ?></h2>
    <?php if (!$meetings): ?>
        <p class="muted">No assigned classes for <?= e($semester) ?>.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="schedule-columns-table">
                <?php schedule_columns_header('Roster'); ?>
                <tbody>
                    <?php foreach ($meetings as $meeting): ?>
                        <?php schedule_columns_row($meeting, $meeting['meeting_Groups'], ['url' => app_url('faculty/rosters.php') . '?' . http_build_query(['semester_id' => $meeting['semester_ID'], 'crn' => $meeting['CRN']]), 'label' => 'View Roster']); ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<script src="<?= e(app_url('assets/js/student-schedule.js')) ?>" defer></script>
<?php page_end(); ?>
