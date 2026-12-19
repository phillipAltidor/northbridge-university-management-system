<?php
declare(strict_types=1);
namespace Northbridge\Academic;
require_once __DIR__.'/curriculum-evaluator.php';
require_once __DIR__.'/rebuild-prerequisites.php';
require_once __DIR__.'/registration-plan.php';
require_once dirname(__DIR__).'/academic-timeline.php';

/** Server-side adapter. No student/evidence fields are accepted from HTTP input. */
require_once __DIR__.'/course-attributes.php';
require_once __DIR__.'/course-versions.php';
require_once __DIR__.'/grade-corrections.php';

final class RebuildRegistrar
{
    private array $courses=[];
    private array $programs=[];
    private array $metadata=[];
    private array $institutional=[];
    private array $ge=[];
    private array $registrationPlans=[];
    public function __construct(private \PDO $pdo)
    {
        $prerequisiteRule=CourseVersions::prerequisiteRuleSql();
        foreach ($pdo->query("SELECT n.course_ID,n.version_Key,n.definition_JSON,n.properties_JSON,$prerequisiteRule AS rule_JSON,c.course_Name relational_Title,c.course_Credits relational_Credits,c.course_Type relational_Type FROM NB_AcademicCourse n JOIN Course c ON c.course_ID=n.course_ID") as $row) {
            $definition=json_decode($row['definition_JSON'],true,512,JSON_THROW_ON_ERROR);
            $rule=json_decode($row['rule_JSON'],true,512,JSON_THROW_ON_ERROR);
            if(!is_array($definition)||!is_string($definition['courseCode']??null)||!is_string($definition['catalogVersion']??null)||!is_numeric($definition['credits']??null)||!is_array($rule)||!is_string($rule['type']??null))throw new \RuntimeException('Reviewed course metadata requires registrar repair.');
            if(!is_string($definition['title']??null)||$definition['title']!==$row['relational_Title']||(float)$definition['credits']!==(float)$row['relational_Credits']||$row['relational_Type']!=='Undergraduate')throw new \RuntimeException('Reviewed course projection differs from Course schema data.');
            $this->courses[$row['course_ID']]=['definition'=>$definition,'versionKey'=>$row['version_Key'],
                'rule'=>$rule,
                'properties'=>$row['properties_JSON']===null?null:json_decode($row['properties_JSON'],true,512,JSON_THROW_ON_ERROR)];
        }
        foreach ($pdo->query('SELECT definition_JSON FROM NB_AcademicProgram') as $row) {$program=json_decode($row['definition_JSON'],true,512,JSON_THROW_ON_ERROR);$this->programs[$program['program']]=$program;}
        $directory=dirname(__DIR__,2).'/database/staging/academic-alignment/rules/';
        $read=static fn($name)=>json_decode(file_get_contents($directory.$name),true,512,JSON_THROW_ON_ERROR);
        // MySQL's binary JSON reorders object keys. Restore the reviewed path
        // order after semantic equality checking so equally ranked partial
        // allocations do not depend on database object serialization order.
        foreach ($read('curricula.json')['programs'] as $program) {
            $name=$program['program'];
            if (!isset($this->programs[$name]) || $this->programs[$name]!=$program) throw new \RuntimeException('Database curriculum differs from the reviewed catalog.');
            $this->programs[$name]=$program;
        }
        foreach ($read('course-metadata.json')['courses'] as $row) $this->metadata[$row['courseCode']]=$row;
        $this->institutional=$read('institutional-rules.json');
        foreach ($read('general-education-mappings.json')['rows'] as $row) if (!$row['lectureLabBundleCandidate']) $this->ge[$row['sourceCourseCode']][]=$row;
    }
    public static function coursePropertiesForTerm(?array $properties, int $term): ?array
    {
        return CourseAttributes::forTerm($properties,$term);
    }
    private function evidence(string $scope,int $sid,array $extra=[]): array
    {
        return $extra+['status'=>'approved','scope'=>$scope,'studentId'=>$sid,'approvalId'=>'NB-derived-'.hash('sha256',$sid.':'.$scope),'approvedBy'=>'Northbridge source-backed registrar adapter','approvedAt'=>'2026-11-07'];
    }
    public function student(int $sid,bool $includeForecast=false,bool $forRegistration=false): ?array
    {
        \grade_correction_assert_integrity($this->pdo,$sid);
        $integrity=$this->pdo->prepare('SELECT 1 FROM Student_History h JOIN Course_Section cs USING(CRN) WHERE h.student_ID=? AND (h.course_ID<>cs.course_ID OR h.semester_ID<>cs.semester_ID) LIMIT 1');$integrity->execute([$sid]);if($integrity->fetchColumn())return null;
        $q=$this->pdo->prepare('SELECT profile_JSON FROM NB_AcademicStudent WHERE student_ID=?');$q->execute([$sid]);$value=$q->fetchColumn();
        if ($value===false) return null;
        $person=json_decode($value,true,512,JSON_THROW_ON_ERROR);
        $student=['studentId'=>$sid,'program'=>$person['major'],'minor'=>$person['minor'],'concentration'=>$person['concentration'],
            'isTransferStudent'=>false,'registrarEvidence'=>$person['registrarEvidence']??[],
            'approvals'=>$person['degreeApprovals']??[],'attempts'=>[],'proficiencies'=>[],'geApprovals'=>[]];
        $sql="SELECT h.course_ID,h.semester_ID,h.Grade,s.semester_Name,h.CRN FROM Student_History h JOIN Semester s ON s.semester_ID=h.semester_ID WHERE h.student_ID=?
              UNION ALL SELECT cs.course_ID,e.semester_ID,e.Grade,s.semester_Name,e.CRN FROM Enrollment e JOIN Course_Section cs ON cs.CRN=e.CRN JOIN Semester s ON s.semester_ID=e.semester_ID WHERE e.student_ID=? AND NOT EXISTS(SELECT 1 FROM Student_History h WHERE h.student_ID=e.student_ID AND h.CRN=e.CRN) ORDER BY semester_Name,course_ID";
        $q=$this->pdo->prepare($sql);$q->execute([$sid,$sid]);
        $timeline=require dirname(__DIR__,2).'/config/academic-timeline.php';
        $currentOrder=\academic_semester_order($timeline['current_semester']);
        $registrationGrades=null;
        foreach ($q as $i=>$row) {
            $order=\academic_semester_order($row['semester_Name']);
            if (!$includeForecast && $order>$currentOrder) continue;
            // Prerequisite eligibility may use a reviewed final release before
            // separate semester-wide credit processing.
            if ($order===$currentOrder && $forRegistration && $row['Grade']!==null) {
                $registrationGrades??=$this->currentRegistrationGrades($sid);
                $row['Grade']=$registrationGrades[(int)$row['CRN']]??null;
            } elseif ($order>=$currentOrder) {
                $row['Grade']=null;
            }
            $entry=$this->courses[$row['course_ID']]??null;
            if (!$entry) throw new \RuntimeException('Unversioned course in rebuilt student record.');
            $c=$entry['definition'];$code=$c['courseCode'];[$season,$year]=explode(' ',$row['semester_Name']);$term=(int)($year.($season==='Fall'?'09':'02'));
            $attempt=['courseId'=>$row['course_ID'],'versionKey'=>$entry['versionKey'],'semesterId'=>(int)$row['semester_ID'],'requiresVersionScope'=>($c['origin']??null)==='northbridge-version','courseCode'=>$code,'catalogVersion'=>$c['catalogVersion'],'status'=>$row['Grade']===null?'in-progress':'completed',
                'grade'=>$row['Grade'],'credits'=>$c['credits'],'origin'=>'local','termOrder'=>$term,'attemptOrder'=>$i+1];
            $facts=self::coursePropertiesForTerm($entry['properties'],$term);
            if ($facts===null) {
                $attempt['liberalArts']=null;
                $attempt['upperDivision']=null;
                $attempt['attributeReviewStatus']=CourseAttributes::reviewStatus($entry['versionKey'],$term);
            }
            if ($facts!==null) {
                if ($facts['courseCode']!==$code || $facts['catalogVersion']!==$c['catalogVersion']) throw new \RuntimeException('Course/version attribute mismatch.');
                $attempt+=array_intersect_key($facts,array_flip(['upperDivision','level','liberalArts','classifications','labBearing']));
                $attempt['attributeApproval']=$this->evidence('attributes:'.$code,$sid,['sourceReference'=>$facts['sectionAttributeEvidenceSHA256']]);
            }
            $student['attempts'][]=$attempt;
        }
        usort($student['attempts'],static fn($a,$b)=>[$a['termOrder'],$a['courseCode'],$a['catalogVersion']]<=>[$b['termOrder'],$b['courseCode'],$b['catalogVersion']]);
        foreach ($student['attempts'] as $index=>&$attempt) $attempt['attemptOrder']=$index+1;
        unset($attempt);
        $completed=(new Transcript($student['attempts']))->latest();$student['completedStandingCredits']=0;
        foreach ($completed as $code=>$a) if (Transcript::meets($a,null)===true) {
            $student['completedStandingCredits']+=$a['credits'];
            foreach (['CompositionI'=>'EL1000','CompositionII'=>'EL2216'] as $key=>$required) if ($code===$required) $student['proficiencies'][$key]=$this->evidence('proficiency:'.$key,$sid,['basis'=>'course','courseCode'=>$code,'completed'=>true,'grade'=>$a['grade'],'termOrder'=>$a['termOrder']]);
            if (isset($this->ge[$code])) $student['geApprovals'][]=$this->evidence('ge:'.$code,$sid,['courseCode'=>$code,'domains'=>array_values(array_unique(array_column($this->ge[$code],'domain'))),'cohortAndEffectiveDateReviewed'=>true,'sourceReference'=>array_column($this->ge[$code],'sourceURL'),'applicationPolicy'=>'Owner-authorized new GE requirements across fictional rebuilt history.']);
        }
        // Keep primary context intact; current declarations can satisfy program-based
        // registration rules only from their recorded declaration term onward.
        $q=$this->pdo->prepare('SELECT m.major_Name name,sm.date_Of_Choice chosen FROM Student_Major sm JOIN Major m ON m.major_ID=sm.major_ID WHERE sm.student_ID=? UNION ALL SELECT m.minor_Name,sm.date_Of_Choice FROM Student_Minor sm JOIN Minor m ON m.minor_ID=sm.minor_ID WHERE sm.student_ID=?');$q->execute([$sid,$sid]);
        $today=(new \DateTimeImmutable('now',new \DateTimeZone('America/New_York')))->format('Y-m-d');$student['declaredPrograms']=[];
        foreach($q as $declaration)if($declaration['chosen']<=$today){$year=(int)substr($declaration['chosen'],0,4);$month=(int)substr($declaration['chosen'],5,2);$student['declaredPrograms'][]=['name'=>$declaration['name'],'termOrder'=>$year*100+($month>=7?9:2)];}
        $admission=$student['registrarEvidence']['school-of-education-admission']??null;
        if ($admission && ($admission['status']??null)==='approved' && ($admission['studentId']??null)===$sid) $student['approvals']['school-of-education-admission']=$admission;
        return $student;
    }
    private function currentRegistrationGrades(int $sid): array
    {
        require_once dirname(__DIR__).'/faculty-grades.php';
        $database=(string)$this->pdo->query('SELECT DATABASE()')->fetchColumn();
        $now=\academic_today();
        $grades=[];
        foreach (\grade_release_rows($this->pdo,$sid) as $release) {
            $evidence=json_decode($release['evidence_JSON'],true);
            if (($evidence['policy']['revision']??null)!==\FinalGradePolicy::WINDOWED_REVISION) continue;
            if ($release['history_Grade']!==null && $release['history_Grade']===$release['enrollment_Grade']
                && \FinalGradePolicy::proof($release,$database,$now,$release['Grade'])) {
                $grades[(int)$release['CRN']]=$release['history_Grade'];
            }
        }
        return $grades;
    }
    public function evaluateStudent(int $sid): ?array
    {
        $student=$this->student($sid);if ($student===null) return null;
        $resolver=new CourseVersions($this->pdo);$term=\academic_semester_order((require dirname(__DIR__,2).'/config/academic-timeline.php')['current_semester']);$timeline=require dirname(__DIR__,2).'/config/academic-timeline.php';preg_match('/^(Spring|Fall) ([0-9]{4})$/',$timeline['current_semester'],$m);$term=(int)($m[2].($m[1]==='Fall'?'09':'02'));
        try{$rights=$resolver->program($sid,$student['program'],'major',$term);}catch(\DomainException){return ['majorEvaluation'=>Result::make('review-required','Catalog rights require review.'),'minorEvaluation'=>null,'completedCredits'=>$student['completedStandingCredits']];}
        $metadata=[];foreach($rights['package']['metadata']as$c)$metadata[$c['courseCode']]=$c;
        $engine=new CurriculumEvaluator($metadata,$rights['package']['programs']);$major=$engine->evaluate($rights['program'],$resolver->scopeStudent($student,$rights),$rights['package']['institutional']);
        if($major['selectedCourses']??[]){$student['majorCourseCodes']=$major['selectedCourses'];$student['majorAllocationApproval']=$this->evidence('major-allocation',$sid,['basis'=>'actual completed-course evaluator allocation']);}
        $minor=null;if($student['minor']){try{$rights=$resolver->program($sid,$student['minor'],'minor',$term);$metadata=[];foreach($rights['package']['metadata']as$c)$metadata[$c['courseCode']]=$c;$minor=(new CurriculumEvaluator($metadata,$rights['package']['programs']))->evaluate($rights['program'],$resolver->scopeStudent($student,$rights),$rights['package']['institutional']);}catch(\DomainException){$minor=Result::make('review-required','Minor catalog rights require review.');}}
        return ['majorEvaluation'=>$major,'minorEvaluation'=>$minor,'completedCredits'=>$student['completedStandingCredits']];
    }
    public function prerequisite(int $sid,string $localCourse,int $targetTerm): array
    {
        $student=$this->student($sid,true,forRegistration:true);$course=$this->courses[$localCourse]??null;
        if (!$student || !$course) return Result::make('review-required','Versioned student and course records required.');
        $properties=[];foreach ($this->courses as $entry) if ($entry['properties']!==null) $properties[$entry['definition']['courseCode']]=$entry['properties'];
        foreach ($student['attempts'] as $attempt) {
            if (isset($attempt['attributeApproval'], $attempt['labBearing'])) {
                $properties[$attempt['courseCode']]['labBearing']=$attempt['labBearing'];
            }
        }
        return (new RebuildPrerequisiteEvaluator($student,$properties,$targetTerm,$course['versionKey']))->evaluate($course['rule']);
    }
    public function registrationApplicability(int $sid,string $localCourse,int $targetTerm): array
    {
        $entry=$this->courses[$localCourse]??null;if(!$entry)return ['status'=>'review-required','reason'=>'Your degree plan needs registrar review before this course can be added.'];
        $resolver=new CourseVersions($this->pdo);$publication=$resolver->publication($localCourse);
        $cache=$sid.':'.$targetTerm;
        if(!isset($this->registrationPlans[$cache])){
            if(count($this->registrationPlans)>=4)$this->registrationPlans=[];
            $student=$this->student($sid,true);$q=$this->pdo->prepare('SELECT m.major_Name FROM Student s JOIN Major m ON m.major_ID=s.major_ID WHERE s.student_ID=?');$q->execute([$sid]);$primary=$q->fetchColumn();
            if($student&&$student['program']===null)return ['status'=>'review-required','reason'=>'Select an eligible major through Majors and obtain approval before registration degree-plan validation.'];
            if(!$student||$primary!==$student['program'])return ['status'=>'review-required','reason'=>'Your degree plan needs registrar review before this course can be added.'];
            $q=$this->pdo->prepare('SELECT m.major_Name name,sm.date_Of_Choice chosen FROM Student_Major sm JOIN Major m ON m.major_ID=sm.major_ID WHERE sm.student_ID=? UNION ALL SELECT m.minor_Name,sm.date_Of_Choice FROM Student_Minor sm JOIN Minor m ON m.minor_ID=sm.minor_ID WHERE sm.student_ID=?');$q->execute([$sid,$sid]);$programs=[];$today=(new \DateTimeImmutable('now',new \DateTimeZone('America/New_York')))->format('Y-m-d');$catalogPackage=null;$contexts=[];
            foreach($q as$r){$effective=(int)substr($r['chosen'],0,4)*100+((int)substr($r['chosen'],5,2)>=7?9:2);if($r['chosen']>$today||$effective>$targetTerm)continue;$kind=str_contains($r['name'],'Minor')?'minor':'major';try{$right=$resolver->program($sid,$r['name'],$kind,$targetTerm);}catch(\DomainException){return ['status'=>'review-required','reason'=>'Your program catalog binding requires review.'];}$contexts[]=$right;$catalogPackage=$right;$p=$right['program'];$p['selectedConcentration']=$r['name']===$primary?($student['concentration']??null):null;$programs[$r['name']]=$p;}
            if(!isset($programs[$primary]))return ['status'=>'review-required','reason'=>'Your degree plan needs registrar review before this course can be added.'];
            if($publication&&!array_filter($contexts,static fn($r)=>in_array($localCourse,$r['package']['courseRefs'],true)))return ['status'=>'review-required','reason'=>'This course version is not approved for your existing requirement packages.'];
            $scopes=array_unique(array_map(static fn($r)=>$r['key'].'|'.($r['program']['catalogEdition']??$r['package']['edition']),$contexts));
            if(count($scopes)>1){
                $ge=[];foreach($this->ge as$code=>$rows)$ge[$code]=array_values(array_unique(array_column($rows,'domain')));
                foreach($contexts as$right){$map=[];foreach($this->courses as$c){if(!in_array($c['versionKey'],array_keys($right['package']['courseRefs']),true))continue;$facts=self::coursePropertiesForTerm($c['properties'],$targetTerm);$definition=array_replace($c['definition'],$facts??[]);if($facts===null){$definition['liberalArts']=null;$definition['upperDivision']=null;$definition['classifications']=[];$definition['labBearing']=null;$definition['attributeReviewStatus']=CourseAttributes::reviewStatus($c['versionKey'],$targetTerm);}$map[$c['versionKey']]=$definition+['rule'=>$c['rule'],'properties'=>$facts??[]];}
                    $p=$right['program'];$p['selectedConcentration']=$p['program']===$primary?($student['concentration']??null):null;$plan=(new RegistrationPlan($map,[$p],$ge,$student,$targetTerm,(int)$this->institutional['generalEducation']['minimumDistinctCredits'],$p['catalogEdition']??$right['package']['edition']))->choices();$choice=$plan['courses'][$entry['versionKey']]??null;
                    if($choice&&in_array($choice['purpose'],['major-requirement','minor-requirement','prerequisite-preparation','college-writing','general-education','degree-distribution'],true))return ['status'=>'applicable','purpose'=>$choice['purpose'],'program'=>$choice['program']];
                }
                return ['status'=>'review-required','reason'=>'Mixed-catalog elective allocation needs advisor review; your catalogs have not been changed.'];
            }

            $courses=[];
            foreach ($this->courses as $c) {
                if($catalogPackage&&!in_array($c['definition']['key']??$c['versionKey'],$catalogPackage['package']['courseRefs']?array_keys($catalogPackage['package']['courseRefs']):[],true))continue;
                $facts=self::coursePropertiesForTerm($c['properties'],$targetTerm);
                $definition=array_replace($c['definition'],$facts??[]);
                if ($facts===null) {
                    $definition['liberalArts']=null;
                    $definition['upperDivision']=null;
                    $definition['classifications']=[];
                    $definition['labBearing']=null;
                    $definition['attributeReviewStatus']=CourseAttributes::reviewStatus($c['versionKey'],$targetTerm);
                }
                $courses[$c['versionKey']]=$definition+['rule'=>$c['rule'],'properties'=>$facts??[]];
            }
            $ge=[];foreach($this->ge as$code=>$rows)$ge[$code]=array_values(array_unique(array_column($rows,'domain')));
            $this->registrationPlans[$cache]=(new RegistrationPlan($courses,array_values($programs),$ge,$student,$targetTerm,(int)$this->institutional['generalEducation']['minimumDistinctCredits'],$catalogPackage['program']['catalogEdition']??$catalogPackage['package']['edition']??'2026-2027'))->choices();
        }
        $choice=$this->registrationPlans[$cache]['courses'][$entry['versionKey']]??null;
        if($choice)return ['status'=>'applicable','purpose'=>$choice['purpose'],'program'=>$choice['program']];
        if(isset($this->registrationPlans[$cache]['reviewCourses'][$entry['versionKey']]))return ['status'=>'review-required','reason'=>'Course classifications for this term need advisor review before this course can satisfy a degree distribution requirement.'];
        if($this->registrationPlans[$cache]['evidenceReviewRequired']??false)return ['status'=>'review-required','reason'=>'Unresolved academic evidence affects your remaining degree requirements. Advisor review is required for this option.'];
        if($this->registrationPlans[$cache]['unreviewedNodes'])return ['status'=>'review-required','reason'=>'Your remaining degree options need advisor review before this course can be added.'];
        return ['status'=>'not-applicable','reason'=>'This course does not apply to your remaining degree requirements, preparation or permitted electives. Contact your advisor if you need an exception.'];
    }
}
