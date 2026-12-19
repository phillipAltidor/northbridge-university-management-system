<?php
declare(strict_types=1);
require __DIR__.'/../includes/attendance-simulation.php';
$policy=require __DIR__.'/../config/faculty-attendance.php';
$n=0;
function check241(bool $ok,string $name):void {global $n;if(!$ok)throw new RuntimeException($name);++$n;}
function dates241(array $m,string $now,string $first='2026-08-24'):array {global $policy;return AttendanceSimulation::completedDates($m,'Fall 2026',new DateTimeImmutable($now,new DateTimeZone('America/New_York')),$first,$policy);}
$m=[['ordinal'=>1,'day_Of_Week'=>'Monday','start_Time'=>'18:20:00','end_Time'=>'20:00:00','start_Date'=>'2026-08-24','end_Date'=>'2026-12-16']];
check241(dates241($m,'2026-08-24 18:19:59')===[],'No marks before class');
check241(dates241($m,'2026-08-24 19:59:59')===[],'No marks during class');
check241(dates241($m,'2026-08-24 20:00:00')===['2026-08-24'],'End boundary inclusive');
check241(dates241($m,'2026-08-25 00:00:00')===['2026-08-24'],'No non-meeting dates');
check241(count(dates241($m,'2026-11-29 12:00:00'))===14,'DST calendar enumeration');
check241(count(dates241($m,'2027-01-01 12:00:00'))===17,'Stop at end date');
check241(dates241($m,'2026-08-24 20:00:00','2026-08-25')===[],'First-date lower bound');
check241(dates241($m,'2026-08-24 20:00:00','2026-02-30')===[],'Invalid first date denied');
foreach(['2026-02-30','invalid']as$bad){$v=$m;$v[0]['start_Date']=$bad;check241(dates241($v,'2026-11-29 12:00:00')===[],'Invalid meeting date denied');}
$v=$m;$v[0]['end_Time']='17:00:00';check241(dates241($v,'2026-11-29 12:00:00')===[],'Invalid interval denied');
$v=$m;$v[0]['day_Of_Week']='Funday';check241(dates241($v,'2026-11-29 12:00:00')===[],'Invalid weekday denied');
$v=$m;$v[]=$m[0];check241(dates241($v,'2026-11-29 12:00:00')===[],'Duplicate graph denied');
$v=$m;$v[0]['start_Date']='2027-01-25';$v[0]['end_Date']='2027-05-18';check241(dates241($v,'2026-11-29 12:00:00')===[],'Future term denied');
$v=$m;$v[]=$m[0];$v[1]['ordinal']=2;$v[1]['start_Time']='21:00:00';$v[1]['end_Time']='22:00:00';
check241(dates241($v,'2026-08-24 20:30:00')===[],'Wait for final same-date interval');
check241(dates241($v,'2026-08-24 22:00:00')===['2026-08-24'],'One date for multiple intervals');
check241(AttendanceSimulation::completedDates([], 'Fall 2026',new DateTimeImmutable(),'2026-08-24',$policy)===[],'Missing graph denied');
echo json_encode(['checks'=>$n,'passed'=>true]),PHP_EOL;
