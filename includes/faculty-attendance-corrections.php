<?php
declare(strict_types=1);
require_once __DIR__.'/faculty-attendance.php';
require_once __DIR__.'/account/Access.php';

/** Corrections change existing marks only; first-entry meeting windows stay unchanged. */
final class FacultyAttendanceCorrections
{
    private FacultyAttendance $attendance;
    private array $policy;
    public function __construct(private PDO $pdo, private int $facultyID, ?Closure $clock=null)
    {
        $this->attendance=new FacultyAttendance($pdo,$facultyID,$clock);
        $this->policy=require __DIR__.'/../config/faculty-attendance.php';
    }
    public function review(int $crn,int $semesterID,string $date,bool $lock=false):array
    {
        if($lock&&!$this->pdo->inTransaction())throw new LogicException('Attendance correction lock needs a transaction.');
        if(!\Northbridge\Account\Access::permitted($this->pdo,$this->facultyID,$lock))throw new FacultyAttendanceDenied('Your account cannot change attendance. Sign in again or contact an administrator.');
        $v=$this->attendance->view($crn,$semesterID,$lock);
        $day=DateTimeImmutable::createFromFormat('!Y-m-d',$date,$this->attendance->now()->getTimezone());
        if(!$day||$day->format('Y-m-d')!==$date)throw new FacultyAttendanceDenied('Select a valid recorded class date.');
        $recorded=$this->pdo->prepare('SELECT 1 FROM Attendance WHERE CRN=? AND attendance_Date=? LIMIT 1'.($lock?' FOR UPDATE':''));
        $recorded->execute([$crn,$date]);
        $recordedDate=(bool)$recorded->fetchColumn();
        if ($recordedDate) {
            if (!$this->officialAvailable()) throw new FacultyAttendanceDenied('Corrections are unavailable for recorded attendance. Contact an administrator.');
            $rows=$this->recorded($crn,$date,$lock);
        } else {
            $history=FacultyAttendanceSimulationHistory::records($this->pdo,$v,$date);
            $rows=$history['rows']??[];
            if ($rows&&!$history['canCorrect']) throw new FacultyAttendanceDenied('Corrections are unavailable for this date. Contact an administrator.');
        }
        if(!$rows)throw new FacultyAttendanceDenied('No recorded attendance is available to change for this date.');
        foreach($rows as$r){$alignment=FacultyAttendanceHistory::alignment($r,$v['section'],$v['meetings'],$v['term'],$this->attendance->now(),$this->policy);
            if(!$alignment['matches'])throw new FacultyAttendanceDenied('This recorded date requires schedule review before attendance can be changed.');}
        if($date===$this->attendance->now()->format('Y-m-d')){
            $ended=false;$now=$this->attendance->now();
            foreach($v['meetings']as$m)if($m['day_Of_Week']===$day->format('l')&&$date>=$m['start_Date']&&$date<=$m['end_Date']&&$now>=new DateTimeImmutable($date.' '.$m['end_Time'],$now->getTimezone()))$ended=true;
            if(!$v['window']['allowed']&&!$ended)throw new FacultyAttendanceDenied('This class has not started. Attendance cannot be changed yet.');
        }
        $version=hash('sha256',json_encode([$v['section'],$v['meetings'],$date,$rows],JSON_THROW_ON_ERROR));
        return ['date'=>$date,'rows'=>$rows,'version'=>$version,'section'=>$v['section'],'archived'=>!$recordedDate];
    }
    public function officialAvailable(): bool
    {
        return (bool)$this->pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='NB_AttendanceCorrection'")->fetchColumn();
    }

    private function recorded(int $crn,string $date,bool $lock): array
    {
        $simulated=faculty_attendance_simulated_sql($this->pdo,'a');
        $query=$this->pdo->prepare("SELECT a.student_ID,a.CRN,a.attendance_Date,a.course_ID,a.Present_Absent,u.first_Name,u.middle_Name,u.last_Name,{$simulated} simulated,
            (SELECT c.correction_ID FROM NB_AttendanceCorrection c WHERE c.student_ID=a.student_ID AND c.CRN=a.CRN AND c.attendance_Date=a.attendance_Date ORDER BY c.corrected_At_UTC DESC,c.correction_ID DESC LIMIT 1) last_Correction
            FROM Attendance a JOIN User u ON u.user_ID=a.student_ID WHERE a.CRN=? AND a.attendance_Date=? ORDER BY a.student_ID".($lock?' FOR UPDATE':''));
        $query->execute([$crn,$date]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    /** The caller holds the confirmed section and account locks. */
    private function saveArchived(array $rows,int $crn,int $semesterID,string $date,array $marks,string $reason,string $version,string $operationID): int
    {
        $ledger=FacultyAttendanceSimulationHistory::correctionStore($this->pdo,true);
        if ($ledger===null) throw new FacultyAttendanceDenied('Corrections are unavailable for this date. Contact an administrator.');
        $ledger->exec('BEGIN IMMEDIATE');
        try {
            $query=$ledger->prepare('SELECT 1 FROM corrections WHERE operation=? LIMIT 1');
            $query->execute([$operationID]);
            if ($query->fetchColumn()) throw new FacultyAttendanceDenied('This attendance change has already been processed. Reload the history.');
            $receipt=$ledger->prepare('INSERT INTO corrections(operation,faculty,student,crn,day,course,semester,previous,corrected,reason,state_digest,corrected_at_utc) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
            $now=(new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
            $n=0;
            foreach ($marks as $id=>$mark) {
                $previous=$rows[$id]['Present_Absent'];
                if ($mark===$previous) continue;
                $receipt->execute([$operationID,$this->facultyID,$id,$crn,$date,$rows[$id]['course_ID'],$semesterID,$previous,$mark,$reason,$version,$now]);
                $n++;
            }
            if (!$n) throw new FacultyAttendanceDenied('Choose at least one different attendance mark.');
            $ledger->exec('COMMIT');
            return $n;
        } catch (Throwable $e) {
            $ledger->exec('ROLLBACK');
            throw $e;
        }
    }

    public function save(int $crn,int $semesterID,string $date,string $version,array $marks,string $reason,bool $confirmed,string $operationID):int
    {
        if($this->pdo->inTransaction())throw new LogicException('Attendance correction owns its transaction.');
        if(!$confirmed)throw new FacultyAttendanceDenied('Confirm the selected date and attendance changes.');
        $reason=trim($reason);
        if(mb_strlen($reason)<3||mb_strlen($reason)>500)throw new FacultyAttendanceDenied('Enter a reason between 3 and 500 characters.');
        if(!preg_match('/^[a-f0-9]{64}$/D',$version)||!preg_match('/^[a-f0-9]{48}$/D',$operationID))throw new FacultyAttendanceDenied('This attendance form has expired. Reload before changing attendance.');
        $clean=[];
        foreach($marks as$id=>$mark){if(!ctype_digit((string)$id)||strlen((string)$id)>10||(int)$id<1||(int)$id>2147483647||!is_string($mark)||!in_array($mark,['Present','Absent'],true))throw new FacultyAttendanceDenied('Choose Present or Absent for the recorded students.');$clean[(int)$id]=$mark;}
        if(!$clean||count($clean)>1000)throw new FacultyAttendanceDenied('Select recorded attendance to change.');
        try{
            $this->pdo->beginTransaction();
            $v=$this->review($crn,$semesterID,$date,true);
            if(!hash_equals($v['version'],$version))throw new FacultyAttendanceDenied('Attendance or the section changed. Reload and review the current marks.');
            $recorded=array_column($v['rows'],null,'student_ID');
            foreach($clean as$id=>$mark)if(!isset($recorded[$id]))throw new FacultyAttendanceDenied('Only existing attendance for this exact section and date can be changed.');
            if ($v['archived']) {
                $n=$this->saveArchived($recorded,$crn,$semesterID,$date,$clean,$reason,$version,$operationID);
                $this->pdo->rollBack(); // The MySQL transaction only held locks for the archive update.
                return $n;
            }
            $q=$this->pdo->prepare('SELECT 1 FROM NB_AttendanceCorrection WHERE operation_ID=? LIMIT 1');$q->execute([$operationID]);
            if($q->fetchColumn())throw new FacultyAttendanceDenied('This attendance change has already been processed. Reload the history.');
            $target=$this->pdo->query('SELECT DATABASE() db,@@server_uuid uuid')->fetch(PDO::FETCH_ASSOC);
            $update=$this->pdo->prepare('UPDATE Attendance SET Present_Absent=? WHERE student_ID=? AND CRN=? AND attendance_Date=? AND course_ID=? AND Present_Absent=?');
            $receipt=$this->pdo->prepare('INSERT INTO NB_AttendanceCorrection(correction_ID,operation_ID,faculty_ID,student_ID,CRN,attendance_Date,course_ID,semester_ID,previous_Mark,corrected_Mark,reason,state_SHA256,target_Database,target_UUID,corrected_At_UTC) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $n=0;$at=(new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
            foreach($clean as$id=>$mark){$r=$recorded[$id];if($mark===$r['Present_Absent'])continue;
                $update->execute([$mark,$id,$crn,$date,$r['course_ID'],$r['Present_Absent']]);
                if($update->rowCount()!==1)throw new FacultyAttendanceDenied('Attendance changed. Reload before trying again.');
                $receipt->execute([bin2hex(random_bytes(16)),$operationID,$this->facultyID,$id,$crn,$date,$r['course_ID'],$semesterID,$r['Present_Absent'],$mark,$reason,$version,$target['db'],$target['uuid'],$at]);$n++;}
            if(!$n)throw new FacultyAttendanceDenied('Choose at least one different attendance mark.');
            // The old simulation ledger stays immutable, including its original mark.
            $this->pdo->commit();return $n;
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
