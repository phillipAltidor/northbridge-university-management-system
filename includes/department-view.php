<?php
// Presentation only; authentication, queries and POST handling live in department-page.php.
if (!isset($mode, $canWrite, $paths, $titles, $values, $departments, $faculty, $action)) {
    http_response_code(404);
    exit;
}
$ready = $mode === 'assign' ? count($faculty) > 0 && count($departments) > 0 : count($offices) > 0;
$today = (new DateTimeImmutable('today', new DateTimeZone('America/New_York')))->format('Y-m-d');
?>
<link rel="stylesheet" href="<?= e(app_url('assets/css/admin-departments.css')) ?>">
<section class="department-page" aria-labelledby="department-title">
    <header class="department-heading">
        <div><h1 id="department-title"><?= e($titles[$mode]) ?></h1></div>
        <span class="department-access"><?= $canWrite ? 'Edit access' : 'View-only access' ?></span>
    </header>
    <?php if ($message !== ''): ?><div class="department-notice department-success" role="status" tabindex="-1" autofocus><?= e($message) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="department-notice department-error" role="alert" tabindex="-1" autofocus><strong>Please review the following.</strong><br><?= e($error) ?></div><?php endif; ?>
    <?php if (!$canWrite): ?><div class="department-notice" role="status">You can review department information. Contact your system administrator if you need permission to save changes.</div><?php endif; ?>
    <?php if (!$ready): ?><div class="department-notice" role="status"><?= $mode === 'assign' ? 'A department and faculty record must exist before you can create an assignment.' : 'An office must exist before you can save a department.' ?></div><?php endif; ?>

    <div class="department-workspace department-workspace-simple">
    <div>
    <?php if ($mode === 'update' || $mode === 'assign'): ?>
    <section class="department-card" aria-labelledby="selection-title">
        <h2 id="selection-title">1. <?= $mode === 'update' ? 'Choose a department' : 'Choose a faculty member' ?></h2>
        <form method="get" action="<?= e(app_url($paths[$mode])) ?>" class="department-selector">
            <div class="form-group">
                <label for="record-selector"><?= $mode === 'update' ? 'Department' : 'Faculty member' ?></label>
                <select id="record-selector"<?= $mode === 'assign' ? ' data-faculty-picker' : '' ?> name="<?= $mode === 'update' ? 'dept_ID' : 'faculty_ID' ?>" required>
                    <option value="">Select <?= $mode === 'update' ? 'a department' : 'a faculty member' ?></option>
                    <?php if ($mode === 'update'): foreach ($departments as $department): ?>
                    <option value="<?= e($department['dept_ID']) ?>" <?= (int) $department['dept_ID'] === $departmentID ? 'selected' : '' ?>><?= e($department['dept_Name'] . ' (ID ' . $department['dept_ID'] . ')') ?></option>
                    <?php endforeach; else: foreach ($faculty as $person): ?>
                    <option value="<?= e($person['faculty_ID']) ?>" <?= (string) $person['faculty_ID'] === $selectedFaculty ? 'selected' : '' ?>><?= e($person['last_Name'] . ', ' . implode(' ', array_filter([$person['first_Name'], $person['middle_Name'] ?? ''])) . ' — ' . $person['faculty_ID'] . ' — ' . $person['faculty_Type']) ?></option>
                    <?php endforeach; endif; ?>
                </select>
            </div>
            <button class="btn" type="submit"><?= $mode === 'update' ? 'Load Department' : 'View Faculty' ?></button>
        </form>
    </section>
    <?php endif; ?>

    <?php if ($mode === 'create' || ($mode === 'update' && $departmentID !== null && $values !== []) || ($mode === 'assign' && $selectedPerson !== null)): ?>
    <section class="department-card">
    <form method="post" action="<?= e($action) ?>"<?= $mode==='create' ? ' data-department-auto data-defaults-url="'.e(app_url('admin/department-defaults.php')).'"' : '' ?>>
        <input type="hidden" name="form_token" value="<?= e($_SESSION['department_form_token']) ?>">
        <input type="hidden" name="version" value="<?= e($version) ?>">
        <fieldset <?= !$canWrite || !$ready ? 'disabled' : '' ?>>
        <legend><?= $mode === 'assign' ? '2. Add a department assignment' : ($mode === 'update' ? '2. Edit department details' : 'Department details') ?></legend>
        <?php if ($mode === 'assign'): ?>
            <input type="hidden" name="faculty_ID" value="<?= e($selectedFaculty) ?>">
            <div class="department-person"><strong><?= e($selectedPerson['first_Name'] . ' ' . $selectedPerson['last_Name']) ?></strong><span><?= e($selectedPerson['faculty_Type']) ?> · Faculty ID <?= e($selectedFaculty) ?></span><span><strong>Existing departments:</strong> <?= $assignments ? e(implode(', ', array_column($assignments, 'dept_Name'))) : 'None assigned' ?></span></div>
            <div class="form-group"><label for="dept_ID">Department</label>
                <select id="dept_ID" name="dept_ID" required><option value="">Select a department</option>
                    <?php $assignedIDs = array_map('intval', array_column($assignments, 'dept_ID')); ?>
                    <?php foreach ($departments as $department): $assigned = in_array((int) $department['dept_ID'], $assignedIDs, true); ?>
                    <option value="<?= e($department['dept_ID']) ?>" <?= (string) $department['dept_ID'] === ($values['dept_ID'] ?? '') ? 'selected' : '' ?> <?= $assigned ? 'disabled' : '' ?>><?= e($department['dept_Name'] . ($assigned ? ' — already assigned' : '')) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="department-fields">
                <div class="form-group"><label for="percent_Time">Time allocation (%)</label><input id="percent_Time" name="percent_Time" type="number" min="0" max="100" step="0.01" value="<?= e($automaticAllocation) ?>" readonly></div>
                <div class="form-group"><label for="date_Of_Appointment">Appointment date</label><input id="date_Of_Appointment" name="date_Of_Appointment" type="date" max="<?= e($today) ?>" value="<?= e($values['date_Of_Appointment'] ?? $today) ?>" required></div>
            </div>
        <?php else: ?>
            <?php if ($mode === 'update'): ?><p class="department-record">Department ID <strong><?= e($departmentID) ?></strong></p><?php endif; ?>
            <div class="form-group"><label for="dept_Name">Department name</label><input id="dept_Name" name="dept_Name" maxlength="100" value="<?= e($values['dept_Name'] ?? '') ?>" required></div>
            <div class="department-fields">
                <div class="form-group"><label for="Email">Department email</label><input id="Email" name="Email"<?= $mode==='create' ? ' readonly autocomplete="off" placeholder="Generated from department name"' : '' ?> type="email" maxlength="255" value="<?= e($values['Email'] ?? '') ?>" required></div>
                <div class="form-group"><label for="Phone_No">Phone number</label><input id="Phone_No" name="Phone_No"<?= $mode==='create' ? ' readonly autocomplete="off"' : '' ?> type="tel" maxlength="20" value="<?= e($values['Phone_No'] ?? '') ?>" required></div>
            </div>
            <h3>Office &amp; leadership</h3>
            <?php if ($mode==='create'): ?>
            <div class="form-group"><label for="office-auto-display">Department office</label><input id="office-auto-display" value="<?= e($automaticDetails['office_label']??'') ?>" readonly><input type="hidden" id="office_ID" name="office_ID" value="<?= e($values['office_ID']??'') ?>"></div>
            <p class="department-search-feedback" data-defaults-feedback role="status" hidden></p>
            <?php else: ?>
            <div class="form-group"><label for="office_ID">Department office</label><select id="office_ID" name="office_ID" required><option value="">Select an office</option>
                <?php foreach ($offices as $office): ?><option value="<?= e($office['office_ID']) ?>" <?= $office['office_ID'] === ($values['office_ID'] ?? '') ? 'selected' : '' ?>><?= e($office['Bldg_Name'] . ' — Room ' . $office['room_Number'] . ' (' . $office['office_ID'] . ')') ?></option><?php endforeach; ?>
            </select></div>
            <?php endif; ?>
            <div class="department-fields">
                <div class="form-group"><label for="chair-search">Department chair (optional)</label><input id="chair-search" type="search" maxlength="100" placeholder="Search Faculty by name or ID" aria-controls="chair_ID" data-chair-search autocomplete="off"><select id="chair_ID" name="chair_ID" aria-label="Department chair"><option value="">Not assigned</option>
                    <?php foreach ($faculty as $person): ?><option value="<?= e($person['faculty_ID']) ?>" <?= (string) $person['faculty_ID'] === (string) ($values['chair_ID'] ?? '') ? 'selected' : '' ?>><?= e(implode(' ', array_filter([$person['first_Name'], $person['middle_Name'] ?? '', $person['last_Name']])) . ' (ID ' . $person['faculty_ID'] . ')') ?></option><?php endforeach; ?>
                </select></div>
                <div class="form-group department-manager-picker"><label for="dept_Manager">Department manager (optional)</label><input id="dept_Manager" name="dept_Manager" maxlength="100" value="<?= e($values['dept_Manager'] ?? '') ?>" placeholder="Search users by name or ID" autocomplete="off" data-manager-search data-search-url="<?= e(app_url('admin/department-people.php')) ?>"><ul id="department-manager-results" class="department-person-results" role="listbox" aria-label="Matching users" hidden></ul><small class="department-search-feedback" data-manager-feedback aria-live="polite" hidden></small></div>
            </div>
        <?php endif; ?>
        <div class="department-form-actions"><button class="btn" type="submit"><?= $mode === 'assign' ? 'Assign Faculty' : ($mode === 'create' ? 'Create Department' : 'Save Changes') ?></button><a href="<?= e(app_url($paths[$mode])) ?>">Cancel</a></div>
        </fieldset>
    </form>
    </section>
    <?php endif; ?>


    <?php if($mode==='assign' && $allocationContext): ?>
    <section class="department-card" aria-labelledby="allocation-title">
        <h2 id="allocation-title">Department allocations</h2>
        <form method="post" action="<?= e($action) ?>" onsubmit="return confirm('Update these department allocations? Existing memberships and appointment dates will remain unchanged.');">
            <input type="hidden" name="form_token" value="<?= e($_SESSION['department_form_token']) ?>">
            <input type="hidden" name="allocation_action" value="revise">
            <input type="hidden" name="allocation_key" value="<?= e($allocationFormKey) ?>">
            <input type="hidden" name="faculty_ID" value="<?= e($selectedFaculty) ?>">
            <fieldset <?= !$canWrite?'disabled':'' ?>><legend>Revise percentages</legend>
            <div class="department-fields">
            <?php foreach($allocationContext['context']['memberships'] as$row): ?>
                <div class="form-group"><label for="allocation-<?= e($row['dept_ID']) ?>"><?= e($row['dept_Name']) ?> (%)</label><input id="allocation-<?= e($row['dept_ID']) ?>" name="percentages[<?= e($row['dept_ID']) ?>]" type="number" min="0" max="100" step="0.01" value="<?= e($row['percent_Time']) ?>" required></div>
            <?php endforeach; ?>
            </div>
            <div class="form-group"><label for="allocation-reason">Reason</label><textarea id="allocation-reason" name="allocation_reason" maxlength="1000" required></textarea></div>
            <label><input type="checkbox" name="confirm_allocation" value="1" required> I confirm these allocations total 100%.</label>
            <div class="department-form-actions"><button class="btn" type="submit">Save Allocations</button></div>
            </fieldset>
        </form>
        <?php if($allocationContext['context']['history']): ?><h3>Allocation history</h3><div class="table-responsive"><table><thead><tr><th>Recorded (UTC)</th><th>Admin</th><th>Change</th></tr></thead><tbody>
        <?php foreach($allocationContext['context']['history']as$entry):$detail=json_decode($entry['payload_JSON'],true); ?><tr><td><?= e($entry['recorded_At_UTC']??$detail['recordedAtUtc']??'Recorded') ?></td><td><?= e($detail['actorId']) ?></td><td><?= e(implode('; ',array_map(static fn($x)=>$x['dept_Name'].' '.$x['percent_Time'].'%',$detail['after']))) ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    </section>
    <?php endif; ?>
    <?php if($mode==='assign' && $allocationBatch): ?>
    <section class="department-card"><h2>Approved Faculty allocation correction</h2>
        <?php if($allocationBatchDone): ?><p role="status">The 39 Faculty allocation revisions are recorded.</p><?php else: ?>
        <div class="table-responsive"><table><thead><tr><th>Faculty ID</th><th>Department</th><th>Before</th><th>Approved allocation</th></tr></thead><tbody>
        <?php foreach($allocationBatch['review']as$person):foreach($person['allocations']as$row): ?><tr><td><?= e($person['facultyId']) ?></td><td><?= e($row['departmentName']) ?></td><td><?= e($row['recordedPercent']) ?>%</td><td><?= e($row['proposedPercent']) ?>%</td></tr><?php endforeach;endforeach; ?>
        </tbody></table></div>
        <?php if($canWrite): ?><form method="post" action="<?= e(app_url($paths[$mode]).'?allocation_review=1') ?>" onsubmit="return confirm('Apply the exact approved 39-Faculty allocation correction atomically?');">
            <input type="hidden" name="form_token" value="<?= e($_SESSION['department_form_token']) ?>"><input type="hidden" name="allocation_action" value="approved_batch"><input type="hidden" name="allocation_key" value="<?= e($allocationBatch['operationKey']) ?>">
            <label><input type="checkbox" name="confirm_allocation" value="1" required> I confirm the exact approved before/after values above.</label>
            <div class="department-form-actions"><button class="btn" type="submit">Apply Approved Allocations</button></div>
        </form><?php endif;endif; ?>
    </section>
    <?php endif; ?>
    </div>
    </div>
</section>

<script src="<?= e(app_url('assets/js/department-leadership.js')) ?>" defer></script>

<?php if ($mode==='create'): ?><script src="<?= e(app_url('assets/js/department-defaults.js')) ?>" defer></script><?php endif; ?>
