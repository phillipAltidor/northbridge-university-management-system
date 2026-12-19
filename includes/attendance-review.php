<?php
declare(strict_types=1);require_once __DIR__.'/faculty-attendance.php';
final class AttendanceReview
{
 public static function cutoff(array $meetings,string $term,DateTimeImmutable $now,array $calendar,array $review):?DateTimeImmutable
 {
  $zone=new DateTimeZone($calendar['timezone']);$now=$now->setTimezone($zone);$date=$now->format('Y-m-d');$latest=null;
  // Reuse the exact reviewed calendar/interval validator. No merged periods or guessed dates.
  foreach($meetings as$m){if(($m['day_Of_Week']??null)!==$now->format('l')||$date<($m['start_Date']??'9999')||$date>($m['end_Date']??'0000'))continue;
   try{$start=new DateTimeImmutable($date.' '.($m['start_Time']??''),$zone);}catch(Throwable){return null;}
   if(!FacultyAttendanceWindow::evaluate($meetings,$term,$start,$calendar)['allowed'])return null;
   $end=new DateTimeImmutable($date.' '.$m['end_Time'],$zone);if($latest===null||$end>$latest)$latest=$end;
  }
  if(!$latest||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/D',$review['cutoff']??''))return null;
  $cutoff=new DateTimeImmutable($date.' '.$review['cutoff'],$zone);return$latest>$cutoff?$latest:$cutoff;
 }
 public function __construct(private PDO $pdo,private ?Closure $clock=null,private bool $synthetic=false,private ?array $sections=null,private ?Closure $afterWrite=null){}
 public function run():array
 {
  if(PHP_SAPI!=='cli')throw new DomainException('Attendance review runs only as an authorized scheduled task.');
  if(!$this->synthetic&&($this->clock||$this->sections||$this->afterWrite))throw new DomainException('Synthetic controls are unavailable to real jobs.');
  $config=require __DIR__.'/../config/attendance-review.php';$calendar=require __DIR__.'/../config/faculty-attendance.php';$db=(string)$this->pdo->query('SELECT DATABASE()')->fetchColumn();
  if($this->synthetic&&($db!=='northbridge_ow_rebuild_2026_81'||getenv('NORTHBRIDGE_FACULTY81_TESTS')!=='1'))throw new DomainException('Synthetic review is confined to the isolated candidate.');
  if(!$this->synthetic&&(!$config['enabled']||$this->clock!==null))throw new DomainException('Automatic attendance review is not activated.');
  $now=($this->clock?($this->clock)():academic_today())->setTimezone(new DateTimeZone($calendar['timezone']));$date=$now->format('Y-m-d');$timeline=require __DIR__.'/../config/academic-timeline.php';
  $q=$this->pdo->prepare('SELECT c.CRN FROM Course_Section c JOIN Semester s ON s.semester_ID=c.semester_ID WHERE s.semester_Name=? ORDER BY c.CRN');$q->execute([$timeline['current_semester']]);$ids=$q->fetchAll(PDO::FETCH_COLUMN);$result=['reviewEvents'=>0,'skippedSections'=>0,'alreadyRecorded'=>0];
  $key='nb-attendance-review:'.$db;$mutex=$this->pdo->prepare('SELECT GET_LOCK(?,0)');$mutex->execute([$key]);if((int)$mutex->fetchColumn()!==1)return$result+['retryRequired'=>true];
  try{foreach($ids as$id){if($this->sections!==null&&!in_array((int)$id,$this->sections,true))continue;$now=($this->clock?($this->clock)():academic_today())->setTimezone(new DateTimeZone($calendar['timezone']));$date=$now->format('Y-m-d');
   try{$this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();$students=$this->pdo->prepare('SELECT student_ID FROM Enrollment WHERE CRN=? ORDER BY student_ID');$students->execute([$id]);$members=array_map('intval',$students->fetchAll(PDO::FETCH_COLUMN));
    foreach($members as$sid){$lock=$this->pdo->prepare('SELECT student_ID FROM Student WHERE student_ID=?');$lock->execute([$sid]);}
    $section=$this->pdo->prepare('SELECT c.*,s.semester_Name FROM Course_Section c JOIN Semester s ON s.semester_ID=c.semester_ID WHERE c.CRN=?');$section->execute([$id]);$s=$section->fetch();
    $mq=$this->pdo->prepare('SELECT day_Of_Week,start_Time,end_Time,start_Date,end_Date FROM NB_AcademicMeeting WHERE CRN=? ORDER BY day_Of_Week,start_Date,start_Time');$mq->execute([$id]);$meetings=$mq->fetchAll();$cutoff=$s?self::cutoff($meetings,$s['semester_Name'],$now,$calendar,$config):null;
    if(!$cutoff||$now<$cutoff||in_array($date,$config['cancelledDates'][(string)$id]??[],true)){$result['skippedSections']++;$this->pdo->rollBack();continue;}
    $q=$this->pdo->prepare('SELECT e.student_ID,a.Present_Absent,r.student_ID reviewed FROM Enrollment e LEFT JOIN Attendance a ON a.student_ID=e.student_ID AND a.CRN=e.CRN AND a.attendance_Date=? LEFT JOIN NB_AttendanceReview r ON r.student_ID=e.student_ID AND r.CRN=e.CRN AND r.attendance_Date=? WHERE e.CRN=? AND e.semester_ID=? ORDER BY e.student_ID');$q->execute([$date,$date,$id,$s['semester_ID']]);$rows=$q->fetchAll();
    if(array_diff(array_map('intval',array_column($rows,'student_ID')),$members))throw new RuntimeException('Enrollment changed; task will retry safely.');
    foreach($rows as$row){if($row['Present_Absent']!==null||$row['reviewed']!==null){$result['alreadyRecorded']++;continue;}
     $sql='INSERT INTO NB_AttendanceReview(student_ID,CRN,course_ID,semester_ID,attendance_Date,cutoff_At,recorded_At,evidence_Hash) VALUES(?,?,?,?,?,?,?,?)';$utc=new DateTimeZone('UTC');$this->pdo->prepare($sql)->execute([$row['student_ID'],$id,$s['course_ID'],$s['semester_ID'],$date,$cutoff->setTimezone($utc)->format('Y-m-d H:i:s.u'),$now->setTimezone($utc)->format('Y-m-d H:i:s.u'),hash('sha256',json_encode([$s['course_ID'],$s['semester_ID'],$meetings,$calendar,$config],JSON_THROW_ON_ERROR))]);$result['reviewEvents']++;if($this->afterWrite)($this->afterWrite)();
    }
    if(($this->clock?($this->clock)():academic_today())->setTimezone(new DateTimeZone($calendar['timezone']))->format('Y-m-d')!==$date)throw new RuntimeException('Day changed; no historical attendance review was recorded.');
    $this->pdo->commit();
   }catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw$e;}
  }}finally{$unlock=$this->pdo->prepare('SELECT RELEASE_LOCK(?)');$unlock->execute([$key]);}return$result;
 }
}
