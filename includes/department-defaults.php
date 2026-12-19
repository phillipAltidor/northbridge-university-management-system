<?php
declare(strict_types=1);

/** Read-only preview or locked allocation within the existing department transaction. */
function department_generated_details(PDO $pdo,string $name,bool $lock=false): array
{
    if ($lock && !$pdo->inTransaction()) throw new LogicException('Department allocation requires a transaction.');
    $name=trim($name);
    if (!mb_check_encoding($name,'UTF-8') || mb_strlen($name)>100 || preg_match('/[\x00-\x1f\x7f]/u',$name)) throw new DomainException('Enter a valid department name.');
    $policy=require __DIR__.'/../config/department-defaults.php';
    $domain=$policy['email_domain'];
    if (!is_string($domain) || !filter_var('department@'.$domain,FILTER_VALIDATE_EMAIL)) throw new DomainException('Department email configuration needs review.');
    $email='';
    if ($name!=='') {
        $ascii=iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$name);
        $slug=trim(preg_replace('/[^a-z0-9]+/','-',strtolower($ascii===false?'':$ascii)),'-') ?: 'department';
        $find=$pdo->prepare('SELECT Email FROM Department WHERE Email=? UNION ALL SELECT user_Email FROM Login WHERE user_Email=? LIMIT 1');
        for ($i=1;$i<=9999;$i++) {
            $suffix=$i===1?'':('-'.$i);$local=rtrim(substr($slug,0,64-strlen($suffix)),'-').$suffix;$candidate=$local.'@'.$domain;
            if (strlen($candidate)>254 || !filter_var($candidate,FILTER_VALIDATE_EMAIL)) throw new DomainException('Department email configuration needs review.');
            $find->execute([$candidate,$candidate]);
            if (!$find->fetchColumn()) { $email=$candidate;break; }
        }
        if ($email==='') throw new DomainException('No unique department email is available.');
    }
    $used=[];
    foreach ($pdo->query('SELECT Phone_No FROM Department')->fetchAll(PDO::FETCH_COLUMN) as $number) {
        $digits=preg_replace('/[^0-9]/','',$number);if(strlen($digits)===11&&str_starts_with($digits,'1'))$digits=substr($digits,1);$used[$digits]=true;
    }
    $phone=null;
    for ($i=$policy['phone_first'];$i<=$policy['phone_last'];$i++) {
        $candidate=$policy['phone_prefix'].str_pad((string)$i,4,'0',STR_PAD_LEFT);
        if (!isset($used[preg_replace('/[^0-9]/','',$candidate)])) {$phone=$candidate;break;}
    }
    if ($phone===null) throw new DomainException('The fictional department phone pool is exhausted.');
    $reserved=$policy['reserved_offices'];
    $marks=implode(',',array_fill(0,count($reserved),'?'));
    $sql="SELECT o.office_ID,r.room_Number,b.Bldg_Name FROM Office o JOIN Room r ON r.room_ID=o.office_ID JOIN Building b ON b.Bldg_ID=r.Bldg_ID WHERE r.room_Type='Office' AND o.No_Of_Desks>0";
    if ($reserved) $sql.=" AND o.office_ID NOT IN ($marks)";
    $sql.=" AND NOT EXISTS(SELECT 1 FROM Faculty f WHERE f.office_ID=o.office_ID) AND NOT EXISTS(SELECT 1 FROM Department d WHERE d.office_ID=o.office_ID) AND NOT EXISTS(SELECT 1 FROM Course_Section c WHERE c.room_ID=o.office_ID) AND NOT EXISTS(SELECT 1 FROM Lecture l WHERE l.lecture_ID=o.office_ID) AND NOT EXISTS(SELECT 1 FROM Lab l WHERE l.lab_ID=o.office_ID) ORDER BY o.office_ID";
    $q=$pdo->prepare($sql.($lock?' FOR UPDATE':''));$q->execute($reserved);$offices=$q->fetchAll(PDO::FETCH_ASSOC);$office=null;
    foreach ($offices as $candidate) {
        $busy=false;
        if ($lock) foreach (['SELECT faculty_ID FROM Faculty WHERE office_ID=?','SELECT dept_ID FROM Department WHERE office_ID=?','SELECT CRN FROM Course_Section WHERE room_ID=?','SELECT lecture_ID FROM Lecture WHERE lecture_ID=?','SELECT lab_ID FROM Lab WHERE lab_ID=?'] as $check) {
            $test=$pdo->prepare($check.' FOR UPDATE');$test->execute([$candidate['office_ID']]);if ($test->fetchColumn()) {$busy=true;break;}
        }
        if (!$busy) {$office=$candidate;break;}
    }
    if (!$office) throw new DomainException('No unoccupied department office is available.');
    return ['Email'=>$email,'Phone_No'=>$phone,'office_ID'=>$office['office_ID'],'office_label'=>$office['Bldg_Name'].' — Room '.$office['room_Number'].' ('.$office['office_ID'].')'];
}
