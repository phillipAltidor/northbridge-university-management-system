<?php
declare(strict_types=1);
require_once __DIR__.'/layout.php';
require_role(['Faculty']);
require_once __DIR__.'/faculty-rosters.php';
require_once __DIR__.'/faculty-attendance-corrections.php';

header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');

$routes=[
    'mark'=>'faculty/attendance.php',
    'history'=>'faculty/attendance-history.php',
    'change'=>'faculty/attendance-change.php',
    'roster'=>'faculty/rosters.php',
];
$titles=['mark'=>'Mark Attendance','history'=>'Attendance History','change'=>'Change Attendance'];
$url=static function (string $page,array $query=[]) use ($routes): string {
    return app_url($routes[$page]).($query?'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986):'');
};
$reject=static function (int $status,string $message): never {
    http_response_code($status);
    exit($message);
};

$method=$_SERVER['REQUEST_METHOD'];
$legacyChange=$attendancePage==='mark'&&$method==='POST'&&($_POST['action']??null)==='correct';
if ($legacyChange) $attendancePage='change';
$methods=$attendancePage==='history'?['GET','HEAD']:['GET','HEAD','POST'];
if (!in_array($method,$methods,true)) {
    header('Allow: '.implode(', ',$methods));
    $reject(405,'Unsupported attendance action.');
}
$posted=$method==='POST';
$input=$posted?$_POST:$_GET;
$parseID=static fn($value): ?int => is_string($value)&&ctype_digit($value)
    &&strlen($value)<=10&&(int)$value>0&&(int)$value<=2147483647 ? (int)$value : null;
$validateDate=static function ($value) use ($reject): string {
    if (!is_string($value)||($value!==''&&!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value))) {
        $reject(400,'Select a valid attendance date.');
    }
    return $value;
};
if ($posted&&!isset($input['semester_id'],$input['crn'])) $reject(400,'Select a valid semester and section.');

$facultyID=(int)$_SESSION['user_id'];
$semesters=faculty_roster_semesters($pdo,$facultyID);
$timeline=require __DIR__.'/../config/academic-timeline.php';
$default=null;
foreach ($semesters as $semester) {
    if ($semester['semester_Name']===$timeline['current_semester']&&($default===null||$semester['has_Assigned_Sections'])) {
        $default=(int)$semester['semester_ID'];
        if ($semester['has_Assigned_Sections']) break;
    }
}
$semesterID=$parseID($input['semester_id']??(string)$default);
$crnInput=$input['crn']??null;
$crn=$crnInput===null?null:$parseID($crnInput);
if ($semesterID===null||($crnInput!==null&&$crn===null)) $reject(400,'Select a valid semester and section.');
$term=null;
foreach ($semesters as $semester) {
    if ((int)$semester['semester_ID']===$semesterID) {$term=$semester['semester_Name'];break;}
}
if ($term===null) $reject(400,'Select a valid semester.');
$historyDate=$validateDate($posted
    ?($attendancePage==='change'?($input['attendance_date']??''):($_GET['return_date']??''))
    :($_GET[$attendancePage==='mark'?'return_date':'history_date']??''));
$historyPage=$parseID($_GET['history_page']??'1');
if ($historyPage===null) $reject(400,'Select a valid attendance history page.');

if ($attendancePage==='mark'&&!$posted&&(isset($_GET['edit'])||isset($_GET['history_date'])||isset($_GET['history_page']))) {
    $edit=$_GET['edit']??null;
    if ($edit!==null&&$edit!=='1') $reject(400,'Select a valid attendance action.');
    $legacyDate=$validateDate($_GET['history_date']??'');
    $query=['semester_id'=>$semesterID,'crn'=>$crn,'history_date'=>$legacyDate?:null];
    if ($edit===null&&$historyPage>1) $query['history_page']=$historyPage;
    header('Location: '.$url($edit==='1'?'change':'history',$query),true,302);
    exit;
}

$service=new FacultyAttendance($pdo,$facultyID);
$corrections=new FacultyAttendanceCorrections($pdo,$facultyID);
$q=$pdo->prepare('SELECT cs.CRN,cs.course_ID,cs.section_No,c.course_Name FROM Course_Section cs JOIN Course c ON c.course_ID=cs.course_ID WHERE cs.faculty_ID=? AND cs.semester_ID=?'.section_active_sql($pdo,'cs.').' ORDER BY cs.CRN');
$q->execute([$facultyID,$semesterID]);
$sections=academic_portal_source_labels($pdo,$q->fetchAll());
$meetingNow=$attendancePage==='mark'?$service->meetingNow($semesterID,$term,array_column($sections,'CRN')):[];
$crn??=$meetingNow[0]??$sections[0]['CRN']??null;
$section=null;
foreach ($sections as $option) {
    if ((int)$option['CRN']===(int)$crn) {$section=$option;break;}
}
if ($crn!==null&&$section===null) $reject(404,'The selected section is not assigned to your Faculty account.');

$scope=['semester_id'=>$semesterID,'crn'=>$crn];
$historyScope=$scope+['history_date'=>$historyDate?:null];
$markScope=$scope+['return_date'=>$historyDate?:null];
$error='';
$view=$history=$correction=null;
$editableDates=[];
$csrf=$_SESSION['faculty_attendance_csrf']??=bin2hex(random_bytes(32));
$issueNonce=static function(string $action,int $semesterID,int $crn,string $date): string {
    $nonce=bin2hex(random_bytes(24));
    $_SESSION['faculty_attendance_nonces'][$nonce]=$action.':'.$semesterID.':'.$crn.':'.$date;
    while (count($_SESSION['faculty_attendance_nonces'])>10) array_shift($_SESSION['faculty_attendance_nonces']);
    return $nonce;
};
try {
    if ($attendancePage==='mark'&&isset($_GET['date'])&&$_GET['date']!==$service->now()->format('Y-m-d')) {
        $reject(400,'Attendance is available only for today’s date.');
    }
    if ($posted) {
        $action=$attendancePage==='change'?'correct':'record';
        $date=$validateDate($input['attendance_date']??'');
        if (($input['action']??'record')!==$action||$date==='') $reject(400,'Invalid attendance action.');
        $nonce=$input['nonce']??null;
        $token=$input['csrf']??null;
        $expected=$action.':'.$semesterID.':'.$crn.':'.$date;
        if (!is_string($token)||!hash_equals($csrf,$token)||!is_string($nonce)
            ||($_SESSION['faculty_attendance_nonces'][$nonce]??null)!==$expected) {
            http_response_code(403);
            $error='This attendance form has expired. Reload the page before trying again.';
        } else {
            unset($_SESSION['faculty_attendance_nonces'][$nonce]);
            $version=$input['record_version']??null;
            $marks=$input['attendance']??null;
            if (!is_string($version)||!preg_match('/^[a-f0-9]{64}$/D',$version)||!is_array($marks)) {
                $reject(400,'Invalid attendance form. Reload before saving.');
            }
            if ($action==='correct') {
                $reason=$input['reason']??null;
                if (!is_string($reason)) throw new FacultyAttendanceDenied('Enter a reason for the attendance change.');
                $count=$corrections->save((int)$crn,$semesterID,$date,$version,$marks,$reason,($input['confirm']??null)==='1',$nonce);
                $_SESSION['faculty_attendance_notice']=$count.' attendance '.($count===1?'mark updated.':'marks updated.');
                $redirect=$url('history',$scope+['history_date'=>$date]);
            } else {
                $service->save((int)$crn,$semesterID,$date,$version,$marks);
                $_SESSION['faculty_attendance_notice']='Attendance recorded.';
                $redirect=$url('mark',$markScope);
            }
            header('Location: '.$redirect,true,303);
            exit;
        }
    }
} catch (FacultyAttendanceDenied $exception) {
    http_response_code(422);
    $error=$exception->getMessage();
} catch (PDOException) {
    http_response_code(503);
    $error='Attendance could not be saved. Reload and try again.';
}

try {
    if ($section&&$attendancePage==='mark') $view=$service->view((int)$crn,$semesterID);
    if ($section&&$attendancePage==='history') {
        $history=$service->history((int)$crn,$semesterID,$historyDate?:null,$historyPage);
    }
    if ($section&&$attendancePage==='change') {
        $available=$service->history((int)$crn,$semesterID);
        $official=$corrections->officialAvailable()?($available['recordedDates']??$available['dates']):[];
        $archive=($available['archiveCorrectionsAvailable']??false)?$available['archiveDates']:[];
        $editableDates=array_merge($official,$archive);
        rsort($editableDates,SORT_STRING);
        if ($historyDate!=='') {
            if (!in_array($historyDate,$editableDates,true)) {
                throw new FacultyAttendanceDenied('This attendance date is unavailable for editing. Select an available date.');
            }
            $correction=$corrections->review((int)$crn,$semesterID,$historyDate);
        }
    }
} catch (FacultyAttendanceDenied $exception) {
    if ($error==='') {
        http_response_code(422);
        $error=$exception->getMessage();
    }
} catch (PDOException) {
    if ($error==='') {
        http_response_code(503);
        $error='Attendance is temporarily unavailable. Reload and try again.';
    }
}
$nonce=$view?$issueNonce('record',$semesterID,(int)$crn,$view['date']):null;
$correctionNonce=$correction?$issueNonce('correct',$semesterID,(int)$crn,$historyDate):null;
$notice=$_SESSION['faculty_attendance_notice']??'';
unset($_SESSION['faculty_attendance_notice']);
$nav=['mark'=>$url('mark',$markScope),'history'=>$url('history',$historyScope),'change'=>$url('change',$historyScope)];
page_start($titles[$attendancePage],'Faculty','faculty/attendance.php');
?>
<nav class="portal-actions" aria-label="Faculty attendance">
    <?php foreach ($nav as $name=>$href): ?>
        <?php if ($attendancePage===$name): ?>
            <strong aria-current="page"><?=e($titles[$name])?></strong>
        <?php else: ?>
            <a href="<?=e($href)?>"><?=e($titles[$name])?></a>
        <?php endif; ?>
    <?php endforeach; ?>
    <?php if ($section): ?><a href="<?=e($url('roster',$scope))?>">Course Roster</a><?php endif; ?>
</nav>
<?php if ($error!==''): ?><p class="alert error" role="alert"><?=e($error)?></p><?php endif; ?>
<?php if ($notice!==''): ?><p role="status"><?=e($notice)?></p><?php endif; ?>

<?php if ($attendancePage!=='change'): ?>
<form method="get" class="student-schedule-filter" action="<?=e($url($attendancePage))?>">
    <label for="attendance-semester">Semester</label>
    <select name="semester_id" id="attendance-semester">
        <?php foreach ($semesters as $semester): ?>
            <option value="<?=e($semester['semester_ID'])?>"<?= (int)$semester['semester_ID']===$semesterID?' selected':''?>><?=e($semester['semester_Name'])?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit">View Semester</button>
</form>
<?php if ($sections): ?>
<form method="get" class="student-schedule-filter" action="<?=e($url($attendancePage))?>">
    <input type="hidden" name="semester_id" value="<?=e($semesterID)?>">
    <label for="attendance-section">Assigned section</label>
    <select name="crn" id="attendance-section">
        <?php foreach ($sections as $option): ?>
            <option value="<?=e($option['CRN'])?>"<?=(int)$option['CRN']===(int)$crn?' selected':''?>><?=e(($option['display_course_ID']??$option['course_ID']).' · CRN '.$option['CRN'].' · '.$option['course_Name'].(in_array((int)$option['CRN'],$meetingNow,true)?' · Meeting now':''))?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit">View Section</button>
</form>
<?php endif; ?>
<?php endif; ?>

<?php if ($section): ?>
<p><?=e($term.' · '.($section['display_course_ID']??$section['course_ID']).' '.$section['course_Name'].' · CRN '.$crn)?></p>
<?php elseif ($error===''): ?>
<p>No assigned section is available for this semester.</p>
<?php endif; ?>

<?php if ($attendancePage==='mark'&&$view): ?>
<p role="status"><?=e($view['window']['reason'])?></p>
<?php if (!$view['roster']): ?>
<p>No students are currently enrolled in this section.</p>
<?php else: ?>
<form method="post" action="<?=e($nav['mark'])?>" data-attendance-form>
    <input type="hidden" name="csrf" value="<?=e($csrf)?>">
    <input type="hidden" name="nonce" value="<?=e($nonce)?>">
    <input type="hidden" name="semester_id" value="<?=e($semesterID)?>">
    <input type="hidden" name="crn" value="<?=e($crn)?>">
    <input type="hidden" name="attendance_date" value="<?=e($view['date'])?>">
    <input type="hidden" name="record_version" value="<?=e($view['version'])?>">
    <div class="table-scroll"><table>
        <caption>Attendance for <?=e($view['date'])?></caption>
        <thead><tr><th scope="col">Student ID</th><th scope="col">Name</th><th scope="col">Today’s Attendance</th></tr></thead>
        <tbody>
        <?php $unmarked=false; foreach ($view['roster'] as $row):
            $name=implode(' ',array_filter([$row['first_Name'],$row['middle_Name'],$row['last_Name']]));
        ?>
            <tr><th scope="row"><?=e($row['student_ID'])?></th><td><?=e($name)?></td><td>
            <?php if ($row['Present_Absent']!==null): ?>
                <?=e($row['Present_Absent'])?><?= $row['simulated']?' · Generated':''?>
            <?php else: $unmarked=true; ?>
                <?php if ($row['review_Pending']): ?><span>Pending review</span><?php endif; ?>
                <select name="attendance[<?=e($row['student_ID'])?>]" aria-label="<?=e('Attendance for '.$name)?>"<?=!$view['window']['allowed']?' disabled':''?>>
                    <option value="">Not recorded</option><option value="Present">Present</option><option value="Absent">Absent</option>
                </select>
            <?php endif; ?>
            </td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <button type="submit"<?=(!$view['window']['allowed']||!$unmarked)?' disabled':''?>>Record Attendance</button>
</form>
<?php endif; ?>
<?php endif; ?>

<?php if ($attendancePage==='history'&&$history): ?>
<section id="attendance-history" aria-label="Attendance entries">
    <?php if ($history['dates']): ?>
    <form method="get" class="student-schedule-filter" action="<?=e($url('history'))?>">
        <input type="hidden" name="semester_id" value="<?=e($semesterID)?>">
        <input type="hidden" name="crn" value="<?=e($crn)?>">
        <label for="attendance-history-date">Attendance Date</label>
        <select name="history_date" id="attendance-history-date">
            <option value="">All Dates</option>
            <?php foreach ($history['dates'] as $date): ?>
                <option value="<?=e($date)?>"<?=$date===$historyDate?' selected':''?>><?=e($date)?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit">View History</button>
        <?php if ($historyDate!==''): ?><a href="<?=e($url('history',$scope))?>">Clear Filter</a><?php endif; ?>
    </form>
    <?php endif; ?>
    <?php if (!$history['rows']): ?>
        <p>No attendance entries<?= $historyDate!==''?' for this date':''?>.</p>
    <?php else: ?>
    <p role="status"><?=e($history['total'])?> <?=$history['total']===1?'entry':'entries'?><?php if ($history['pages']>1): ?> · Page <?=e($history['page'])?> of <?=e($history['pages'])?><?php endif; ?></p>
    <div class="table-scroll"><table>
        <caption><?= $historyDate!==''?'Attendance for '.e($historyDate):'Attendance by date'?></caption>
        <thead><tr><th scope="col">Date</th><th scope="col">Student</th><th scope="col">Attendance</th></tr></thead>
        <tbody>
        <?php foreach ($history['rows'] as $row): ?>
            <tr><th scope="row"><time datetime="<?=e($row['attendance_Date'])?>"><?=e($row['attendance_Date'])?></time></th>
                <td><?=e(implode(' ',array_filter([$row['first_Name'],$row['middle_Name'],$row['last_Name']])))?><br>ID <?=e($row['student_ID'])?></td>
                <td><?=e($row['Present_Absent'])?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php if ($history['pages']>1): ?>
    <nav class="portal-actions" aria-label="Attendance history pages">
        <?php foreach (['Previous'=>$history['page']-1,'Next'=>$history['page']+1] as $label=>$next): ?>
            <?php if ($next>=1&&$next<=$history['pages']): ?>
                <a href="<?=e($url('history',$historyScope+['history_page'=>$next]))?>"><?=e($label)?></a>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($attendancePage==='change'&&$section): ?>
    <?php if ($editableDates): ?>
    <form method="get" class="student-schedule-filter" action="<?=e($url('change'))?>">
        <input type="hidden" name="semester_id" value="<?=e($semesterID)?>">
        <input type="hidden" name="crn" value="<?=e($crn)?>">
        <label for="attendance-change-date">Attendance Date</label>
        <select name="history_date" id="attendance-change-date" required>
            <option value="">Select a date</option>
            <?php foreach ($editableDates as $date): ?>
                <option value="<?=e($date)?>"<?=$date===$historyDate?' selected':''?>><?=e($date)?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit">Load Date</button>
    </form>
    <?php elseif ($error===''): ?>
    <p>No attendance dates are available to edit for this section.</p>
    <?php endif; ?>
    <?php if ($correction): ?>
    <form method="post" data-attendance-correction-form action="<?=e($nav['change'])?>">
        <input type="hidden" name="action" value="correct">
        <input type="hidden" name="csrf" value="<?=e($csrf)?>">
        <input type="hidden" name="nonce" value="<?=e($correctionNonce)?>">
        <input type="hidden" name="semester_id" value="<?=e($semesterID)?>">
        <input type="hidden" name="crn" value="<?=e($crn)?>">
        <input type="hidden" name="attendance_date" value="<?=e($historyDate)?>">
        <input type="hidden" name="record_version" value="<?=e($correction['version'])?>">
        <div class="table-scroll"><table>
            <caption>Attendance for <?=e($historyDate)?></caption>
            <thead><tr><th scope="col">Student</th><th scope="col">Attendance</th></tr></thead>
            <tbody>
            <?php foreach ($correction['rows'] as $row):
                $name=implode(' ',array_filter([$row['first_Name'],$row['middle_Name'],$row['last_Name']]));
            ?>
            <tr><th scope="row"><?=e($name)?><br>ID <?=e($row['student_ID'])?></th>
                <td><select name="attendance[<?=e($row['student_ID'])?>]" aria-label="<?=e('Attendance for '.$name)?>">
                    <?php foreach (['Present','Absent'] as $mark): ?>
                        <option value="<?=e($mark)?>"<?=$mark===$row['Present_Absent']?' selected':''?>><?=e($mark)?></option>
                    <?php endforeach; ?>
                </select></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <div class="form-grid"><div><label for="attendance-correction-reason">Reason for change</label>
            <textarea name="reason" id="attendance-correction-reason" required minlength="3" maxlength="500" rows="3"></textarea></div></div>
        <label><input type="checkbox" name="confirm" value="1" required> I confirm these attendance changes for <?=e($historyDate)?>.</label>
        <div class="portal-actions"><button type="submit">Save Attendance Changes</button><a href="<?=e($nav['history'])?>">Cancel</a></div>
    </form>
    <?php endif; ?>
<?php endif; ?>
<?php page_end(); ?>
