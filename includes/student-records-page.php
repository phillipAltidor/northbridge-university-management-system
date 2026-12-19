<?php
declare(strict_types=1);
require_once __DIR__.'/layout.php';
$recordAudience=($recordAudience??null)==='Faculty'?'Faculty':'Student';require_role([$recordAudience]);
if($recordAudience==='Faculty'){require_once __DIR__.'/faculty-access.php';require_faculty_identity($pdo);if(!isset($recordStudentID)||!is_int($recordStudentID)||$recordKind!=='transcript')throw new LogicException('Invalid Faculty academic view.');}
else $recordStudentID=(int)$_SESSION['user_id'];
require_once __DIR__.'/student-records.php';
$titles=['holds'=>'Holds','transcript'=>'Unofficial Transcript','advisors'=>'Advisors'];
if(!isset($recordKind,$titles[$recordKind]))throw new LogicException('Unknown student record page.');
header('Cache-Control: no-store, private');header('X-Robots-Tag: noindex, nofollow');
if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)){http_response_code(405);header('Allow: GET, HEAD');exit('Student records are read-only.');}
$graduateAudit=null;$graduateMetadataReview=false;$correctionReview=false;$student=null;$records=[];$totals=null;$graduateProgram=null;$graduateDisplayMetadata=[];$error='';
try{
    $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
    $student=student_records_identity($pdo,$recordStudentID);
    if(!$student){http_response_code(404);$error='Your student record could not be found.';}
    else{
        if($student['student_Type']==='Graduate')$graduateDisplayMetadata=student_profile_graduate_metadata($pdo,$recordStudentID);
        if($recordAudience==='Faculty'&&$student['student_Type']==='Graduate'){
            require_once __DIR__.'/faculty-graduate-review.php';
            try{$graduateDisplayMetadata['recordedProgram']=faculty_recorded_graduate_program($pdo,(int)$student['student_ID']);}catch(PDOException){}
        }
        $reader='student_records_'.$recordKind;$records=$reader($pdo,(int)$student['student_ID']);
        if($recordKind==='transcript'&&$student['student_Type']==='Undergraduate'){$totals=student_records_totals($records['attempts']);foreach(grade_correction_states($pdo,$recordStudentID)as$c)if($c['eligibilityReview'])$correctionReview=true;}
        elseif($recordKind==='transcript'&&$student['student_Type']==='Graduate'){
            try{
                require_once __DIR__.'/graduate/Registrar.php';$timeline=require __DIR__.'/../config/academic-timeline.php';
                $graduateAudit=(new \Northbridge\Graduate\Registrar($pdo,(int)$student['student_ID']))->audit(\Northbridge\Graduate\Repository::term($timeline['current_semester']));
                $graduateProgram=$graduateAudit['program']??null;
                if(isset($graduateAudit['projection'])){require_once __DIR__.'/graduate/TranscriptProjection.php';$records=\Northbridge\Graduate\TranscriptProjection::apply($records,$graduateAudit);}
                if(($graduateAudit['totals']??null)!==null)$totals=$graduateAudit['totals']+['creditReview'=>($graduateAudit['totalsReviewRequired']??true),'gradeReview'=>($graduateAudit['totalsReviewRequired']??true)];
            }catch(Throwable $optionalGraduateError){$graduateMetadataReview=true;}
        }elseif($student['student_Type']==='Graduate'){
            $graduateProgram=student_profile_graduate_metadata($pdo,(int)$student['student_ID'])['program'];
        }
    }
}catch(GradeCorrectionReview $e){http_response_code(422);$error='Grade correction evidence requires registrar review. Academic totals cannot be confirmed.';}catch(Throwable $e){http_response_code(503);$error='Your records are temporarily unavailable. Please contact the registrar if this continues.';}
finally{if($pdo->inTransaction())$pdo->rollBack();}
function student_records_attempt_identity(array $r): void
{
    echo '<small class="muted records-attempt-identity" data-course-id="'.e($r['course_ID']).'" data-version-key="'.e($r['version_Key']??'').'" data-record-source="'.e($r['record_Source']).'">CRN '.e($r['CRN']).' · Course ID '.e($r['course_ID']);
    if($r['catalogVersion']!==null)echo ' · Catalog '.e($r['catalogVersion']);
    if($r['metadata_Review'])echo ' · Historical catalog evidence requires review';
    echo '</small>';
}
page_start($titles[$recordKind],$recordAudience,strtolower($recordAudience).'/'.$recordKind.'.php');
?>
<link rel="stylesheet" href="<?= e(app_url('assets/css/student-records.css')) ?>">
<div class="student-records">
<?php if($error): ?><p class="error-message" role="alert"><?= e($error) ?></p>
<?php else: ?>
    <?php if($correctionReview):?><p role="note">Academic eligibility needs advisor review after a completed grade correction. Existing enrollments have been preserved.</p><?php endif;?>
    <section class="records-identity" aria-label="Student summary" data-record-student="<?= e($student['student_ID']) ?>">
        <strong><?= e(implode(' ',array_filter([$student['first_Name'],$student['middle_Name'],$student['last_Name']],static fn($p)=>$p!==null&&$p!==''))) ?></strong>
        <?php if($recordAudience==='Faculty'): ?>
        <dl>
            <div><dt>Student ID</dt><dd><?= e($student['student_ID']) ?></dd></div>
            <div><dt>Level</dt><dd><?= e($student['student_Type']==='Graduate'?match($student['graduate_Degree']??null){"Master's"=>"Master's",'PhD'=>'PhD',default=>'Graduate — classification requires review'}:$student['student_Type']) ?></dd></div>
            <?php if ($student['student_Type']==='Graduate'):
                $prospectiveProgram=$graduateDisplayMetadata['prospective'][0]??null;
                $recordedProgram=$graduateDisplayMetadata['recordedProgram']??null;
                $programLabel='Graduate program';
                $programName='Academic program assignment requires advisor review';
                if ($graduateProgram!==null) {
                    $programName=$graduateProgram['program_Name'];
                } elseif ($prospectiveProgram!==null) {
                    $programName=$prospectiveProgram['name'].' — approved prospective, '.\Northbridge\Graduate\CourseVersion::termLabel($prospectiveProgram['effectiveTerm']);
                } elseif ($recordedProgram!==null) {
                    $programLabel='Recorded graduate program';
                    $programName=$recordedProgram['program_Name'].' (effective '.\Northbridge\Graduate\CourseVersion::termLabel((int)$recordedProgram['effective_Term']).')';
                }
            ?>
                <div><dt><?= e($programLabel) ?></dt><dd><?= e($programName) ?></dd></div>
                <?php if (!$graduateProgram && empty($graduateDisplayMetadata['parentIdentityReviewed'])
                    && trim((string)($student['major_Name']??''))!==''
                    && $student['major_Name']!==($recordedProgram['program_Name']??null)): ?>
                    <div><dt>Recorded legacy major label (unreviewed)</dt><dd><?= e($student['major_Name']) ?></dd></div>
                <?php endif; ?>
            <?php else: ?>
                <div><dt>Major</dt><dd><?= e($student['major_Name']??'Not provided') ?></dd></div>
            <?php endif; ?>
        </dl>
        <?php else: ?>
        <dl><div><dt>Student ID</dt><dd><?= e($student['student_ID']) ?></dd></div><div><dt>Level</dt><dd><?= e($student['student_Type']==='Graduate'?match($student['graduate_Degree']??null){"Master's"=>"Master's",'PhD'=>'PhD',default=>'Graduate — classification requires review'}:$student['student_Type']) ?></dd></div><div><dt><?= $student['student_Type']==='Graduate'?'Graduate program':'Major' ?></dt><dd><?= e($student['student_Type']==='Graduate'?($graduateProgram['program_Name']??(!empty($graduateDisplayMetadata['prospective'])?$graduateDisplayMetadata['prospective'][0]['name'].' — approved prospective, '.\Northbridge\Graduate\CourseVersion::termLabel($graduateDisplayMetadata['prospective'][0]['effectiveTerm']):'Academic program assignment requires advisor review')):($student['major_Name']??'Not provided')) ?></dd></div><?php if($student['student_Type']==='Graduate'&&!$graduateProgram&&empty($graduateDisplayMetadata['parentIdentityReviewed'])&&trim((string)($student['major_Name']??''))!==''):?><div><dt>Recorded legacy major label (unreviewed)</dt><dd><?=e($student['major_Name'])?></dd></div><?php endif;?></dl>
        <?php endif; ?>
    </section>
    <?php if($recordKind==='holds'): ?>
        <section class="records-panel" aria-labelledby="record-holds-title"><h2 id="record-holds-title">Holds on your account</h2>
        <?php if(!$records): ?><p class="records-empty">No holds are recorded on your account.</p>
        <?php else: ?><p>Contact the registrar to resolve a hold.</p>
        <div class="table-scroll"><table class="records-table"><caption>Recorded student holds</caption><thead><tr><th scope="col">Hold</th><th scope="col">Date Placed</th></tr></thead><tbody>
            <?php foreach($records as $record): ?><tr data-hold-id="<?= e($record['hold_ID']) ?>"><td><?= e($record['hold_Type']) ?></td><td><?= e($record['hold_Date']) ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?></section>
    <?php elseif($recordKind==='advisors'): ?>
        <section class="records-panel" aria-labelledby="record-advisors-title"><h2 id="record-advisors-title">Your academic advisors</h2>
        <?php if(!$records): ?><p class="records-empty">No advisor is currently recorded for your account. Contact the registrar for assistance.</p>
        <?php else: ?><div class="records-advisors"><?php foreach($records as $record): ?><article class="records-advisor" data-advisor-id="<?= e($record['faculty_ID']) ?>" data-advisor-review="<?=e($record['review_Status'])?>">
            <h3><?= e(implode(' ',array_filter([$record['first_Name'],$record['middle_Name'],$record['last_Name']],static fn($p)=>$p!==null&&$p!==''))?:'Faculty record requires review') ?></h3>
            <?php if($record['review_Reasons']):?><div role="note"><strong>Advisor review required</strong><ul><?php foreach($record['review_Reasons'] as$reason):?><li><?=e($reason)?></li><?php endforeach;?></ul></div><?php else:?><p role="note">Meets current advising checks.</p><?php endif;?>
            <dl><div><dt>Employment</dt><dd><?=e($record['faculty_Type']??'Requires review')?></dd></div><div><dt>Title</dt><dd><?= e($record['faculty_Rank']?:'Not provided') ?></dd></div><div><dt>Recorded Department(s)</dt><dd><?= e($record['departments']?:'Not provided') ?></dd></div>
                <div><dt>University Email</dt><dd><?= e($record['user_Email']?:'Not provided') ?></dd></div>
                <div><dt>Office</dt><dd><?= e($record['Bldg_Name']??'Not provided') ?><?= $record['room_Number']!==null?' / '.e($record['room_Number']):'' ?></dd></div>
                <div><dt>Assigned On</dt><dd><?= e($record['date_Of_Appnt']) ?></dd></div></dl>
        </article><?php endforeach; ?></div><?php endif; ?></section>
    <?php else: ?>

        <div class="records-metrics">
            <div><span>Historical attempts</span><strong><?= e($records['historyCount']) ?></strong></div>
            <div><span>In progress</span><strong><?= e($records['inProgressCredits']) ?> credits</strong></div>
            <div><span>Preregistered</span><strong><?= e($records['plannedCredits']) ?> credits</strong></div>
            <?php if($totals!==null): ?><div><span>Earned credits</span><strong><?= $totals['creditReview']?'Requires review':e($totals['earnedCredits']) ?></strong></div><div><span>Cumulative GPA</span><strong><?= $totals['gradeReview']?'Requires review':($totals['gpa']===null?'Not available':e(number_format($totals['gpa'],2))) ?></strong></div><?php endif; ?>
        </div>
        <?php $unfinishedReleased=false;foreach($records['terms'] as$gradeTerm)foreach($gradeTerm['rows']as$gradeRow)if(($gradeTerm['status']??null)!=='Completed'&&in_array($gradeRow['grade_Visibility']??null,['released','corrected'],true))$unfinishedReleased=true;?>
        <?php if($unfinishedReleased):?><p class="records-note" role="note">Released final grades are visible now. GPA and earned credits update only after approved semester completion.</p><?php endif;?>
        <?php if($graduateAudit['syntheticPolicy']??false):?><p role="note">Isolated synthetic policy test; not official academic certification.</p><?php endif;?>
        <?php if($totals!==null): ?>
        <?php if($totals['creditReview']||$totals['gradeReview']): ?><p class="records-notice">Contact the registrar to review your academic totals.</p><?php endif; ?>
        <?php else: ?><p class="records-note" role="note" data-transcript-review="graduate-policy">Recorded grades are shown below. Graduate GPA, earned credits and repeat evaluation require reviewed program and grading policies.</p><?php endif; ?>
        <?php if(!$records['terms']): ?><section class="records-panel"><p class="records-empty">No academic course records are available for your account.</p></section><?php endif; ?>
        <?php if($graduateMetadataReview):?><p class="records-notice" role="note">Graduate academic policy information is unavailable and requires advisor review. Recorded course attempts remain available.</p><?php endif;?>
        <?php foreach($records['terms'] as $term): ?><section class="records-panel" aria-label="<?= e($term['name']) ?>, Semester ID <?=e($term['semester_ID'])?>" data-semester-id="<?=e($term['semester_ID'])?>">
            <header class="records-term"><h2><?= e($term['name']) ?></h2><span>Semester ID <?=e($term['semester_ID'])?></span><span><?= e($term['status']==='Upcoming'?'Preregistered':$term['status']) ?></span></header>
            <div class="table-scroll"><table class="records-table"><caption>Course records for <?= e($term['name']) ?></caption><thead><tr><th scope="col">Course</th><th scope="col">Course Name</th><th scope="col">Credits</th><th scope="col">Grade</th></tr></thead>
                <tbody><?php foreach(student_records_course_groups($term['rows']) as $group): ?>
                <?php if($group['paired']): $lecture=$group['rows'][0];$lab=$group['rows'][1]; ?>
                <tr class="records-course-pair-row"><td><span data-record-crn="<?= e($lecture['CRN']) ?>"><?= e($lecture['display_course_ID']) ?><?php student_records_attempt_identity($lecture);?></span> / <span data-record-crn="<?= e($lab['CRN']) ?>"><?= e($lab['display_course_ID']) ?><?php student_records_attempt_identity($lab);?></span></td><td><?= e($group['title']) ?> &amp; Lab</td><td><?= e($group['credits']) ?></td><td class="records-pair-grades"><span data-grade-state="<?=e($lecture['grade_Visibility'])?>">Lecture: <?= e($lecture['display_Grade']??'—') ?><?= $lecture['grade_Visibility']==='corrected'?' · Corrected':($lecture['grade_Visibility']==='released'?' · Released':($lecture['grade_Visibility']==='review-required'?' · Release needs review':'')) ?></span><span data-grade-state="<?=e($lab['grade_Visibility'])?>">Lab: <?= e($lab['display_Grade']??'—') ?><?= $lab['grade_Visibility']==='corrected'?' · Corrected':($lab['grade_Visibility']==='released'?' · Released':($lab['grade_Visibility']==='review-required'?' · Release needs review':'')) ?></span></td></tr>
                <?php else: $record=$group['rows'][0]; ?><tr data-record-crn="<?= e($record['CRN']) ?>"><td><?= e($record['display_course_ID']) ?><?php student_records_attempt_identity($record);?></td><td><?= e($record['course_Name']) ?></td><td><?= e($record['course_Credits']) ?></td><td data-grade-state="<?=e($record['grade_Visibility'])?>"><?= e($record['display_Grade']??'—') ?><?php if($record['grade_Visibility']==='corrected'):?> <span class="muted">Corrected</span><?php elseif($record['grade_Visibility']==='released'):?> <span class="muted">Released</span><?php elseif($record['grade_Visibility']==='review-required'):?> <span class="muted">Release needs review</span><?php endif;?></td></tr><?php endif; ?>
                <?php endforeach; ?></tbody></table></div>
        </section><?php endforeach; ?>
    <?php endif; ?>
<?php endif; ?>
</div>
<?php page_end(); ?>
