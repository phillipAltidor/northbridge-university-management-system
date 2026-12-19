<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/Identity.php';
require_once __DIR__.'/CourseVersion.php';
require_once __DIR__.'/Catalog.php';

/** Read-only, reusable compatibility review. A valid plan is never binding authority. */
final class ProgramCompletion
{
    public static function snapshot(\PDO $pdo, int $major, string $degree, ?array $studentIds=null): array
    {
        if ($major < 1 || !in_array($degree, ['Masters','PhD'], true)) throw new \DomainException('Exact graduate cohort required.');
        if($studentIds!==null&&(!$studentIds||count($studentIds)>10000||count(array_unique($studentIds))!==count($studentIds)||count(array_filter($studentIds,static fn($id)=>is_int($id)&&$id>0))!==count($studentIds)))throw new \DomainException('Exact bounded student cohort required.');
        $where=$studentIds===null?'':' AND s.student_ID IN ('.implode(',',array_fill(0,count($studentIds),'?')).')';$args=[$major,$degree==='Masters'?"Master's":'PhD',...($studentIds??[])];
        $q=$pdo->prepare('SELECT s.*,g.Program,g.dept_ID,g.graduate_Student_Type FROM Student s JOIN Graduate_Student g USING(student_ID) WHERE s.major_ID=? AND s.student_Type=\'Graduate\' AND g.Program=?'.$where.' ORDER BY s.student_ID');
        $q->execute($args);$students=$q->fetchAll(\PDO::FETCH_ASSOC);
        if(!$students)throw new \DomainException('No recorded students match this exact graduate cohort.');
        $courseWhere=str_replace('s.student_ID','a.student_ID',$where);
        $q=$pdo->prepare('SELECT DISTINCT c.* FROM Course c JOIN (SELECT h.student_ID,h.course_ID,s.major_ID,g.Program FROM Student_History h JOIN Student s USING(student_ID) JOIN Graduate_Student g USING(student_ID) UNION SELECT e.student_ID,cs.course_ID,s.major_ID,g.Program FROM Enrollment e JOIN Course_Section cs USING(CRN) JOIN Student s USING(student_ID) JOIN Graduate_Student g USING(student_ID)) a ON a.course_ID=c.course_ID WHERE a.major_ID=? AND a.Program=?'.$courseWhere.' ORDER BY c.course_ID');
        $q->execute($args);$courses=[];foreach($q->fetchAll(\PDO::FETCH_ASSOC)as$c)$courses[$c['course_ID']]=$c;
        $programs=[];foreach($pdo->query('SELECT * FROM NB_GraduateProgramVersion')->fetchAll(\PDO::FETCH_ASSOC)as$v)$programs[$v['program_Key']]=$v;
        $versions=[];foreach($pdo->query('SELECT * FROM NB_GraduateCourseVersion')->fetchAll(\PDO::FETCH_ASSOC)as$v)$versions[$v['course_Key']]=$v;
        $links=[];foreach($pdo->query('SELECT * FROM NB_GraduateProgramCourse ORDER BY program_Key,course_Key')->fetchAll(\PDO::FETCH_ASSOC)as$link)$links[$link['program_Key']][$link['course_Key']]=$link;
        return ['legacyMajorId'=>$major,'degreeLevel'=>$degree,'studentCount'=>count($students),'cohortHash'=>Identity::hash($students),'courses'=>$courses,'courseHash'=>Identity::hash($courses),'programVersions'=>$programs,'courseVersions'=>$versions,'programCourses'=>$links];
    }

    public static function validate(array $packet,array $snapshot,int $term):array
    {
        if (($packet['version']??null)!==1 || ($packet['kind']??null)!=='graduate-program-completion-review' || ($packet['executable']??null)!==false || ($packet['academicActivationAllowed']??null)!==false) throw new \DomainException('Review-only completion packet required.');
        foreach(['legacyMajorId','degreeLevel','cohortHash','courseHash']as$k)if(($packet[$k]??null)!==($snapshot[$k]??null))throw new \DomainException('Cohort or physical course evidence is stale.');
        if(!is_int($packet['effectiveTerm']??null)||$term!==$packet['effectiveTerm']||$term<1)throw new \DomainException('Exact effective term required.');
        $pins=$packet['physicalCourses']??null;if(!is_array($pins)||!array_is_list($pins))throw new \DomainException('Exact physical course pins required.');$seen=[];
        foreach($pins as$p){if(!is_array($p))throw new \DomainException('Exact physical course pin required.');$id=$p['courseId']??null;if(!is_string($id)||isset($seen[$id])||!isset($snapshot['courses'][$id])||($p['hash']??null)!==Identity::hash($snapshot['courses'][$id]))throw new \DomainException('Distinct physical identities must be pinned; names are not equivalencies.');$seen[$id]=true;}
        if(count($seen)!==count($snapshot['courses']))throw new \DomainException('Every recorded physical course requires an applicability decision.');
        $target=$packet['target']??null;$mappings=$packet['mappings']??null;if(!is_array($mappings)||!array_is_list($mappings))throw new \DomainException('Explicit mapping list required.');$reasons=[];$versions=[];
        if($target===null){if($mappings)throw new \DomainException('Course mappings cannot exist without an exact program version.');$reasons[]='A Northbridge-specific curriculum and exact program-version approval are required.';}
        else{
            if(!is_array($target)||($target['degreeLevel']??null)!==$snapshot['degreeLevel']||!is_string($target['programKey']??null)||trim($target['programKey'])===''||!preg_match('/^[a-f0-9]{64}$/D',$target['versionHash']??''))throw new \DomainException('Exact degree and immutable program identity required.');
            $published=$snapshot['programVersions'][$target['programKey']]??null;
            if(!$published||($published['degree_Level']??null)!==$snapshot['degreeLevel']||Identity::hash($published)!==$target['versionHash'])throw new \DomainException('Target must match an actual immutable program version; proposals are not published identities.');
            $relationships=self::relationships($target,$published,$snapshot,$term);
            $used=[];
            foreach($mappings as$m){if(!is_array($m)||!is_string($m['courseId']??null))throw new \DomainException('Exact physical mapping identity required.');$id=$m['courseId'];$v=$m['courseVersion']??null;
                if(($m['disposition']??null)==='outside-degree-review'){
                    if(!isset($seen[$id])||isset($used[$id])||!is_string($m['reason']??null)||trim($m['reason'])===''||!is_string($m['sourceReference']??null)||trim($m['sourceReference'])===''||!preg_match('/^[a-f0-9]{64}$/D',$m['evidenceHash']??'')||$v!==null)throw new \DomainException('An outside-degree proposal requires exact evidence and preserves the original attempt.');
                    $used[$id]=true;$reasons[]='Outside-degree applicability is proposed for review; career GPA and original attempts remain separately governed.';continue;
                }
                if(!isset($seen[$id])||isset($used[$id])||!is_array($v)||($v['relational_Course_ID']??null)!==$id||($v['degree_Level']??null)!==$snapshot['degreeLevel']||!CourseVersion::applies($v,$term)||($m['versionHash']??null)!==Identity::hash($v))throw new \DomainException('Mapping requires one exact effective physical course version.');
                if(!is_string($v['course_Key']??null)||trim($v['course_Key'])===''||!array_key_exists('prerequisites_JSON',$v)||!array_key_exists('corequisites_JSON',$v))throw new \DomainException('Complete immutable course version required.');
                if(!isset($snapshot['courseVersions'][$v['course_Key']])||Identity::hash($snapshot['courseVersions'][$v['course_Key']])!==Identity::hash($v))throw new \DomainException('Course version must match its immutable recorded definition.');
                if(!isset($relationships[$v['course_Key']]))throw new \DomainException('A globally published course is not an association with this exact target program.');
                if(Policy::creditUnits($v['credits']??null)!==Policy::creditUnits($snapshot['courses'][$id]['course_Credits']))throw new \DomainException('Credit changes require separate approved equivalency evidence.');
                if(isset($versions[$v['course_Key']]))throw new \DomainException('Multiple physical courses cannot silently share one requirement identity.');$versions[$v['course_Key']]=true;$used[$id]=true;
                foreach(['prerequisites_JSON','corequisites_JSON']as$field){try{$display=Catalog::rule(is_string($v[$field])?json_decode($v[$field],true,512,JSON_THROW_ON_ERROR):null,$snapshot['courseVersions']);if(str_contains($display,'Advisor review required:')||str_contains($display,'Unverified course'))$reasons[]='Prerequisite/corequisite source evidence is unresolved.';}catch(\JsonException){$reasons[]='Prerequisite/corequisite source evidence is unresolved.';}}
            }
            if(count($used)!==count($seen))$reasons[]='Historical course applicability or explicit reviewed equivalency is incomplete.';
            $reasons[]='Existing operator-reviewed identity/version and student-specific binding authority must be validated before activation.';
        }
        return ['status'=>'review-required','technicalContractValid'=>true,'degreeLevel'=>$snapshot['degreeLevel'],'studentsCovered'=>$snapshot['studentCount'],'physicalCoursesPinned'=>count($seen),'courseVersionsChecked'=>count($versions),'reviewReasons'=>array_values(array_unique($reasons)),'recordsChanged'=>0,'operationalActivation'=>false,'graduationReady'=>false];
    }

    /** Exact existing relationships are review evidence, not authority to bind a student. */
    private static function relationships(array $target,array $published,array $snapshot,int $term):array
    {
        $raw=$published['requirements_JSON']??null;
        try{$requirements=is_string($raw)?json_decode($raw,true,512,JSON_THROW_ON_ERROR):null;}catch(\JsonException){$requirements=null;}
        if(!is_array($requirements)||!is_int($requirements['firstTerm']??null)||$requirements['firstTerm']<1||$term<$requirements['firstTerm'])throw new \DomainException('Exact program effective-term evidence is missing or not yet applicable.');
        $required=$requirements['required']??null;$electives=$requirements['electives']??null;
        $keys=static fn($items)=>is_array($items)&&array_is_list($items)&&count(array_filter($items,static fn($v)=>is_string($v)&&trim($v)!==''))===count($items)&&count(array_unique($items))===count($items);
        if(!$keys($required)||!is_array($electives)||!array_is_list($electives))throw new \DomainException('Complete exact target requirement references required.');
        $needed=$required;
        foreach($electives as$pool){if(!is_array($pool)||!$keys($pool['courses']??null)||!is_int($pool['count']??null)||$pool['count']<1||$pool['count']>count($pool['courses']))throw new \DomainException('Exact target elective references required.');$needed=array_merge($needed,$pool['courses']);}
        if(!$needed)throw new \DomainException('Target program requirements are missing.');
        $links=$snapshot['programCourses'][$target['programKey']]??null;
        if(!is_array($links)||!$links||!is_string($target['programCourseHash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$target['programCourseHash'])||Identity::hash($links)!==$target['programCourseHash'])throw new \DomainException('Exact program/course relationship evidence is missing or stale.');
        foreach($links as$key=>$link){
            if(!is_string($key)||!is_array($link)||($link['program_Key']??null)!==$target['programKey']||($link['course_Key']??null)!==$key||!in_array($link['category']??null,['Required','Elective'],true))throw new \DomainException('Exact target program/course relationship differs.');
            $v=$snapshot['courseVersions'][$key]??null;
            if(!is_array($v)||($v['course_Key']??null)!==$key||($v['degree_Level']??null)!==$snapshot['degreeLevel']||!CourseVersion::applies($v,$term))throw new \DomainException('Associated course version is missing, belongs to another degree or is not effective.');
        }
        foreach(array_unique($needed)as$key)if(!isset($links[$key])||$links[$key]['category']!==(in_array($key,$required,true)?'Required':'Elective'))throw new \DomainException('Target requirement is not backed by its exact program/course association.');
        $capstone=$requirements['capstone']??null;
        if($capstone!==null&&(!is_array($capstone)||!is_string($capstone['courseKey']??null)||!in_array($capstone['courseKey'],$needed,true)))throw new \DomainException('Capstone identity is not backed by target requirements.');
        return $links;
    }

    /** Public, nonsensitive explanations; never a substitute for Repository/Identity checks. */
    public static function studentReview(array $facts):?array
    {
        if(!in_array($facts['Program']??null,["Master's",'PhD'],true)||(int)($facts['major_ID']??0)<1)return null;
        $computing=(int)$facts['major_ID']===1;
        return ['status'=>'review-required','heading'=>$computing?'Computer Science curriculum review':'Graduate curriculum and historical applicability review',
            'message'=>$computing?'Your recorded Computer Science program is preserved. Its Northbridge-specific curriculum and historical course mappings require approval. Data Science is a separate degree; no equivalence is approved.':'Your recorded degree level, legacy program label and academic attempts are preserved. An approved exact program version and reviewed historical course mappings are required before academic results or eligibility can be certified. A matching name does not establish program equivalence.',
            'degreeLevel'=>$facts['Program'],'academicActivationAllowed'=>false];
    }

    /** Recorded cohorts, not an inferred list of approved academic degrees. */
    public static function groups(\PDO $pdo,?array $studentIds=null):array
    {
        if($studentIds!==null&&(!$studentIds||count($studentIds)>10000||count(array_unique($studentIds))!==count($studentIds)||count(array_filter($studentIds,static fn($id)=>is_int($id)&&$id>0))!==count($studentIds)))throw new \DomainException('Exact bounded graduate population required.');
        $where=$studentIds===null?'':' AND s.student_ID IN ('.implode(',',array_fill(0,count($studentIds),'?')).')';
        $q=$pdo->prepare("SELECT s.major_ID,m.major_Name,g.Program,g.dept_ID,d.dept_Name,COUNT(*) student_Count,SUM(g.graduate_Student_Type='Full-Time') full_Time_Count,SUM(g.graduate_Student_Type='Part-Time') part_Time_Count FROM Student s JOIN Graduate_Student g USING(student_ID) LEFT JOIN Major m USING(major_ID) LEFT JOIN Department d ON d.dept_ID=g.dept_ID WHERE s.student_Type='Graduate'".$where.' GROUP BY s.major_ID,m.major_Name,g.Program,g.dept_ID,d.dept_Name ORDER BY g.Program,s.major_ID,g.dept_ID');
        $q->execute($studentIds??[]);return $q->fetchAll(\PDO::FETCH_ASSOC);
    }
}
