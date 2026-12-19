<?php
declare(strict_types=1);
/** One eligibility definition for read-only choices/proposals and locked mutations. */
final class FacultyAdvising
{
 public static function lockFaculty(PDO $pdo,array $ids):void
 {
  if(!$pdo->inTransaction())throw new DomainException('Advisor validation requires a locked transaction.');$ids=array_values(array_unique(array_map('intval',$ids)));sort($ids,SORT_NUMERIC);foreach($ids as$id){$q=$pdo->prepare('SELECT faculty_ID FROM Faculty WHERE faculty_ID=? FOR UPDATE');$q->execute([$id]);$q->fetchColumn();}
 }
 public static function review(PDO $pdo,int $faculty,int $student,int $department,bool $lock=false):array
 {
  if($lock&&!$pdo->inTransaction())throw new DomainException('Advisor validation requires a locked transaction.');$suffix=$lock?' FOR SHARE':'';
  $q=$pdo->prepare("SELECT f.faculty_Type,CONCAT_WS(' ',u.first_Name,u.middle_Name,u.last_Name) name FROM Faculty f JOIN User u ON u.user_ID=f.faculty_ID JOIN Login l ON l.user_ID=f.faculty_ID WHERE f.faculty_ID=? AND u.user_Type='Faculty' AND l.user_Type='Faculty'".$suffix);$q->execute([$faculty]);$f=$q->fetch();$reason=null;
  if(!$f||$f['faculty_Type']!=='Full-Time')$reason='Only full-time Faculty may advise students.';
  $q=$pdo->prepare('SELECT faculty_ID FROM Full_Time_Faculty WHERE faculty_ID=?'.$suffix);$q->execute([$faculty]);$ft=$q->fetchColumn();$q=$pdo->prepare('SELECT faculty_ID FROM Part_Time_Faculty WHERE faculty_ID=?'.$suffix);$q->execute([$faculty]);if((!$ft||$q->fetchColumn())&&!$reason)$reason='The Faculty employment record needs review.';
  $q=$pdo->prepare('SELECT dept_ID,percent_Time,date_Of_Appointment FROM Faculty_Department WHERE faculty_ID=? ORDER BY dept_ID'.$suffix);$q->execute([$faculty]);$appointments=$q->fetchAll();$active=false;$sum=0;$today=(new DateTimeImmutable('now',new DateTimeZone('America/New_York')))->format('Y-m-d');foreach($appointments as$r){$sum+=(int)round((float)$r['percent_Time']*100);if((int)$r['dept_ID']===$department&&(float)$r['percent_Time']>0&&$r['date_Of_Appointment']<=$today)$active=true;}if((!$active||count($appointments)>3||$sum>10000)&&!$reason)$reason='Select full-time Faculty with a current, consistent appointment in the program department.';
  $q=$pdo->prepare('SELECT student_ID FROM Advisor WHERE faculty_ID=? ORDER BY student_ID'.($lock?' FOR UPDATE':''));$q->execute([$faculty]);$ids=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));$other=array_filter($ids,fn($id)=>$id!==$student);if(count($other)>=15&&!$reason)$reason='A full-time advisor cannot have more than 15 advisees.';
  return ['faculty_ID'=>$faculty,'name'=>$f['name']??'Unavailable Faculty','eligible'=>$reason===null,'reason'=>$reason,'advisees'=>count($ids),'otherAdvisees'=>count($other),'remainingPlaces'=>max(0,15-count($ids)),'appointments'=>$appointments];
 }
 public static function validate(PDO $pdo,int $faculty,int $student,int $department):void
 {
  self::lockFaculty($pdo,[$faculty]);$review=self::review($pdo,$faculty,$student,$department,true);if(!$review['eligible'])throw new DomainException($review['reason']);
 }
 public static function candidates(PDO $pdo,int $department,int $student):array
 {
  $q=$pdo->prepare('SELECT faculty_ID FROM Faculty_Department WHERE dept_ID=? ORDER BY faculty_ID');$q->execute([$department]);$out=[];foreach($q->fetchAll(PDO::FETCH_COLUMN)as$id){$r=self::review($pdo,(int)$id,$student,$department);if($r['eligible'])$out[]=$r;}return$out;
 }
}
