<?php
declare(strict_types=1);

/** Approved future bindings remain labelled prospective until their exact term. */
function student_profile_graduate_prospective(PDO $pdo,int $studentID,int $currentTerm): array
{
    $out=['bindings'=>[], 'reviewRequired'=>false];
    try {
        require_once __DIR__.'/graduate/OriginalTransitionService.php';
        $q=$pdo->prepare('SELECT effective_Term FROM NB_GraduateOriginalTransition WHERE student_ID=? AND effective_Term>? ORDER BY effective_Term LIMIT 10');
        $q->execute([$studentID,$currentTerm]);
        foreach($q->fetchAll(PDO::FETCH_COLUMN)as$effective){
            try {
                $binding=\Northbridge\Graduate\OriginalTransitionService::binding($pdo,$studentID,(int)$effective);
                if($binding===null)throw new DomainException('A prospective binding needs review.');
                $out['bindings'][]=['name'=>$binding['program']['program_Name'],'programKey'=>$binding['program']['program_Key'],'effectiveTerm'=>(int)$effective,'degreeLevel'=>$binding['program']['degree_Level']];
            } catch(Throwable){$out['reviewRequired']=true;}
        }
        $q=$pdo->prepare('SELECT a.effective_Term FROM NB_GraduateProvisioningReceipt r JOIN NB_GraduateAssignment a USING(assignment_ID) WHERE r.student_ID=? AND a.effective_Term>? ORDER BY a.effective_Term');$q->execute([$studentID,$currentTerm]);foreach($q->fetchAll(PDO::FETCH_COLUMN)as$effective){try{$binding=(new \Northbridge\Graduate\Identity($pdo))->student($studentID,(int)$effective);if(!$binding)throw new DomainException('Initial graduate binding requires review.');$out['bindings'][]=['name'=>$binding['program']['program_Name'],'programKey'=>$binding['program']['program_Key'],'effectiveTerm'=>(int)$effective,'degreeLevel'=>$binding['program']['degree_Level']];}catch(Throwable){$out['reviewRequired']=true;}}
    } catch(PDOException $e){if((int)($e->errorInfo[1]??0)!==1146)$out['reviewRequired']=true;}
    catch(Throwable){$out['reviewRequired']=true;}
    return$out;
}

/** Recorded assignment facts only; this does not validate admission or authorize academic operations. */
function student_profile_recorded_graduate_program(PDO $pdo,int $studentID): ?array
{
    $q=$pdo->prepare("SELECT DISTINCT p.program_Key,p.program_Name,p.degree_Level,a.effective_Term
        FROM Student s JOIN Graduate_Student g USING(student_ID)
        JOIN NB_GraduateProvisioningReceipt r ON r.student_ID=s.student_ID
        JOIN NB_GraduateAssignment a ON a.assignment_ID=r.assignment_ID AND a.student_ID=s.student_ID
        JOIN NB_GraduateProgramVersion p ON p.program_Key=a.program_Key
        JOIN NB_GraduateProgramIdentityVersion v ON v.program_Key=p.program_Key AND v.major_ID=s.major_ID
        JOIN NB_GraduateProgramIdentity i ON i.major_ID=v.major_ID AND i.dept_ID=g.dept_ID
        WHERE s.student_ID=? AND s.student_Type='Graduate'
          AND p.degree_Level=CASE g.Program WHEN 'Master\'s' THEN 'Masters' WHEN 'PhD' THEN 'PhD' ELSE '' END");
    $q->execute([$studentID]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
    return count($rows)===1?$rows[0]:null;
}

/** Optional catalog evidence must not prevent access to recorded personal facts. */
function student_profile_graduate_metadata(PDO $pdo, int $studentID): array
{
    $recorded=null;
    try{$recorded=student_profile_recorded_graduate_program($pdo,$studentID);}catch(Throwable){/* Missing or ambiguous recorded evidence stays unavailable. */}
    try {
        require_once __DIR__.'/graduate/Repository.php';
        $timeline = require __DIR__.'/../config/academic-timeline.php';
        $term = \Northbridge\Graduate\Repository::term($timeline['current_semester']);
        if ($term === null) return ['program'=>null, 'reviewRequired'=>true];
        $context = (new \Northbridge\Graduate\Repository($pdo))->context($studentID, $term);
        $department=null;if(isset($context['originalTransition'])){$identity=(new \Northbridge\Graduate\Identity($pdo))->student($studentID,$term);$q=$pdo->prepare('SELECT dept_Name FROM Department WHERE dept_ID=?');$q->execute([$identity['identity']['dept_ID']??0]);$department=$q->fetchColumn()?:null;}
        $prospective=student_profile_graduate_prospective($pdo,$studentID,$term);
        $binding=(new \Northbridge\Graduate\Identity($pdo))->student($studentID,$term);
        $parentBinding=$binding;
        if($parentBinding===null&&!$prospective['reviewRequired']&&count($prospective['bindings'])===1)$parentBinding=(new \Northbridge\Graduate\Identity($pdo))->student($studentID,$prospective['bindings'][0]['effectiveTerm']);
        $q=$pdo->prepare('SELECT major_ID FROM Student WHERE student_ID=?');$q->execute([$studentID]);
        $parentReviewed=$parentBinding!==null&&(int)($parentBinding['identity']['major_ID']??0)===(int)$q->fetchColumn();
        return ['program'=>$context['program'] ?? null, 'recordedProgram'=>$recorded, 'reviewRequired'=>($context['status'] ?? null) !== 'configured'||$prospective['reviewRequired'], 'prospective'=>$prospective['bindings'], 'programDepartment'=>$department,
            'bindingReviewed'=>$binding!==null,'parentIdentityReviewed'=>$parentReviewed,'prospectiveReviewRequired'=>$prospective['reviewRequired']];
    } catch (Throwable $metadataError) {
        return ['program'=>null, 'recordedProgram'=>$recorded, 'reviewRequired'=>true];
    }
}

/** Same recorded department consistency conditions used by AdvisorAssignment::context. */
function student_profile_department(PDO $pdo, int $studentID): array
{
    $q=$pdo->prepare("SELECT s.student_Type,m.dept_ID major_Department,ug.dept_ID undergraduate_Department,
        g.dept_ID graduate_Department FROM Student s LEFT JOIN Major m ON m.major_ID=s.major_ID
        LEFT JOIN Undergraduate ug ON ug.student_ID=s.student_ID
        LEFT JOIN Graduate_Student g ON g.student_ID=s.student_ID WHERE s.student_ID=?");
    $q->execute([$studentID]);$row=$q->fetch();$department=null;
    if ($row && $row['student_Type']==='Undergraduate' && $row['undergraduate_Department']!==null
        && $row['graduate_Department']===null && $row['major_Department']===$row['undergraduate_Department']) {
        $department=(int)$row['undergraduate_Department'];
    } elseif ($row && $row['student_Type']==='Graduate' && $row['graduate_Department']!==null && $row['undergraduate_Department']===null) {
        $department=(int)$row['graduate_Department'];
    }
    return ['id'=>$department, 'type'=>$row['student_Type'] ?? null,
        'reason'=>$department===null?'The recorded student department requires registrar review.':null];
}

/** Caller supplies the authenticated Student ID and a consistent read-only snapshot. */
function student_profile_read(PDO $pdo, int $studentID): ?array
{
    $q=$pdo->prepare("SELECT u.user_ID,u.first_Name,u.middle_Name,u.last_Name,u.gender,u.DOB,u.street,u.city,u.state,u.zip_Code,
        l.user_Email,s.student_Type,s.student_Year,m.major_Name,d.dept_Name,g.Program graduate_Degree,
        ftg.student_ID graduate_FullTime_ID,ptg.student_ID graduate_PartTime_ID,ftg.year graduate_FullTime_Year,ptg.year graduate_PartTime_Year,
        ftu.student_ID undergraduate_FullTime_ID,ptu.student_ID undergraduate_PartTime_ID,ftu.Status fullTime_Status,ptu.Status partTime_Status,
        CASE s.student_Type WHEN 'Undergraduate' THEN ug.undergraduate_student_Type
            WHEN 'Graduate' THEN g.graduate_Student_Type END enrollment_Type
        FROM User u JOIN Login l ON l.user_ID=u.user_ID AND l.user_Type='Student'
        LEFT JOIN Student s ON s.student_ID=u.user_ID
        LEFT JOIN Undergraduate ug ON ug.student_ID=s.student_ID AND s.student_Type='Undergraduate'
        LEFT JOIN Graduate_Student g ON g.student_ID=s.student_ID AND s.student_Type='Graduate'
        LEFT JOIN Full_Time_Graduate ftg ON ftg.student_ID=g.student_ID
        LEFT JOIN Part_Time_Graduate ptg ON ptg.student_ID=g.student_ID
        LEFT JOIN Full_Time_Undergraduate ftu ON ftu.student_ID=ug.student_ID
        LEFT JOIN Part_Time_Undergraduate ptu ON ptu.student_ID=ug.student_ID
        LEFT JOIN Major m ON m.major_ID=s.major_ID
        LEFT JOIN Department d ON d.dept_ID=CASE s.student_Type WHEN 'Undergraduate' THEN ug.dept_ID WHEN 'Graduate' THEN g.dept_ID END
        WHERE u.user_ID=? AND u.user_Type='Student'");
    $q->execute([$studentID]);$row=$q->fetch();if (!$row) return null;
    $level=$row['student_Type'];$year=(int)($row['student_Year'] ?? 0);$reviews=[];
    $standing=$year>0?'Year '.$year:null;
    if ($level==='Undergraduate') $standing=[1=>'Freshman',2=>'Sophomore',3=>'Junior',4=>'Senior'][$year] ?? null;
    $academic=['Student Level'=>$level, $level==='Graduate'?'Recorded Student Year':'Recorded Class Standing'=>$standing,
        'Enrollment Type'=>$row['enrollment_Type'], 'Department'=>$row['dept_Name']];
    if ($level==='Graduate') {
        $academic['Recorded Legacy Department']=$academic['Department'];unset($academic['Department']);
        $graduateYear=null;
        if($row['enrollment_Type']==='Full-Time'&&$row['graduate_FullTime_ID']!==null&&$row['graduate_PartTime_ID']===null)$graduateYear=$row['graduate_FullTime_Year'];
        elseif($row['enrollment_Type']==='Part-Time'&&$row['graduate_PartTime_ID']!==null&&$row['graduate_FullTime_ID']===null)$graduateYear=$row['graduate_PartTime_Year'];
        $academic['Recorded Graduate Year']=is_numeric($graduateYear)&&(int)$graduateYear>0?'Year '.(int)$graduateYear:'Requires registrar review';
        if($graduateYear===null||(int)$graduateYear<1)$reviews[]='The recorded graduate enrollment subtype requires registrar review.';
        elseif((int)$graduateYear!==$year)$reviews[]='The Student year and graduate subtype year records differ. Contact the registrar to confirm your academic progression.';
        $metadata=student_profile_graduate_metadata($pdo,$studentID);
        $academic['Graduate Degree']=in_array($row['graduate_Degree'],["Master's",'PhD'],true)?$row['graduate_Degree']:'Requires registrar review';
        $futureProgram=!($metadata['prospectiveReviewRequired']??true)&&count($metadata['prospective']??[])===1?$metadata['prospective'][0]:null;
        $academic['Graduate Program']=$metadata['program']['program_Name'] ?? ($futureProgram!==null?$futureProgram['name'].' — approved prospective, effective '.\Northbridge\Graduate\CourseVersion::termLabel($futureProgram['effectiveTerm']):($metadata['recordedProgram']['program_Name']??'Academic program assignment requires advisor review'));
        if(($metadata['programDepartment']??null)!==null)$academic['Current Program Department']=$metadata['programDepartment'];
        if($metadata['program']===null && trim((string)($row['major_Name']??''))!=='')$academic[!empty($metadata['parentIdentityReviewed'])?'Reviewed graduate parent identity':'Recorded legacy major label (unreviewed)']=$row['major_Name'];
        foreach($metadata['prospective']??[]as$future)$academic['Approved prospective program ('.\Northbridge\Graduate\CourseVersion::termLabel($future['effectiveTerm']).')']=$future['name'];
        if ($metadata['reviewRequired']) $reviews[]=$futureProgram!==null&&!empty($metadata['parentIdentityReviewed'])&&$metadata['program']===null
            ?'Your approved prospective program is shown below. Current-term academic eligibility and progression remain subject to separate review.'
            :'Graduate program details require advisor review. Recorded identity and enrollment type are shown below; no academic eligibility is implied.';
    } elseif ($level==='Undergraduate') {
        $academic['Major']=$row['major_Name']??'Not declared — select a major in Majors';if($row['major_Name']===null)$academic['Department']='Pending major selection';$status=null;
        if($row['enrollment_Type']==='Full-Time'&&$row['undergraduate_FullTime_ID']!==null&&$row['undergraduate_PartTime_ID']===null)$status=$row['fullTime_Status'];
        elseif($row['enrollment_Type']==='Part-Time'&&$row['undergraduate_PartTime_ID']!==null&&$row['undergraduate_FullTime_ID']===null)$status=$row['partTime_Status'];
        $academic['Recorded Enrollment Status']=$status??'Requires registrar review';
        if($status===null)$reviews[]='The recorded undergraduate enrollment subtype requires registrar review.';
    }
    else $reviews[]='Academic profile details require registrar review.';
    if ($level!==null && ((student_profile_department($pdo,$studentID)['id']===null&&!($level==='Undergraduate'&&$row['major_Name']===null)) || $standing===null
        || !in_array($row['enrollment_Type'],['Full-Time','Part-Time'],true))) $reviews[]='Recorded academic profile details require registrar review.';
    $q=$pdo->prepare('SELECT m.major_Name FROM Student_Major sm JOIN Major m ON m.major_ID=sm.major_ID JOIN Student s ON s.student_ID=sm.student_ID WHERE sm.student_ID=? AND sm.major_ID<>s.major_ID ORDER BY sm.date_Of_Choice,m.major_ID');$q->execute([$studentID]);$additional=$q->fetchAll(PDO::FETCH_COLUMN);
    $q=$pdo->prepare('SELECT m.minor_Name FROM Student_Minor sm JOIN Minor m ON m.minor_ID=sm.minor_ID WHERE sm.student_ID=? ORDER BY sm.date_Of_Choice,m.minor_ID');$q->execute([$studentID]);$minors=$q->fetchAll(PDO::FETCH_COLUMN);
    if ($additional) $academic[$level==='Graduate'?'Recorded legacy additional majors':'Additional Majors']=implode('; ',$additional);
    if ($minors) $academic[$level==='Graduate'?'Recorded legacy minors':'Minors']=implode('; ',$minors);
    return ['student'=>$row,'academic'=>$academic,'reviews'=>array_values(array_unique($reviews)),
        'name'=>implode(' ',array_filter([$row['first_Name'],$row['middle_Name'],$row['last_Name']],static fn($v)=>$v!==null&&$v!=='')),
        'personal'=>['First Name'=>$row['first_Name'],'Middle Name'=>$row['middle_Name'],'Last Name'=>$row['last_Name'],'Gender'=>$row['gender'],'Date of Birth'=>$row['DOB']],
        'contact'=>['University Email'=>$row['user_Email'],'Street Address'=>$row['street'],'City'=>$row['city'],'State'=>$row['state'],'ZIP Code'=>$row['zip_Code']]];
}
