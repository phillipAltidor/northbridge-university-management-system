<?php
declare(strict_types=1);
require_once __DIR__.'/academic-portal.php';
require_once __DIR__.'/academic-timeline.php';
require_once __DIR__.'/academic/evaluator.php';
require_once __DIR__.'/student-grade-release.php';
require_once __DIR__.'/student-profile.php';
require_once __DIR__.'/graduate/CreditRecording.php';

function student_records_identity(PDO $pdo,int $studentID): ?array
{
    $q=$pdo->prepare("SELECT s.student_ID,s.student_Type,g.Program AS graduate_Degree,u.first_Name,u.middle_Name,u.last_Name,m.major_Name
        FROM Student s JOIN User u ON u.user_ID=s.student_ID LEFT JOIN Major m ON m.major_ID=s.major_ID
        LEFT JOIN Graduate_Student g ON g.student_ID=s.student_ID AND s.student_Type='Graduate'
        WHERE s.student_ID=? AND u.user_Type='Student'");
    $q->execute([$studentID]);return $q->fetch()?:null;
}

function student_records_holds(PDO $pdo,int $studentID): array
{
    $q=$pdo->prepare('SELECT sh.hold_ID,h.hold_Type,sh.hold_Date FROM Student_Hold sh JOIN Hold h ON h.hold_ID=sh.hold_ID WHERE sh.student_ID=? ORDER BY sh.hold_Date DESC,sh.hold_ID');
    $q->execute([$studentID]);return $q->fetchAll();
}

function student_records_advisors(PDO $pdo,int $studentID): array
{
    $q=$pdo->prepare("SELECT a.faculty_ID,a.date_Of_Appnt,u.first_Name,u.middle_Name,u.last_Name,
        l.user_Email,f.faculty_Rank,f.faculty_Type,b.Bldg_Name,r.room_Number,
        (SELECT GROUP_CONCAT(DISTINCT d.dept_Name ORDER BY d.dept_Name SEPARATOR ', ') FROM Faculty_Department fd JOIN Department d ON d.dept_ID=fd.dept_ID WHERE fd.faculty_ID=a.faculty_ID) departments
        FROM Advisor a LEFT JOIN Faculty f ON f.faculty_ID=a.faculty_ID LEFT JOIN User u ON u.user_ID=f.faculty_ID
        LEFT JOIN Login l ON l.user_ID=f.faculty_ID LEFT JOIN Office o ON o.office_ID=f.office_ID
        LEFT JOIN Room r ON r.room_ID=o.office_ID LEFT JOIN Building b ON b.Bldg_ID=r.Bldg_ID
        WHERE a.student_ID=? ORDER BY a.date_Of_Appnt,a.faculty_ID");
    $q->execute([$studentID]);$rows=$q->fetchAll();
    if(!$rows)return [];
    require_once __DIR__.'/faculty-advising.php';
    $department=student_profile_department($pdo,$studentID);
    $metadata=$department['type']==='Graduate'?student_profile_graduate_metadata($pdo,$studentID):null;
    $today=(new DateTimeImmutable('now',new DateTimeZone('America/New_York')))->format('Y-m-d');
    foreach($rows as &$row){
        $reasons=[];$checksPassed=false;
        if(trim((string)$row['first_Name'])===''||trim((string)$row['last_Name'])==='')$reasons[]='Advisor identity details require registrar review.';
        try{$check=FacultyAdvising::review($pdo,(int)$row['faculty_ID'],$studentID,$department['id']??0);
            $checksPassed=$check['eligible']&&$department['id']!==null;
            if(!$check['eligible'])$reasons[]=$check['reason'];
        }catch(Throwable $reviewError){$reasons[]='Advisor eligibility information is unavailable; contact the registrar for review.';}
        if($department['reason'])$reasons[]=$department['reason'];
        if(($metadata['reviewRequired']??false)&&empty($metadata['bindingReviewed'])&&(empty($metadata['prospective'])||!empty($metadata['prospectiveReviewRequired'])))$reasons[]='Graduate program association requires advisor review; recorded department checks do not approve a curriculum.';
        if($row['date_Of_Appnt']>$today)$reasons[]='The recorded assignment date is in the future and requires registrar review.';
        $row['advising_Checks_Passed']=$checksPassed;
        $row['review_Reasons']=array_values(array_unique(array_filter($reasons)));
        $row['review_Status']=$row['review_Reasons']?'review-required':'checks-passed';
    }unset($row);
    return $rows;
}

/** Same latest-final-attempt/grade rules as the undergraduate degree evaluator. */
function student_records_totals(array $attempts): array
{
    $metadataReview=(bool)array_filter($attempts,static fn($a)=>$a['metadataReview']??false);
    $versions=[];foreach($attempts as$a)$versions[$a['courseCode']][$a['catalogVersion']??'baseline']=true;$ambiguous=(bool)array_filter($versions,static fn($v)=>count($v)>1);
    $transcript=new \Northbridge\Academic\Transcript($attempts);$earned=0.0;$points=0.0;$gpaCredits=0.0;$creditReview=false;$gradeReview=false;
    foreach($transcript->latest() as $code=>$a){
        $passed=\Northbridge\Academic\Transcript::meets($a,null);
        if($passed===null){$creditReview=true;continue;}
        if($passed){$earned+=(float)$a['credits'];continue;}
        foreach($transcript->attempts as $old)if($old['courseCode']===$code&&$old['status']==='completed'&&\Northbridge\Academic\Transcript::meets($old,null)===true)$creditReview=true;
    }
    $local=new \Northbridge\Academic\Transcript(array_values(array_filter($attempts,static fn($a)=>$a['origin']==='local')));
    foreach($local->latest() as $a){
        $grade=\Northbridge\Academic\Transcript::grade($a);
        if(isset(\Northbridge\Academic\Transcript::POINTS[$grade??''])){$points+=\Northbridge\Academic\Transcript::POINTS[$grade]*$a['credits'];$gpaCredits+=$a['credits'];}
        elseif(!in_array($grade,['CR','NC','I','W','NR'],true))$gradeReview=true;
    }
    return ['earnedCredits'=>$earned,'gpa'=>$gpaCredits?$points/$gpaCredits:null,'gpaCredits'=>$gpaCredits,'creditReview'=>$creditReview||$ambiguous||$metadataReview,'gradeReview'=>$gradeReview||$ambiguous||$metadataReview];
}

/** Read history first and include only registrations absent from that history. */
function student_records_transcript(PDO $pdo,int $studentID): array
{
    grade_correction_assert_integrity($pdo,$studentID);
    $integrity=$pdo->prepare('SELECT 1 FROM Student_History h JOIN Course_Section cs USING(CRN) WHERE h.student_ID=? AND (h.course_ID<>cs.course_ID OR h.semester_ID<>cs.semester_ID) LIMIT 1');$integrity->execute([$studentID]);if($integrity->fetchColumn())throw new DomainException('Historical course identity requires registrar review.');
    $q=$pdo->prepare("SELECT h.CRN,h.course_ID,h.semester_ID,h.Grade,s.semester_Name,c.course_Name,c.course_Credits,c.course_Type,'history' record_Source
        FROM Student_History h JOIN Course c ON c.course_ID=h.course_ID JOIN Semester s ON s.semester_ID=h.semester_ID WHERE h.student_ID=?
        UNION ALL
        SELECT e.CRN,cs.course_ID,e.semester_ID,e.Grade,s.semester_Name,c.course_Name,c.course_Credits,c.course_Type,'enrollment' record_Source
        FROM Enrollment e JOIN Course_Section cs ON cs.CRN=e.CRN JOIN Course c ON c.course_ID=cs.course_ID JOIN Semester s ON s.semester_ID=e.semester_ID
        WHERE e.student_ID=? AND NOT EXISTS(SELECT 1 FROM Student_History h WHERE h.student_ID=e.student_ID AND h.CRN=e.CRN)");
    $q->execute([$studentID,$studentID]);$rows=$q->fetchAll();
    // Historical snapshots and live registrations retain their separately recorded credits.
    $history=[];$enrolled=[];
    foreach($rows as $index=>$row){if($row['record_Source']==='history')$history[$index]=$row;else $enrolled[$index]=$row;}
    $history=\Northbridge\Graduate\CreditRecording::attempts($pdo,$history,$studentID);
    $enrolled=\Northbridge\Graduate\CreditRecording::enrollments($pdo,$enrolled,$studentID);
    foreach($history+$enrolled as $index=>$row)$rows[$index]=$row;
    // Optional catalog enrichment must never erase the separately retrieved facts.
    $metadata=[];$rebuilt=null;
    try{$rebuilt=academic_portal_enabled($pdo);if($rebuilt){
        $ids=array_values(array_unique(array_column($rows,'course_ID')));
        if($ids){$q=$pdo->prepare('SELECT course_ID,version_Key,definition_JSON FROM NB_AcademicCourse WHERE course_ID IN ('.implode(',',array_fill(0,count($ids),'?')).')');$q->execute($ids);foreach($q->fetchAll()as$m)$metadata[$m['course_ID']]=$m;}
    }}catch(Throwable $optionalMetadataError){$metadata=[];}
    foreach($rows as &$row){
        $row['display_course_ID']=$row['course_ID'];$row['version_Key']=null;$row['catalogVersion']=null;$row['metadata_Review']=false;
        if($rebuilt!==false&&$row['course_Type']==='Undergraduate'){
            $row['metadata_Review']=true;$m=$metadata[$row['course_ID']]??null;
            try{$d=$m?json_decode($m['definition_JSON'],true,512,JSON_THROW_ON_ERROR):null;
                if(is_array($d)&&is_string($d['courseCode']??null)&&trim($d['courseCode'])!==''&&is_string($d['catalogVersion']??null)&&trim($d['catalogVersion'])!==''&&is_string($m['version_Key']??null)&&$m['version_Key']!==''){
                    $row['display_course_ID']=$d['courseCode'];$row['version_Key']=$m['version_Key'];$row['catalogVersion']=$d['catalogVersion'];$row['metadata_Review']=false;
                }
            }catch(Throwable $optionalDefinitionError){}
        }
    }unset($row);
    return student_records_project_transcript($rows,student_grade_releases($pdo,$studentID),grade_correction_states($pdo,$studentID));
}

/** Pure presentation/academic-mask projection; release evidence is validated by the caller's readers. */
function student_records_project_transcript(array $rows,array $releases,array $corrections): array
{
    foreach($rows as &$row){try{$row['termOrder']=academic_semester_order($row['semester_Name']);$row['termStatus']=academic_semester_status($row['semester_Name']);}catch(InvalidArgumentException $termError){$row['termOrder']=PHP_INT_MAX;$row['termStatus']='Requires review';$row['metadata_Review']=true;}$row['display_Grade']=$row['Grade'];$row['grade_Visibility']=isset($corrections[(int)$row['CRN']])?'corrected':'historical';
        if($row['termStatus']!=='Completed'){$release=$releases[(int)$row['CRN']]??null;$row['display_Grade']=$release['grade']??null;$row['grade_Visibility']=$release['state']??'pending';$row['Grade']=null;}
    }unset($row);
    usort($rows,static fn($a,$b)=>[$a['termOrder'],$a['display_course_ID'],$a['course_ID'],(int)$a['CRN']]<=>[$b['termOrder'],$b['display_course_ID'],$b['course_ID'],(int)$b['CRN']]);
    $terms=[];$attempts=[];$current=0.0;$planned=0.0;$history=0;
    foreach($rows as $index=>$row){
        $key=$row['semester_ID'];$terms[$key]??=['semester_ID'=>(int)$row['semester_ID'],'name'=>$row['semester_Name'],'status'=>$row['termStatus'],'rows'=>[]];$terms[$key]['rows'][]=$row;
        if($row['termStatus']==='In progress')$current+=(float)$row['course_Credits'];elseif($row['termStatus']==='Upcoming')$planned+=(float)$row['course_Credits'];elseif($row['termStatus']==='Completed') $history++;
        $attempts[]=['courseId'=>$row['course_ID'],'CRN'=>(int)$row['CRN'],'semesterId'=>(int)$row['semester_ID'],'recordSource'=>$row['record_Source'],'metadataReview'=>$row['metadata_Review'],'versionKey'=>$row['version_Key'],'catalogVersion'=>$row['catalogVersion'],'courseCode'=>$row['display_course_ID'],'status'=>$row['termStatus']==='Completed'?'completed':'in-progress','termOrder'=>$row['termOrder'],'attemptOrder'=>$index+1,'credits'=>(float)$row['course_Credits'],'grade'=>$row['Grade'],'origin'=>$row['Grade']==='TC'?'transfer':'local'];
    }
    return ['terms'=>array_values($terms),'attempts'=>$attempts,'historyCount'=>$history,'inProgressCredits'=>$current,'plannedCredits'=>$planned];
}

/** Keep transcript facts intact; associate only unambiguous, same-term lecture/lab rows. */
function student_records_course_groups(array $rows): array
{
    $pairs=require __DIR__.'/../config/transcript-course-pairs.php';$reverse=array_flip($pairs);$indices=[];$used=[];$groups=[];
    foreach($rows as$i=>$row)$indices[$row['display_course_ID']][]=$i;
    foreach($rows as$i=>$row){
        if(isset($used[$i]))continue;$code=$row['display_course_ID'];$lecture=isset($pairs[$code])?$code:($reverse[$code]??null);$groupRows=[$row];$paired=false;
        if($lecture!==null&&count($indices[$lecture]??[])===1&&count($indices[$pairs[$lecture]]??[])===1){
            $li=$indices[$lecture][0];$bi=$indices[$pairs[$lecture]][0];$l=$rows[$li];$b=$rows[$bi];
            if(isset($l['semester_ID'],$b['semester_ID'])&&(int)$l['semester_ID']===(int)$b['semester_ID']){$groupRows=[$l,$b];$used[$li]=$used[$bi]=true;$paired=true;}
        }
        $used[$i]=true;$groups[]=['paired'=>$paired,'lecture'=>$paired?$lecture:null,'title'=>$groupRows[0]['course_Name'],'credits'=>array_sum(array_map(static fn($r)=>(float)$r['course_Credits'],$groupRows)),'rows'=>$groupRows];
    }
    return $groups;
}
