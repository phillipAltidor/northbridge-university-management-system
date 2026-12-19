<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/layout.php';
require_role(['Admin']);
require_once __DIR__.'/../includes/admin.php';
require_admin($pdo);
require_once __DIR__.'/../includes/section-management.php';
header('Cache-Control: no-store, private');
$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET','HEAD','POST'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD, POST');
    exit('Unsupported creation action.');
}
if (isset($_GET['graduate_packet']) || isset($_POST['graduate_packet'])) {
    $pdo->exec("SET time_zone = '+00:00'");
    require __DIR__.'/../includes/graduate-offering-page.php';
    exit;
}

$service = new SectionManagement($pdo, (int)$_SESSION['user_id']);
[$terms, $offerings] = $service->creationOptions();
$policy = require __DIR__.'/../config/registration-windows.php';
$departments = [];
$patternLabel = static function (array $pattern): string {
    $groups = [];
    foreach ($pattern as $meeting) {
        $groups[$meeting['start_Time'].'|'.$meeting['end_Time']][] = substr($meeting['day_Of_Week'], 0, 3);
    }
    $labels = [];
    foreach ($groups as $period => $days) {
        [$start, $end] = explode('|', $period);
        $start = DateTimeImmutable::createFromFormat('!H:i:s', $start);
        $end = DateTimeImmutable::createFromFormat('!H:i:s', $end);
        $labels[] = implode('/', $days).' '.$start->format($start->format('A') === $end->format('A') ? 'g:i' : 'g:i A').'–'.$end->format('g:i A');
    }
    return implode(' · ', $labels);
};
$post = $method === 'POST';
$input = $post ? $_POST : $_GET;
$parse = static fn($value) => (is_string($value) || is_int($value))
    ? (filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>2147483647]]) ?: null) : null;
$templateCRN = $parse($input['template_CRN'] ?? null);
$semester = $parse($input['semester_ID'] ?? null);
$department = $parse($input['dept'] ?? null);
$courseID = is_string($input['course_ID'] ?? null) ? $input['course_ID'] : '';
$error = '';
$context = null;
$filterOnly = !$post && isset($input['filter']);
$detailsOnly = !$post && isset($input['section_details']);
if (!$post && !$filterOnly && !$detailsOnly && !isset($input['semester_ID'])) {
    // Continue accepting existing direct links to reviewed templates.
    $legacyOffering = $input['offering'] ?? null;
    if (is_string($legacyOffering) && str_contains($legacyOffering, ':')) {
        [$courseID, $rawSemester] = explode(':', $legacyOffering, 2);
        $semester = $parse($rawSemester);
        $templateCRN ??= $parse($offerings[$semester][$courseID]['patterns'][0]['value'] ?? null);
    } elseif ($templateCRN) {
        try {
            $legacy = $service->creationContext($templateCRN);
            $semester = (int)$legacy['approval']['semester_ID'];
            $courseID = $legacy['approval']['course_ID'];
        } catch (DomainException $exception) {
            http_response_code(422);
            $error = $exception->getMessage();
        }
    }
}
$semester ??= array_key_first($terms);
if ($filterOnly) $templateCRN = null;
if (!$post && $department && (int)($offerings[$semester][$courseID]['dept_ID'] ?? 0) !== $department) {
    $courseID = '';
    $templateCRN = null;
}
$selection = $offerings[$semester][$courseID] ?? null;
if ($error === '' && !$filterOnly && ($templateCRN || $post)) {
    try {
        if (!$templateCRN || !$selection) throw new DomainException('Select a course and time slot for this semester.');
        $context = $service->creationContext($templateCRN, $courseID);
        if ((int)$context['template']['section']['semester_ID'] !== $semester) throw new DomainException('Select a time slot for this semester.');
    } catch (DomainException $exception) {
        $context = null;
        http_response_code(422);
        $error = $exception->getMessage();
    }
}
$_SESSION['section_creation_csrf'] ??= bin2hex(random_bytes(32));
if ($post && $context) {
    $token = $_POST['form_token'] ?? null;
    $nonce = $_POST['nonce'] ?? null;
    if (!is_string($token) || !hash_equals($_SESSION['section_creation_csrf'], $token)
        || !is_string($nonce) || ($_SESSION['section_creation_nonces'][$nonce] ?? null) !== [$templateCRN,$semester,$courseID]) {
        http_response_code(403);
        $error = 'This creation form has expired. Reload it or select the time slot again.';
    } else {
        unset($_SESSION['section_creation_nonces'][$nonce]);
        try {
            $version = $_POST['record_version'] ?? null;
            if (!is_string($version) || !preg_match('/^[a-f0-9]{64}$/D', $version)) throw new DomainException('Reload the section form and try again.');
            $values = [];
            foreach (['template_CRN','semester_ID','course_ID','faculty_ID','room_ID'] as $key) {
                $values[$key] = $_POST[$key] ?? null;
            }
            $id = $service->create(
                $values, $version, refreshSaved: true, automaticResources: true, useSelectedRoom: true
            );
            $_SESSION['section_management_notice'] = 'Course section created successfully.';
            header('Location: '.app_url('admin/edit-section.php').'?crn='.$id, true, 303);
            exit;
        } catch (DomainException $exception) {
            http_response_code(422);
            $error = $exception->getMessage();
        } catch (PDOException) {
            http_response_code(503);
            $error = 'The section could not be created. Reload the section form and try again.';
        }
    }
}

$readonly = ($GLOBALS['admin_security_level'] ?? null) === 'Read-Only';
$today = $service->now()->format('Y-m-d');
$term = $terms[$semester] ?? null;
$termStart = $policy['terms'][$term]['parts']['full']['start'] ?? null;
$started = $termStart !== null && $today >= $termStart;
$details = [
    'course' => $selection ? $courseID : '',
    'crn' => '',
    'sectionNumber' => '',
    'meetings' => [],
    'faculty' => [],
    'rooms' => [],
    'message' => '',
    'appointmentRequired' => false,
    'error' => '',
    'authorization' => null,
];
if ($readonly) {
    $details['message'] = 'Creating a section requires Write Admin access.';
} elseif ($started) {
    $details['message'] = 'This semester has already started. Select an upcoming semester to create a section.';
}
if ($selection) {
    $meetings = $context['template']['meetings'] ?? [];
    $effective = max($today, $meetings ? min(array_column($meetings, 'start_Date')) : $termStart);
    try {
        $staffing = $service->creationFaculty((int)$selection['dept_ID'], $semester, $effective, $meetings);
        $details['faculty'] = $staffing['faculty'];
        if (!$details['faculty'] && !$readonly && !$started) {
            $details['appointmentRequired'] = !$staffing['hasAppointments'];
            $deptName = $selection['dept_Name'];
            if ($details['appointmentRequired']) {
                $details['message'] = 'The '.$deptName.' department needs an instructor with a teaching allocation above 0% before you can create a section.';
            } elseif ($meetings) {
                $details['message'] = 'No instructors in '.$deptName.' are available for this time slot. Choose another time slot.';
            } else {
                $details['message'] = 'No instructors in '.$deptName.' can take another section this semester.';
            }
        }
        $defaults = $context ? $service->creationFormValues($context) : $service->creationIdentifiers($courseID, $semester);
        $details['crn'] = (string)$defaults['CRN'];
        $details['sectionNumber'] = (string)$defaults['section_No'];
        $details['rooms'] = $defaults['rooms'] ?? [];
        if ($context && !$details['rooms']) {
            $details['error'] = 'No rooms with 10 seats are available for this time slot. Choose another slot.';
        }
    } catch (DomainException $exception) {
        $details['error'] = $exception->getMessage();
    }
    foreach ($meetings as $meeting) {
        $details['meetings'][] = $patternLabel([$meeting]).' · '.$meeting['start_Date'].'–'.$meeting['end_Date'];
    }
}
if ($context && !$readonly && !$started) {
    $nonce = bin2hex(random_bytes(24));
    $_SESSION['section_creation_nonces'][$nonce] = [$templateCRN,$semester,$courseID];
    while (count($_SESSION['section_creation_nonces']) > 10) array_shift($_SESSION['section_creation_nonces']);
    $details['authorization'] = [
        'template_CRN' => (string)$templateCRN,
        'semester_ID' => (string)$semester,
        'course_ID' => $courseID,
        'dept' => (string)$department,
        'form_token' => $_SESSION['section_creation_csrf'],
        'nonce' => $nonce,
        'record_version' => SectionManagement::version($context),
    ];
}
$details['restricted'] = $readonly || $started;
$details['roomPrompt'] = $details['rooms'] ? 'Select Available Room' : ($context ? 'No available rooms' : 'Select Time Slot first');
$details['facultyPrompt'] = $details['faculty'] ? 'Select Instructor' : ($selection ? 'No instructors available' : 'Select Course first');
if ($detailsOnly) {
    header('Content-Type: application/json; charset=UTF-8');
    if ($error !== '') $details['error'] = $error;
    echo json_encode($details, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
$selectedRoom = is_string($input['room_ID'] ?? null) ? $input['room_ID'] : '';
$selectedFaculty = (string)$parse($input['faculty_ID'] ?? null);
$fields = ['template_CRN','semester_ID','course_ID','dept','form_token','nonce','record_version'];

foreach ($offerings as $termID => $courses) {
    $period = $policy['terms'][$terms[$termID]]['parts']['full'];
    foreach ($courses as $id => $course) {
        $departments[$course['dept_ID']] = $course['dept_Name'];
        $options = [];
        foreach ($course['patterns'] as $pattern) {
            $label = $patternLabel($pattern['pattern']);
            $ranges = [];
            foreach ($pattern['pattern'] as $meeting) {
                if ($meeting['start_Date'] !== $period['start'] || $meeting['end_Date'] !== $period['end']) {
                    $ranges[$meeting['start_Date'].'–'.$meeting['end_Date']] = true;
                }
            }
            if ($ranges) $label .= ' · '.implode(', ', array_keys($ranges));
            $options[] = ['value'=>$pattern['value'],'label'=>$label];
        }
        $offerings[$termID][$id] = [
            'label'=>$id.' · '.$course['course_Name'],
            'department'=>(string)$course['dept_ID'],
            'patterns'=>$options,
        ];
    }
}
asort($departments, SORT_NATURAL | SORT_FLAG_CASE);

$selection = $offerings[$semester][$courseID] ?? null;
$selectedPatterns = $selection['patterns'] ?? [];
if ($context && !in_array((string)$templateCRN, array_column($selectedPatterns, 'value'), true)) {
    $selectedPatterns[] = ['value'=>(string)$templateCRN,'label'=>$patternLabel($context['template']['meetings'])];
    $offerings[$semester][$courseID]['patterns'] = $selectedPatterns;
}
if (!isset($terms[$semester])) $semester = array_key_first($terms);
if ($department && !isset($departments[$department])) $department = null;
$courses = $offerings[$semester] ?? [];
$courses = $department ? array_filter($courses, static fn($course) => (int)$course['department'] === $department) : $courses;
page_start('Create Course Section', 'Admin', 'admin/create-section.php');
?>
<link rel="stylesheet" href="<?=e(app_url('assets/css/section-search.css').'?v='.filemtime(__DIR__.'/../assets/css/section-search.css'))?>">
<?php if ($error !== ''): ?><p role="alert" tabindex="-1" autofocus><?=e($error)?></p><?php endif; ?>
<form method="get" data-section-selection data-create-section-picker>
    <label for="section_semester">Semester</label>
    <select id="section_semester" name="semester_ID">
        <?php foreach ($terms as $id => $name): ?>
            <option value="<?=e($id)?>"<?=$id === $semester ? ' selected' : ''?>><?=e($name)?></option>
        <?php endforeach; ?>
    </select>
    <label for="section_department">Department</label>
    <select id="section_department" name="dept">
        <option value="">All Departments</option>
        <?php foreach ($departments as $id => $name): ?>
            <option value="<?=e($id)?>"<?=$id === $department ? ' selected' : ''?>><?=e($name)?></option>
        <?php endforeach; ?>
    </select>
    <label for="section_offering">Course</label>
    <select id="section_offering" name="course_ID">
        <option value="" disabled<?=!array_key_exists($courseID, $courses) ? ' selected' : ''?>><?=$courses ? 'Select Course' : 'No courses in this department'?></option>
        <?php foreach ($courses as $id => $course): ?>
            <option value="<?=e($id)?>"<?=$id === $courseID ? ' selected' : ''?>><?=e($course['label'])?></option>
        <?php endforeach; ?>
    </select>
    <label for="template_CRN">Time Slot</label>
    <select id="template_CRN" name="template_CRN">
        <option value="" disabled<?=$templateCRN ? '' : ' selected'?>><?=$selection && !$selectedPatterns ? 'No verified time slots' : 'Select Time Slot'?></option>
        <?php foreach ($selectedPatterns as $pattern): ?>
            <option value="<?=e($pattern['value'])?>"<?=(int)$pattern['value'] === $templateCRN ? ' selected' : ''?>><?=e($pattern['label'])?></option>
        <?php endforeach; ?>
    </select>
    <noscript>
        <button type="submit" name="filter" value="1">Load Courses and Time Slots</button>
        <button type="submit">Load Section Details</button>
    </noscript>
</form>
<script type="application/json" id="section-meeting-options"><?=json_encode($offerings, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)?></script>
<p data-section-loading role="status" hidden></p>
<p data-section-load-error role="alert" hidden>Section details could not be loaded. <button type="button" data-section-retry>Try Again</button></p>
<ul data-section-meetings<?=$details['meetings'] ? '' : ' hidden'?>><?php foreach ($details['meetings'] as $meeting): ?>
    <li><?=e($meeting)?></li>
<?php endforeach; ?></ul>
<p data-section-guidance role="status"<?=$details['message'] !== '' ? '' : ' hidden'?>><?=e($details['message'])?></p>
<p data-section-appointment<?=$details['appointmentRequired'] ? '' : ' hidden'?>><a href="<?=e(app_url('admin/assign-faculty-department.php'))?>">Assign Faculty to Departments</a></p>
<form method="post" data-section-creation data-section-selection data-faculty-selection data-restricted="<?=$details['restricted'] ? '1' : '0'?>">
    <fieldset>
        <legend>Section Details</legend>
        <?php foreach ($fields as $key): ?>
            <input type="hidden" name="<?=e($key)?>" value="<?=e($details['authorization'][$key] ?? '')?>">
        <?php endforeach; ?>
        <label for="new_course_id">Course ID</label>
        <input id="new_course_id" type="text" value="<?=e($details['course'])?>" placeholder="Select Course" readonly>
        <label for="new_crn">CRN</label>
        <input id="new_crn" type="text" value="<?=e($details['crn'])?>" placeholder="Assigned automatically" readonly>
        <label for="new_section">Section Number</label>
        <input id="new_section" type="text" value="<?=e($details['sectionNumber'])?>" placeholder="Assigned automatically" readonly>
        <label for="capacity">Total Seats</label>
        <input id="capacity" type="number" value="<?=e(SCHEDULE_MAXIMUM_SEATS)?>" readonly>
        <label for="faculty_type">Faculty Type</label>
        <select id="faculty_type" data-faculty-type-filter<?=$details['faculty'] && !$details['restricted'] ? '' : ' disabled'?>>
            <option value="">All Faculty Types</option>
            <option value="Full-Time">Full-Time</option>
            <option value="Part-Time">Part-Time</option>
        </select>
        <label for="new_faculty">Instructor</label>
        <select id="new_faculty" name="faculty_ID" required<?=$details['faculty'] && !$details['restricted'] ? '' : ' disabled'?>>
            <option value=""><?=e($details['facultyPrompt'])?></option>
            <?php foreach ($details['faculty'] as $member): ?>
                <option value="<?=e($member['id'])?>" data-faculty-type="<?=e($member['type'])?>"<?=$member['id'] === $selectedFaculty ? ' selected' : ''?>><?=e($member['label'])?></option>
            <?php endforeach; ?>
        </select>
        <label for="new_room">Room ID</label>
        <select id="new_room" name="room_ID" required<?=$details['rooms'] && !$details['restricted'] ? '' : ' disabled'?>>
            <option value=""><?=e($details['roomPrompt'])?></option>
            <?php foreach ($details['rooms'] as $room): ?>
                <option value="<?=e($room['room_ID'])?>"<?=$room['room_ID'] === $selectedRoom ? ' selected' : ''?>><?=e($room['roomLabel'])?></option>
            <?php endforeach; ?>
        </select>
        <p data-section-defaults-error role="alert"<?=$details['error'] === '' ? ' hidden' : ''?>><?=e($details['error'])?></p>
        <button type="submit" data-create-section-submit<?=(!$details['authorization'] || !$details['faculty'] || !$details['rooms'] || $details['error'] !== '') ? ' disabled' : ''?>>Create Section</button>
    </fieldset>
</form>
<script src="<?=e(app_url('assets/js/section-defaults.js').'?v='.filemtime(__DIR__.'/../assets/js/section-defaults.js'))?>" defer></script>
<script src="<?=e(app_url('assets/js/section-search.js').'?v='.filemtime(__DIR__.'/../assets/js/section-search.js'))?>" defer></script>
<?php page_end(); ?>
