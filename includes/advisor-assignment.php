<?php
declare(strict_types=1);require_once __DIR__.'/admin-permissions.php';require_once __DIR__.'/faculty-advising.php';
final class AdvisorAssignmentDenied extends DomainException {}
final class AdvisorAssignment
{
 public function __construct(private PDO $pdo,private int $admin){}
 public static function revision(PDO $pdo,int $student):int{$q=$pdo->prepare('SELECT COUNT(*) FROM NB_AdvisorAssignmentChange WHERE student_ID=?');$q->execute([$student]);return(int)$q->fetchColumn();}
 public static function assignments(PDO $pdo,int $student):array{$q=$pdo->prepare('SELECT faculty_ID,date_Of_Appnt FROM Advisor WHERE student_ID=? ORDER BY faculty_ID');$q->execute([$student]);return$q->fetchAll();}
 public static function record(PDO $pdo,int $student,int $admin,string $operation,array $before,array $after):void
 {
  if(!$pdo->inTransaction()||!admin_can_write($pdo,$admin,true))throw new AdvisorAssignmentDenied('A write-enabled Admin transaction is required.');
  $pdo->prepare('INSERT INTO NB_AdvisorAssignmentChange(change_ID,student_ID,admin_ID,operation,changed_At,before_JSON,after_JSON) VALUES(?,?,?,?,?,?,?)')->execute([bin2hex(random_bytes(16)),$student,$admin,$operation,(new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),json_encode($before,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR)]);
 }
 private function authorize(bool $write=false):void
 {
  $q=$this->pdo->prepare('SELECT user_Password FROM Login WHERE user_ID=?'.($write?' FOR SHARE':''));$q->execute([$this->admin]);$password=$q->fetchColumn();$level=admin_security_level($this->pdo,$this->admin,$write);
  if((int)($_SESSION['user_id']??0)!==$this->admin||($_SESSION['user_type']??null)!=='Admin'||!$password||!isset($_SESSION['auth_version'])||!hash_equals($_SESSION['auth_version'],hash('sha256',$password))||$level===null||($write&&$level!=='Write'))throw new AdvisorAssignmentDenied('Only a currently authorized Write Admin may change advisor assignments.');
 }
 public function search(string $query):array
 {
  $this->authorize();if(mb_strlen($query)>100)throw new AdvisorAssignmentDenied('Enter a student name or ID of at most 100 characters.');if(trim($query)==='')return[];$q=$this->pdo->prepare("SELECT s.student_ID,s.student_Type,u.first_Name,u.middle_Name,u.last_Name FROM Student s JOIN User u ON u.user_ID=s.student_ID WHERE u.user_Type='Student' AND (CAST(s.student_ID AS CHAR)=? OR CONCAT_WS(' ',u.first_Name,u.middle_Name,u.last_Name) LIKE ? ESCAPE '!') ORDER BY u.last_Name,u.first_Name,s.student_ID LIMIT 25");$q->execute([trim($query),'%'.str_replace(['!','%','_'],['!!','!%','!_'],trim($query)).'%']);return$q->fetchAll();
 }
 public function context(int $student,bool $choices=true):array
 {
  $this->authorize();$q=$this->pdo->prepare("SELECT s.student_ID,s.student_Type,s.major_ID,u.first_Name,u.middle_Name,u.last_Name,m.dept_ID major_Department,ug.dept_ID undergraduate_Department,g.dept_ID graduate_Department,g.Program graduate_Program FROM Student s JOIN User u ON u.user_ID=s.student_ID JOIN Login l ON l.user_ID=s.student_ID AND l.user_Type='Student' LEFT JOIN Major m ON m.major_ID=s.major_ID LEFT JOIN Undergraduate ug ON ug.student_ID=s.student_ID LEFT JOIN Graduate_Student g ON g.student_ID=s.student_ID WHERE s.student_ID=? AND u.user_Type='Student'");$q->execute([$student]);$person=$q->fetch();if(!$person)throw new AdvisorAssignmentDenied('Student could not be found.');$reason=null;$department=null;
  if($person['student_Type']==='Undergraduate'&&$person['undergraduate_Department']!==null&&$person['graduate_Department']===null&&$person['major_Department']===$person['undergraduate_Department'])$department=(int)$person['undergraduate_Department'];
  elseif($person['student_Type']==='Graduate'&&$person['graduate_Department']!==null&&$person['undergraduate_Department']===null)$department=(int)$person['graduate_Department'];
  else$reason='The student’s departmental affiliation requires academic review before advisor assignment.';
  $q=$this->pdo->prepare('SELECT dept_Name FROM Department WHERE dept_ID=?');$q->execute([$department]);$departmentName=$q->fetchColumn();if(!$departmentName&&$reason===null)$reason='The student’s department could not be verified.';
  $assignments=self::assignments($this->pdo,$student);$q=$this->pdo->prepare('SELECT COUNT(*) FROM NB_AdvisorAssignmentChange WHERE student_ID=?');$q->execute([$student]);$revision=(int)$q->fetchColumn();
  $version=hash('sha256',json_encode([$person,$assignments,$revision],JSON_THROW_ON_ERROR));$current=[];foreach($assignments as$row){$r=FacultyAdvising::review($this->pdo,(int)$row['faculty_ID'],$student,$department??0);$current[]=$row+$r;}
  return ['student'=>$person,'department'=>$department,'departmentName'=>$departmentName?:'Requires review','reason'=>$reason,'assignments'=>$assignments,'current'=>$current,'version'=>$version,'candidates'=>$choices&&$reason===null?FacultyAdvising::candidates($this->pdo,$department,$student):[]];
 }
 public function save(int $student,int $faculty,string $operation,?int $replace,string $version,?Closure $afterWrite=null):void
 {
  if($this->pdo->inTransaction())throw new LogicException('Advisor assignment requires its own transaction.');if($student<1||$faculty<1||!in_array($operation,['add','replace'],true)||($operation==='replace'&&(!$replace||$replace<1))||($operation==='add'&&$replace!==null)||!preg_match('/^[a-f0-9]{64}$/D',$version))throw new AdvisorAssignmentDenied('Select a valid student, advisor and assignment action.');
  try{$this->pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');$this->pdo->beginTransaction();$this->authorize(true);$q=$this->pdo->prepare('SELECT student_ID FROM Student WHERE student_ID=? FOR UPDATE');$q->execute([$student]);if(!$q->fetchColumn())throw new AdvisorAssignmentDenied('Student could not be found.');
   $context=$this->context($student,false);if(!hash_equals($context['version'],$version))throw new AdvisorAssignmentDenied('The student or advisor assignments changed. Reload before saving.');if($context['reason'])throw new AdvisorAssignmentDenied($context['reason']);$ids=array_map('intval',array_column($context['assignments'],'faculty_ID'));
   if(in_array($faculty,$ids,true))throw new AdvisorAssignmentDenied('This advisor is already assigned to the student.');if($operation==='replace'&&!in_array($replace,$ids,true))throw new AdvisorAssignmentDenied('The selected current advisor changed. Reload before replacing it.');
   FacultyAdvising::lockFaculty($this->pdo,array_merge($ids,[$faculty]));FacultyAdvising::validate($this->pdo,$faculty,$student,$context['department']);
   if($operation==='replace'){$q=$this->pdo->prepare('DELETE FROM Advisor WHERE student_ID=? AND faculty_ID=?');$q->execute([$student,$replace]);if($q->rowCount()!==1)throw new AdvisorAssignmentDenied('The advisor assignment changed. Reload before saving.');if($afterWrite)$afterWrite('delete');}
   $this->pdo->prepare('INSERT INTO Advisor(faculty_ID,student_ID,date_Of_Appnt) VALUES(?,?,?)')->execute([$faculty,$student,(new DateTimeImmutable('now',new DateTimeZone('America/New_York')))->format('Y-m-d')]);if($afterWrite)$afterWrite('insert');self::record($this->pdo,$student,$this->admin,$operation,$context['assignments'],self::assignments($this->pdo,$student));if($afterWrite)$afterWrite('log');$this->authorize(true);$this->pdo->commit();
  }catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw$e;}
 }
}
