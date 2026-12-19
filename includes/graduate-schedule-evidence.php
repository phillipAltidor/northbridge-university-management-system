<?php
declare(strict_types=1);
require_once __DIR__.'/section-management.php';

/** Read-only schedule evidence projection; never creates section or offering authority. */
function graduate_schedule_meetings_verified(array $section, ?array $source, array $meetings, ?array $calendar): bool
{
    try {
        if (!$source || !$calendar || !$meetings) return false;
        SectionManagement::validateMeetings($meetings);
        $j=json_decode($source['source_JSON'],true,512,JSON_THROW_ON_ERROR);
        if (!is_array($j) || !in_array($j['sourceRelationship']??null,['same-course-offering','northbridge-only-in-person-pattern'],true)
            || !is_array($j['meetings']??null) || !array_is_list($j['meetings'])) return false;
        if (!preg_match('/^(Fall|Spring) (20[0-9]{2})$/D',(string)$section['semester_Name'],$m)) return false;
        $code=$m[2].($m[1]==='Fall'?'09':'02');
        if ((string)$source['source_Term']!==$code || (string)($j['term']??'')!==$code || (!is_int($j['termId']??null)&&(!is_string($j['termId']??null)||!ctype_digit($j['termId'])))
            || (int)$j['termId']!==(int)$section['semester_ID'] || ($j['courseKey']??null)!==$section['course_ID']) return false;
        if (($j['sourceRelationship']??null)==='northbridge-only-in-person-pattern' && $source['official_CRN']!==null) return false;
        foreach ($j['meetings'] as $entry) foreach (['monday','tuesday','wednesday','thursday','friday','saturday','sunday'] as $day)
            if (!is_array($entry)||!array_key_exists($day,$entry)||(!is_bool($entry[$day])&&$entry[$day]!==null)) return false;
        $normalize=static function(array $rows):array {
            $out=[];foreach($rows as $row)$out[]=implode('|',array_map(static fn($key)=>(string)($row[$key]??''),['day_Of_Week','start_Time','end_Time','start_Date','end_Date']));
            sort($out,SORT_STRING);return $out;
        };
        $expected=SectionManagement::sourceMeetings($j);
        if (!$expected || $normalize($expected)!==$normalize($meetings)) return false;
        foreach ($meetings as $row) if ($row['start_Date']<$calendar['start'] || $row['end_Date']>$calendar['end']) return false;
        return true;
    } catch (Throwable $e) { return false; }
}

/** Retain recorded facts, but mark unreviewed graduate patterns unsuitable for dated calendars. */
function graduate_schedule_review_rows(PDO $pdo, array $rows): array
{
    if (!$rows) return [];
    $ids=array_values(array_unique(array_column($rows,'CRN')));
    $marks=implode(',',array_fill(0,count($ids),'?'));
    $q=$pdo->prepare("SELECT s.CRN,s.course_ID,s.semester_ID,t.semester_Name
        FROM Course_Section s JOIN Course c ON c.course_ID=s.course_ID JOIN Semester t ON t.semester_ID=s.semester_ID WHERE c.course_Type='Graduate' AND s.CRN IN($marks)");
    $q->execute($ids);$sections=[];foreach($q as $s)$sections[(string)$s['CRN']]=$s;
    if (!$sections) return $rows;
    $sources=[];$meetings=[];
    try {
        $q=$pdo->prepare("SELECT * FROM NB_AcademicSection WHERE CRN IN($marks)");$q->execute($ids);foreach($q as $s)$sources[(string)$s['CRN']]=$s;
        $q=$pdo->prepare("SELECT * FROM NB_AcademicMeeting WHERE CRN IN($marks) ORDER BY CRN,ordinal");$q->execute($ids);foreach($q as $m)$meetings[(string)$m['CRN']][]=$m;
    } catch (PDOException $missingEvidence) { $sources=[];$meetings=[]; }
    $policy=require __DIR__.'/../config/registration-windows.php';$status=[];
    foreach($sections as $id=>$s)$status[$id]=graduate_schedule_meetings_verified($s,$sources[$id]??null,$meetings[$id]??[],$policy['terms'][$s['semester_Name']]['parts']['full']??null);
    foreach($rows as &$row) if (array_key_exists((string)$row['CRN'],$status)) {
        $verified=$status[(string)$row['CRN']];$row['meeting_Review']=!$verified;
        $row['meeting_ReviewReason']=$verified?null:'Meeting dates require review; recorded days and periods are not a verified dated offering.';
    }
    unset($row);return $rows;
}
