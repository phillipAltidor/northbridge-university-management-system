<?php
declare(strict_types=1);

function department_text(array $input, string $key, string $label, int $length): string
{
    $value = is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    if ($value === '' || mb_strlen($value, 'UTF-8') > $length
        || preg_match('/[\x00-\x1f\x7f]/u', $value)) {
        throw new DomainException("$label is required and must be $length characters or fewer.");
    }
    return $value;
}

function department_positive_id($value, string $label): int
{
    if (!is_string($value) || !preg_match('/^[1-9][0-9]*$/D', $value)
        || strlen($value) > 10 || (int) $value > 2147483647) {
        throw new DomainException("Select a valid $label.");
    }
    return (int) $value;
}

/** Optional leadership is recorded as NULL, never a fabricated person. */
function department_optional_manager(array $input): ?string
{
    $value = $input['dept_Manager'] ?? null;
    if ($value === null || is_string($value) && trim($value) === '') return null;
    return department_text($input, 'dept_Manager', 'Department manager', 100);
}

function department_values(array $input, bool $automatic = false): array
{
    $values = [
        'dept_Name' => department_text($input, 'dept_Name', 'Department name', 100),
        'office_ID' => $automatic ? '' : department_text($input, 'office_ID', 'Office', 20),
        'Email' => $automatic ? '' : department_text($input, 'Email', 'Email', 255),
        'Phone_No' => $automatic ? '' : department_text($input, 'Phone_No', 'Phone number', 20),
        'chair_ID' => !isset($input['chair_ID']) || is_string($input['chair_ID']) && trim($input['chair_ID']) === '' ? null : department_positive_id($input['chair_ID'], 'department chair'),
        'dept_Manager' => department_optional_manager($input),
    ];
    if (!$automatic && !filter_var($values['Email'], FILTER_VALIDATE_EMAIL)) {
        throw new DomainException('Enter a valid department email address.');
    }
    return $values;
}

function department_version(array $row): string
{
    $snapshot = [];
    foreach (['dept_ID', 'dept_Name', 'office_ID', 'Email', 'Phone_No', 'chair_ID', 'dept_Manager'] as $key) {
        $snapshot[$key] = (string) $row[$key];
    }
    return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
}

/** Compare department names without case, punctuation or ampersand ambiguity. */
function department_name_key(string $name): string
{
    $name = mb_strtolower(str_replace('&', ' and ', $name), 'UTF-8');
    return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name));
}

function department_save(PDO $pdo, array $input, ?int $departmentID, string $version = '', ?Closure $fault = null, bool $automatic = false): int
{
    $automatic = $automatic && $departmentID === null;
    $values = department_values($input, $automatic);
    if ($pdo->inTransaction()) {
        throw new LogicException('An independent department transaction is required.');
    }
    // Serialize name validation and generated-ID allocation across Admin sessions.
    $lock = null;
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $lock = 'nb-department:' . $pdo->query('SELECT DATABASE()')->fetchColumn();
        $stmt = $pdo->prepare('SELECT GET_LOCK(?, 5)');
        $stmt->execute([$lock]);
        if ((int) $stmt->fetchColumn() !== 1) {
            throw new DomainException('Another admin is saving a department. Reload and try again.');
        }
    }
    try {
    // Retry a generated-ID collision or a transient deadlock. No partial writes.
    for ($attempt = 0; $attempt < 3; $attempt++) {
        try {
            $pdo->beginTransaction();
            if ($automatic) {
                require_once __DIR__.'/department-defaults.php';
                $generated=department_generated_details($pdo,$values['dept_Name'],true);
                foreach (['Email','Phone_No','office_ID'] as $key) $values[$key]=$generated[$key];
            }
            $names = $pdo->query('SELECT dept_ID, dept_Name FROM Department')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($names as $existing) {
                if ((int) $existing['dept_ID'] !== $departmentID
                    && department_name_key($existing['dept_Name']) === department_name_key($values['dept_Name'])) {
                    throw new DomainException('A department with that name already exists. Select the existing department.');
                }
            }
            if ($departmentID !== null) {
                $stmt = $pdo->prepare('SELECT * FROM Department WHERE dept_ID = ? FOR UPDATE');
                $stmt->execute([$departmentID]);
                $before = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$before) {
                    throw new DomainException('The selected department no longer exists.');
                }
                if (!hash_equals(department_version($before), $version)) {
                    throw new DomainException('Another admin changed this department. Reload it before saving again.');
                }
            }
            $stmt = $pdo->prepare('SELECT o.office_ID FROM Office o JOIN Room r ON r.room_ID = o.office_ID WHERE o.office_ID = ? AND r.room_Type = ? FOR UPDATE');
            $stmt->execute([$values['office_ID'], 'Office']);
            if (!$stmt->fetchColumn()) {
                throw new DomainException('Select an existing office, not a classroom or lab.');
            }
            if ($values['chair_ID'] !== null) {
                $stmt = $pdo->prepare('SELECT f.faculty_ID FROM Faculty f JOIN User u ON u.user_ID = f.faculty_ID WHERE f.faculty_ID = ? AND u.user_Type = ? FOR UPDATE');
                $stmt->execute([$values['chair_ID'], 'Faculty']);
                if (!$stmt->fetchColumn()) {
                    throw new DomainException('Select an existing faculty member as department chair.');
                }
            }
            $stmt = $pdo->prepare('SELECT dept_ID FROM Department WHERE Email = ? AND dept_ID <> ?');
            $stmt->execute([$values['Email'], $departmentID ?? 0]);
            if ($stmt->fetchColumn()) {
                throw new DomainException('That email address already belongs to another department.');
            }
            if ($departmentID === null) {
                $id = (int) $pdo->query('SELECT COALESCE(MAX(dept_ID), 0) + 1 FROM Department')->fetchColumn();
                if ($id > 2147483647) {
                    throw new DomainException('No department IDs are available.');
                }
                $stmt = $pdo->prepare('INSERT INTO Department (dept_ID, dept_Name, office_ID, Email, Phone_No, chair_ID, dept_Manager) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute(array_merge([$id], array_values($values)));
            } else {
                $id = $departmentID;
                $stmt = $pdo->prepare('UPDATE Department SET dept_Name = ?, office_ID = ?, Email = ?, Phone_No = ?, chair_ID = ?, dept_Manager = ? WHERE dept_ID = ?');
                $stmt->execute(array_merge(array_values($values), [$id]));
            }
            if ($fault !== null) $fault('department-written');
            $pdo->commit();
            return $id;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($error instanceof PDOException && in_array((int) ($error->errorInfo[1] ?? 0), [1062, 1213, 1205], true)) {
                if ($attempt < 2) {
                    continue;
                }
                throw new DomainException('The department could not be saved because of a conflicting change or duplicate email. Reload and try again.');
            }
            throw $error;
        }
    }
    throw new RuntimeException('Department save failed.');
    } finally {
        if ($lock !== null) {
            $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
        }
    }
}

/** Allocate only the remaining departmental percentage; never rewrite prior appointments. */
function department_remaining_allocation(array $assignments): string
{
    $allocated = 0;
    foreach ($assignments as $assignment) {
        $value = (string) ($assignment['percent_Time'] ?? '');
        if (!preg_match('/^(?:100(?:\.0{1,2})?|[0-9]{1,2}(?:\.[0-9]{1,2})?)$/D', $value)) {
            throw new DomainException('Existing department allocation needs review before adding an assignment.');
        }
        $allocated += (int) round((float) $value * 100);
    }
    if ($allocated > 10000) {
        throw new DomainException('Existing department allocation exceeds 100% and needs review.');
    }
    return number_format((10000 - $allocated) / 100, 2, '.', '');
}

function department_assign_faculty(PDO $pdo, array $input, bool $automatic = false): void
{
    $facultyID = department_positive_id($input['faculty_ID'] ?? null, 'faculty member');
    $departmentID = department_positive_id($input['dept_ID'] ?? null, 'department');
    $percent = $automatic ? '0' : department_text($input, 'percent_Time', 'Percent time', 6);
    if (!preg_match('/^(?:100(?:\.0{1,2})?|[0-9]{1,2}(?:\.[0-9]{1,2})?)$/D', $percent)) {
        throw new DomainException('Percent time must be between 0 and 100, with at most two decimal places.');
    }
    $date = department_text($input, 'date_Of_Appointment', 'Appointment date', 10);
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    $today = new DateTimeImmutable('today', new DateTimeZone('America/New_York'));
    if (!$parsed || $parsed->format('Y-m-d') !== $date || $date < '1000-01-01' || $date > $today->format('Y-m-d')) {
        throw new DomainException('Enter a valid appointment date on or before today.');
    }
    try {
        $pdo->beginTransaction();
        // Lock the faculty row first so concurrent assignments cannot exceed caps.
        $stmt = $pdo->prepare('SELECT f.faculty_Type FROM Faculty f JOIN User u ON u.user_ID = f.faculty_ID WHERE f.faculty_ID = ? AND u.user_Type = ? FOR UPDATE');
        $stmt->execute([$facultyID, 'Faculty']);
        $type = $stmt->fetchColumn();
        if (!in_array($type, ['Full-Time', 'Part-Time'], true)) {
            throw new DomainException('Select an existing full-time or part-time faculty member.');
        }
        $stmt = $pdo->prepare('SELECT dept_ID FROM Department WHERE dept_ID = ? FOR UPDATE');
        $stmt->execute([$departmentID]);
        if (!$stmt->fetchColumn()) {
            throw new DomainException('Select an existing department.');
        }
        $stmt = $pdo->prepare('SELECT dept_ID, percent_Time FROM Faculty_Department WHERE faculty_ID = ? FOR UPDATE');
        $stmt->execute([$facultyID]);
        $assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $allocated = 0;
        foreach ($assignments as $assignment) {
            if ((int) $assignment['dept_ID'] === $departmentID) {
                throw new DomainException('This faculty member already belongs to that department.');
            }
            $allocated += (int) round((float) $assignment['percent_Time'] * 100);
        }
        if ($automatic) {
            $percent = department_remaining_allocation($assignments);
        }
        $limit = $type === 'Full-Time' ? 3 : 1;
        if (count($assignments) >= $limit) {
            throw new DomainException($type . ' faculty can belong to at most ' . $limit . ($limit === 1 ? ' department.' : ' departments.'));
        }
        if ($allocated + (int) round((float) $percent * 100) > 10000) {
            throw new DomainException('Total department time cannot exceed 100%. Use 0% for a courtesy appointment.');
        }
        $stmt = $pdo->prepare('INSERT INTO Faculty_Department (faculty_ID, dept_ID, percent_Time, date_Of_Appointment) VALUES (?, ?, ?, ?)');
        $stmt->execute([$facultyID, $departmentID, $percent, $date]);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

/** Current allocation revision, inside the existing department management boundary. */
function department_allocation_context(PDO $pdo, int $facultyID, bool $lock = false): array
{
    $q=$pdo->prepare("SELECT f.*,u.user_Type,l.user_Type login_Role,ft.faculty_ID full_Time_ID,pt.faculty_ID part_Time_ID FROM Faculty f JOIN User u ON u.user_ID=f.faculty_ID JOIN Login l ON l.user_ID=f.faculty_ID LEFT JOIN Full_Time_Faculty ft ON ft.faculty_ID=f.faculty_ID LEFT JOIN Part_Time_Faculty pt ON pt.faculty_ID=f.faculty_ID WHERE f.faculty_ID=?".($lock?' FOR UPDATE':''));
    $q->execute([$facultyID]);$faculty=$q->fetch(PDO::FETCH_ASSOC);
    if(!$faculty||$faculty['user_Type']!=='Faculty'||$faculty['login_Role']!=='Faculty'||!in_array($faculty['faculty_Type'],['Full-Time','Part-Time'],true)||($faculty['faculty_Type']==='Full-Time'?(!$faculty['full_Time_ID']||$faculty['part_Time_ID']):(!$faculty['part_Time_ID']||$faculty['full_Time_ID'])))throw new DomainException('The Faculty employment record requires review.');
    $q=$pdo->prepare('SELECT fd.*,d.dept_Name FROM Faculty_Department fd JOIN Department d USING(dept_ID) WHERE faculty_ID=? ORDER BY dept_ID'.($lock?' FOR UPDATE':''));$q->execute([$facultyID]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
    if(!$rows||count($rows)>($faculty['faculty_Type']==='Full-Time'?3:1))throw new DomainException('Existing department memberships require review.');
    $q=$pdo->prepare('SELECT change_ID,recorded_At_UTC,payload_JSON,payload_Hash FROM NB_FacultyAllocationChange WHERE faculty_ID=? ORDER BY recorded_At_UTC,change_ID');$q->execute([$facultyID]);$history=$q->fetchAll(PDO::FETCH_ASSOC);
    foreach($history as$entry){$j=json_decode($entry['payload_JSON'],true,512,JSON_THROW_ON_ERROR);if(!hash_equals($entry['payload_Hash'],department_allocation_hash($j)))throw new DomainException('Allocation audit integrity could not be verified.');}
    $context=['faculty'=>$faculty,'memberships'=>$rows,'history'=>$history];
    return ['context'=>$context,'version'=>department_allocation_hash($context)];
}

/** Canonical JSON also verifies payloads after MySQL JSON key normalization. */
function department_allocation_hash(array $data): string
{
    $sort=static function($v)use(&$sort){if(!is_array($v))return$v;if(!array_is_list($v))ksort($v,SORT_STRING);foreach($v as$k=>$x)$v[$k]=$sort($x);return$v;};
    return hash('sha256',json_encode($sort($data),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION));
}

/** No floating point percentage comparisons. */
function department_allocation_percent(mixed $value): int
{
    if(!is_string($value)||!preg_match('/^(100(?:\.0{1,2})?|[0-9]{1,2}(?:\.[0-9]{1,2})?)$/D',$value))throw new DomainException('Enter allocation percentages from 0 to 100 with at most two decimal places.');
    $p=explode('.',$value);return(int)$p[0]*100+(int)str_pad($p[1]??'',2,'0');
}

/** One transaction for one Faculty or an exact owner-reviewed multi-Faculty operation. */
function department_revise_allocations(PDO $pdo,int $actor,array $operations,string $operationKey,string $reason,string $authority,bool $confirmed,?Closure $fault=null): array
{
    require_once __DIR__.'/admin-users.php';
    require_once __DIR__.'/section-management.php';
    if($pdo->inTransaction())throw new LogicException('An independent allocation transaction is required.');
    if(!$confirmed||!preg_match('/^[a-f0-9]{32}$/D',$operationKey)||!$operations||count($operations)>39||trim($reason)===''||mb_strlen($reason)>1000||trim($authority)===''||mb_strlen($authority)>1000)throw new DomainException('Confirm the exact allocation revision and its authorization before saving.');
    $ids=array_column($operations,'facultyId');if(count($ids)!==count($operations)||count(array_unique($ids))!==count($ids))throw new DomainException('Duplicate or invalid Faculty revision.');
    usort($operations,static fn($a,$b)=>(int)$a['facultyId']<=>(int)$b['facultyId']);
    $batch=count($operations)>1?department_allocation_approved_batch($pdo):null;
    if(count($operations)>1&&(!$batch||($batch['operationKey']??null)!==$operationKey||!hash_equals(department_allocation_hash($batch['operations']),department_allocation_hash($operations))||($batch['authority']??null)!==$authority||($batch['reason']??null)!==$reason))throw new DomainException('The exact owner-reviewed allocation batch is required.');
    try{
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');$pdo->beginTransaction();(new AdminUsers($pdo,$actor))->authorize(true);
        // Same term -> Faculty -> appointment ordering as the section service.
        $pdo->query('SELECT semester_ID FROM Semester ORDER BY semester_ID FOR UPDATE')->fetchAll();
        foreach($operations as$op){$id=department_positive_id((string)$op['facultyId'],'faculty member');$q=$pdo->prepare('SELECT faculty_ID FROM Faculty WHERE faculty_ID=? FOR UPDATE');$q->execute([$id]);if(!$q->fetchColumn())throw new DomainException('Faculty identity is unavailable.');}
        $q=$pdo->prepare('SELECT 1 FROM NB_FacultyAllocationChange WHERE operation_Key=? LIMIT 1');$q->execute([$operationKey]);if($q->fetchColumn())throw new DomainException('This allocation operation was already recorded. Reload before retrying.');
        $receipts=[];
        foreach($operations as$index=>$op){
            $id=(int)$op['facultyId'];$snapshot=department_allocation_context($pdo,$id,true);$before=$snapshot['context'];
            if(!is_string($op['version']??null)||!hash_equals($snapshot['version'],$op['version']))throw new DomainException('The Faculty record or allocation evidence changed. Reload and review before saving.');
            $proposed=$op['percentages']??null;if(!is_array($proposed)||count($proposed)!==count($before['memberships']))throw new DomainException('Revise existing department allocations only.');
            $total=0;$after=$before['memberships'];$changed=false;
            foreach($after as&$row){$dept=(int)$row['dept_ID'];if(!array_key_exists($dept,$proposed))throw new DomainException('Every existing department must be included.');$points=department_allocation_percent($proposed[$dept]);$total+=$points;$new=number_format($points/100,2,'.','');$changed=$changed||$row['percent_Time']!==$new;
                // A percentage edit cannot remove an already active teaching/advising appointment.
                if($points===0&&department_allocation_percent($row['percent_Time'])>0)throw new DomainException('Removing a positive appointment requires separate teaching and advising review.');
                $row['percent_Time']=$new;
            }unset($row);
            if($total!==10000||!$changed)throw new DomainException('Allocations must total exactly 100% and contain a change.');
            $q=$pdo->prepare('SELECT s.semester_ID,t.semester_Name,COUNT(*) total FROM Course_Section s JOIN Semester t USING(semester_ID) WHERE s.faculty_ID=?'.section_active_sql($pdo,'s.').' GROUP BY s.semester_ID,t.semester_Name');$q->execute([$id]);
            foreach($q as$load)if(academic_semester_status($load['semester_Name'])!=='Completed'&&(int)$load['total']>($before['faculty']['faculty_Type']==='Full-Time'?2:1))throw new DomainException('Existing semester workload exceeds the Faculty maximum.');
            foreach($after as$row){$q=$pdo->prepare('UPDATE Faculty_Department SET percent_Time=? WHERE faculty_ID=? AND dept_ID=? AND percent_Time=? AND date_Of_Appointment=?');$old=$before['memberships'][array_search($row['dept_ID'],array_column($before['memberships'],'dept_ID'),true)];$q->execute([$row['percent_Time'],$id,$row['dept_ID'],$old['percent_Time'],$row['date_Of_Appointment']]);}
            if($fault)$fault('allocation-written',$index);
            $payload=['version'=>1,'operation'=>'prospective-project-department-allocation','operationKey'=>$operationKey,'targetDatabase'=>$pdo->query('SELECT DATABASE()')->fetchColumn(),'targetServerUuid'=>$pdo->query('SELECT @@server_uuid')->fetchColumn(),'actorId'=>$actor,'facultyId'=>$id,'before'=>$before['memberships'],'after'=>$after,'facultyIdentityHash'=>department_allocation_hash($before['faculty']),'previousVersion'=>$op['version'],'reason'=>$reason,'authority'=>$authority,'historicalAppointmentDatesUnchanged'=>true,'qualificationGranted'=>false];
            $receipt=bin2hex(random_bytes(16));$q=$pdo->prepare('INSERT INTO NB_FacultyAllocationChange(change_ID,operation_Key,faculty_ID,admin_ID,recorded_At_UTC,payload_JSON,payload_Hash) VALUES(?,?,?,?,UTC_TIMESTAMP(6),?,?)');$q->execute([$receipt,$operationKey,$id,$actor,json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),department_allocation_hash($payload)]);$receipts[]=$receipt;
            if($fault)$fault('receipt-written',$index);
        }
        (new AdminUsers($pdo,$actor))->authorize(true);if($fault)$fault('before-commit',count($operations));
        if($batch){$fresh=department_allocation_approved_batch($pdo);if(!$fresh||!hash_equals(department_allocation_hash($batch),department_allocation_hash($fresh)))throw new DomainException('Allocation approval changed before commit.');}
        $pdo->commit();return$receipts;
    }catch(Throwable$e){if($pdo->inTransaction())$pdo->rollBack();throw$e;}
}

/** Optional private, hash-pinned execution packet; never a browser-supplied path or signature. */
function department_allocation_approved_batch(PDO $pdo): ?array
{
    $path=getenv('NORTHBRIDGE_FACULTY_ALLOCATION_FILE');$hash=getenv('NORTHBRIDGE_FACULTY_ALLOCATION_SHA256');
    if(!$path&&!$hash)return null;
    if(!$path||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||!is_readable($path)||!hash_equals($hash,hash_file('sha256',$path)))throw new DomainException('The reviewed allocation approval is unavailable or changed.');
    $p=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    if(($p['version']??null)!==1||($p['scope']??null)!=='faculty-allocation-only'||($p['revoked']??true)!==false||($p['expiresAt']??0)<time()||($p['notBefore']??PHP_INT_MAX)>time()||($p['targetDatabase']??null)!==$pdo->query('SELECT DATABASE()')->fetchColumn()||($p['targetServerUuid']??null)!==$pdo->query('SELECT @@server_uuid')->fetchColumn()||count($p['operations']??[])!==39)throw new DomainException('Allocation approval is expired, revoked or bound to a different target.');
    return$p;
}
