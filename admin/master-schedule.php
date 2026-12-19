<?php
require_once __DIR__ . '/../includes/layout.php';
require_role(['Admin']);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/admin.php';
require_admin($pdo);
header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/schedule.php';
require_once __DIR__ . '/../includes/master-schedule-management.php';
require_once __DIR__ . '/../includes/schedule-columns.php';
require_once __DIR__ . '/../includes/academic-timeline.php';

function schedule_version(array $schedule): string
{
    return hash_hmac('sha256', json_encode($schedule, JSON_THROW_ON_ERROR), $_SESSION['master_schedule_token']);
}

function schedule_pagination(array $page, array $params): void
{
    ?>
    <nav class="schedule-pagination" aria-label="Schedule pages">
        <?php foreach ([['First page', '&laquo;', 1, $page['page'] === 1], ['Previous page', '&lsaquo;', $page['page'] - 1, $page['page'] === 1]] as [$label, $symbol, $target, $disabled]): ?>
            <?php if ($disabled): ?><span aria-disabled="true" aria-label="<?= e($label) ?>"><?= $symbol ?></span>
            <?php else: ?><a href="master-schedule.php?<?= e(http_build_query([...$params, 'page' => $target])) ?>#schedule-results" title="<?= e($label) ?>" aria-label="<?= e($label) ?>"><?= $symbol ?></a><?php endif; ?>
        <?php endforeach; ?>
        <span class="schedule-page-number">Page <?= $page['page'] ?> of <?= $page['pages'] ?></span>
        <?php foreach ([['Next page', '&rsaquo;', $page['page'] + 1, $page['page'] === $page['pages']], ['Last page', '&raquo;', $page['pages'], $page['page'] === $page['pages']]] as [$label, $symbol, $target, $disabled]): ?>
            <?php if ($disabled): ?><span aria-disabled="true" aria-label="<?= e($label) ?>"><?= $symbol ?></span>
            <?php else: ?><a href="master-schedule.php?<?= e(http_build_query([...$params, 'page' => $target])) ?>#schedule-results" title="<?= e($label) ?>" aria-label="<?= e($label) ?>"><?= $symbol ?></a><?php endif; ?>
        <?php endforeach; ?>
    </nav>
    <?php
}
$_SESSION['master_schedule_token'] ??= bin2hex(random_bytes(32));
// Read recorded regular terms, including reviewed future graduate offerings. Saving remains independently gated below.
$semesterPattern='^(Fall|Spring) [0-9]{4}$';
$semesters = $pdo->query(
    "SELECT semester_ID, semester_Name FROM Semester
     WHERE semester_Name REGEXP '$semesterPattern'
     ORDER BY CAST(SUBSTRING_INDEX(semester_Name, ' ', -1) AS UNSIGNED),
              CASE WHEN semester_Name LIKE 'Spring%' THEN 0 ELSE 1 END,
              semester_ID"
)->fetchAll();
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$input = $isPost ? $_POST : $_GET;
$years = array_values(array_unique(array_map(static fn($s) => substr($s['semester_Name'], -4), $semesters)));
$year = is_string($input['year'] ?? null) && in_array($input['year'], $years, true) ? $input['year'] : '';
$semesterOptions = array_values(array_filter($semesters, static fn($s) => $year === '' || str_ends_with($s['semester_Name'], $year)));
$query = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 200, 'UTF-8') : '';
$department = filter_var($_GET['department'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$availableOnly = ($_GET['available'] ?? '') === '1';
$level = is_string($_GET['level'] ?? null) && in_array($_GET['level'], ['Undergraduate', 'Graduate', 'all'], true)
    ? $_GET['level'] : 'all';
$semesterID = filter_var($input['semester_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$invalidSemester = isset($input['semester_id']) && (!is_string($input['semester_id']) || !preg_match('/^[1-9][0-9]{0,9}$/D',$input['semester_id']) || (int)$input['semester_id']>2147483647);
$semester = null;
foreach ($semesterOptions as $option) {
    if ((int) $option['semester_ID'] === $semesterID) {
        $semester = $option;
        break;
    }
}
$canModify = $semester && in_array($semester['semester_Name'], ['Fall 2026','Spring 2027'],true);
$spring = $semester && $semester['semester_Name']==='Spring 2027';
$springReview = null;
$canEditSection = $semester && in_array($semester['semester_Name'], ['Fall 2026','Spring 2027'], true);
$error = '';
if ($invalidSemester || (($semesterID || $isPost) && !$semester)) {
    http_response_code(400);
    $error = 'Please select an available semester.';
}
$notice = $_SESSION['master_schedule_notice'] ?? '';
unset($_SESSION['master_schedule_notice']);
$springSubmission=$isPost&&($spring||array_key_exists('snapshot_nonce',$_POST));
if ($springSubmission) {
    $nonce=$_POST['snapshot_nonce']??null;$scope=is_string($nonce)?($_SESSION['spring_master_nonces'][$nonce]??null):null;if(is_string($nonce))unset($_SESSION['spring_master_nonces'][$nonce]);
    try{
        if(!$spring||!is_array($scope)||$scope['semester']!==$semesterID||!is_string($_POST['form_token']??null)||!hash_equals($_SESSION['master_schedule_token'],$_POST['form_token'])){http_response_code(403);$error='This master-schedule form expired or was already used. Review a fresh form.';}
        else{
            if(array_diff(array_keys($_POST),['semester_id','form_token','schedule_version','snapshot_nonce','confirm'])||($_POST['confirm']??null)!=='1'||!is_string($_POST['schedule_version']??null)||!hash_equals($scope['version'],$_POST['schedule_version']))throw new DomainException('Confirm the exact full-semester snapshot using its reviewed version.');
            (new MasterScheduleManagement($pdo,(int)$_SESSION['user_id']))->save($semesterID,$_POST['schedule_version']);$_SESSION['master_schedule_notice']='Spring 2027 master schedule saved successfully.';header('Location: master-schedule.php?semester_id='.$semesterID,true,303);exit;
        }
    }catch(DomainException$e){http_response_code(422);$error=$e->getMessage();}catch(Throwable$e){if($pdo->inTransaction())$pdo->rollBack();http_response_code(503);$error='The master schedule was not saved. Reload and review the schedule before retrying.';}
}
if ($isPost && $semester && !$springSubmission) {
    $token = is_string($_POST['form_token'] ?? null) ? $_POST['form_token'] : '';
    $version = is_string($_POST['schedule_version'] ?? null) ? $_POST['schedule_version'] : '';
    if (!$canModify) {
        http_response_code(403);
        $error = 'Only the Fall 2026 master schedule can be saved.';
    } elseif (!hash_equals($_SESSION['master_schedule_token'], $token)) {
        $error = 'Please reload the schedule and try again.';
    } else {
        try {
            $pdo->beginTransaction();
            // Serialize saves for this semester, including repeated submissions.
            $stmt = $pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID = ? FOR UPDATE');
            $stmt->execute([$semesterID]);
            $semesterName = $stmt->fetchColumn();
            if ($semesterName !== 'Fall 2026') {
                $pdo->rollBack();
                $error = 'Please select Fall 2026.';
            } else {
                $stmt = $pdo->prepare('SELECT semester_ID FROM Master_Schedule WHERE semester_ID = ?');
                $stmt->execute([$semesterID]);
                if ($stmt->fetchColumn()) {
                    $pdo->rollBack();
                    $_SESSION['master_schedule_notice'] = 'The Fall 2026 master schedule has already been saved.';
                    header('Location: master-schedule.php?semester_id=' . $semesterID);
                    exit;
                }
                $snapshot = ['semester_Name' => $semesterName, 'sections' => schedule_sections($pdo, $semesterID, true)];
                if (!$snapshot['sections']) {
                    $pdo->rollBack();
                    $error = 'There are no Fall 2026 course sections to save.';
                } elseif (!hash_equals(schedule_version($snapshot), $version)) {
                    $pdo->rollBack();
                    $error = 'The course sections changed after you opened this page. Review the refreshed schedule before saving.';
                } else {
                    $stmt = $pdo->prepare('INSERT INTO Master_Schedule (semester_ID, admin_ID, schedule_Data) VALUES (?, ?, ?)');
                    $stmt->execute([$semesterID, (int) $_SESSION['user_id'], json_encode($snapshot, JSON_THROW_ON_ERROR)]);
                    $pdo->commit();
                    $_SESSION['master_schedule_notice'] = 'Fall 2026 master schedule saved successfully.';
                    header('Location: master-schedule.php?semester_id=' . $semesterID);
                    exit;
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = 'Unable to save the master schedule. Please try again.';
        }
    }
}
$saved = null;
$snapshot = null;
if ($semester) {
    $stmt = $pdo->prepare('SELECT admin_ID, UNIX_TIMESTAMP(saved_At) AS saved_Epoch, schedule_Data FROM Master_Schedule WHERE semester_ID = ?');
    $stmt->execute([$semesterID]);
    $saved = $stmt->fetch() ?: null;
    try{$snapshot = ['semester_Name' => $semester['semester_Name'], 'sections' => schedule_sections($pdo, $semesterID)];}catch(RuntimeException|JsonException$e){http_response_code(422);$error='Reviewed section display evidence requires review. No snapshot was saved.';$snapshot=['semester_Name'=>$semester['semester_Name'],'sections'=>[]];}
}
if($spring && $error===''){try{$springReview=(new MasterScheduleManagement($pdo,(int)$_SESSION['user_id']))->preview($semesterID);}catch(DomainException$e){if($error==='')$error=$e->getMessage();}catch(Throwable$e){if($error==='')$error='The Spring master-schedule review is unavailable. No sections were changed.';}}
$sections = $snapshot['sections'] ?? [];
// Keep inactive Spring records in the immutable capture, outside the active schedule display.
if ($spring) {
    $sections = array_values(array_filter($sections, static fn(array $section): bool => !($section['section_cancelled'] ?? false)));
}
$levelSections = schedule_filter_sections($sections, '', 0, false, $level);
$departments = [];
foreach ($levelSections as $row) $departments[$row['dept_ID']] = $row['dept_Name'];
asort($departments);
$visibleSections = schedule_filter_sections($sections, $query, $department, $availableOnly, $level);
$pageData = schedule_page($visibleSections, (int)(filter_var($_GET['per_page'] ?? 25, FILTER_VALIDATE_INT) ?: 25), (int)(filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1));
$displayMeetings = schedule_columns_meetings($pdo, $pageData['rows']);
$pageParams = ['semester_id' => $semesterID, 'year' => $year, 'level' => $level, 'q' => $query, 'department' => $department, 'available' => $availableOnly ? '1' : '', 'per_page' => $pageData['per_page']];
page_start('Master Schedule', 'Admin', 'admin/master-schedule.php');
?>
<?php if ($error !== ''): ?><div id="master-error" tabindex="-1" autofocus class="alert error" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($notice !== ''): ?><div class="alert success" role="status"><?= e($notice) ?></div><?php endif; ?>
<?php if (!$semesters): ?>
    <p>No semesters are available.</p>
<?php else: ?>
    <form class="schedule-filters" method="get" action="master-schedule.php">
        <div class="form-group">
            <label for="schedule_year">Year</label>
            <select id="schedule_year" name="year" onchange="this.form.elements.semester_id.value=''; this.form.requestSubmit();">
                <option value="">All Years</option>
                <?php foreach ($years as $optionYear): ?><option value="<?= e($optionYear) ?>" <?= $year === $optionYear ? 'selected' : '' ?>><?= e($optionYear) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="semester_id">Semester</label>
            <select id="semester_id" name="semester_id" onchange="this.form.requestSubmit();">
                <option value="">Select a semester</option>
                <?php foreach ($semesterOptions as $option): ?>
                    <option value="<?= e($option['semester_ID']) ?>" <?= (int) $option['semester_ID'] === $semesterID ? 'selected' : '' ?>><?= e($option['semester_Name'].' · ID '.$option['semester_ID']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group schedule-search">
            <label for="course_search">Course Code, Name, or CRN</label>
            <input id="course_search" name="q" type="search" value="<?= e($query) ?>" maxlength="200">
        </div>
        <div class="form-group">
            <label for="schedule_level">Academic Level</label>
            <select id="schedule_level" name="level" onchange="this.form.requestSubmit();">
                <?php foreach (['Undergraduate' => 'Undergraduate', 'Graduate' => 'Graduate', 'all' => 'All Levels'] as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $level === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if ($semester): ?>
        <div class="form-group">
            <label for="schedule_department">Department</label>
            <select id="schedule_department" name="department" onchange="this.form.requestSubmit();">
                <option value="">All Departments</option>
                <?php foreach ($departments as $id => $label): ?><option value="<?= e($id) ?>" <?= $department === (int)$id ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            </select>
        </div>
        <label class="schedule-available"><input type="checkbox" name="available" value="1" <?= $availableOnly ? 'checked' : '' ?> onchange="this.form.requestSubmit();">Available Seats Only</label>
        <div class="form-group schedule-page-size">
            <label for="schedule_per_page">Sections per Page</label>
            <select id="schedule_per_page" name="per_page" onchange="this.form.requestSubmit();">
                <?php foreach ([25, 50] as $size): ?><option value="<?= $size ?>" <?= $pageData['per_page'] === $size ? 'selected' : '' ?>><?= $size ?></option><?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <button class="btn" type="submit">Search</button>
        <?php if ($query !== '' || $department || $availableOnly): ?><a href="master-schedule.php?<?= e(http_build_query(['semester_id' => $semesterID, 'year' => $year, 'level' => $level])) ?>">Clear Filters</a><?php endif; ?>
    </form>
<?php endif; ?>
<?php if ($snapshot): ?>
    <h2><?= e($snapshot['semester_Name']) ?> Master Schedule</h2>
    <?php $timeline = require __DIR__ . '/../config/academic-timeline.php'; ?>
    <p><strong><?= e(academic_semester_status($snapshot['semester_Name'])) ?></strong> &middot; As of <?= e((new DateTimeImmutable($timeline['as_of']))->format('F j, Y')) ?></p>
    <p><?= e($level === 'all' ? 'All Levels' : $level) ?> · <?= count($levelSections) ?> course sections · <?= count(array_unique(array_column($levelSections, 'course_ID'))) ?> courses</p>

    <?php if ($saved): ?>
        <p>Saved <?= e(gmdate('Y-m-d H:i:s', (int)$saved['saved_Epoch'])) ?> UTC by Admin ID <?= e($saved['admin_ID']) ?>.</p><?php if($spring):?><p>The saved snapshot retains capture-time enrollment counts. Section results below show current records.</p><?php endif;?>
    <?php elseif ($sections && $canModify && (!$spring || ($springReview && !$springReview['issues']))): ?>
        <form method="post" action="master-schedule.php">
<fieldset style="border:0;padding:0;margin:0;min-width:0" <?= ($GLOBALS['admin_security_level'] ?? null) === 'Read-Only' ? 'disabled' : '' ?>>
            <input type="hidden" name="semester_id" value="<?= e($semesterID) ?>">
            <input type="hidden" name="form_token" value="<?= e($_SESSION['master_schedule_token']) ?>">
            <input type="hidden" name="schedule_version" value="<?= e($spring ? $springReview['version'] : schedule_version($snapshot)) ?>">
            <?php if($spring):$nonce=bin2hex(random_bytes(24));$_SESSION['spring_master_nonces'][$nonce]=['semester'=>$semesterID,'version'=>$springReview['version']];while(count($_SESSION['spring_master_nonces'])>10)array_shift($_SESSION['spring_master_nonces']);?>
            <input type="hidden" name="snapshot_nonce" value="<?=e($nonce)?>"><label><input type="checkbox" name="confirm" value="1" required>I confirm saving all existing sections in this exact Spring semester, regardless of display filters.</label>
            <?php endif;?>
            <button class="btn" type="submit">Save Master Schedule</button>
            <span class="muted">Saves all undergraduate and graduate sections for this semester.</span>
        </fieldset>
</form>
    <?php elseif (!$sections): ?>
        <p>No course sections are available for this semester.</p>
    <?php endif; ?>
    <?php if($springReview && $springReview['issues']):?><div role="status"><h3>Spring schedule requires review</h3><p><?=count($springReview['issues'])?> section validation issues prevent a complete save. No sections are omitted or created.</p><ul><?php foreach($springReview['issues']as$issue):?><li><?=e(($issue['CRN']===null?'Schedule':'CRN '.$issue['CRN']).': '.$issue['reason'])?></li><?php endforeach;?></ul></div><?php endif;?>
    <?php if ($sections): ?>
        <div class="schedule-results-bar" id="schedule-results">
            <p>Showing <?= $pageData['start'] ?>&ndash;<?= $pageData['end'] ?> of <?= $pageData['total'] ?> matching sections</p>
            <?php schedule_pagination($pageData, $pageParams); ?>
        </div>
        <div class="schedule-scroll-top" role="region" aria-label="Horizontal table scroll" tabindex="0" hidden><div></div></div>
        <div class="table-scroll schedule-table-scroll" role="region" aria-label="Course sections" tabindex="0"><table class="master-schedule-table schedule-columns-table">
            <?php schedule_columns_header($canModify ? 'Action' : '', true); ?>
            <tbody><?php foreach ($pageData['rows'] as $section): ?>
                <?php schedule_columns_row($section, $displayMeetings[$section['CRN']] ?? [], $canEditSection ? ['url' => 'edit-section.php?crn=' . rawurlencode((string)$section['CRN']), 'label' => 'Edit'] : null, true); ?>
            <?php endforeach; ?></tbody>
        </table></div>
        <div class="schedule-results-bar"><?php schedule_pagination($pageData, $pageParams); ?></div>
        <script src="<?= e(app_url('assets/js/schedule-table.js')) ?>" defer></script>
        <?php if (!$visibleSections): ?><p>No sections match these filters.</p><?php endif; ?>
    <?php endif; ?>
<?php endif; ?>
<?php page_end(); ?>
