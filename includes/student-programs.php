<?php
declare(strict_types=1);
require_once __DIR__.'/academic/degree-audit.php';
require_once __DIR__.'/academic/program-subjects.php';

final class StudentProgramDenied extends DomainException {}

function student_programs_enabled(PDO $pdo): bool
{
    $policy=require __DIR__.'/../config/student-programs.php';
    $fixture=getenv('NORTHBRIDGE_PROGRAMS_FIXTURE_WRITES');
    if($fixture!==false&&$fixture!==''){
        if($fixture!=='1'||$pdo->query('SELECT DATABASE()')->fetchColumn()!=='northbridge_ow_rebuild_2026_40')throw new RuntimeException('Program fixture writes require isolated _40.');
        return true;
    }
    return $policy['enabled']===true;
}

/** Declarations use existing relational links; reviewed requirements use the versioned catalog. */
final class StudentPrograms
{
    private array $catalog=[];
    public function __construct(private PDO $pdo,private int $sid,private ?bool $writesEnabled=null){}
    public static function kind(string $kind): array
    {
        return match($kind){'major'=>['Major','major_ID','major_Name','Student_Major'],'minor'=>['Minor','minor_ID','minor_Name','Student_Minor'],default=>throw new InvalidArgumentException('Unknown program kind.')};
    }
    public function student(): ?array
    {
        $q=$this->pdo->prepare("SELECT s.student_ID,s.student_Type,s.major_ID,m.major_Name,n.profile_JSON FROM Student s JOIN User u ON u.user_ID=s.student_ID LEFT JOIN Major m ON m.major_ID=s.major_ID LEFT JOIN NB_AcademicStudent n ON n.student_ID=s.student_ID WHERE s.student_ID=? AND u.user_Type='Student'");$q->execute([$this->sid]);return $q->fetch()?:null;
    }
    public function catalog(string $kind): array
    {
        if(isset($this->catalog[$kind]))return $this->catalog[$kind];
        [$table,$id,$name]=self::kind($kind);
        $reviewed=[];$source=json_decode(file_get_contents(__DIR__.'/../database/staging/academic-alignment/rules/curricula.json'),true,512,JSON_THROW_ON_ERROR);
        foreach($source['programs'] as $p)$reviewed[$p['program']]=$p;
        $rows=$this->pdo->query("SELECT p.$id id,p.$name name,p.dept_ID,d.dept_Name,n.definition_JSON,n.catalog_Edition FROM `$table` p JOIN Department d ON d.dept_ID=p.dept_ID LEFT JOIN NB_AcademicProgram n ON n.program_Name=p.$name AND n.program_Kind='$kind' ".($kind==='major'?' WHERE NOT EXISTS(SELECT 1 FROM NB_GraduateProgramIdentity gi WHERE gi.major_ID=p.major_ID)':'')." ORDER BY p.$name,p.$id")->fetchAll();
        foreach($rows as &$row){$definition=$row['definition_JSON']===null?null:json_decode($row['definition_JSON'],true,512,JSON_THROW_ON_ERROR);
            if($definition!==null&&(!isset($reviewed[$row['name']])||$reviewed[$row['name']]!=$definition))throw new RuntimeException('Program differs from reviewed catalog.');
            $row['definition']=$definition!==null?$reviewed[$row['name']]:null;unset($row['definition_JSON']);if(($this->student()['student_Type']??null)==='Undergraduate'){try{$timeline=require __DIR__.'/../config/academic-timeline.php';preg_match('/^(Spring|Fall) ([0-9]{4})$/',$timeline['current_semester'],$m);$right=(new \Northbridge\Academic\CourseVersions($this->pdo))->program($this->sid,$row['name'],$kind,(int)($m[2].($m[1]==='Fall'?'09':'02')),true);$row['definition']=$right['program'];$row['versionDepartment']=$right['department']??(int)$row['dept_ID'];$row['catalog_Edition']=$right['program']['catalogEdition']??$right['package']['edition'];if(!empty($right['metadata'])){$row['versionMetadata']=$right['metadata'];$q=$this->pdo->prepare('SELECT dept_Name FROM Department WHERE dept_ID=?');$q->execute([$right['department']]);$row['versionDepartmentName']=$q->fetchColumn();}}catch(DomainException){$row['definition']=null;}}
            if($row['definition']===null){$row['versionBindingReviewRequired']=false;try{$q=$this->pdo->prepare("SELECT 1 FROM NB_UndergraduateProgramPublication WHERE `$id`=? LIMIT 1");$q->execute([(int)$row['id']]);$row['versionBindingReviewRequired']=(bool)$q->fetchColumn();if(!$row['versionBindingReviewRequired']){$q=$this->pdo->prepare("SELECT 1 FROM NB_ProgramAmendment WHERE `$id`=? AND action='Published' LIMIT 1");$q->execute([(int)$row['id']]);$row['versionBindingReviewRequired']=(bool)$q->fetchColumn();}}catch(PDOException$e){if((int)($e->errorInfo[1]??0)!==1146)throw$e;}}
        }unset($row);
        // Offer reviewed program identities only; existing declarations are read separately.
        return $this->catalog[$kind]=array_values(array_filter($rows,static fn($row)=>$row['definition']!==null||!empty($row['versionBindingReviewRequired'])));
    }
    public function program(string $kind,int $id): ?array
    {
        foreach($this->catalog($kind) as $row)if((int)$row['id']===$id)return $row;return null;
    }
    public function declarations(string $kind): array
    {
        [$table,$id,$name,$link]=self::kind($kind);$q=$this->pdo->prepare("SELECT p.$id id,p.$name name,l.date_Of_Choice FROM `$link` l JOIN `$table` p ON p.$id=l.$id WHERE l.student_ID=? ORDER BY l.date_Of_Choice,p.$id");$q->execute([$this->sid]);return $q->fetchAll();
    }
    public function legacyRequirements(string $kind,int $id): array
    {
        self::kind($kind);return []; // Missing legacy evidence remains review-required; no absent-table query.

    }
    public function reason(string $kind,int $id): ?string
    {
        $student=$this->student();if(!$student)return 'Your student record could not be found.';
        if(!($this->writesEnabled??student_programs_enabled($this->pdo)))return 'Program additions are not available yet.';
        $program=$this->program($kind,$id);if(!$program)return 'The selected program could not be found.';
        if($student['student_Type']!=='Undergraduate'||!$program['definition'])return 'This program needs reviewed academic-level and declaration rules before it can be added online. Contact the registrar.';
        if($reason=$this->consistencyReason())return $reason;
        if(in_array($id,array_map('intval',array_column($this->declarations($kind),'id')),true))return 'You have already declared this '.$kind.'.';
        if($reason=$this->subjectConflictReason($kind,$program['name']))return $reason;
        try{(new Northbridge\Academic\CourseVersions($this->pdo))->program($this->sid,$program['name'],$kind,Northbridge\Academic\program_amendment_current_term(),true);}catch(DomainException){return 'Program version or historical binding evidence needs registrar review.';}
        return null;
    }
    public function subjectConflictReason(string $kind,string $name): ?string
    {
        $other=$kind==='major'?'minor':'major';$subject=Northbridge\Academic\program_subject($name);
        if($subject===null)return null;
        foreach($this->declarations($other)as$declared)if(Northbridge\Academic\program_subject($declared['name'])===$subject)return 'A major and minor in '.$subject.' cannot be declared together. Change the conflicting program or choose a different subject.';
        return null;
    }
    public function conflicts(): array
    {
        return Northbridge\Academic\program_subject_conflicts(array_column($this->declarations('major'),'name'),array_column($this->declarations('minor'),'name'));
    }
    public function consistencyReason(): ?string
    {
        $student=$this->student();if(!$student)return 'Your student record could not be found.';
        $profile=$student['profile_JSON']===null?null:json_decode($student['profile_JSON'],true,512,JSON_THROW_ON_ERROR);
        if(!$profile||($profile['major']??null)!==$student['major_Name'])return 'Your primary program record needs registrar review.';
        $majors=$this->declarations('major');$minors=$this->declarations('minor');
        if($student['student_Type']==='Undergraduate'&&$student['major_ID']===null){
            $q=$this->pdo->prepare('SELECT dept_ID FROM Undergraduate WHERE student_ID=?');$q->execute([$this->sid]);$department=$q->fetch();
            return $department&&$department['dept_ID']===null&&array_key_exists('major',$profile)&&$profile['major']===null&&!$majors&&empty($profile['additionalMajors'])&&empty($profile['concentration'])&&((empty($profile['minor'])&&!$minors)||in_array($profile['minor']??null,array_column($minors,'name'),true))?null:'Your undeclared undergraduate record needs registrar review.';
        }
        if((empty($profile['minor'])&&$minors)||!in_array($student['major_Name'],array_column($majors,'name'),true)||(!empty($profile['minor'])&&!in_array($profile['minor'],array_column($minors,'name'),true)))return 'Your program declarations need registrar review.';
        foreach(['major'=>$majors,'minor'=>$minors] as $type=>$rows){$key=$type==='major'?'additionalMajors':'additionalMinors';if(isset($profile[$key])){$want=array_values(array_diff(array_column($rows,'name'),[$profile[$type]??null]));$actual=$profile[$key];if(!is_array($actual))return 'Your program declarations need registrar review.';sort($want);sort($actual);if($want!==$actual)return 'Your program declarations need registrar review.';}}
        return null;
    }
    public function add(string $kind,int $id): void
    {
        [$table,$column,,$link]=self::kind($kind);
        throw new StudentProgramDenied('Use the authenticated program selection form to confirm your declaration.');
    }
}
