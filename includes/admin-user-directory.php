<?php
declare(strict_types=1);

/** Factual, read-only directory. Academic policy and account writers are unchanged. */
final class AdminUserDirectory
{
    public const SCOPES = [
        '' => 'All users', 'Student' => 'All Students',
        'Student:Undergraduate' => 'Undergraduate Students',
        'Student:Masters' => "Master’s Students", 'Student:PhD' => 'PhD Students',
        'Faculty' => 'Faculty', 'Admin' => 'Admins', 'StatStaff' => 'Statistics Department Members',
    ];
    public const YEARS = [1=>'Freshman', 2=>'Sophomore', 3=>'Junior', 4=>'Senior'];
    public const ACCOUNT_STATUSES = [''=>'All Accounts', 'Unlocked'=>'Unlocked', 'Locked'=>'Locked'];
    private const FROM = " FROM User u
        LEFT JOIN Login l ON l.user_ID=u.user_ID
        LEFT JOIN Student s ON s.student_ID=u.user_ID
        LEFT JOIN Undergraduate ug ON ug.student_ID=s.student_ID
        LEFT JOIN Graduate_Student g ON g.student_ID=s.student_ID
        LEFT JOIN Full_Time_Undergraduate ftu ON ftu.student_ID=s.student_ID
        LEFT JOIN Part_Time_Undergraduate ptu ON ptu.student_ID=s.student_ID
        LEFT JOIN Full_Time_Graduate ftg ON ftg.student_ID=s.student_ID
        LEFT JOIN Part_Time_Graduate ptg ON ptg.student_ID=s.student_ID
        LEFT JOIN Faculty f ON f.faculty_ID=u.user_ID
        LEFT JOIN Full_Time_Faculty ftf ON ftf.faculty_ID=f.faculty_ID
        LEFT JOIN Part_Time_Faculty ptf ON ptf.faculty_ID=f.faculty_ID
        LEFT JOIN Admin a ON a.admin_ID=u.user_ID
        LEFT JOIN Stat_Dept_Member st ON st.stat_Member_ID=u.user_ID ";
    private const LEVEL = "CASE WHEN s.student_Type='Undergraduate' THEN 'Undergraduate'
        WHEN s.student_Type='Graduate' AND g.Program='Master\'s' THEN 'Masters'
        WHEN s.student_Type='Graduate' AND g.Program='PhD' THEN 'PhD' ELSE '' END";
    private const YEAR = "CASE WHEN s.student_Type='Undergraduate' AND ug.student_ID IS NOT NULL
        AND g.student_ID IS NULL AND s.student_Year BETWEEN 1 AND 4 THEN s.student_Year ELSE 0 END";
    private const ENROLLMENT = "CASE
        WHEN s.student_Type='Undergraduate' AND ug.student_ID IS NOT NULL AND g.student_ID IS NULL
            AND ftg.student_ID IS NULL AND ptg.student_ID IS NULL THEN CASE
            WHEN ug.undergraduate_student_Type='Full-Time' AND ftu.student_ID IS NOT NULL AND ptu.student_ID IS NULL THEN 'Full-Time'
            WHEN ug.undergraduate_student_Type='Part-Time' AND ptu.student_ID IS NOT NULL AND ftu.student_ID IS NULL THEN 'Part-Time' ELSE '' END
        WHEN s.student_Type='Graduate' AND g.student_ID IS NOT NULL AND ug.student_ID IS NULL
            AND ftu.student_ID IS NULL AND ptu.student_ID IS NULL THEN CASE
            WHEN g.graduate_Student_Type='Full-Time' AND ftg.student_ID IS NOT NULL AND ptg.student_ID IS NULL THEN 'Full-Time'
            WHEN g.graduate_Student_Type='Part-Time' AND ptg.student_ID IS NOT NULL AND ftg.student_ID IS NULL THEN 'Part-Time' ELSE '' END ELSE '' END";
    private const EMPLOYMENT = "CASE
        WHEN f.faculty_Type='Full-Time' AND ftf.faculty_ID IS NOT NULL AND ptf.faculty_ID IS NULL THEN 'Full-Time'
        WHEN f.faculty_Type='Part-Time' AND ptf.faculty_ID IS NOT NULL AND ftf.faculty_ID IS NULL THEN 'Part-Time' ELSE '' END";

    public static function filters(string $role, string $level, array $input=[]): array
    {
        if ($role!=='' && !isset(AdminUsers::ROLES[$role])) throw new AdminUsersDenied('Select a valid user role.');
        if ($role!=='Student') $level='';
        if (!in_array($level,['','Undergraduate','Masters','PhD'],true)) throw new AdminUsersDenied('Select a valid Student level.');
        $out=['role'=>$role,'level'=>$level,'account_status'=>'','year'=>'','enrollment'=>'','department'=>'','employment'=>'','security'=>''];
        $keys=$role==='Student' ? ($level==='Undergraduate'?['year','enrollment']:['enrollment'])
            : ($role==='Faculty'?['department','employment']:($role==='Admin'?['security']:[]));
        array_unshift($keys,'account_status');
        foreach ($keys as $key) {
            $value=$input[$key]??'';
            if (!is_string($value) || strlen($value)>30) throw new AdminUsersDenied('Select valid directory filters.');
            $out[$key]=$value;
        }
        if (!array_key_exists($out['account_status'],self::ACCOUNT_STATUSES)
            || !in_array($out['year'],['','1','2','3','4'],true)
            || !in_array($out['enrollment'],['','Full-Time','Part-Time'],true)
            || !in_array($out['employment'],['','Full-Time','Part-Time'],true)
            || !in_array($out['security'],['','Write','Read-Only'],true)) throw new AdminUsersDenied('Select valid directory filters.');
        if ($out['department']!=='') AdminUsers::id($out['department']);
        return $out;
    }

    public static function scope(array $filters): string
    {
        return $filters['role'].($filters['role']==='Student' && $filters['level']!==''?':'.$filters['level']:'');
    }

    public static function read(PDO $pdo, int $actor, string $query, string $role, string $level, int $page, array $input=[]): array
    {
        (new AdminUsers($pdo,$actor))->authorize();
        $filters=self::filters($role,$level,$input);
        if (!mb_check_encoding($query,'UTF-8') || mb_strlen($query)>255 || preg_match('/[\x00-\x1f\x7f]/u',$query) || $page<1 || $page>1000000) throw new AdminUsersDenied('Select valid directory filters and a page.');
        $query=preg_replace('/\s+/u',' ',trim($query));
        $where=' WHERE 1=1';$params=[];
        if ($query!=='') {
            $terms=preg_split('/\s+/u',str_replace('.','',$query),-1,PREG_SPLIT_NO_EMPTY);
            $names=array_fill(0,count($terms),"LOCATE(?,REPLACE(CONCAT_WS(' ',u.first_Name,u.middle_Name,u.last_Name),'.',''))>0");
            $where.=" AND (CAST(u.user_ID AS CHAR)=? OR LOCATE(?,l.user_Email)>0 OR (".($names?implode(' AND ',$names):'FALSE').'))';
            $params=[$query,$query,...$terms];
        }
        if ($filters['role']!=='') {$where.=' AND u.user_Type=?';$params[]=$filters['role'];}
        if ($filters['account_status']!=='') {
            $where.=' AND l.lock_var=?';
            $params[]=$filters['account_status']==='Locked'?1:0;
        }
        if ($filters['level']!=='') {$where.=' AND '.self::LEVEL.'=?';$params[]=$filters['level'];}
        if ($filters['year']!=='') {$where.=' AND '.self::YEAR.'=?';$params[]=(int)$filters['year'];}
        if ($filters['enrollment']!=='') {$where.=' AND '.self::ENROLLMENT.'=?';$params[]=$filters['enrollment'];}
        if ($filters['employment']!=='') {$where.=' AND '.self::EMPLOYMENT.'=?';$params[]=$filters['employment'];}
        if ($filters['security']!=='') {$where.=' AND a.security_Level=?';$params[]=$filters['security'];}
        $today=academic_today()->format('Y-m-d');
        if ($filters['department']!=='') {
            $q=$pdo->prepare('SELECT 1 FROM Department WHERE dept_ID=?');$q->execute([$filters['department']]);
            if (!$q->fetchColumn()) throw new AdminUsersDenied('Select an existing department.');
            $where.=' AND EXISTS(SELECT 1 FROM Faculty_Department fd JOIN Department d USING(dept_ID) WHERE fd.faculty_ID=u.user_ID AND fd.dept_ID=? AND fd.date_Of_Appointment<=?)';
            array_push($params,$filters['department'],$today);
        }
        $own=!$pdo->inTransaction();
        try {
            if ($own) {$pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$pdo->exec('START TRANSACTION READ ONLY');}
            $q=$pdo->prepare('SELECT COUNT(*)'.self::FROM.$where);$q->execute($params);$total=(int)$q->fetchColumn();
            $pages=max(1,(int)ceil($total/25));$page=min($page,$pages);
            $q=$pdo->prepare("SELECT u.user_ID,u.first_Name,u.middle_Name,u.last_Name,u.user_Type,
                l.user_ID login_ID,l.user_Type login_Role,l.user_Email,l.lock_var,
                s.student_ID student_Record,s.student_Year,s.student_Type,ug.student_ID undergraduate_Record,g.student_ID graduate_Record,
                f.faculty_ID faculty_Record,a.admin_ID admin_Record,st.stat_Member_ID statistics_Record,a.security_Level,
                ".self::LEVEL.' academic_Level,'.self::YEAR.' academic_Year,'.self::ENROLLMENT.' enrollment_Type,'.self::EMPLOYMENT.' employment_Type'
                .self::FROM.$where.' ORDER BY u.user_ID LIMIT 25 OFFSET '.(($page-1)*25));
            $q->execute($params);$rows=$q->fetchAll();
            $departments=[];$faculty=array_column(array_filter($rows,fn($r)=>$r['user_Type']==='Faculty'),'user_ID');
            if ($faculty) {
                $q=$pdo->prepare('SELECT fd.faculty_ID,d.dept_ID,d.dept_Name FROM Faculty_Department fd JOIN Department d USING(dept_ID) WHERE fd.faculty_ID IN('.implode(',',array_fill(0,count($faculty),'?')).') AND fd.date_Of_Appointment<=? ORDER BY d.dept_Name,d.dept_ID');
                $q->execute([...$faculty,$today]);foreach ($q as $department) $departments[(int)$department['faculty_ID']][]=$department;
            }
            foreach ($rows as &$row) {
                $row['departments']=$departments[(int)$row['user_ID']]??[];
                $row['academic_Year_Label']=self::YEARS[(int)$row['academic_Year']]??'Review required';
                $row['graduate_Program']='Program assignment requires review';$row['graduate_Program_Review']=true;
                $row['graduate_Program_Effective']=null;
                if ($row['user_Type']==='Student' && $row['student_Type']==='Graduate') {
                    require_once __DIR__.'/student-profile.php';
                    require_once __DIR__.'/graduate/Repository.php';
                    // Program identity is factual binding evidence, separate from GPA or operational eligibility.
                    $timeline=require __DIR__.'/../config/academic-timeline.php';
                    $term=Northbridge\Graduate\Repository::term($timeline['current_semester']);
                    try {
                        if($term===null)throw new DomainException('Current academic term requires review.');
                        $identity=(new Northbridge\Graduate\Identity($pdo))->student((int)$row['user_ID'],$term);
                        if($identity!==null){
                            $row['graduate_Program']=$identity['program']['program_Name'];
                            $row['graduate_Program_Review']=false;
                        } else {
                            $future=student_profile_graduate_prospective($pdo,(int)$row['user_ID'],$term);
                            if(!$future['reviewRequired'] && count($future['bindings'])===1){
                                $binding=$future['bindings'][0];
                                $row['graduate_Program']=$binding['name'];
                                $row['graduate_Program_Effective']=Northbridge\Graduate\CourseVersion::termLabel($binding['effectiveTerm']);
                                $row['graduate_Program_Review']=false;
                            } else {
                                $metadata=student_profile_graduate_metadata($pdo,(int)$row['user_ID']);
                                $name=$metadata['program']['program_Name']??$metadata['recordedProgram']['program_Name']??null;
                                if(is_string($name)&&trim($name)!=='')$row['graduate_Program']=$name;
                            }
                        }
                    } catch(Throwable) {
                        // No guessed or partially validated binding is promoted to an approved program.
                        $metadata=student_profile_graduate_metadata($pdo,(int)$row['user_ID']);
                        $name=$metadata['program']['program_Name']??$metadata['recordedProgram']['program_Name']??null;
                        if(is_string($name)&&trim($name)!=='')$row['graduate_Program']=$name;
                    }
                }
                $parents=['Student'=>$row['student_Record'],'Faculty'=>$row['faculty_Record'],'Admin'=>$row['admin_Record'],'StatStaff'=>$row['statistics_Record']];
                $conflict=false;foreach ($parents as $roleName=>$id) if (($roleName===$row['user_Type'])!==($id!==null)) $conflict=true;
                $row['identity_Review']=$conflict || $row['login_ID']===null || $row['login_Role']!==$row['user_Type'];
                $row['account_Lock_Status']=in_array((string)$row['lock_var'],['0','1'],true)?($row['lock_var']?'Locked':'Unlocked'):'Account review required';
                $row['account_Status']=$row['identity_Review']?'Identity review required':$row['account_Lock_Status'];
            }
            unset($row);
            if ($own) $pdo->commit();
            return ['rows'=>$rows,'total'=>$total,'page'=>$page,'pages'=>$pages,'filters'=>$filters,'scope'=>self::scope($filters)];
        } catch (Throwable $error) {if ($own && $pdo->inTransaction()) $pdo->rollBack();throw $error;}
    }
}
