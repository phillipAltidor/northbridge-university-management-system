<?php
declare(strict_types=1);
require_once __DIR__.'/academic-portal.php';
require_once __DIR__.'/academic-timeline.php';
require_once __DIR__.'/academic/course-versions.php';
require_once __DIR__.'/schedule.php';

final class StudentUniversity
{
    private ?array $catalog=null;
    public function __construct(private PDO $pdo){}
    public function identity(int $sid): ?array
    {
        $q=$this->pdo->prepare("SELECT s.student_Type FROM Student s JOIN User u ON u.user_ID=s.student_ID WHERE s.student_ID=? AND u.user_Type='Student'");$q->execute([$sid]);return $q->fetch()?:null;
    }
    public function departments(): array
    {
        return $this->pdo->query("SELECT d.dept_ID,d.dept_Name,d.Email,d.Phone_No,d.dept_Manager,b.Bldg_Name,r.room_Number,CONCAT_WS(' ',u.first_Name,NULLIF(u.middle_Name,''),u.last_Name) chair_Name FROM Department d LEFT JOIN Faculty f ON f.faculty_ID=d.chair_ID LEFT JOIN User u ON u.user_ID=f.faculty_ID LEFT JOIN Office o ON o.office_ID=d.office_ID LEFT JOIN Room r ON r.room_ID=o.office_ID LEFT JOIN Building b ON b.Bldg_ID=r.Bldg_ID ORDER BY d.dept_Name,d.dept_ID")->fetchAll();
    }
    public function courses(): array
    {
        if($this->catalog!==null)return $this->catalog;
        $rebuilt=academic_portal_enabled($this->pdo);
        $rule=Northbridge\Academic\CourseVersions::prerequisiteRuleSql();
        $extra=$rebuilt?"n.definition_JSON,$rule AS rule_JSON":'NULL definition_JSON,NULL rule_JSON';
        $join=$rebuilt?'LEFT JOIN NB_AcademicCourse n ON n.course_ID=c.course_ID':'';
        $rows=$this->pdo->query("SELECT c.course_ID,c.course_Name,c.course_Credits,c.course_DSC,c.course_Type,c.dept_ID,d.dept_Name,$extra FROM Course c JOIN Department d ON d.dept_ID=c.dept_ID $join")->fetchAll();
        foreach($rows as &$row){$row['definition']=$row['definition_JSON']===null?null:json_decode($row['definition_JSON'],true,512,JSON_THROW_ON_ERROR);$row['rule']=$row['rule_JSON']===null?null:json_decode($row['rule_JSON'],true,512,JSON_THROW_ON_ERROR);unset($row['definition_JSON'],$row['rule_JSON']);$row['code']=$row['definition']['courseCode']??$row['course_ID'];$row['version']=$row['definition']['catalogVersion']??null;$row['versionKey']=$row['definition']['key']??null;}
        unset($row);
        // Reuse the graduate mapping reader; never synthesize undergraduate definitions.
        require_once __DIR__.'/student-course-catalog.php';$graduate=[];foreach((new StudentCourseCatalog($this->pdo))->courses()as$g)if($g['course_Type']==='Graduate'||($g['projectLegacyRevision']??false))$graduate[$g['course_ID']]=$g;
        foreach($rows as&$row)if(isset($graduate[$row['course_ID']]))foreach(['code','version','versionKey','sourceLabel','metadataReviewed','reviewRequired','ruleText','effectiveTerm','lastTerm','projectLegacyRevision']as$k)if(array_key_exists($k,$graduate[$row['course_ID']]))$row[$k]=$graduate[$row['course_ID']][$k];
        unset($row);usort($rows,static fn($a,$b)=>[$a['code'],$a['version']??'',$a['course_ID']]<=>[$b['code'],$b['version']??'',$b['course_ID']]);return $this->catalog=$rows;
    }
    public function filter(array $rows,int $department,string $level,string $view,string $query='',string $edition='2026-2027'): array
    {
        if(!in_array($level,['Undergraduate','Graduate','all'],true)||!in_array($view,['current','all'],true))throw new InvalidArgumentException('Invalid catalog scope.');
        $query=mb_strtolower(trim($query));$compact=preg_replace('/[\s-]+/u','',$query);
        return array_values(array_filter($rows,static function($r)use($department,$level,$view,$query,$compact,$edition){
            if($department&&(int)$r['dept_ID']!==$department)return false;
            if($level!=='all'&&$r['course_Type']!==$level)return false;
            // Preserve legacy facts; reviewed graduate versions retain explicit effective boundaries.
            if($view==='current'&&$r['course_Type']==='Undergraduate'&&$r['version']!==null&&($r['version']!==$edition||!StudentCourseCatalog::effective($r['effectiveTerm']??null,StudentCourseCatalog::term())))return false;
            if($view==='current'&&$r['course_Type']==='Graduate'&&(($r['metadataReviewed']??false)||($r['projectLegacyRevision']??false))&&($r['version']!==$edition||!StudentCourseCatalog::effective($r['effectiveTerm'],StudentCourseCatalog::term())||isset($r['lastTerm'])&&(Northbridge\Graduate\CourseVersion::referenceTerm(StudentCourseCatalog::term())??0)>$r['lastTerm']))return false;
            return $query===''||str_contains(mb_strtolower($r['code'].' '.$r['course_ID'].' '.$r['course_Name']),$query)||($compact!==''&&str_contains(mb_strtolower($r['code']),$compact));
        }));
    }
    public function legacyPrerequisites(string $course): array
    {
        $q=$this->pdo->prepare("SELECT 1 FROM NB_CourseDraft WHERE published_Course_ID=? AND state='Published' AND payload_JSON->>'$.projectReason' IS NOT NULL");$q->execute([$course]);if($q->fetchColumn()){try{$state=(new LegacyCourseBaseline($this->pdo))->state($course);if($state)$course=$state['root'];}catch(DomainException){return[];}}
        $q=$this->pdo->prepare('SELECT p.prerequisite_course_ID,c.course_Name,p.min_Grade_Req FROM Course_Prerequisite p JOIN Course c ON c.course_ID=p.prerequisite_course_ID WHERE p.course_ID=? ORDER BY p.prerequisite_course_ID');$q->execute([$course]);return $q->fetchAll();
    }
    public function semesters(): array
    {
        $rows=$this->pdo->query('SELECT semester_ID,semester_Name FROM Semester')->fetchAll();$timeline=require __DIR__.'/../config/academic-timeline.php';
        foreach($rows as &$r){$known=preg_match('/^(Spring|Fall) [0-9]{4}$/D',$r['semester_Name'])===1;$r['order']=$known?academic_semester_order($r['semester_Name']):PHP_INT_MAX;$r['status']=$r['semester_Name']===$timeline['current_semester']?'Current semester':($r['semester_Name']===$timeline['next_semester']?'Next semester':($known?academic_semester_status($r['semester_Name']):'Not configured'));}unset($r);
        usort($rows,static fn($a,$b)=>[$a['order'],$a['semester_ID']]<=>[$b['order'],$b['semester_ID']]);return $rows;
    }
    public function buildings(): array
    {
        return $this->pdo->query('SELECT b.Bldg_ID,b.Bldg_Name,b.building_Usage,(SELECT COUNT(*) FROM Room r WHERE r.Bldg_ID=b.Bldg_ID) room_Count FROM Building b ORDER BY b.Bldg_Name,b.Bldg_ID')->fetchAll();
    }
}

/** Explicit grouping preserves AND/OR, concurrency, grade floors and unresolved evidence. */
function student_university_prerequisite(array $rule,?callable $describeCourse=null): string
{
    $type=$rule['type']??'';
    if(in_array($type,['course','approved-transfer-course'],true)){
        $description=$describeCourse===null?null:$describeCourse($rule);
        $course=$description??$rule['courseCode']??'Course needs review';
        $grade=$rule['minimumBaseGrade']??$rule['minimumGrade']??null;
        $edition=$description===null&&isset($rule['catalogVersion'])?' ('.$rule['catalogVersion'].' version)':'';
        return ($type==='approved-transfer-course'?'Approved transfer equivalent of ':'').$course.($grade!==null?' with '.$grade.' or higher':'').$edition;
    }
    return match($type){
        'and','or'=>'('.implode($type==='and'?' AND ':' OR ',array_map(static fn(array $part)=>student_university_prerequisite($part,$describeCourse),$rule['rules']??[])).')',
        'corequisite-condition','completed-or-concurrent-condition'=>'Complete before or take alongside: '.student_university_prerequisite($rule['rule'],$describeCourse),
        'no-course-prerequisites'=>(($rule['sourceExplicitlyStatesNone']??false)||($rule['basis']??'')==='No prerequisite or corequisite is listed in the supplied complete catalog entry.')?'No course prerequisites are listed in the reviewed catalog entry.':'Prerequisite source review is required.',
        'completed-writing-proficiency'=>'Completed '.implode(' and ',array_map(static fn($c)=>['CompositionI'=>'Composition I','CompositionII'=>'Composition II'][$c]??$c,$rule['components']??['CompositionI','CompositionII'])).' with '.($rule['minimumCourseGrade']??'C').' or higher',
        'proficiency','completed-or-concurrent-proficiency'=>($type==='completed-or-concurrent-proficiency'?'Completed or concurrent: ':'Completed ').(['ECI'=>'Composition I proficiency','ECII'=>'Composition II proficiency','MATH_PROFICIENCY'=>'mathematics proficiency','CompositionI'=>'Composition I proficiency','CompositionII'=>'Composition II proficiency','EMS'=>'Composition I and II proficiency','writing'=>'writing proficiency'][$rule['key']??'']??'proficiency requiring source review'),
        'standing-in-program'=>($rule['standing']??'Required').' standing or higher in '.(['CIS'=>'Computer and Information Science','MIS'=>'Management Information Systems'][$rule['program']]??$rule['program']),
        'minimum-earned-credits'=>($rule['minimum']??'?').' earned credits',
        'earned-subject-credits'=>($rule['minimum']??'?').' earned '.($rule['subject']??'specified subject').' credits',
        'minimum-institutional-gpa'=>'Institutional GPA of '.($rule['minimum']??'?').' or higher',
        'approval'=>'Recorded permission from '.str_replace('-',' ',$rule['authority']??'the required academic authority'),
        'scoped-evidence'=>'Recorded academic approval required: '.str_replace(['-','_',':'],' ',$rule['scope']??'academic evidence'),
        'completed-laboratory-science'=>'Completed laboratory science with reviewed laboratory evidence',
        'subject-course-count'=>($rule['minimumCourses']??'?').' distinct '.($rule['subject']??'specified subject').' course(s), level '.($rule['minimumLevel']??0).'–'.($rule['maximumLevel']??99999).(isset($rule['minimumGrade'])?' with '.$rule['minimumGrade'].' or higher':''),
        'program-field'=>'A declared major or minor in '.implode(' OR ',$rule['eligibleFields']??[]),
        default=>'Academic source review required'.(!empty($rule['reason'])?': '.$rule['reason']:'.'),
    };
}
