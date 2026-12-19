<?php
require_once __DIR__.'/../includes/layout.php';require_role(['Student']);
require_once __DIR__.'/../includes/student-semester-schedule.php';require_once __DIR__.'/../includes/schedule-columns.php';
header('Cache-Control: no-store, private');header('X-Robots-Tag: noindex, nofollow');
if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)){http_response_code(405);header('Allow: GET, HEAD');exit('Semester schedule is read-only.');}
$timeline=require __DIR__.'/../config/academic-timeline.php';$term=$_GET['term']??'current';$id=$_GET['semester_id']??null;$view=null;$error='';
try{
    if(!is_string($term)||!in_array($term,['current','next'],true))throw new StudentScheduleSelection('Select the current or next semester.',400);
    if($id!==null&&(!is_string($id)||!preg_match('/^[1-9][0-9]{0,9}$/D',$id)||(int)$id>2147483647))throw new StudentScheduleSelection('Select a valid semester ID.',400);
    $semester=$timeline[$term==='current'?'current_semester':'next_semester'];
    $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
    $view=(new StudentSemesterSchedule($pdo))->read((int)$_SESSION['user_id'],$semester,$id===null?null:(int)$id);
}catch(StudentScheduleSelection $e){http_response_code(in_array($e->getCode(),[400,404],true)?$e->getCode():400);$error=$e->getMessage();}
catch(Throwable $readError){http_response_code(503);$error='Your schedule is temporarily unavailable. Please contact the registrar if this continues.';}
finally{if($pdo->inTransaction())$pdo->rollBack();}
page_start('Semester Schedule','Student','student/schedule.php');
?>
<div class="student-schedule" data-schedule-student="<?=e((int)$_SESSION['user_id'])?>">
<form class="student-schedule-filter" method="get">
    <label for="term">Semester</label><select id="term" name="term">
        <option value="current"<?=$term==='current'?' selected':''?>><?=e($timeline['current_semester'])?> — Current</option>
        <option value="next"<?=$term==='next'?' selected':''?>><?=e($timeline['next_semester'])?> — Next</option>
    </select>
    <?php if($view&&count($view['choices'])>1):?><label for="semester-id">Semester record</label><select id="semester-id" name="semester_id"><option value="">Select a semester ID</option><?php foreach($view['choices']as$c):?><option value="<?=e($c['semester_ID'])?>"<?=($view['semester']['semester_ID']??null)===$c['semester_ID']?' selected':''?>><?=e($c['semester_Name'].' — ID '.$c['semester_ID'])?></option><?php endforeach;?></select><?php endif;?>
    <button type="submit">View Schedule</button>
</form>
<?php if($error):?><p class="error-message" role="alert"><?=e($error)?></p>
<?php elseif($view['selectionRequired']):?>
    <h2><?=e($semester)?></h2><p role="note">Multiple semester records share this label. Select the exact semester ID to view its enrollments.</p>
    <ul><?php foreach($view['choices']as$c):?><li><a href="<?=e(app_url('student/schedule.php').'?'.http_build_query(['term'=>$term,'semester_id'=>$c['semester_ID']]))?>"><?=e($c['semester_Name'].' — ID '.$c['semester_ID'])?></a> · <?=e($c['enrolled_Count'])?> enrolled section(s)</li><?php endforeach;?></ul>
<?php else:?>
    <h2><?=e($semester)?> <small>· Semester ID <?=e($view['semester']['semester_ID'])?></small></h2>
    <?php if(!$view['sections']):?><p class="muted" data-schedule-empty="true">No enrolled classes for <?=e($semester)?>.</p>
    <?php else:?><div class="table-wrap"><table class="schedule-columns-table"><caption><?=e($semester)?> · Recorded enrolled sections</caption><?php schedule_columns_header('');?><tbody>
        <?php foreach($view['sections']as$s):?>
        <tr data-schedule-crn="<?=e($s['CRN'])?>" data-semester-id="<?=e($s['enrollment_semester_ID'])?>" data-course-id="<?=e($s['course_ID']??'')?>" data-meetings-verified="<?=$s['meetings_Verified']?'true':'false'?>" data-catalog-verified="<?=$s['catalog_Verified']?'true':'false'?>" data-graduate-course-version="<?=e($s['graduate_Course_Version']??'')?>">
            <td><?=e($s['CRN'])?></td><td><?=e($s['display_course_ID'])?><?php if($s['display_course_ID']!==$s['course_ID']):?><br><small>Course record: <?=e($s['course_ID'])?></small><?php endif;?></td>
            <td><?=e($s['course_Name']??'Course record requires review')?><?php if(isset($s['credit_Receipt'])):?><br><small data-recorded-credit-crn="<?=e($s['CRN'])?>" data-recorded-credits="<?=e($s['course_Credits'])?>">Recorded credits: <?=e($s['course_Credits'])?></small><?php endif;?><?php if($s['graduate_Catalog_Label']??null):?><br><small data-graduate-catalog-label><?=e($s['graduate_Catalog_Label'])?> · Catalog <?=e($s['graduate_Catalog_Version'])?></small><?php endif;?><?php if($s['review_Required']):?><div role="note"><strong>Schedule review required</strong><ul><?php foreach($s['review_Reasons']as$reason):?><li><?=e($reason)?></li><?php endforeach;?></ul></div><?php endif;?></td>
            <td><?=e($s['display_section'])?></td><td><?=e(trim($s['faculty_Name'])?:'Instructor requires review')?></td>
            <td><?php if($s['meetings_Verified']):foreach($s['meeting_Groups']as$g):?><div class="schedule-meeting-detail"><?=e($g['meeting_Days'])?></div><?php endforeach;elseif($s['raw_Meetings']):?><small>Recorded; unverified</small><?php foreach($s['raw_Meetings']as$m):?><div><?=e($m['day_Of_Week']??'Not recorded')?></div><?php endforeach;else:?><small>Recorded days</small><div><?=e(implode(', ',$s['recorded_Days'])?:'Not recorded')?></div><?php endif;?></td>
            <td><?php if($s['meetings_Verified']):foreach($s['meeting_Groups']as$g):?><div class="schedule-meeting-detail" data-meeting-start-date="<?=e($g['start_Date'])?>" data-meeting-end-date="<?=e($g['end_Date'])?>"><?=e(meeting_schedule_interval($g))?><br><span class="muted"><?=e((new DateTimeImmutable($g['start_Date']))->format('M j, Y').' – '.(new DateTimeImmutable($g['end_Date']))->format('M j, Y'))?></span></div><?php endforeach;elseif($s['raw_Meetings']):?><small>Recorded; unverified</small><?php foreach($s['raw_Meetings']as$m):?><div><?=e(($m['start_Time']??'Not recorded').' – '.($m['end_Time']??'Not recorded'))?><br><?=e(($m['start_Date']??'Date not recorded').' – '.($m['end_Date']??'Date not recorded'))?></div><?php endforeach;else:?><small>Recorded periods</small><?php foreach($s['recorded_Periods']as$p):?><div><?=e($p['start_Time'].' – '.$p['end_Time'])?></div><?php endforeach;if(!$s['recorded_Periods']):?><div>Not recorded</div><?php endif;?><div class="muted">Dates not verified</div><?php endif;?></td>
            <td><?=e($s['Bldg_Name']??'Building not recorded')?><?=($s['room_Number']??null)!==null?' / '.e($s['room_Number']):''?></td>
        </tr><?php endforeach;?></tbody></table></div><?php endif;?>
<?php endif;?>
</div>
<script src="<?=e(app_url('assets/js/student-schedule.js').'?v='.substr(hash_file('sha256',__DIR__.'/../assets/js/student-schedule.js'),0,12))?>" defer></script>
<?php page_end(); ?>
