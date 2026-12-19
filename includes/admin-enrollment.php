<?php
declare(strict_types=1);
require_once __DIR__.'/admin-permissions.php';
require_once __DIR__.'/student-registration.php';
require_once __DIR__.'/student-directory-status.php';

final class AdminEnrollmentDenied extends DomainException {}

/** Administrative authorization around the existing registrar, with the owner-approved, drop-only closed-deadline exception. */
final class AdminEnrollment
{
    public function __construct(private PDO $pdo, private int $adminID) {}

    private function authorize(bool $write=false): void
    {
        $q=$this->pdo->prepare('SELECT user_Password FROM Login WHERE user_ID=?'.($write?' FOR SHARE':''));
        $q->execute([$this->adminID]); $password=$q->fetchColumn();
        $level=admin_security_level($this->pdo,$this->adminID,$write);
        if ((int)($_SESSION['user_id']??0)!==$this->adminID || ($_SESSION['user_type']??null)!=='Admin'
            || !is_string($_SESSION['auth_version']??null) || !$password
            || !hash_equals($_SESSION['auth_version'],hash('sha256',$password))
            || $level===null || ($write && $level!=='Write')) {
            throw new AdminEnrollmentDenied('Your current Admin authorization does not permit this enrollment action.');
        }
    }

    private function registrar(int $student): StudentRegistration
    {
        return new StudentRegistration($this->pdo,$student,student_registration_policy(),null,
            function(array $section,array $window): bool {
                if(admin_security_level($this->pdo,$this->adminID)!=='Write')return false;
                $this->authorize(true);
                return true;
            });
    }

    private function dropSnapshot(int $student,int $crn): array
    {
        $q=$this->pdo->prepare('SELECT * FROM Course_Section WHERE CRN=?');$q->execute([$crn]);$section=$q->fetch();
        $q=$this->pdo->prepare('SELECT * FROM Enrollment WHERE student_ID=? AND CRN=?');$q->execute([$student,$crn]);
        return $section+['enrollment'=>$q->fetch()?:null];
    }

    public const CURRENT_STUDENT_SQL = StudentDirectoryStatus::CURRENT_SQL;

    public function student(int $id, bool $currentOnly=false): array
    {
        $this->authorize();
        $q=$this->pdo->prepare("SELECT s.*,u.first_Name,u.middle_Name,u.last_Name FROM Student s
            JOIN User u ON u.user_ID=s.student_ID JOIN Login l ON l.user_ID=s.student_ID
            WHERE s.student_ID=? AND u.user_Type='Student' AND l.user_Type='Student'".($currentOnly?' AND '.self::CURRENT_STUDENT_SQL:''));
        $q->execute([$id]); $student=$q->fetch();
        if (!$student) throw new AdminEnrollmentDenied($currentOnly?'Only current students are available for grade management.':'Student could not be found.');
        return $student;
    }

    public function students(string $query): array
    {
        $this->authorize();
        if (mb_strlen($query)>100) throw new AdminEnrollmentDenied('Enter a search of at most 100 characters.');
        if (trim($query)==='') return [];
        $q=$this->pdo->prepare("SELECT s.student_ID,s.student_Type,u.first_Name,u.last_Name FROM Student s
            JOIN User u ON u.user_ID=s.student_ID JOIN Login l ON l.user_ID=s.student_ID
            WHERE u.user_Type='Student' AND l.user_Type='Student' AND
            (CAST(s.student_ID AS CHAR)=? OR CONCAT_WS(' ',u.first_Name,u.middle_Name,u.last_Name) LIKE ? ESCAPE '!')
            ORDER BY u.last_Name,u.first_Name,s.student_ID LIMIT 25");
        $q->execute([trim($query),'%'.str_replace(['!','%','_'],['!!','!%','!_'],trim($query)).'%']);
        return $q->fetchAll();
    }

    /** Read-only student picker; recorded program relationships never grant enrollment eligibility. */
    public function studentDirectory(string $query, string $level='', string $program='', int $page=1, ?int $historyCRN=null, bool $currentOnly=false, string $academicStatus='all'): array
    {
        $this->authorize();
        if (!mb_check_encoding($query,'UTF-8') || mb_strlen($query)>100 || preg_match('/[\x00-\x1f\x7f]/u',$query)
            || !in_array($level,['','Undergraduate','Masters','PhD'],true) || strlen($program)>200
            || $page<1 || $page>1000000 || ($historyCRN!==null && $historyCRN<1)) throw new InvalidArgumentException('Select valid student filters and a page.');
        $statusFilter=StudentDirectoryStatus::filter($currentOnly?'current':$academicStatus);
        // Undergraduate declarations and exact graduate assignment/receipt identities, not name equivalence.
        $relationships="SELECT s.student_ID,CONCAT('u:',m.major_ID) program_ID,m.major_Name program_Name
            FROM Student s JOIN Major m ON m.major_ID=s.major_ID WHERE s.student_Type='Undergraduate'
            UNION SELECT s.student_ID,CONCAT('u:',m.major_ID),m.major_Name
            FROM Student s JOIN Student_Major sm USING(student_ID) JOIN Major m ON m.major_ID=sm.major_ID WHERE s.student_Type='Undergraduate'
            UNION SELECT s.student_ID,CONCAT('g:',p.program_Key),p.program_Name
            FROM Student s JOIN Graduate_Student g USING(student_ID)
            JOIN NB_GraduateProvisioningReceipt r ON r.student_ID=s.student_ID
            JOIN NB_GraduateAssignment a ON a.assignment_ID=r.assignment_ID AND a.student_ID=s.student_ID
            JOIN NB_GraduateProgramVersion p ON p.program_Key=a.program_Key
            JOIN NB_GraduateProgramIdentityVersion v ON v.program_Key=p.program_Key AND v.major_ID=s.major_ID
            JOIN NB_GraduateProgramIdentity i ON i.major_ID=v.major_ID AND i.dept_ID=g.dept_ID
            WHERE s.student_Type='Graduate' AND p.degree_Level=CASE g.Program WHEN 'Master\'s' THEN 'Masters' WHEN 'PhD' THEN 'PhD' ELSE '' END
            UNION SELECT s.student_ID,CONCAT('g:',p.program_Key),p.program_Name
            FROM Student s JOIN Graduate_Student g USING(student_ID)
            JOIN NB_GraduateOriginalTransition r USING(student_ID)
            JOIN NB_GraduateAssignment a ON a.assignment_ID=r.assignment_ID AND a.student_ID=s.student_ID AND a.program_Key=r.program_Key
            JOIN NB_GraduateProgramVersion p ON p.program_Key=a.program_Key
            WHERE s.student_Type='Graduate' AND p.degree_Level=CASE g.Program WHEN 'Master\'s' THEN 'Masters' WHEN 'PhD' THEN 'PhD' ELSE '' END";
        $from=" FROM Student s JOIN User u ON u.user_ID=s.student_ID AND u.user_Type='Student'
            JOIN Login l ON l.user_ID=s.student_ID AND l.user_Type='Student'
            LEFT JOIN Graduate_Student g USING(student_ID)
            LEFT JOIN (SELECT student_ID,COUNT(DISTINCT program_ID) program_Count,
                GROUP_CONCAT(DISTINCT program_Name ORDER BY program_Name SEPARATOR '; ') program_Name
                FROM ($relationships) assigned GROUP BY student_ID) programs USING(student_ID)";
        $degree="CASE WHEN s.student_Type='Undergraduate' THEN 'Undergraduate' WHEN s.student_Type='Graduate' THEN CASE g.Program WHEN 'Master\'s' THEN 'Masters' WHEN 'PhD' THEN 'PhD' ELSE '' END ELSE '' END";
        $own=!$this->pdo->inTransaction();
        try {
            if($own){$this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$this->pdo->exec('START TRANSACTION READ ONLY');}
            $options=$this->pdo->query("SELECT DISTINCT program_ID,program_Name FROM ($relationships) options ORDER BY program_Name,program_ID")->fetchAll();
            if($program!==''&&!in_array($program,array_column($options,'program_ID'),true))throw new InvalidArgumentException('Select an existing student major or program.');
            $where=' WHERE 1=1'.$statusFilter;$params=[];$query=trim($query);
            if($query!==''){
                $terms=preg_split('/\s+/u',$query,-1,PREG_SPLIT_NO_EMPTY);
                $names=array_fill(0,count($terms),"LOCATE(?,CONCAT_WS(' ',u.first_Name,u.middle_Name,u.last_Name))>0");
                $where.=' AND (CAST(s.student_ID AS CHAR)=? OR LOCATE(?,l.user_Email)>0 OR ('.implode(' AND ',$names).'))';
                $params=[$query,$query,...$terms];
            }
            if($level!==''){$where.=" AND ($degree)=?";$params[]=$level;}
            if($program!==''){
                $where.=" AND (s.student_Type='Undergraduate' OR programs.program_Count=1) AND EXISTS(SELECT 1 FROM ($relationships) chosen WHERE chosen.student_ID=s.student_ID AND chosen.program_ID=?)";$params[]=$program;
            }
            if($historyCRN!==null){$where.=' AND EXISTS(SELECT 1 FROM Student_History h WHERE h.student_ID=s.student_ID AND h.CRN=?)';$params[]=$historyCRN;}
            $count=$this->pdo->prepare('SELECT COUNT(*)'.$from.$where);$count->execute($params);$total=(int)$count->fetchColumn();
            $pages=max(1,(int)ceil($total/25));$page=min($page,$pages);
            $q=$this->pdo->prepare("SELECT s.student_ID,u.first_Name,u.middle_Name,u.last_Name,l.user_Email,($degree) degree_Level, ".StudentDirectoryStatus::FORMER_SQL." AS is_Former,
                CASE WHEN s.student_Type='Graduate' AND COALESCE(programs.program_Count,0)<>1 THEN 'Program assignment requires review'
                ELSE COALESCE(programs.program_Name,'Not declared') END program_Name".$from.$where.' ORDER BY u.last_Name,u.first_Name,s.student_ID LIMIT 25 OFFSET '.(($page-1)*25));
            $q->execute($params);$rows=$q->fetchAll();
            if($own)$this->pdo->commit();
            return compact('rows','options','total','page','pages');
        }catch(Throwable $e){if($own&&$this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

    public function sections(int $student,string $query,string $action): array
    {
        $this->student($student); $this->action($action);
        if (mb_strlen($query)>100) throw new AdminEnrollmentDenied('Enter a search of at most 100 characters.');
        $registration=$this->registrar($student);
        $semesterIds=array_map('intval',array_column($registration->semesters(),'semester_ID'));if(!$semesterIds)return[];
        $sql="SELECT cs.CRN,cs.section_No,cs.semester_ID,s.semester_Name,c.course_ID,c.course_Name,c.course_Credits,c.course_Type,cs.available_Seats
            FROM Course_Section cs JOIN Course c USING(course_ID) JOIN Semester s USING(semester_ID)
            WHERE s.semester_ID IN (".implode(',',array_fill(0,count($semesterIds),'?')).")";
        $params=$semesterIds;
        if ($action==='drop') {
            $sql.=' AND EXISTS(SELECT 1 FROM Enrollment e WHERE e.student_ID=? AND e.CRN=cs.CRN AND e.semester_ID=cs.semester_ID)';
            $params[]=$student;
        } else {
            $sql.=section_active_sql($this->pdo,'cs.');
        }
        $sql.=" AND (CAST(cs.CRN AS CHAR)=? OR c.course_ID LIKE ? ESCAPE '!' OR c.course_Name LIKE ? ESCAPE '!')
            ORDER BY s.semester_ID,c.course_ID,cs.CRN LIMIT 25";
        $term='%'.str_replace(['!','%','_'],['!!','!%','!_'],trim($query)).'%';
        $params[]=trim($query);$params[]=$term;$params[]=$term;
        $q=$this->pdo->prepare($sql);$q->execute($params);return \Northbridge\Graduate\CreditRecording::sections($this->pdo,$q->fetchAll());
    }

    private function action(string $action): void
    {
        if (!in_array($action,['register','drop'],true)) throw new AdminEnrollmentDenied('Select a valid enrollment action.');
    }

    /** Exact preview snapshot, not a replacement for locked academic validation. */
    public function preview(int $student,int $crn,string $action,?int $companion=null): array
    {
        $person=$this->student($student);$this->action($action);
        $registration=$this->registrar($student);
        $evaluation=$registration->evaluate($crn,$action,$companion);
        if (!$evaluation['section']) throw new AdminEnrollmentDenied('Course section could not be found.');
        $state=[$person,$action,$crn,$companion,student_registration_policy(),$evaluation];
        foreach (['Enrollment','Student_Hold','Student_History','Student_Major','Student_Minor','NB_AcademicStudent','Undergraduate','Graduate_Student','Full_Time_Undergraduate','Part_Time_Undergraduate','Full_Time_Graduate','Part_Time_Graduate'] as $table) {
            $q=$this->pdo->prepare("SELECT * FROM `$table` WHERE student_ID=?");$q->execute([$student]);
            $rows=$q->fetchAll();usort($rows,static fn($a,$b)=>strcmp(json_encode($a),json_encode($b)));$state[]=$rows;
        }
        return ['student'=>$person,'evaluation'=>$evaluation,'version'=>hash('sha256',json_encode($state,JSON_THROW_ON_ERROR))];
    }

    public function change(int $student,int $crn,string $action,?int $companion,string $version,?Closure $observer=null): void
    {
        if ($this->pdo->inTransaction()) throw new LogicException('Enrollment requires its own transaction.');
        if ($student<1 || $crn<1 || ($companion!==null && $companion<1) || !preg_match('/^[a-f0-9]{64}$/D',$version)) {
            throw new AdminEnrollmentDenied('Select a valid student, section and reviewed form.');
        }
        $this->authorize(true);$this->action($action);
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $registrar=$this->registrar($student);
        $dropBefore=[];$dropWindows=[];
        $registrar->change($crn,$action,$companion,function(string $stage) use($student,$crn,$action,$companion,$version,$observer,&$dropBefore,&$dropWindows): void {
            $this->authorize(true);
            if ($stage==='locked') {
                $fresh=$this->preview($student,$crn,$action,$companion);
                if (!hash_equals($fresh['version'],$version)) throw new AdminEnrollmentDenied('The student, section or registration eligibility changed. Review a fresh form before saving.');
                if($action==='drop')foreach($fresh['evaluation']['bundleSections']as$section){
                    $id=(int)$section['CRN'];$dropBefore[$id]=$this->dropSnapshot($student,$id);
                    $dropWindows[$id]=$this->registrar($student)->evaluate($id,'drop')['window'];
                }
            }
            if($stage==='commit'&&$action==='drop')foreach($dropBefore as$id=>$before){
                $after=$this->dropSnapshot($student,$id);
                $after['enrollmentAction']=['action'=>'drop','student_ID'=>$student,'targetDatabase'=>$this->pdo->query('SELECT DATABASE()')->fetchColumn(),
                    'policy'=>'NB-Write-Admin-late-drop-20261128','window'=>$dropWindows[$id],'confirmedVersion'=>$version];
                $this->pdo->prepare('INSERT INTO Course_Section_Update_Log(CRN,admin_ID,before_Data,after_Data) VALUES(?,?,?,?)')
                    ->execute([$id,$this->adminID,json_encode($before,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR)]);
            }
            if ($observer) $observer($stage);
        });
    }
}
