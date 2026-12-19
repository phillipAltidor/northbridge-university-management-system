<?php
declare(strict_types=1);
require_once __DIR__.'/section-status.php';require_once __DIR__.'/statistics-access.php';require_once __DIR__.'/academic/course-versions.php';require_once __DIR__.'/academic-timeline.php';require_once __DIR__.'/academic/grade-corrections.php';require_once __DIR__.'/student-grade-release.php';
final class StatisticsReports
{
 public function __construct(private PDO $pdo){}
 public static function id(mixed $v):int{if(!is_string($v)||!preg_match('/^[1-9][0-9]{0,9}$/D',$v)||(int)$v>2147483647)throw new StatisticsDenied('Choose an exact valid identifier.');return(int)$v;}
 public static function hash(array $value):string{return Northbridge\Academic\CourseVersions::hash($value);}
 public function population():array
 {
  $r=$this->pdo->query("SELECT s.student_Type,COUNT(*) n FROM Student s JOIN User u ON u.user_ID=s.student_ID JOIN Login l ON l.user_ID=s.student_ID WHERE u.user_Type='Student' AND l.user_Type='Student' GROUP BY s.student_Type")->fetchAll(PDO::FETCH_KEY_PAIR);return ['undergraduate'=>(int)($r['Undergraduate']??0),'graduate'=>(int)($r['Graduate']??0)];
 }
 public function terms(bool $completed=false):array{$rows=$this->pdo->query('SELECT semester_ID,semester_Name FROM Semester ORDER BY semester_ID')->fetchAll();return $completed?array_values(array_filter($rows,fn($r)=>academic_semester_status($r['semester_Name'])==='Completed')):$rows;}
 public function term(int $id,bool $completed=false):array{foreach($this->terms($completed)as$r)if((int)$r['semester_ID']===$id)return$r;throw new StatisticsDenied($completed?'Select an academically completed semester.':'Semester could not be found.');}
 public function sections(int $semester,int $page=1):array
 {
  $this->term($semester);if($page<1||$page>100000)throw new StatisticsDenied('Choose a valid page.');$q=$this->pdo->prepare('SELECT COUNT(*) FROM Course_Section WHERE semester_ID=?'.section_active_sql($this->pdo));$q->execute([$semester]);$total=(int)$q->fetchColumn();$q=$this->pdo->prepare('SELECT cs.CRN,cs.course_ID,cs.section_No,c.course_Name FROM Course_Section cs JOIN Course c USING(course_ID) WHERE cs.semester_ID=?'.section_active_sql($this->pdo,'cs.').' ORDER BY cs.CRN LIMIT 25 OFFSET '.(($page-1)*25));$q->execute([$semester]);return ['rows'=>section_status_labels($this->pdo,$q->fetchAll()),'total'=>$total,'page'=>$page];
 }
 public function enrollment(int $semester,int $crn):array
 {
  $q=$this->pdo->prepare('SELECT cs.CRN,cs.course_ID,cs.semester_ID,cs.section_No,c.course_Name,se.semester_Name FROM Course_Section cs JOIN Course c USING(course_ID) JOIN Semester se USING(semester_ID) WHERE cs.CRN=? AND cs.semester_ID=?'.section_active_sql($this->pdo,'cs.'));$q->execute([$crn,$semester]);$r=$q->fetch();if(!$r)throw new StatisticsDenied('Course section could not be found for that semester.');$q=$this->pdo->prepare('SELECT COUNT(*) FROM Enrollment WHERE CRN=? AND semester_ID=?');$q->execute([$crn,$semester]);return ['section'=>section_status_labels($this->pdo,[$r])[0],'registered'=>(int)$q->fetchColumn()];
 }
 /** Fixed disjoint course cells; suppress entire vectors, plus parent marginals. */
 public static function redact(array $facts,int $minimum=5):array
 {
  if($minimum<5)throw new StatisticsDenied('The privacy minimum cannot be weakened.');$courses=[];$departments=[];
  foreach($facts as$r){$id=(string)$r['course_ID'];$dept=(int)$r['dept_ID'];$grade=(string)$r['Grade'];$n=(int)$r['n'];$contributors=(int)($r['contributors']??0);if($n<1||$contributors<1||$contributors>$n)throw new StatisticsDenied('Invalid report facts.');if(!isset($courses[$id]))$courses[$id]=['course_ID'=>$id,'course_Name'=>$r['course_Name'],'dept_ID'=>$dept,'dept_Name'=>$r['dept_Name'],'grades'=>[]];if(isset($courses[$id]['grades'][$grade]))throw new StatisticsDenied('Ambiguous report facts.');$courses[$id]['grades'][$grade]=$n;$courses[$id]['contributors'][$grade]=$contributors;}
  foreach($courses as$id=>&$r){ksort($r['grades']);$small=(bool)array_filter($r['contributors'],fn($n)=>$n<$minimum);unset($r['contributors']);$r['status']=$small?'suppressed':'published';$d=$r['dept_ID'];$departments[$d]??=['dept_ID'=>$d,'dept_Name'=>$r['dept_Name'],'grades'=>[],'status'=>'published'];if($small){$departments[$d]['status']='suppressed';$r['grades']=[];}else foreach($r['grades']as$g=>$n)$departments[$d]['grades'][$g]=($departments[$d]['grades'][$g]??0)+$n;}unset($r);
  foreach($departments as&$r){if($r['status']==='suppressed')$r['grades']=[];else ksort($r['grades']);}unset($r);ksort($courses);ksort($departments);return ['courses'=>array_values($courses),'departments'=>array_values($departments)];
 }
 public function build(int $semester):array
 {
  $term=$this->term($semester,true);$identity=$this->pdo->prepare('SELECT COUNT(*) FROM Student_History h JOIN Course_Section cs USING(CRN) WHERE h.semester_ID=? AND (h.course_ID<>cs.course_ID OR h.semester_ID<>cs.semester_ID)');$identity->execute([$semester]);if((int)$identity->fetchColumn()!==0)throw new StatisticsDenied('Historical course/section identity requires registrar review.');
  // Verify only attempts with newer correction/release evidence; never reinterpret grades/GPA.
  $q=$this->pdo->prepare('SELECT DISTINCT h.student_ID FROM Student_History h WHERE h.semester_ID=? AND (EXISTS(SELECT 1 FROM NB_AdminGradeCorrection c WHERE c.student_ID=h.student_ID AND c.CRN=h.CRN) OR EXISTS(SELECT 1 FROM NB_FacultyGradeSubmission f WHERE f.student_ID=h.student_ID AND f.CRN=h.CRN))');$q->execute([$semester]);foreach($q->fetchAll(PDO::FETCH_COLUMN)as$id){grade_correction_assert_integrity($this->pdo,(int)$id);$released=student_grade_releases($this->pdo,(int)$id);$receipts=$this->pdo->prepare('SELECT CRN FROM NB_FacultyGradeSubmission WHERE student_ID=? AND semester_ID=?');$receipts->execute([$id,$semester]);foreach($receipts->fetchAll(PDO::FETCH_COLUMN)as$crn)if(!in_array($released[(int)$crn]['state']??null,['released','corrected'],true))throw new StatisticsDenied('Grade evidence requires registrar review before summary publication.');}

  $q=$this->pdo->prepare('SELECT c.course_ID,c.course_Name,c.dept_ID,d.dept_Name,h.Grade,COUNT(*) n,COUNT(DISTINCT h.student_ID) contributors FROM Student_History h JOIN Course c USING(course_ID) JOIN Department d USING(dept_ID) JOIN Course_Section cs ON cs.CRN=h.CRN WHERE h.semester_ID=? AND h.Grade IS NOT NULL AND cs.course_ID=h.course_ID AND cs.semester_ID=h.semester_ID GROUP BY c.course_ID,c.course_Name,c.dept_ID,d.dept_Name,h.Grade ORDER BY c.course_ID,h.Grade');$q->execute([$semester]);$facts=$q->fetchAll();$policy=require __DIR__.'/../config/statistics.php';$payload=['format'=>'statistics-summary-v1','semester'=>$term,'population'=>$this->population(),'gradeMeaning'=>'Recorded course-attempt grades in the selected completed semester; not GPA, earned-credit or graduation certification.','privacy'=>['minimumGradeGroup'=>$policy['minimumGradeGroup'],'complementarySuppression'=>true]]+self::redact($facts,$policy['minimumGradeGroup']);
  return ['payload'=>$payload,'sourceHash'=>self::hash(['facts'=>$facts,'population'=>$payload['population'],'term'=>$term]),'policyHash'=>self::hash($policy)];
 }
 public function summaries():array{return$this->pdo->query('SELECT summary_ID,semester_ID,published_At FROM NB_StatisticsSummary ORDER BY semester_ID')->fetchAll();}
 public function summary(int $semester):?array
 {
  $q=$this->pdo->prepare('SELECT * FROM NB_StatisticsSummary WHERE semester_ID=?');$q->execute([$semester]);$r=$q->fetch();if(!$r)return null;$p=json_decode($r['payload_JSON'],true,512,JSON_THROW_ON_ERROR);$policy=require __DIR__.'/../config/statistics.php';if(!hash_equals($r['payload_Hash'],self::hash($p))||!hash_equals($r['policy_Hash'],self::hash($policy))||($p['format']??null)!=='statistics-summary-v1'||(int)($p['semester']['semester_ID']??0)!==$semester||!is_array($p['population']??null)||!is_array($p['courses']??null)||!is_array($p['departments']??null))throw new StatisticsDenied('Summary evidence requires Admin review.');
  if(array_diff(array_keys($p),['format','semester','population','gradeMeaning','privacy','courses','departments'])||array_diff(array_keys($p['semester']),['semester_ID','semester_Name'])||array_diff(array_keys($p['population']),['undergraduate','graduate'])||($p['privacy']??null)!=['minimumGradeGroup'=>$policy['minimumGradeGroup'],'complementarySuppression'=>true])throw new StatisticsDenied('Summary contains unsupported report fields.');
  foreach(['courses','departments']as$kind)foreach($p[$kind]as$cell){$allowed=$kind==='courses'?['course_ID','course_Name','dept_ID','dept_Name','grades','status']:['dept_ID','dept_Name','grades','status'];if(array_diff(array_keys($cell),$allowed))throw new StatisticsDenied('Summary contains unsupported report fields.');if(!in_array($cell['status']??null,['published','suppressed'],true)||!is_array($cell['grades']??null)||(($cell['status']==='suppressed')&&$cell['grades']!==[]))throw new StatisticsDenied('Summary privacy evidence requires review.');foreach($cell['grades']as$n)if(!is_int($n)||$n<$policy['minimumGradeGroup'])throw new StatisticsDenied('Summary privacy evidence requires review.');}
  foreach($p['departments']as$d){$sum=[];$small=false;foreach($p['courses']as$c)if($c['dept_ID']===$d['dept_ID']){if($c['status']==='suppressed')$small=true;else foreach($c['grades']as$g=>$n)$sum[$g]=($sum[$g]??0)+$n;}ksort($sum);$reported=$d['grades'];ksort($reported);if(($small&&$d['status']!=='suppressed')||($d['status']==='published'&&$sum!==$reported))throw new StatisticsDenied('Complementary privacy evidence requires review.');}
  // Never expose actor, private reason, source facts or hashes to Statistics clients.
  return ['publishedAt'=>$r['published_At'],'payload'=>$p];
 }
}
