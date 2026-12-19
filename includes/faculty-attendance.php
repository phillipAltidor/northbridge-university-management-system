<?php
declare(strict_types=1);
require_once __DIR__.'/section-status.php';
require_once __DIR__.'/academic-timeline.php';
require_once __DIR__.'/faculty-attendance-simulation-history.php';

final class FacultyAttendanceDenied extends DomainException {}
function faculty_attendance_cancelled(int $crn,string $date):bool{$policy=require __DIR__.'/../config/attendance-review.php';return in_array($date,$policy['cancelledDates'][(string)$crn]??[],true);}

/** Optional provenance; older databases retain the accepted factual reader. */
function faculty_attendance_simulated_sql(PDO $pdo,string $alias):string
{
    $q=$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='NB_AttendanceSimulation'");
    return (int)$q->fetchColumn()===1?"EXISTS(SELECT 1 FROM NB_AttendanceSimulation sim WHERE sim.student_ID={$alias}.student_ID AND sim.CRN={$alias}.CRN AND sim.attendance_Date={$alias}.attendance_Date)":"0";
}

final class FacultyAttendanceWindow
{
    /** Each interval stands alone. Overlaps/duplicates are review-required, never merged. */
    public static function evaluate(array $rows, string $term, DateTimeImmutable $now, array $policy): array
    {
        $deny=static fn($reason)=>['allowed'=>false,'reason'=>$reason];
        $zone=new DateTimeZone($policy['timezone']);$now=$now->setTimezone($zone);
        if(!$rows)return $deny('This section has no verified meeting dates. Attendance requires schedule review.');
        $days=['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
        foreach($rows as$r){
            if(!in_array($r['day_Of_Week']??null,$days,true))return $deny('This section has ambiguous meeting information. Contact the registrar.');
            foreach(['start_Date','end_Date']as$key){$v=$r[$key]??null;$d=is_string($v)?DateTimeImmutable::createFromFormat('!Y-m-d',$v,$zone):false;
                if(!$d||$d->format('Y-m-d')!==$v)return $deny('This section has invalid or missing meeting dates. Attendance requires schedule review.');}
            if($r['start_Date']>$r['end_Date'])return $deny('This section has contradictory meeting dates. Contact the registrar.');
            foreach(['start_Time','end_Time']as$key)if(!is_string($r[$key]??null)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/D',$r[$key]))return $deny('This section has unverified meeting times. Contact the registrar.');
            if($r['start_Time']>=$r['end_Time'])return $deny('This section has contradictory meeting times. Contact the registrar.');
            $d=new DateTimeImmutable($r['start_Date'],$zone);$offset=(array_search($r['day_Of_Week'],$days,true)+1-(int)$d->format('N')+7)%7;
            if($d->modify('+'.$offset.' days')->format('Y-m-d')>$r['end_Date'])return $deny('This section has contradictory meeting dates. Contact the registrar.');
        }
        for($i=0;$i<count($rows);$i++)for($j=$i+1;$j<count($rows);$j++){
            $a=$rows[$i];$b=$rows[$j];
            if($a['day_Of_Week']!==$b['day_Of_Week']||$a['start_Time']>=$b['end_Time']||$b['start_Time']>=$a['end_Time'])continue;
            $lo=max($a['start_Date'],$b['start_Date']);$hi=min($a['end_Date'],$b['end_Date']);
            if($lo>$hi)continue;$d=new DateTimeImmutable($lo,$zone);$offset=(array_search($a['day_Of_Week'],$days,true)+1-(int)$d->format('N')+7)%7;
            if($d->modify('+'.$offset.' days')->format('Y-m-d')<=$hi)return $deny('This section has overlapping or duplicate meeting intervals. Attendance requires schedule review.');
        }
        // #47 requires the current section meeting, not an imported university calendar.
        // Retain $term in the shared evaluator signature for existing callers.
        $today=$now->format('Y-m-d');
        foreach($rows as$r)if($r['day_Of_Week']===$now->format('l')&&$today>=$r['start_Date']&&$today<=$r['end_Date']){
            $start=new DateTimeImmutable($today.' '.$r['start_Time'],$zone);$end=new DateTimeImmutable($today.' '.$r['end_Time'],$zone);
            if($now>=$start&&$now<$end)return ['allowed'=>true,'reason'=>'Attendance is open for this scheduled meeting.'];
        }
        return $deny('Attendance can only be recorded during this section’s scheduled meeting day and period.');
    }
}

final class FacultyAttendanceHistory
{
    /** Attendance stores a date, not a marking time or a meeting-interval ID. */
    public static function alignment(array $record,array $section,array $meetings,string $term,DateTimeImmutable $now,array $policy):array
    {
        $zone=new DateTimeZone($policy['timezone']);$date=$record['attendance_Date']??null;
        $day=is_string($date)&&preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)?DateTimeImmutable::createFromFormat('!Y-m-d',$date,$zone):false;
        $review=static fn(string $reason,array $periods=[]):array=>['matches'=>false,'reason'=>$reason,'periods'=>$periods];
        if(!$day||$day->format('Y-m-d')!==$date)return $review('Invalid recorded attendance date.');
        if((string)($record['course_ID']??'')!==(string)$section['course_ID'])return $review('Recorded course does not match this section.');
        if(!in_array($record['Present_Absent']??null,['Present','Absent'],true))return $review('Recorded attendance value requires review.');
        if(!$meetings)return $review('Verified meeting dates and times are unavailable.');
        $periods=[];
        foreach($meetings as$meeting){
            if(($meeting['day_Of_Week']??null)!==$day->format('l')||$date<($meeting['start_Date']??'')||$date>($meeting['end_Date']??''))continue;
            // The same interval validator used for entry checks every meeting row,
            // including malformed dates, overlaps and duplicate intervals.
            $time=$meeting['start_Time']??'';
            if(!is_string($time)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/D',$time))return $review('Verified meeting times are unavailable.');
            $start=new DateTimeImmutable($date.' '.$time,$zone);
            $window=FacultyAttendanceWindow::evaluate($meetings,$term,$start,$policy);
            if(!$window['allowed'])return $review($window['reason']);
            $end=new DateTimeImmutable($date.' '.$meeting['end_Time'],$zone);
            $periods[]=$start->format('g:i A').'–'.$end->format('g:i A');
        }
        if(!$periods)return $review('Date falls outside the scheduled meeting dates or weekdays.');
        if($date>$now->setTimezone($zone)->format('Y-m-d'))return $review('Recorded attendance is future-dated.',$periods);
        if(faculty_attendance_cancelled((int)$section['CRN'],$date))return $review('This meeting date is cancelled.',$periods);
        return ['matches'=>true,'reason'=>count($periods)>1?'Date matches; individual meeting period was not recorded.':'Date matches the course schedule.','periods'=>$periods];
    }
}

final class FacultyAttendance
{
    private array $policy;
    /** The injectable clock is an internal test seam; the HTTP controller never accepts one. */
    public function __construct(private PDO $pdo,private int $facultyID,private ?Closure $clock=null)
    {
        $this->policy=require __DIR__.'/../config/faculty-attendance.php';
    }
    public function now(): DateTimeImmutable
    {
        return ($this->clock?($this->clock)():academic_today())->setTimezone(new DateTimeZone($this->policy['timezone']));
    }
    /** Mark meeting availability for the instructor's section picker using its save policy. */
    public function meetingNow(int $semesterID,string $term,array $crns): array
    {
        if(!$crns)return [];
        $query=$this->pdo->prepare('SELECT m.* FROM NB_AcademicMeeting m
            JOIN Course_Section s ON s.CRN=m.CRN
            WHERE s.faculty_ID=? AND s.semester_ID=?');
        $query->execute([$this->facultyID,$semesterID]);
        $meetings=[];
        foreach($query as $meeting)$meetings[(int)$meeting['CRN']][]=$meeting;
        $now=$this->now();
        $active=[];
        foreach($crns as $crn){
            if(!faculty_attendance_cancelled((int)$crn,$now->format('Y-m-d'))
                && FacultyAttendanceWindow::evaluate($meetings[(int)$crn]??[],$term,$now,$this->policy)['allowed']){
                $active[]=(int)$crn;
            }
        }
        return $active;
    }
    public function view(int $crn,int $semesterID,bool $lock=false): array
    {
        $q=$this->pdo->prepare('SELECT CRN,course_ID,faculty_ID,semester_ID,time_Slot_ID,room_ID FROM Course_Section WHERE CRN=? AND semester_ID=? AND faculty_ID=?'.($lock?' FOR UPDATE':''));
        $q->execute([$crn,$semesterID,$this->facultyID]);$section=$q->fetch();if($section&&section_cancelled($this->pdo,$crn))throw new FacultyAttendanceDenied('This section is inactive and cannot accept attendance or grades.');
        $q=$this->pdo->prepare("SELECT 1 FROM Faculty f JOIN User u ON u.user_ID=f.faculty_ID JOIN Login l ON l.user_ID=f.faculty_ID WHERE f.faculty_ID=? AND u.user_Type='Faculty' AND l.user_Type='Faculty'");$q->execute([$this->facultyID]);
        if(!$section||!$q->fetchColumn())throw new FacultyAttendanceDenied('The selected section is not assigned to your Faculty account.');
        $q=$this->pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=?');$q->execute([$semesterID]);$term=$q->fetchColumn();
        $q=$this->pdo->prepare('SELECT ordinal,day_Of_Week,start_Time,end_Time,start_Date,end_Date FROM NB_AcademicMeeting WHERE CRN=? ORDER BY ordinal'.($lock?' FOR SHARE':''));$q->execute([$crn]);$meetings=$q->fetchAll();
        $now=$this->now();$date=$now->format('Y-m-d');$window=FacultyAttendanceWindow::evaluate($meetings,$term,$now,$this->policy);if(faculty_attendance_cancelled($crn,$date))$window=['allowed'=>false,'reason'=>'This meeting is cancelled. Attendance cannot be recorded.'];
        // Never include history-only students in an attendance roster.
        $simulated=faculty_attendance_simulated_sql($this->pdo,'a');
        $q=$this->pdo->prepare("SELECT {$simulated} simulated,e.student_ID,u.first_Name,u.middle_Name,u.last_Name,a.Present_Absent,a.course_ID recorded_course, (SELECT COUNT(*) FROM NB_AttendanceReview ar WHERE ar.student_ID=e.student_ID AND ar.CRN=e.CRN AND ar.attendance_Date=?) review_Pending
            FROM Enrollment e JOIN Student s ON s.student_ID=e.student_ID JOIN User u ON u.user_ID=s.student_ID
            LEFT JOIN Attendance a ON a.student_ID=e.student_ID AND a.CRN=e.CRN AND a.attendance_Date=?
            WHERE e.CRN=? AND e.semester_ID=? AND u.user_Type='Student' ORDER BY e.student_ID".($lock?' FOR SHARE':''));
        $q->execute([$date,$date,$crn,$semesterID]);$roster=$q->fetchAll();
        foreach($roster as$r)if($r['recorded_course']!==null&&$r['recorded_course']!==$section['course_ID'])$window=['allowed'=>false,'reason'=>'Attendance records for this section need registrar review.'];
        $version=hash('sha256',json_encode([$section,$meetings,$date,$roster],JSON_THROW_ON_ERROR));
        return compact('section','term','date','window','roster','version','meetings');
    }
    /** Read recorded facts for this exact owned CRN, including former enrollees. */
    public function history(int $crn,int $semesterID,?string $date=null,int $page=1):array
    {
        $view=$this->view($crn,$semesterID); // Authorize before reading any history.
        if($date!==null){
            $parsed=preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)?DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone($this->policy['timezone'])):false;
            if(!$parsed||$parsed->format('Y-m-d')!==$date)throw new FacultyAttendanceDenied('Select a valid attendance history date.');
        }
        $q=$this->pdo->prepare('SELECT DISTINCT attendance_Date FROM Attendance WHERE CRN=? ORDER BY attendance_Date DESC');$q->execute([$crn]);$dates=$q->fetchAll(PDO::FETCH_COLUMN);
        $archive=FacultyAttendanceSimulationHistory::records($this->pdo,$view,$date);
        $archiveDates=$archive===null?[]:array_values(array_diff($archive['dates'],$dates));
        if ($archiveDates) return $this->combinedHistory($view,$archive,$dates,$archiveDates,$date,$page);
        $where='a.CRN=?';$params=[$crn];if($date!==null){$where.=' AND a.attendance_Date=?';$params[]=$date;}
        $q=$this->pdo->prepare('SELECT COUNT(*) FROM Attendance a WHERE '.$where);$q->execute($params);$total=(int)$q->fetchColumn();
        $perPage=50;$pages=max(1,(int)ceil($total/$perPage));$page=max(1,min($pages,$page));$offset=($page-1)*$perPage;
        $simulated=faculty_attendance_simulated_sql($this->pdo,'a');
        $q=$this->pdo->prepare('SELECT '.$simulated.' simulated,a.student_ID,a.course_ID,a.attendance_Date,a.Present_Absent,u.first_Name,u.middle_Name,u.last_Name FROM Attendance a LEFT JOIN User u ON u.user_ID=a.student_ID WHERE '.$where.' ORDER BY a.attendance_Date DESC,a.student_ID LIMIT '.$perPage.' OFFSET '.$offset);$q->execute($params);$rows=$q->fetchAll();
        $now=$this->now();foreach($rows as&$row)$row['alignment']=FacultyAttendanceHistory::alignment($row,$view['section'],$view['meetings'],$view['term'],$now,$this->policy);unset($row);
        return compact('rows','dates','total','page','pages','perPage','date');
    }
    /** Prefer recorded attendance for any date with live marks. */
    private function combinedHistory(array $view,array $archive,array $recordedDates,array $archiveDates,?string $date,int $page): array
    {
        $rows=array_values(array_filter($archive['rows'],static fn($row)=>in_array($row['attendance_Date'],$archiveDates,true)));
        if ($recordedDates && ($date===null||in_array($date,$recordedDates,true))) {
            $sql=faculty_attendance_simulated_sql($this->pdo,'a');
            $query=$this->pdo->prepare("SELECT $sql simulated,a.student_ID,a.course_ID,a.attendance_Date,a.Present_Absent,
                u.first_Name,u.middle_Name,u.last_Name FROM Attendance a LEFT JOIN User u ON u.user_ID=a.student_ID
                WHERE a.CRN=?".($date===null?'':' AND a.attendance_Date=?'));
            $query->execute($date===null?[$view['section']['CRN']]:[$view['section']['CRN'],$date]);
            $now=$this->now();
            foreach ($query as $row) {
                $row['alignment']=FacultyAttendanceHistory::alignment($row,$view['section'],$view['meetings'],$view['term'],$now,$this->policy);
                $rows[]=$row;
            }
            usort($rows,static fn($a,$b)=>strcmp($b['attendance_Date'],$a['attendance_Date'])?:((int)$a['student_ID']<=>(int)$b['student_ID']));
        }
        $dates=array_merge($archiveDates,$recordedDates);
        rsort($dates,SORT_STRING);
        $total=count($rows);
        $perPage=50;
        $pages=max(1,(int)ceil($total/$perPage));
        $page=max(1,min($pages,$page));
        $rows=array_slice($rows,($page-1)*$perPage,$perPage);
        return compact('rows','dates','total','page','pages','perPage','date','recordedDates','archiveDates')
            +['simulatedSnapshot'=>$recordedDates===[],'archiveCorrectionsAvailable'=>$archive['canCorrect']];
    }
    public function save(int $crn,int $semesterID,string $date,string $version,array $marks): void
    {
        if($this->pdo->inTransaction())throw new LogicException('Attendance requires its own transaction.');
        $clean=[];foreach($marks as$id=>$status){
            if($status==='')continue;
            if(!ctype_digit((string)$id)||strlen((string)$id)>10||(int)$id<1||(int)$id>2147483647||!is_string($status)||!in_array($status,['Present','Absent'],true))throw new FacultyAttendanceDenied('Select only Present or Absent for enrolled students.');
            $clean[(int)$id]=$status;
        }
        if(!$clean)throw new FacultyAttendanceDenied('Select attendance for at least one student.');ksort($clean,SORT_NUMERIC);
        $before=$this->view($crn,$semesterID);$members=array_column($before['roster'],'student_ID');
        if(array_diff(array_keys($clean),$members))throw new FacultyAttendanceDenied('Attendance can only be recorded for students currently enrolled in this section.');
        try{
            $this->pdo->beginTransaction();
            // Match registration's Student -> Section order; lock marked students in numeric order.
            foreach($clean as$id=>$status){$q=$this->pdo->prepare('SELECT student_ID FROM Student WHERE student_ID=? FOR UPDATE');$q->execute([$id]);if(!$q->fetchColumn())throw new FacultyAttendanceDenied('The enrollment roster changed. Reload before saving.');}
            $fresh=$this->view($crn,$semesterID,true);
            if($date!==$fresh['date'])throw new FacultyAttendanceDenied('Attendance is limited to today’s date. Backdating and future dates are disabled.');
            if(!$fresh['window']['allowed'])throw new FacultyAttendanceDenied($fresh['window']['reason']);
            if(!hash_equals($fresh['version'],$version))throw new FacultyAttendanceDenied('The roster, schedule or attendance changed. Reload before saving.');
            $members=[];foreach($fresh['roster']as$r)$members[(int)$r['student_ID']]=$r;
            foreach($clean as$id=>$status){
                if(!isset($members[$id]))throw new FacultyAttendanceDenied('The enrollment roster changed. Reload before saving.');
                if($members[$id]['Present_Absent']!==null)throw new FacultyAttendanceDenied('Attendance has already been recorded. Use Attendance History to change an existing mark.');
            }
            $insert=$this->pdo->prepare('INSERT INTO Attendance(student_ID,CRN,course_ID,attendance_Date,Present_Absent) VALUES(?,?,?,?,?)');
            foreach($clean as$id=>$status)$insert->execute([$id,$crn,$fresh['section']['course_ID'],$fresh['date'],$status]);
            $now=$this->now();$final=FacultyAttendanceWindow::evaluate($fresh['meetings'],$fresh['term'],$now,$this->policy);
            if($now->format('Y-m-d')!==$fresh['date']||!$final['allowed']||faculty_attendance_cancelled($crn,$fresh['date']))throw new FacultyAttendanceDenied('The meeting interval ended before attendance could be saved. Reload the page.');
            $this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
