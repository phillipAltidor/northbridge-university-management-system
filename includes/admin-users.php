<?php
declare(strict_types=1);
require_once __DIR__.'/admin-permissions.php';
require_once __DIR__.'/section-management.php';
require_once __DIR__.'/academic/course-versions.php';
require_once __DIR__.'/graduate/Identity.php';
require_once __DIR__.'/account/AdminIdentity.php';

final class AdminUsersDenied extends DomainException {}
final class AdminUsers
{
    public const ROLES=['Student'=>'Student','Faculty'=>'Faculty','Admin'=>'Admin','StatStaff'=>'Statistics Department Member'];
    public const EDIT=['first_Name'=>50,'middle_Name'=>50,'last_Name'=>50,'gender'=>20,'DOB'=>10,'street'=>100,'city'=>50,'state'=>50,'zip_Code'=>10,'user_Email'=>255];
    public function __construct(private PDO $pdo,private int $actor) {}
    public function authorize(bool $write=false): void
    {
        $q=$this->pdo->prepare('SELECT user_Password FROM Login WHERE user_ID=?'.($write?' FOR SHARE':''));$q->execute([$this->actor]);$password=$q->fetchColumn();
        $level=admin_security_level($this->pdo,$this->actor,$write);
        if((int)($_SESSION['user_id']??0)!==$this->actor||($_SESSION['user_type']??null)!=='Admin'||!is_string($_SESSION['auth_version']??null)||!$password||!hash_equals($_SESSION['auth_version'],hash('sha256',$password))||$level===null||($write&&$level!=='Write'))throw new AdminUsersDenied('Current Write Admin authorization is required for changes.');
    }
    private static function text(mixed $value,string $label,int $max,bool $optional=false,bool $multiline=false): string
    {
        if($optional&&$value===null)return '';if(!is_string($value))throw new AdminUsersDenied('Enter a valid '.$label.'.');$value=trim($value);
        if((!$optional&&$value==='')||mb_strlen($value)>$max||preg_match($multiline?'/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u':'/[\x00-\x1f\x7f]/u',$value))throw new AdminUsersDenied($label.' is required and must be at most '.$max.' characters.');return$value;
    }
    public static function id(mixed $value): int
    {
        if(!is_string($value)||!preg_match('/^[1-9][0-9]{0,9}$/D',$value)||(int)$value>2147483647)throw new AdminUsersDenied('Select a valid user or academic identifier.');return(int)$value;
    }
    private static function date(string $value,string $label,bool $past=false): string
    {
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);$today=academic_today()->format('Y-m-d');
        if(!$date||$date->format('Y-m-d')!==$value||$value<'1000-01-01'||($past&&$value>$today))throw new AdminUsersDenied('Enter a valid '.$label.'.');return$value;
    }
    public static function creationBirthDate(mixed $value): string
    {
        if(!is_string($value))throw new AdminUsersDenied('Enter Date of Birth as MM/DD/YYYY.');
        $value=trim($value);
        $format=preg_match('/^[0-9]{2}\/[0-9]{2}\/[0-9]{4}$/D',$value)?'m/d/Y':(preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$value)?'Y-m-d':null);
        $today=academic_today()->setTime(0,0);
        $date=$format?DateTimeImmutable::createFromFormat('!'.$format,$value,$today->getTimezone()):false;
        if(!$date||$date->format($format)!==$value)throw new AdminUsersDenied('Enter a valid Date of Birth as MM/DD/YYYY.');
        $age=$date->diff($today)->y;
        if($date>$today||$age<16||$age>100)throw new AdminUsersDenied('New account holders must be between 16 and 100 years old.');
        return $date->format('Y-m-d');
    }
    private static function unknown(array $data,array $keys): void {if(array_diff(array_keys($data),$keys))throw new AdminUsersDenied('Unsupported account fields were submitted. Identity, academic records and role changes are protected.');}
    private const FROM=" FROM User u LEFT JOIN Login l ON l.user_ID=u.user_ID LEFT JOIN Student s ON s.student_ID=u.user_ID LEFT JOIN Undergraduate ug ON ug.student_ID=s.student_ID LEFT JOIN Graduate_Student g ON g.student_ID=s.student_ID ";
    private const LEVEL="CASE WHEN u.user_Type='Student' AND s.student_Type='Undergraduate' AND ug.student_ID IS NOT NULL AND g.student_ID IS NULL THEN 'Undergraduate' WHEN u.user_Type='Student' AND s.student_Type='Graduate' AND ug.student_ID IS NULL AND g.Program='Master\'s' THEN 'Masters' WHEN u.user_Type='Student' AND s.student_Type='Graduate' AND ug.student_ID IS NULL AND g.Program='PhD' THEN 'PhD' ELSE '' END";
    public function directory(string $query='',string $role='',string $level='',int $page=1,array $filters=[]): array
    {
        require_once __DIR__.'/admin-user-directory.php';
        return AdminUserDirectory::read($this->pdo,$this->actor,$query,$role,$level,$page,$filters);
    }
    public function profile(int $id): array
    {
        $this->authorize();$q=$this->pdo->prepare("SELECT u.user_ID,u.first_Name,u.middle_Name,u.last_Name,u.user_Type,l.user_Type login_Role,l.user_Email,l.lock_var,l.no_Of_Tries,s.student_Type,s.student_Year,ug.undergraduate_student_Type,g.Program,g.graduate_Student_Type,m.major_Name,d.dept_Name,f.faculty_Type,f.faculty_Rank,f.Specialty,f.office_ID,a.security_Level,st.stat_Member_ID".self::FROM.' LEFT JOIN Major m ON m.major_ID=s.major_ID LEFT JOIN Department d ON d.dept_ID=COALESCE(ug.dept_ID,g.dept_ID) LEFT JOIN Faculty f ON f.faculty_ID=u.user_ID LEFT JOIN Admin a ON a.admin_ID=u.user_ID LEFT JOIN Stat_Dept_Member st ON st.stat_Member_ID=u.user_ID WHERE u.user_ID=?');$q->execute([$id]);$row=$q->fetch();if(!$row)throw new AdminUsersDenied('User could not be found.');
        $q=$this->pdo->prepare('SELECT d.dept_Name,fd.date_Of_Appointment FROM Faculty_Department fd JOIN Department d USING(dept_ID) WHERE fd.faculty_ID=? ORDER BY d.dept_ID');$q->execute([$id]);$row['departments']=$q->fetchAll();$issues=[];if($row['login_Role']!==$row['user_Type'])$issues[]='Identity and Login roles require review.';
        $subtype=null;$key=$id;$other=null;
        if($row['user_Type']==='Student'){
            if($row['student_Type']==='Undergraduate'&&in_array($row['undergraduate_student_Type'],['Full-Time','Part-Time'],true)&&$row['Program']===null){$subtype=$row['undergraduate_student_Type']==='Full-Time'?'Full_Time_Undergraduate':'Part_Time_Undergraduate';$other=$row['undergraduate_student_Type']==='Full-Time'?'Part_Time_Undergraduate':'Full_Time_Undergraduate';}
            elseif($row['student_Type']==='Graduate'&&in_array($row['graduate_Student_Type'],['Full-Time','Part-Time'],true)&&$row['undergraduate_student_Type']===null&&in_array($row['Program'],["Master's",'PhD'],true)){$subtype=$row['graduate_Student_Type']==='Full-Time'?'Full_Time_Graduate':'Part_Time_Graduate';$other=$row['graduate_Student_Type']==='Full-Time'?'Part_Time_Graduate':'Full_Time_Graduate';}
            else $issues[]='Student parent and academic subtype relationships require review.';
        }elseif($row['user_Type']==='Faculty'){
            if(in_array($row['faculty_Type'],['Full-Time','Part-Time'],true)){$subtype=$row['faculty_Type']==='Full-Time'?'Full_Time_Faculty':'Part_Time_Faculty';$other=$row['faculty_Type']==='Full-Time'?'Part_Time_Faculty':'Full_Time_Faculty';}
            else $issues[]='Faculty parent or appointment type requires review.';
        }elseif($row['user_Type']==='Admin'&&!in_array($row['security_Level'],['Write','Read-Only'],true))$issues[]='Admin security relationship requires review.';
        elseif($row['user_Type']==='StatStaff'){if($row['stat_Member_ID']===null)$issues[]='Statistics membership requires review.';$q=$this->pdo->prepare('SELECT a.employment_Status,a.security_Level,a.review_Status FROM NB_StatisticsAccess a WHERE a.stat_Member_ID=? AND NOT EXISTS(SELECT 1 FROM NB_StatisticsAccess child WHERE child.previous_ID=a.review_ID)');$q->execute([$id]);$reviews=$q->fetchAll();$review=count($reviews)===1?$reviews[0]:null;$row['statistics_Employment']=$review['employment_Status']??'Unverified';$row['statistics_Security']='Read-Only';$row['statistics_Review']=$review['review_Status']??'pending';if(!$review||$review['employment_Status']!=='Full-Time'||$review['review_Status']!=='approved')$issues[]='Statistics access requires an explicit full-time employment review.';}
        if($subtype){$column=$row['user_Type']==='Faculty'?'faculty_ID':'student_ID';$q=$this->pdo->prepare("SELECT (SELECT COUNT(*) FROM `$subtype` WHERE `$column`=?),(SELECT COUNT(*) FROM `$other` WHERE `$column`=?)");$q->execute([$key,$key]);$counts=array_values($q->fetch());if((int)$counts[0]!==1||(int)$counts[1]!==0)$issues[]='Employment/enrollment subtype records require review.';}
        foreach(['Student'=>$row['student_Type']!==null,'Faculty'=>$row['faculty_Type']!==null,'Admin'=>$row['security_Level']!==null,'StatStaff'=>$row['stat_Member_ID']!==null]as$parent=>$exists)if($exists&&$parent!==$row['user_Type'])$issues[]='Conflicting role parent records require review.';if($row['student_Type']==='Graduate'){try{$identity=(new Northbridge\Graduate\Identity($this->pdo))->student($id);if($identity){$row['graduate_Program']=$identity['program']['program_Name'];if(!isset($identity['transitionReceipt']))$row['major_Name']=null;}}catch(DomainException){$issues[]='Graduate identity/program evidence requires review.';}}if($row['student_Type']==='Graduate'){require_once __DIR__.'/student-profile.php';require_once __DIR__.'/graduate/Repository.php';$timeline=require __DIR__.'/../config/academic-timeline.php';$term=\Northbridge\Graduate\Repository::term($timeline['current_semester']);if($term!==null){$future=student_profile_graduate_prospective($this->pdo,$id,$term);if($future['bindings'])$row['graduate_Prospective_Programs']=implode('; ',array_map(fn($b)=>$b['name'].' — effective '.\Northbridge\Graduate\CourseVersion::termLabel($b['effectiveTerm']),$future['bindings']));if($future['reviewRequired'])$issues[]='A prospective graduate binding requires renewed approval review.';}}if($row['student_Type']==='Graduate'&&!isset($row['graduate_Program'])){$recorded=student_profile_recorded_graduate_program($this->pdo,$id);if($recorded)$row['graduate_Recorded_Program']=$recorded['program_Name'];}$row['integrity_Notes']=$issues;return$row;
    }
    public function editable(int $id,bool $lock=false): array
    {
        $this->authorize();$q=$this->pdo->prepare("SELECT u.user_ID,u.user_Type,u.first_Name,u.middle_Name,u.last_Name,u.gender,u.DOB,u.street,u.city,u.state,u.zip_Code,l.user_Email FROM User u JOIN Login l ON l.user_ID=u.user_ID AND l.user_Type=u.user_Type WHERE u.user_ID=?".($lock?' FOR UPDATE':''));$q->execute([$id]);$row=$q->fetch();if(!$row)throw new AdminUsersDenied('User could not be found or identity roles require review.');$q=$this->pdo->prepare('SELECT COALESCE(MAX(log_ID),0) FROM User_Update_Log WHERE user_ID=?');$q->execute([$id]);$revision=(int)$q->fetchColumn();$packet=[$row,$revision];if($row['user_Type']==='StatStaff'){$q=$this->pdo->prepare('SELECT change_ID,previous_ID FROM NB_StatisticsAccountChange WHERE stat_Member_ID=? ORDER BY change_ID'.($lock?' FOR UPDATE':''));$q->execute([$id]);$events=$q->fetchAll();$heads=array_values(array_diff(array_column($events,'change_ID'),array_filter(array_column($events,'previous_ID'))));if(count($heads)>1)throw new AdminUsersDenied('Statistics account revision evidence requires review.');$packet[]=$heads[0]??null;}return['record'=>$row,'version'=>hash('sha256',json_encode($packet,JSON_THROW_ON_ERROR))];
    }
    public function update(int $id,array $input,string $version,string $request,?Closure $fault=null): void
    {
        $this->authorize(true);self::unknown($input,array_keys(self::EDIT));$request=self::text($request,'the user’s requested change',1000,false,true);if(!preg_match('/^[a-f0-9]{64}$/D',$version))throw new AdminUsersDenied('Review a fresh user record before saving.');
        $values=[];foreach(self::EDIT as$k=>$max)$values[$k]=self::text($input[$k]??null,$k,$max,$k==='middle_Name');$values['middle_Name']=$values['middle_Name']===''?null:$values['middle_Name'];self::date($values['DOB'],'date of birth',true);if(!in_array($values['gender'],['Male','Female','Other'],true))throw new AdminUsersDenied('Choose a valid gender.');
        if($this->pdo->inTransaction())throw new LogicException('Independent account transaction required.');
        try{$this->pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');$this->pdo->beginTransaction();$this->authorize(true);$snapshot=$this->editable($id,true);if(!hash_equals($snapshot['version'],$version))throw new AdminUsersDenied('This user record changed. Reload before saving.');$before=$snapshot['record'];$after=array_replace($before,$values);
            if($after['user_Email']!==$before['user_Email']&&(!filter_var($after['user_Email'],FILTER_VALIDATE_EMAIL)||!preg_match('/^[^@]+@northbridge\.edu$/iD',$after['user_Email'])))throw new AdminUsersDenied('A requested university email correction must use northbridge.edu.');
            if($after===$before)throw new AdminUsersDenied('No information changed.');
            $lockedCredential=null;
            if($after['user_Email']!==$before['user_Email']){
                require_once __DIR__.'/account/Access.php';
                $q=$this->pdo->prepare('SELECT * FROM Login WHERE user_ID=? FOR UPDATE');$q->execute([$id]);$login=$q->fetch(PDO::FETCH_ASSOC);
                $security=Northbridge\Account\Access::state($this->pdo,$id,true);
                if(Northbridge\Account\Access::knownSecurityLock($login,$security))$lockedCredential=$login;
            }
            $columns=array_values(array_diff(array_keys(self::EDIT),['user_Email']));$q=$this->pdo->prepare('UPDATE User SET '.implode(',',array_map(fn($k)=>'`'.$k.'`=?',$columns)).' WHERE user_ID=?');$q->execute([...array_map(fn($k)=>$after[$k],$columns),$id]);if($fault)$fault('user');$this->pdo->prepare('UPDATE Login SET user_Email=? WHERE user_ID=?')->execute([$after['user_Email'],$id]);
            // An authorized email correction must preserve an observed failed-login lock,
            // including its credential-bound provenance; it never clears an account restriction.
            if($lockedCredential!==null){
                $updatedCredential=array_replace($lockedCredential,['user_Email'=>$after['user_Email']]);
                Northbridge\Account\Access::security($this->pdo,$updatedCredential,'Failed-Attempts');
                Northbridge\Account\Access::event($this->pdo,'login-security-lock',$lockedCredential,$updatedCredential,
                    ['cause'=>'authorized-email-change-preserves-failed-login-lock','adminId'=>$this->actor,'passwordChanged'=>false,'failedAttemptCounterChanged'=>false]);
            }
            if($fault)$fault('login');$this->pdo->prepare('INSERT INTO User_Update_Log(user_ID,admin_ID,request_Note,before_Data,after_Data) VALUES(?,?,?,?,?)')->execute([$id,$this->actor,$request,json_encode($before,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR)]);if($fault)$fault('log');$this->authorize(true);$this->pdo->commit();
        }catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();if($e instanceof PDOException&&($e->errorInfo[1]??null)===1062)throw new AdminUsersDenied('That university email is already assigned.');throw$e;}
    }
    public function majors(): array
    {
        $this->authorize();$q=$this->pdo->query("SELECT m.major_ID,m.major_Name,m.dept_ID,n.catalog_Edition,n.definition_JSON FROM Major m JOIN NB_AcademicProgram n ON n.program_Name=m.major_Name AND n.program_Kind='major' AND NOT EXISTS(SELECT 1 FROM NB_GraduateProgramIdentity gi WHERE gi.major_ID=m.major_ID) ORDER BY m.major_Name,m.major_ID");$out=[];
        $approvals=json_decode(file_get_contents(__DIR__.'/../config/undergraduate-version-approvals.json'),true);$package=(new Northbridge\Academic\CourseVersions($this->pdo))->package($approvals['baselinePackage']);
        foreach($q as$r){try{$rights=Northbridge\Academic\prospective_program_rights($this->pdo,'major',(int)$r['major_ID'],Northbridge\Academic\program_amendment_current_term());}catch(DomainException){continue;}$definition=json_decode($r['definition_JSON'],true);if($rights!==null){$definition=$rights['program'];$r['catalog_Edition']=$definition['catalogEdition']??$rights['package']['edition'];$r['dept_ID']=$rights['department'];$r['bindingPackage']=$rights['key'];$r['concentrations']=array_keys($definition['concentrations']??[]);unset($r['definition_JSON']);$out[]=$r;continue;}foreach($package['programs']as$p)if($p['kind']==='major'&&$p['program']===$r['major_Name']&&$p==$definition){$r['concentrations']=array_keys($p['concentrations']??[]);unset($r['definition_JSON']);$out[]=$r;break;}}return$out;
    }
    public function graduateProvisioning(string $level, ?string $program = null): array
    {
        $this->authorize();
        require_once __DIR__.'/graduate/Provisioning.php';
        return (new Northbridge\Graduate\Provisioning($this->pdo))->review($level, $program);
    }
    private function createAdmin(array $input,?Closure $fault):array
    {
        try{$profile=Northbridge\Account\AdminIdentity::profile($input);}catch(DomainException$e){throw new AdminUsersDenied($e->getMessage());}
        if($this->pdo->inTransaction())throw new LogicException('Independent account transaction required.');
        for($attempt=0;$attempt<3;$attempt++)try{
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');$this->pdo->beginTransaction();$this->authorize(true);
            $password=bin2hex(random_bytes(18));$result=Northbridge\Account\AdminIdentity::insert($this->pdo,$profile,password_hash($password,PASSWORD_DEFAULT),$fault);
            $this->authorize(true);$this->pdo->commit();return $result+['password'=>$password];
        }catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();if($e instanceof PDOException&&in_array((int)($e->errorInfo[1]??0),[1062,1205,1213],true)&&$attempt<2)continue;if($e instanceof DomainException&&!$e instanceof AdminUsersDenied)throw new AdminUsersDenied($e->getMessage());throw$e;}
        throw new AdminUsersDenied('The account could not be created.');
    }
    public function create(array $input,?Closure $fault=null): array
    {
        $this->authorize(true);$role=$input['user_type']??null;if(!is_string($role)||!isset(self::ROLES[$role]))throw new AdminUsersDenied('Choose a valid user role.');
        $common=['first_name','middle_name','last_name','gender','dob','street','city','state','zip_code','user_type'];$extra=match($role){'Student'=>['student_level','employment','major_id','concentration','program_package','graduate_program','graduate_packet'],'Faculty'=>['employment','faculty_office','faculty_department','specialty','faculty_rank','appointment_date','initial_crn','initial_version'],'Admin'=>['admin_level'],'StatStaff'=>['statistics_employment','statistics_evidence'],default=>[]};self::unknown($input,[...$common,...$extra]);
        $input['dob']=self::creationBirthDate($input['dob']??null);
        if($role==='Admin')return $this->createAdmin($input,$fault);
        if($role==='Faculty'&&($input['employment']??null)==='Full-Time'&&(array_key_exists('initial_crn',$input)||array_key_exists('initial_version',$input)))throw new AdminUsersDenied('Initial part-time section fields cannot be used for full-time Faculty.');
        if($role==='Student'){
            $degree=$input['student_level']??null;
            if(!in_array($degree,['Undergraduate','Masters','PhD'],true))throw new AdminUsersDenied('Select a valid Student degree type.');
            $specific=$degree==='Undergraduate'?['student_level','employment','major_id','concentration','program_package']:['student_level','employment','graduate_program','graduate_packet'];
            self::unknown($input,[...$common,...$specific]);
        }
        $data=[];foreach(['first_name'=>50,'middle_name'=>50,'last_name'=>50,'street'=>100,'city'=>50,'state'=>50,'zip_code'=>10,'gender'=>20,'dob'=>10]as$k=>$max)$data[$k]=self::text($input[$k]??null,$k,$max,$k==='middle_name');self::date($data['dob'],'date of birth',true);if(!in_array($data['gender'],['Male','Female','Other'],true))throw new AdminUsersDenied('Choose a valid gender.');
        $grad=null;
        if($role==='Student'&&($input['student_level']??null)!=='Undergraduate'){if(array_key_exists('program_package',$input))throw new AdminUsersDenied('Undergraduate catalog fields cannot be used for graduate provisioning.');
            $degree=$input['student_level']??null;$program=$input['graduate_program']??null;
            if(!is_string($degree)||!in_array($degree,['Masters','PhD'],true)||($program!==null&&!is_string($program)))throw new AdminUsersDenied('Select a valid graduate degree and exact program version.');
            if(isset($input['graduate_packet'])&&is_string($input['graduate_packet']))$grad=(new Northbridge\Graduate\Identity($this->pdo))->admission($input['graduate_packet'],$data,$degree,$input['employment']??'',$this->actor);
            if($grad!==null&&$program!==null&&$grad['program']['program_Key']!==$program)throw new AdminUsersDenied('The selected graduate version differs from the approved admission.');
            $review=$this->graduateProvisioning($degree,$program);
            if($grad===null)throw new AdminUsersDenied('Graduate creation requires reviewed academic dependencies. '.implode(' ',array_values($review['blockers'])).' No account was created.');
        }
        if($role==='Student'&&($input['student_level']??null)==='Undergraduate'&&(array_key_exists('graduate_program',$input)||array_key_exists('graduate_packet',$input)))throw new AdminUsersDenied('Graduate program fields cannot be used for undergraduate provisioning.');
        if(in_array($role,['Student','Faculty'],true)&&!in_array($input['employment']??null,['Full-Time','Part-Time'],true))throw new AdminUsersDenied('Choose full-time or part-time status.');
        if($role==='StatStaff'){if(($input['statistics_employment']??null)!=='Full-Time')throw new AdminUsersDenied('Statistics members require reviewed full-time employment.');$statisticsEvidence=self::text($input['statistics_evidence']??null,'Statistics employment evidence',1000);}
        $major=null;$concentration='';if($role==='Student'&&$grad===null){
            $selected=$input['major_id']??'';
            if($selected===''){
                if(($input['program_package']??'')!==''||($input['concentration']??'')!=='')throw new AdminUsersDenied('Clear the previous major and concentration before choosing Student Will Select Major.');
                $q=$this->pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND IS_NULLABLE='YES' AND ((TABLE_NAME='Student' AND COLUMN_NAME='major_ID') OR (TABLE_NAME='Undergraduate' AND COLUMN_NAME='dept_ID'))");
                if((int)$q->fetchColumn()!==2)throw new AdminUsersDenied('Student-selected majors require the reviewed undeclared-undergraduate migration. No account was created.');
            }else{
                $majorID=self::id($selected);foreach($this->majors()as$m)if((int)$m['major_ID']===$majorID)$major=$m;if(!$major)throw new AdminUsersDenied('Choose a reviewed undergraduate major.');
                if(isset($major['bindingPackage'])&&(!is_string($input['program_package']??null)||!hash_equals($major['bindingPackage'],$input['program_package'])))throw new AdminUsersDenied('Review and confirm the exact effective program catalog before creating this student.');
                $concentration=self::text($input['concentration']??'','concentration',100,true);if(($major['concentrations']&&!in_array($concentration,$major['concentrations'],true))||(!$major['concentrations']&&$concentration!==''))throw new AdminUsersDenied('Select an offered concentration for this major.');
            }
        }
        $level=$input['admin_level']??'Read-Only';if($role==='Admin'&&!in_array($level,['Read-Only','Write'],true))throw new AdminUsersDenied('Choose an explicit Admin security level.');
        if($role==='Faculty'){$office=self::text($input['faculty_office']??null,'Faculty office',20);$dept=self::id($input['faculty_department']??null);$specialty=self::text($input['specialty']??null,'specialty',100);$rank=self::text($input['faculty_rank']??null,'Faculty rank',50);$date=self::date(self::text($input['appointment_date']??null,'appointment date',10),'appointment date');$part=$input['employment']==='Part-Time';if($part){$crn=self::id($input['initial_crn']??null);$initialVersion=$input['initial_version']??'';if(!is_string($initialVersion)||!preg_match('/^[a-f0-9]{64}$/D',$initialVersion))throw new AdminUsersDenied('Review an initial course section before creating part-time Faculty.');}}
        if($this->pdo->inTransaction())throw new LogicException('Independent account transaction required.');
        for($attempt=0;$attempt<3;$attempt++)try{
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');$this->pdo->beginTransaction();$this->authorize(true);$this->pdo->query('SELECT user_ID FROM User ORDER BY user_ID DESC LIMIT 1 FOR UPDATE')->fetchColumn();
            $q=$this->pdo->prepare("SELECT user_ID FROM User WHERE first_Name=? AND COALESCE(middle_Name,'')=? AND last_Name=? AND DOB=? FOR SHARE");$q->execute([$data['first_name'],$data['middle_name'],$data['last_name'],$data['dob']]);if($q->fetchColumn())throw new AdminUsersDenied('A matching name and date of birth already exists. Review the existing identity instead of creating a duplicate.');
            $id=(int)$this->pdo->query('SELECT COALESCE(MAX(user_ID),0)+1 FROM User')->fetchColumn();if($id>2147483647)throw new AdminUsersDenied('No user IDs are available.');
            $base=strtolower(preg_replace('/[^a-zA-Z0-9]/','',iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$data['first_name'].$data['last_name'])?:''));$base=substr($base?:'user',0,52);$email=$base.'@northbridge.edu';$q=$this->pdo->prepare('SELECT 1 FROM Login WHERE user_Email=?');$suffix=$id;while(true){$q->execute([$email]);if(!$q->fetchColumn())break;$email=$base.$suffix++.'@northbridge.edu';}
            if($role==='Faculty'){
                require_once __DIR__.'/account/FacultyCreationReceipt.php';
                $approvedProfile=$data+['user_type'=>'Faculty','employment'=>$input['employment'],'faculty_office'=>$office,'faculty_department'=>(string)$dept,'specialty'=>$specialty,'faculty_rank'=>$rank,'appointment_date'=>$date];
                if($part)$approvedProfile+=['initial_crn'=>(string)$crn,'initial_version'=>$initialVersion];
                $facultyReceiptPermit=\Northbridge\Account\FacultyCreationReceipt::begin($this->pdo,$id,$this->actor,$approvedProfile);
            }
            $password=bin2hex(random_bytes(18));$hash=password_hash($password,PASSWORD_DEFAULT);$this->pdo->prepare('INSERT INTO User(user_ID,first_Name,middle_Name,last_Name,gender,DOB,street,city,state,zip_Code,user_Type) VALUES(?,?,?,?,?,?,?,?,?,?,?)')->execute([$id,$data['first_name'],$data['middle_name']?:null,$data['last_name'],$data['gender'],$data['dob'],$data['street'],$data['city'],$data['state'],$data['zip_code'],$role]);if($fault)$fault('user');
            $this->pdo->prepare('INSERT INTO Login(user_ID,user_Email,user_Password,no_Of_Tries,lock_var,user_Type) VALUES(?,?,?,0,0,?)')->execute([$id,$email,$hash,$role]);if($fault)$fault('login');
            if($role==='Admin')$this->pdo->prepare('INSERT INTO Admin(admin_ID,security_Level) VALUES(?,?)')->execute([$id,$level]);
            elseif($role==='StatStaff'){$this->pdo->prepare('INSERT INTO Stat_Dept_Member(stat_Member_ID) VALUES(?)')->execute([$id]);$this->pdo->prepare("INSERT INTO NB_StatisticsAccess(review_ID,stat_Member_ID,employment_Status,security_Level,review_Status,reviewed_By,reviewed_At,source_Reference) VALUES(?,?,'Full-Time','Read-Only','approved',?,UTC_TIMESTAMP(6),?)")->execute([bin2hex(random_bytes(16)),$id,$this->actor,$statisticsEvidence]);}
            elseif($role==='Student'&&$grad!==null){
                $validator=new Northbridge\Graduate\Identity($this->pdo);$grad=$validator->admission($input['graduate_packet'],$data,$input['student_level'],$input['employment'],$this->actor);$parent=$grad['identity'];$program=$grad['program'];$term=$grad['admission']['term'];
                $this->pdo->prepare("INSERT INTO Student(student_ID,major_ID,student_Year,student_Type) VALUES(?,?,1,'Graduate')")->execute([$id,$parent['major_ID']]);
                $this->pdo->prepare('INSERT INTO Graduate_Student(student_ID,dept_ID,Program,graduate_Student_Type) VALUES(?,?,?,?)')->execute([$id,$parent['dept_ID'],$program['degree_Level']==='Masters'?"Master's":'PhD',$input['employment']]);
                $table=$input['employment']==='Full-Time'?'Full_Time_Graduate':'Part_Time_Graduate';$this->pdo->prepare("INSERT INTO `$table`(student_ID,year,credits_Earned,Thesis) VALUES(?,1,0,NULL)")->execute([$id]);if($fault)$fault('graduate-subtype');
                $profile=['studentId'=>$id,'graduate'=>['identityKey'=>$parent['identity_Key'],'programKey'=>$program['program_Key'],'mappingId'=>$grad['mapping']['mapping_ID'],'initialTerm'=>$term,'approvalKey'=>$input['graduate_packet']],'registrarEvidence'=>[],'degreeApprovals'=>[]];if(($grad['fixtureAdmission']??null)!==null){if(($grad['fixtureAdmission']['allocator']??null)!=='normal-atomic-allocator'&&($grad['fixtureAdmission']['studentId']??null)!==$id)throw new AdminUsersDenied('The isolated admission identity changed. No account was created.');$candidate=$this->pdo->query('SELECT DATABASE()')->fetchColumn();$marker=$grad['fixtureAdmission']['profileMarker']??($candidate==='northbridge_ow_rebuild_2026_136'?'disposableAcceptance136':'disposableAcceptance135');$profile[$marker]=true;}$this->pdo->prepare('INSERT INTO NB_AcademicStudent(student_ID,profile_JSON) VALUES(?,?)')->execute([$id,json_encode($profile,JSON_THROW_ON_ERROR)]);
                $authority=$validator->packets()[$input['graduate_packet']]['approval'];$proof=['programKey'=>$program['program_Key'],'approvalId'=>$authority['approvalId'],'approvedBy'=>$authority['approvedBy'],'approvedAt'=>$authority['approvedAt'],'provisioningPacket'=>$input['graduate_packet']];
                $this->pdo->prepare("INSERT INTO NB_GraduateAssignment(student_ID,program_Key,effective_Term,approval_Status,evidence_JSON) VALUES(?,?,?,'approved',?)")->execute([$id,$program['program_Key'],$term,json_encode($proof,JSON_THROW_ON_ERROR)]);$assignment=(int)$this->pdo->lastInsertId();if($fault)$fault('graduate-assignment');
                $receipt=['packet'=>$input['graduate_packet'],'approval'=>$authority,'profileHash'=>Northbridge\Graduate\Identity::hash($profile),'major_ID'=>(int)$parent['major_ID'],'term'=>$term,'employment'=>$input['employment'],'personHash'=>Northbridge\Graduate\Identity::hash($data)];if(($grad['admissionOnly']??null)!==null)$receipt['admissionBoundary']=$grad['admissionOnly'];
                $this->pdo->prepare('INSERT INTO NB_GraduateProvisioningReceipt(receipt_ID,student_ID,assignment_ID,mapping_ID,actor_ID,request_Hash,evidence_JSON) VALUES(?,?,?,?,?,?,?)')->execute([bin2hex(random_bytes(16)),$id,$assignment,$grad['mapping']['mapping_ID'],$this->actor,$input['graduate_packet'],json_encode($receipt,JSON_THROW_ON_ERROR)]);if($fault)$fault('graduate-receipt');
                $validator->admission($input['graduate_packet'],$data,$input['student_level'],$input['employment'],$this->actor);
            }
            elseif($role==='Student'){
                if($major!==null){$this->pdo->prepare('SELECT major_ID FROM Major WHERE major_ID=? AND dept_ID=? FOR SHARE')->execute([$major['major_ID'],$major['dept_ID']]);$fresh=array_values(array_filter($this->majors(),fn($m)=>(int)$m['major_ID']===(int)$major['major_ID']));if(count($fresh)!==1||$fresh[0]!==$major)throw new AdminUsersDenied('The reviewed major changed. Reload before creating the student.');}
                $this->pdo->prepare("INSERT INTO Student(student_ID,major_ID,student_Year,student_Type) VALUES(?,?,1,'Undergraduate')")->execute([$id,$major['major_ID']??null]);$this->pdo->prepare('INSERT INTO Undergraduate(student_ID,dept_ID,undergraduate_student_Type) VALUES(?,?,?)')->execute([$id,$major['dept_ID']??null,$input['employment']]);$table=$input['employment']==='Full-Time'?'Full_Time_Undergraduate':'Part_Time_Undergraduate';$this->pdo->prepare("INSERT INTO `$table`(student_ID,Status,min_Credits,max_Credits,credits_Earned) VALUES(?,'Current Student',?,?,0)")->execute([$id,$input['employment']==='Full-Time'?12:4,$input['employment']==='Full-Time'?16:8]);if($major!==null)$this->pdo->prepare('INSERT INTO Student_Major(student_ID,major_ID,date_Of_Choice) VALUES(?,?,?)')->execute([$id,$major['major_ID'],academic_today()->format('Y-m-d')]);$profile=['studentId'=>$id,'major'=>$major['major_Name']??null,'minor'=>null,'concentration'=>$concentration?:null,'registrarEvidence'=>[],'degreeApprovals'=>[]];$this->pdo->prepare('INSERT INTO NB_AcademicStudent(student_ID,profile_JSON) VALUES(?,?)')->execute([$id,json_encode($profile,JSON_THROW_ON_ERROR)]);$binding=$major===null?null:Northbridge\Academic\append_prospective_program_binding($this->pdo,$id,'major',(int)$major['major_ID'],Northbridge\Academic\program_amendment_current_term(),$this->actor,'new-account');if($fault)$fault('program-binding');
            }else{
                $q=$this->pdo->prepare("SELECT o.office_ID FROM Office o JOIN Room r ON r.room_ID=o.office_ID WHERE o.office_ID=? AND r.room_Type='Office' FOR SHARE");$q->execute([$office]);if(!$q->fetchColumn())throw new AdminUsersDenied('Choose an existing Faculty office.');$q=$this->pdo->prepare('SELECT dept_ID FROM Department WHERE dept_ID=? FOR SHARE');$q->execute([$dept]);if(!$q->fetchColumn())throw new AdminUsersDenied('Choose an existing department.');$this->pdo->prepare('INSERT INTO Faculty(faculty_ID,office_ID,Specialty,faculty_Rank,faculty_Type) VALUES(?,?,?,?,?)')->execute([$id,$office,$specialty,$rank,$input['employment']]);$this->pdo->prepare($part?'INSERT INTO Part_Time_Faculty(faculty_ID,no_of_Classes,DOA) VALUES(?,0,?)':'INSERT INTO Full_Time_Faculty(faculty_ID,no_of_Classes) VALUES(?,0)')->execute($part?[$id,$date]:[$id]);$this->pdo->prepare('INSERT INTO Faculty_Department(faculty_ID,dept_ID,percent_Time,date_Of_Appointment) VALUES(?,?,100,?)')->execute([$id,$dept,$date]);
                if($part){$management=new SectionManagement($this->pdo,$this->actor);$context=$management->context($crn);$p=require __DIR__.'/../config/registration-windows.php';$calendar=$p['terms'][$context['term']]['parts']['full']??null;if(!$calendar||academic_today()->format('Y-m-d')>=$calendar['start'])throw new AdminUsersDenied('Part-time creation requires a reviewed presemester initial section.');$starts=array_column($context['meetings'],'start_Date');if(!$starts||$date<$calendar['start']||$date>min($starts))throw new AdminUsersDenied('The part-time appointment must start in the initial section’s term by its reviewed start.');$management->update($crn,$initialVersion,['faculty_ID'=>$id],'faculty',null,true);}
            }
            if($role==='Faculty'){\Northbridge\Account\FacultyCreationReceipt::append($this->pdo,$id,$this->actor,$approvedProfile,$facultyReceiptPermit);if($fault)$fault('faculty-receipt');}
            if($fault)$fault('subtype');if($grad!==null)(new Northbridge\Graduate\Identity($this->pdo))->admission($input['graduate_packet'],$data,$input['student_level'],$input['employment'],$this->actor);$this->authorize(true);$this->pdo->commit();return['user_id'=>$id,'email'=>$email,'password'=>$password,'role'=>$role];
        }catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();if($e instanceof PDOException&&in_array((int)($e->errorInfo[1]??0),[1062,1205,1213],true)&&$attempt<2)continue;throw$e;}
        throw new AdminUsersDenied('The account could not be created.');
    }
}
