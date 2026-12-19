<?php
declare(strict_types=1);

require_once __DIR__ . '/layout.php';
require_role(['Admin']);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/admin.php';
require_admin($pdo);
require_once __DIR__ . '/department-management.php';

header('Cache-Control: no-store');
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD, POST');
    exit('Method not allowed.');
}
$mode = $departmentMode ?? '';
if (!in_array($mode, ['create', 'update', 'assign'], true)) {
    http_response_code(404);
    exit;
}
$paths = ['create' => 'admin/create-department.php', 'update' => 'admin/update-department.php', 'assign' => 'admin/assign-faculty-department.php'];
$titles = ['create' => 'Create Department', 'update' => 'Update Department', 'assign' => 'Assign Faculty to Departments'];
$canWrite = admin_can_write($pdo, (int) $_SESSION['user_id']);
$_SESSION['department_form_token'] ??= bin2hex(random_bytes(32));
$error = '';
$message = $_SESSION['department_success'] ?? '';
unset($_SESSION['department_success']);
$values = [];
$version = '';
$departmentID = null;

try {
    if ($mode === 'update' && isset($_GET['dept_ID']) && $_GET['dept_ID'] !== '') {
        $departmentID = department_positive_id($_GET['dept_ID'], 'department');
        $stmt = $pdo->prepare('SELECT * FROM Department WHERE dept_ID = ?');
        $stmt->execute([$departmentID]);
        $values = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$values) {
            $values = [];
            throw new DomainException('The selected department does not exist.');
        }
        $version = department_version($values);
    }
} catch (DomainException $exception) {
    http_response_code(400);
    $error = $exception->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Keep submitted values after a validation error; never accept a posted ID
    // for an update target. Its selector remains in the form action URL.
    $values = [];
    foreach (['dept_Name', 'office_ID', 'Email', 'Phone_No', 'chair_ID', 'dept_Manager', 'faculty_ID', 'dept_ID', 'percent_Time', 'date_Of_Appointment'] as $field) {
        $values[$field] = is_string($_POST[$field] ?? null) ? trim($_POST[$field]) : '';
    }
    $version = is_string($_POST['version'] ?? null) ? $_POST['version'] : '';
    try {
        if (!$canWrite) {
            http_response_code(403);
            throw new DomainException('Your account has view-only access to department management.');
        }
        if (!is_string($_POST['form_token'] ?? null)
            || !hash_equals($_SESSION['department_form_token'], $_POST['form_token'])) {
            http_response_code(403);
            throw new DomainException('Your form expired. Reload the page and try again.');
        }
        if ($error !== '') {
            throw new DomainException($error);
        }
        if ($mode === 'assign' && in_array($_POST['allocation_action'] ?? '', ['revise', 'approved_batch'], true)) {
            $key=is_string($_POST['allocation_key']??null)?$_POST['allocation_key']:'';
            $form=$_SESSION['allocation_forms'][$key]??null;
            if(!is_array($form)||$form['expires']<time()||$form['actor']!==(int)$_SESSION['user_id']||$form['target']!==$pdo->query('SELECT @@server_uuid')->fetchColumn()||$form['action']!==$_POST['allocation_action'])throw new DomainException('Reload and review the exact allocation form.');
            if($_POST['allocation_action']==='approved_batch'){
                $packet=department_allocation_approved_batch($pdo);
                if(!$packet||$packet['operationKey']!==$key||!hash_equals($form['packetHash'],department_allocation_hash($packet)))throw new DomainException('The reviewed allocation packet changed.');
                $operations=$packet['operations'];$reason=$packet['reason'];$authority=$packet['authority'];
            }else{
                if((string)($_POST['faculty_ID']??'')!==(string)$form['facultyId'])throw new DomainException('Faculty identity mismatch.');
                $operations=[['facultyId'=>$form['facultyId'],'version'=>$form['version'],'percentages'=>$_POST['percentages']??[]]];
                $reason=department_text($_POST,'allocation_reason','Reason',1000);
                $authority='Normal authenticated Write Admin department-allocation revision';
            }
            department_revise_allocations($pdo,(int)$_SESSION['user_id'],$operations,$key,$reason,$authority,($_POST['confirm_allocation']??'')==='1');
            unset($_SESSION['allocation_forms'][$key]);
            $_SESSION['department_success']='Department allocations updated. '.count($operations).' Faculty revision'.(count($operations)===1?'':'s').' recorded.';
            $destination=$paths[$mode].(count($operations)===1?'?faculty_ID='.$form['facultyId']:'?allocation_review=1');
        } elseif ($mode === 'assign') {
            department_assign_faculty($pdo, $_POST, true);
            $_SESSION['department_success'] = 'Faculty member successfully assigned to the department.';
            $destination = $paths[$mode] . '?faculty_ID=' . department_positive_id($_POST['faculty_ID'] ?? null, 'faculty member');
        } else {
            if ($mode === 'update' && $departmentID === null) {
                throw new DomainException('Select a department before saving.');
            }
            require_once __DIR__ . '/department-creation.php';
            $savedID = $mode === 'create' && ApprovedDepartmentCreation::isTarget($values['dept_Name'])
                ? (new ApprovedDepartmentCreation($pdo, (int) $_SESSION['user_id']))->create($_POST)
                : department_save($pdo, $_POST, $mode === 'update' ? $departmentID : null, $version, null, $mode === 'create');
            $_SESSION['department_success'] = $mode === 'create'
                ? 'Department successfully created. Department ID: ' . $savedID . '.'
                : 'Department successfully updated.';
            $destination = 'admin/update-department.php?dept_ID=' . $savedID;
        }
        $_SESSION['department_form_token'] = bin2hex(random_bytes(32));
        header('Location: ' . app_url($destination), true, 303);
        exit;
    } catch (DomainException $exception) {
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        http_response_code(409);
        $error = 'Unable to save because of a database conflict. Reload the page and try again.';
    }
}

$departments = $pdo->query('SELECT dept_ID, dept_Name FROM Department ORDER BY dept_Name, dept_ID')->fetchAll();
$faculty = $pdo->query("SELECT f.faculty_ID, f.faculty_Type, u.first_Name, u.middle_Name, u.last_Name FROM Faculty f JOIN User u ON u.user_ID = f.faculty_ID WHERE u.user_Type = 'Faculty' ORDER BY u.last_Name, u.first_Name, f.faculty_ID")->fetchAll();
$offices = $mode !== 'assign' ? $pdo->query("SELECT o.office_ID, r.room_Number, b.Bldg_Name FROM Office o JOIN Room r ON r.room_ID = o.office_ID JOIN Building b ON b.Bldg_ID = r.Bldg_ID WHERE r.room_Type = 'Office' ORDER BY b.Bldg_Name, r.room_Number, o.office_ID")->fetchAll() : [];
$selectedFaculty = $values['faculty_ID'] ?? '';
if ($mode === 'assign' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $selectedFaculty = is_string($_GET['faculty_ID'] ?? null) ? $_GET['faculty_ID'] : '';
    $values['faculty_ID'] = $selectedFaculty;
}
$selectedPerson = null;
foreach ($faculty as $person) {
    if ((string) $person['faculty_ID'] === $selectedFaculty) {
        $selectedPerson = $person;
        break;
    }
}
$assignments = [];
if ($mode === 'assign' && $selectedPerson !== null) {
    $stmt = $pdo->prepare('SELECT fd.dept_ID, fd.percent_Time, fd.date_Of_Appointment, d.dept_Name FROM Faculty_Department fd JOIN Department d ON d.dept_ID = fd.dept_ID WHERE fd.faculty_ID = ? ORDER BY d.dept_Name');
    $stmt->execute([$selectedPerson['faculty_ID']]);
    $assignments = $stmt->fetchAll();
}
$automaticAllocation = '';
if ($mode === 'assign' && $selectedPerson !== null) {
    try { $automaticAllocation = department_remaining_allocation($assignments); }
    catch (DomainException $exception) { $error = $error ?: $exception->getMessage(); }
}
$automaticDetails=null;
if ($mode==='create') {
    require_once __DIR__.'/department-defaults.php';
    try {
        $automaticDetails=department_generated_details($pdo,$values['dept_Name']??'');
        foreach (['Email','Phone_No','office_ID'] as $key) $values[$key]=$automaticDetails[$key];
    } catch (DomainException $exception) { $error=$error?:$exception->getMessage(); }
}
$allocationContext=null;$allocationFormKey='';$allocationBatch=null;$allocationBatchDone=false;
if($mode==='assign'){
    $_SESSION['allocation_forms']??=[];
    foreach($_SESSION['allocation_forms']as$key=>$form)if(($form['expires']??0)<time())unset($_SESSION['allocation_forms'][$key]);
    try{
        if($selectedPerson&&$assignments){
            $allocationContext=department_allocation_context($pdo,(int)$selectedFaculty);
            if($canWrite){$allocationFormKey=bin2hex(random_bytes(16));$_SESSION['allocation_forms'][$allocationFormKey]=['action'=>'revise','expires'=>time()+1800,'actor'=>(int)$_SESSION['user_id'],'target'=>$pdo->query('SELECT @@server_uuid')->fetchColumn(),'facultyId'=>(int)$selectedFaculty,'version'=>$allocationContext['version']];}
        }
        if(isset($_GET['allocation_review'])){
            $allocationBatch=department_allocation_approved_batch($pdo);
            if($allocationBatch){$q=$pdo->prepare('SELECT COUNT(*) FROM NB_FacultyAllocationChange WHERE operation_Key=?');$q->execute([$allocationBatch['operationKey']]);$allocationBatchDone=(int)$q->fetchColumn()===count($allocationBatch['operations']);
                if($canWrite&&!$allocationBatchDone)$_SESSION['allocation_forms'][$allocationBatch['operationKey']]=['action'=>'approved_batch','expires'=>time()+1800,'actor'=>(int)$_SESSION['user_id'],'target'=>$pdo->query('SELECT @@server_uuid')->fetchColumn(),'packetHash'=>department_allocation_hash($allocationBatch)];}
        }
        if(count($_SESSION['allocation_forms'])>50)$_SESSION['allocation_forms']=array_slice($_SESSION['allocation_forms'],-50,null,true);
    }catch(DomainException $exception){$error=$error?:$exception->getMessage();}
}
$action = app_url($paths[$mode]) . ($mode === 'update' && $departmentID !== null ? '?dept_ID=' . $departmentID : '');
page_start($titles[$mode], 'Admin', $paths[$mode], null, false);
require __DIR__ . '/department-view.php';
page_end();
