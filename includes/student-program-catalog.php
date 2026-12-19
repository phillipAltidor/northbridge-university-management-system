<?php
declare(strict_types=1);
require_once __DIR__.'/student-programs.php';
require_once __DIR__.'/student-profile.php';

/** Read adapter: accepted catalog rights are resolved by CourseVersions, never by a latest-edition guess. */
final class StudentProgramCatalog
{
    public function __construct(private PDO $pdo,private int $sid){}
    public function student():?array
    {
        $q=$this->pdo->prepare("SELECT s.student_ID,s.student_Type,s.major_ID,u.first_Name,u.middle_Name,u.last_Name,m.major_Name,g.Program graduate_Degree,d.dept_Name,g.graduate_Student_Type FROM Student s JOIN User u ON u.user_ID=s.student_ID LEFT JOIN Major m ON m.major_ID=s.major_ID LEFT JOIN Graduate_Student g ON g.student_ID=s.student_ID LEFT JOIN Department d ON d.dept_ID=g.dept_ID WHERE s.student_ID=? AND u.user_Type='Student'");$q->execute([$this->sid]);return$q->fetch()?:null;
    }
    public function declarations(string $kind):array{return(new StudentPrograms($this->pdo,$this->sid))->declarations($kind);}
    public function directory(string $kind):array
    {
        [$table,$id,$name]=StudentPrograms::kind($kind);
        $available=array_fill_keys(array_column((new StudentPrograms($this->pdo,$this->sid))->catalog($kind),'id'),true);
        // Historical details remain readable, but are never offered as new program choices.
        $q=$this->pdo->query("SELECT p.$id id,p.$name name,p.dept_ID,d.dept_Name FROM `$table` p LEFT JOIN Department d ON d.dept_ID=p.dept_ID ".($kind==='major'?'WHERE NOT EXISTS(SELECT 1 FROM NB_GraduateProgramIdentity gi WHERE gi.major_ID=p.major_ID)':'')." ORDER BY p.$name,p.$id");
        return array_map(static fn($row)=>$row+['historicalOnly'=>!isset($available[$row['id']])],$q->fetchAll());
    }
    public function rights(array $row,string $kind,int $term):array
    {
        try{
            $right=(new Northbridge\Academic\CourseVersions($this->pdo))->program($this->sid,$row['name'],$kind,$term,($this->student()['student_Type']??null)==='Undergraduate'&&($this->student()['major_ID']??null)===null);
            $definition=$right['program'];
            if(($definition['program']??null)!==$row['name']||($definition['kind']??null)!==$kind||!is_array($definition['groups']??null)||!is_string($definition['catalogEdition']??null))throw new DomainException('Program definition requires review.');
            $department=$row['dept_Name'];if($right['department']!==null){$q=$this->pdo->prepare('SELECT dept_Name FROM Department WHERE dept_ID=?');$q->execute([$right['department']]);$department=$q->fetchColumn();if(!$department)throw new DomainException('Program department requires review.');}
            return$row+['definition'=>$definition,'rights'=>$right,'displayName'=>$right['metadata']['displayName']??$row['name'],'versionMetadata'=>$right['metadata']??null,'versionDepartmentName'=>$department,'displayDepartment'=>$department,'reviewRequired'=>false];
        }catch(Throwable $optionalProgramEvidence){return$row+['definition'=>null,'rights'=>null,'versionBindingReviewRequired'=>true,'displayName'=>$row['name'],'displayDepartment'=>$row['dept_Name'],'reviewRequired'=>true];}
    }
    public static function term():int{return Northbridge\Academic\program_amendment_current_term();}
}

/** Requirement display uses only physical courses explicitly present in the approved package. No equivalency inference. */
final class StudentProgramCatalogCourses
{
    private array $refs;private array $cache=[];
    public function __construct(private PDO $pdo,array $rights){$this->refs=$rights['programCourseRefs']??$rights['package']['courseRefs'];}
    public function course(string $code,?string $version=null):array
    {
        $key=$code.($version!==null&&$version!=='2026-2027'?'@'.$version:'');$id=$this->refs[$key]??null;
        if(!is_string($id))return['title'=>'Course information requires advisor review','credits'=>null,'catalogReadPhysical'=>true,'reviewRequired'=>true];
        try{$r=$this->physical($id);if(!$r||($r['definition']['courseCode']??null)!==$code)throw new DomainException('Course identity requires review.');
            return$r['definition']+['localCourseId'=>$id,'versionKey'=>$r['version_Key'],'catalogReadPhysical'=>true,'reviewRequired'=>false];
        }catch(Throwable $optionalCourseEvidence){return['title'=>'Course information requires advisor review','credits'=>null,'localCourseId'=>$id,'catalogReadPhysical'=>true,'reviewRequired'=>true];}
    }
    private function physical(string $id):?array
    {
        if(!array_key_exists($id,$this->cache))$this->cache[$id]=(new Northbridge\Academic\CourseVersions($this->pdo))->byID($id);return$this->cache[$id];
    }
    /** Same selector conditions as the accepted DegreeAuditService, restricted to approved physical references. */
    public function eligibleOptions(array $selector,string $edition='2026-2027'):array
    {
        $options=[];foreach(array_unique(array_values($this->refs))as$id){try{$row=$this->physical($id);}catch(Throwable $missingCourse){continue;}if(!$row)continue;$c=$row['definition'];
            if(!preg_match('/^([A-Z]+)(\d+)/',$c['courseCode']??'',$m))continue;$mapped=$this->refs[$c['courseCode'].'@'.$edition]??$this->refs[$c['courseCode']]??null;if($mapped!==$id)continue;$level=(int)$m[2];
            if(!in_array($m[1],(array)($selector['subject']??[]),true)||in_array($c['courseCode'],$selector['excludeCourses']??[],true))continue;
            if(isset($selector['levels'])&&!in_array((int)(floor($level/1000)*1000),$selector['levels'],true))continue;
            if(isset($selector['minimumLevel'])&&$level<$selector['minimumLevel'])continue;
            if(isset($selector['classification'])&&!in_array($selector['classification'],$row['properties']['classifications']??[],true))continue;
            $options[$c['courseCode']]=['code'=>$c['courseCode'],'version'=>$c['catalogVersion']==='2026-2027'?null:$c['catalogVersion']];
        }ksort($options);return array_values($options);
    }
}
