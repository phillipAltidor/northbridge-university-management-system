<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/CourseVersion.php';
require_once __DIR__.'/Repository.php';
require_once __DIR__.'/Readiness.php';
require_once __DIR__.'/Catalog.php';require_once __DIR__.'/ProjectPolicy.php';
require_once __DIR__.'/CreditRecording.php';

final class Registrar
{
    public function __construct(private \PDO $pdo, private int $sid) {}
    /** Read-only owner-policy projection. Does not replace registration or clearance authority. */
    public function progression(int $term): array
    {
        require_once __DIR__.'/Progression.php';
        return (new Progression($this->pdo,IsolatedPilot::clock($this->pdo,$this->sid)))->forStudent($this->sid,$term);
    }
    public function audit(int $term): array
    {
        $term=IsolatedPilot::term($this->pdo,$this->sid,$term);
        $context=(new Repository($this->pdo))->context($this->sid,$term);
        if(!$context['program']){$result=['status'=>'review-required','graduationReady'=>false,'reviewReasons'=>[$context['reason']],'checks'=>[],'totals'=>null,'degreeApplicableCredits'=>null];$result['readiness']=Readiness::forStudent($this->pdo,$this->sid,$context,$result);return$result;}
        if(($context['requirements']['progressionPolicyRevision']??null)===ProjectPolicy::VERSION){
            $projection=$this->progression($term);$result=$projection['audit']??['status'=>'review-required','checks'=>[],'reviewReasons'=>$projection['reviewReasons'],'totals'=>null,'degreeApplicableCredits'=>null];
            $result['totals']=$projection['careerTotals'];$result['careerGpa']=$projection['careerTotals']['gpa']??null;$result['degreeGpa']=$projection['degreeTotals']['gpa']??null;
            $result['program']=$context['program'];$result['projection']=$projection;$result['graduationReady']=false;$result['formalClearance']='review-required';$result['clearanceReviewReasons']=['Final graduate clearance authority remains unresolved; no degree is awarded.'];
            $result['totalsReviewRequired']=$projection['careerTotals']===null;$result['syntheticPolicy']=($context['program']['authority']??null)==='synthetic'||($projection['syntheticOperationalPreview']??false);$result['requirementLabels']=[];foreach($result['checks']as$key=>$value)$result['requirementLabels'][$key]=Catalog::requirement($key,$context);$result['readiness']=Readiness::forStudent($this->pdo,$this->sid,$context,$result);return$result;
        }
        $result=Audit::evaluate($context['requirements'],$context['attempts'],$context['policy'],$context['milestones'],$context['status']==='configured')+['program'=>$context['program']];
        if($context['status']!=='configured'){$result['reviewReasons'][]=$context['reason'];$result['totals']=null;}
        $q=$this->pdo->prepare('SELECT * FROM NB_GraduateClearance WHERE assignment_ID=?');$q->execute([$context['assignment']['assignment_ID']]);
        $result=array_replace($result,Evidence::clearance($result,$context,$q->fetchAll()));
        $result['requirementLabels']=[];foreach($result['checks']as$key=>$status)$result['requirementLabels'][$key]=Catalog::requirement($key,$context);
        $result['totalsReviewRequired']=$context['status']!=='configured';
        $result['syntheticPolicy']=($context['program']['authority']??null)==='synthetic';
        $result['readiness']=Readiness::forStudent($this->pdo,$this->sid,$context,$result);
        return $result;
    }
    public function registration(array $section, array $registered, string $action, bool $requirementsOnly=false): array
    {
        $term=Repository::term($section['semester_Name']);
        if($term===null)return ['status'=>'review-required','reasons'=>['Graduate term applicability requires review.']];
        $c=(new Repository($this->pdo))->context($this->sid,$term);
        if($c['status']!=='configured')return ['status'=>'review-required','reasons'=>[$c['reason']]];
        if(!$requirementsOnly&&is_array($c['operationPermissions']??null)){
            try{AcademicOperations::registration($this->pdo,$this->sid,$section,$action);}
            catch(\Throwable){return ['status'=>'review-required','reasons'=>['This graduate registration action requires separate reviewed offering and student authorization.']];}
        }
        $courses=$c['courses'];$target=array_values(array_filter($courses,fn($r)=>$r['relational_Course_ID']===$section['course_ID']&&CourseVersion::applies($r,$term)));
        if(count($target)!==1)return ['status'=>'denied','reasons'=>['This course has no reviewed eligibility in your graduate degree and program version.']];
        $course=$target[0];
        if($action==='register'&&!$requirementsOnly){
            try{
                $range=CreditRecording::range($c['requirements'],$course['course_Key'],$course);
                $variable=Policy::creditUnits($range['minimum'])!==Policy::creditUnits($range['maximum']);
                if(($variable||isset($section['credit_Receipt']))&&($section['credit_Receipt']['courseKey']??null)!==$course['course_Key'])return ['status'=>'review-required','reasons'=>['An exact reviewed variable-credit offering is required before registration.']];
                CreditRecording::validateAmount($section['course_Credits']??$course['credits'],$range);
            }catch(\DomainException){return ['status'=>'review-required','reasons'=>['The offering credit value or course-version evidence requires review.']];}
        }
        if(($c['requirements']['progressionPolicyRevision']??null)===ProjectPolicy::VERSION){
            $projection=$this->progression($term);$reasons=[];
            if($projection['status']!=='calculated')return ['status'=>'review-required','reasons'=>['Graduate progression/source evidence requires review before changing enrollment.']];
            if($action==='register'){
                if(!$requirementsOnly&&self::alreadyRegisteredPhysical($course,$registered))$reasons[]='You are already registered for this graduate course.';
                if(!$requirementsOnly&&in_array($course['course_Key'],$projection['passingRepeatProhibitedCourseKeys']??[],true))$reasons[]='You have already passed this graduate course.';
                if(!$requirementsOnly&&($c['requirements']['courseCreditRules'][$course['course_Key']]['repeatable']??false)===true){
                    $q=$this->pdo->prepare('SELECT e.CRN,e.semester_ID,e.Grade,cs.semester_ID AS section_Semester_ID,cs.course_ID,se.semester_Name,physical.course_Credits FROM Enrollment e JOIN Course_Section cs ON cs.CRN=e.CRN JOIN Semester se ON se.semester_ID=e.semester_ID JOIN Course physical ON physical.course_ID=cs.course_ID WHERE e.student_ID=? AND cs.course_ID=? ORDER BY e.semester_ID,e.CRN');$q->execute([$this->sid,$course['relational_Course_ID']]);
                    $reserved=CreditRecording::enrollments($this->pdo,$q->fetchAll(\PDO::FETCH_ASSOC),$this->sid);
                    $capacity=self::repeatableEligibility($course,$c['requirements'],$c['attempts'],$reserved,$section);
                    if($capacity['status']!=='satisfied')$reasons=array_merge($reasons,$capacity['reasons']);
                    $creditCapacity=self::repeatableCreditEligibility($course,$c['requirements'],$c['attempts'],$reserved,$section);
                    if($creditCapacity['status']!=='satisfied')$reasons=array_merge($reasons,$creditCapacity['reasons']);
                }
                foreach($projection['prerequisites'][$course['course_Key']]??['prerequisites'=>'review-required']as$state)if($state!=='satisfied')$reasons[]=$state==='review-required'?'Graduate prerequisite/corequisite evidence requires advisor review.':'Graduate prerequisites or corequisites are not satisfied.';
            }
            return ['status'=>$reasons?'denied':'satisfied','reasons'=>array_values(array_unique($reasons))];
        }
        $current=[];
        foreach($registered as$r)foreach($courses as$k=>$entry)if($r['course_ID']===$entry['relational_Course_ID'])$current[$k]=true;
        $reasons=[];
        if($action==='register'){
            if(!$requirementsOnly && isset($current[$course['course_Key']]))$reasons[]='You are already registered for this graduate course.';
            $totals=Policy::totals($c['attempts'],$c['policy']);if(!$requirementsOnly && isset($totals['completed'][$course['course_Key']]))$reasons[]='You have already passed this graduate course.';
            foreach(['prerequisites_JSON','corequisites_JSON']as$key){$rule=$course[$key]===null?null:json_decode($course[$key],true,512,JSON_THROW_ON_ERROR);$state=self::rule($rule,$c,$current,$key==='corequisites_JSON');if($state!=='satisfied')$reasons[]=$state==='review-required'?'Graduate prerequisite/corequisite evidence requires advisor review.':'Graduate prerequisites or corequisites are not satisfied.';}
        }
        return ['status'=>$reasons?'denied':'satisfied','reasons'=>array_values(array_unique($reasons))];
    }
    public static function rule(mixed $rule, array $context, array $current, bool $corequisite=false, int $depth=0): string
    {
        if(!is_array($rule)||$depth>64)return 'review-required';$type=$rule['type']??null;
        $fields=match($type){'none'=>['type'],'permission'=>['type','code'],'course'=>['type','courseKey','minimumPoints'],'all','any'=>['type','items'],default=>[]};
        if(!$fields||array_diff(array_keys($rule),$fields))return 'review-required';
        if($type==='none')return 'satisfied';
        if($type==='permission'){
            if(!is_string($rule['code']??null)||trim($rule['code'])==='')return 'review-required';
            if(($context['milestones'][$rule['code']]??null)==='approved')return 'satisfied';
            // A known, approved programme rule can be unmet without making the
            // entire career's calculation policy unknown. The target stays denied.
            foreach($context['requirements']['permissionDefinitions']??[]as$definition)
                if(is_array($definition)&&($definition['code']??null)===$rule['code']&&is_array($definition['requiredCourses']??null)&&is_array($definition['dependsOn']??null))return 'denied';
            return 'review-required';
        }
        if(in_array($type,['all','any'],true)){
            if(!is_array($rule['items']??null)||!array_is_list($rule['items'])||!$rule['items'])return 'review-required';$states=[];foreach($rule['items']as$r)$states[]=self::rule($r,$context,$current,$corequisite,$depth+1);
            if($type==='any'&&in_array('satisfied',$states,true))return 'satisfied';if($type==='all'&&in_array('denied',$states,true))return 'denied';if(in_array('review-required',$states,true))return 'review-required';return $type==='all'?'satisfied':'denied';
        }
        if($type!=='course'||!is_string($rule['courseKey']??null)||trim($rule['courseKey'])===''||!isset($context['courses'][$rule['courseKey']]))return 'review-required';$key=$rule['courseKey'];
        if(!is_numeric($rule['minimumPoints']??null)||!is_finite((float)$rule['minimumPoints'])||(float)$rule['minimumPoints']<0||(float)$rule['minimumPoints']>4)return 'review-required';
        if($corequisite&&isset($current[$key]))return 'satisfied';
        $rows=array_values(array_filter($context['attempts'],fn($a)=>$a['courseKey']===$key));$totals=Policy::totals($rows,$context['policy']);$a=$totals['completed'][$key]??null;
        return $a&&$a['rule']['points']!==null&&$a['rule']['points']>=$rule['minimumPoints']?'satisfied':'denied';
    }
    /** Reserve occurrences, not earned/degree credits. Caller serializes writes with the Student lock. */
    public static function repeatableEligibility(array$course,array$requirements,array$attempts,array$enrollments,array$candidate):array
    {
        $review=static fn()=>['status'=>'review-required','reasons'=>['Your repeatable-course enrollment history requires advisor review.']];
        try{
            $rules=Policy::courseCreditRules($requirements['courseCreditRules']??[]);$key=$course['course_Key']??null;$r=is_string($key)?($rules[$key]??null):null;
            if($r===null||!$r['repeatable'])return['status'=>'satisfied','reasons'=>[],'existingOccurrences'=>null,'projectedOccurrences'=>null];
            $physical=$course['relational_Course_ID']??null;$term=Repository::term($candidate['semester_Name']??'');$semester=$candidate['semester_ID']??null;$crn=$candidate['CRN']??null;
            if(!is_string($physical)||$physical===''||($candidate['course_ID']??null)!==$physical||$term===null||!CourseVersion::applies($course,$term)||!ctype_digit((string)$semester)||(int)$semester<1||!ctype_digit((string)$crn)||(int)$crn<1)return$review();
            $seen=[];$terms=[];$historyTerms=[];$add=static function(int$id,int$section)use(&$seen,&$terms):bool{$idKey=$section.':'.$id;if(isset($seen[$idKey]))return true;if(isset($terms[$id])&&$terms[$id]!==$section)return false;$seen[$idKey]=true;$terms[$id]=$section;return true;};
            foreach($attempts as$a){if(($a['courseKey']??null)!==$key)continue;$id=$a['semesterId']??null;$section=$a['crn']??$a['CRN']??null;
                if($section===null&&is_string($a['attemptId']??null)&&preg_match('/^([1-9][0-9]*):([1-9][0-9]*)$/D',$a['attemptId'],$m)){if((int)$m[2]!==(int)$id)return$review();$section=$m[1];}
                if(!ctype_digit((string)$id)||(int)$id<1||!ctype_digit((string)$section)||(int)$section<1||!is_string($a['originalCourseId']??null)||!$add((int)$id,(int)$section))return$review();$historyTerms[(int)$id]=true;
            }
            foreach($enrollments as$e){if(($e['course_ID']??null)!==$physical)continue;$id=$e['semester_ID']??null;$section=$e['CRN']??null;$order=Repository::term($e['semester_Name']??'');
                if(!ctype_digit((string)$id)||(int)$id<1||!ctype_digit((string)$section)||(int)$section<1||$order===null)return$review();
                if(array_key_exists('section_Semester_ID',$e)&&(int)$e['section_Semester_ID']!==(int)$id)return$review();
                $mirror=isset($seen[(int)$section.':'.(int)$id]);if(!$mirror&&!CourseVersion::applies($course,$order))return$review();
                if(!$add((int)$id,(int)$section))return$review();
            }
            if(isset($historyTerms[(int)$semester]))return['status'=>'denied','reasons'=>['An occurrence of this graduate course is already recorded for this semester.'],'existingOccurrences'=>count($seen),'projectedOccurrences'=>count($seen),'maximumOccurrences'=>$r['maximumOccurrences'],'degreeCreditCapUnchanged'=>true];
            // Replacing an already reserved same-term section consumes one occurrence.
            // Normal duplicate adds are rejected by the graduate registration guard;
            // atomic swap removes the old row before its final add revalidation.
            $existing=count($seen);$projected=$existing+(isset($terms[(int)$semester])?0:1);
            return['status'=>$projected>$r['maximumOccurrences']?'denied':'satisfied',
                'reasons'=>$projected>$r['maximumOccurrences']?['You have reached the reviewed enrollment limit for this repeatable graduate course.']:[],
                'existingOccurrences'=>$existing,'projectedOccurrences'=>$projected,'maximumOccurrences'=>$r['maximumOccurrences'],
                'degreeCreditCapUnchanged'=>true];
        }catch(\DomainException|\TypeError){return$review();}
    }
    public static function alreadyRegisteredPhysical(array$course,array$registered):bool
    {
        $id=$course['relational_Course_ID']??null;if(!is_string($id)||$id==='')return false;
        foreach($registered as$row)if(($row['course_ID']??null)===$id)return true;
        return false;
    }
    /** Reserve actual credit units once per occurrence, including grade mirrors. */
    public static function repeatableCreditEligibility(array $course,array $requirements,array $attempts,array $enrollments,array $candidate):array
    {
        try{
            $r=$requirements['courseCreditRules'][$course['course_Key']]??null;
            if(!is_array($r)||($r['repeatable']??false)!==true)return ['status'=>'satisfied','reasons'=>[]];
            $cap=Policy::creditUnits($r['maximumProgramCredits']);
            // A zero degree-allocation cap is participation-only, not a ban on
            // explicitly published positive-credit seminar offerings. Those are
            // career credits only; range and occurrence ceilings still apply.
            if($cap===0)$cap=Policy::creditUnits($r['maximum'])*$r['maximumOccurrences'];
            $used=[];$term=(int)($candidate['semester_ID']??0);
            $minimum=$requirements['courseMinimumPoints'][$course['course_Key']]??ProjectPolicy::calculation($course['degree_Level']??'Masters')['minimumCoursePoints'];
            $qualifies=static function($grade)use($minimum):bool{if(in_array($grade,['CR','TC'],true))return true;$points=ProjectPolicy::definition()['gradePoints'][$grade??'']??null;return is_numeric($points)&&$grade!=='F'&&$points>=$minimum;};
            foreach($attempts as$a){if(($a['courseKey']??null)!==$course['course_Key']||!$qualifies($a['grade']??null))continue;$id=$a['attemptId']??null;if(!is_string($id)||!preg_match('/^[1-9][0-9]*:[1-9][0-9]*$/D',$id))throw new \DomainException('Occurrence identity required.');$used[$id]=Policy::creditUnits($a['credits']);}
            foreach($enrollments as$e){if(array_key_exists('Grade',$e)&&$e['Grade']!==null&&!in_array($e['Grade'],['I','NR'],true)&&!$qualifies($e['Grade']))continue;$id=$e['CRN'].':'.$e['semester_ID'];$u=Policy::creditUnits($e['course_Credits']);if(isset($used[$id])&&$used[$id]!==$u)throw new \DomainException('Credit mirror mismatch.');$used[$id]=$u;}
            $candidateId=($candidate['CRN']??0).':'.$term;$u=Policy::creditUnits($candidate['course_Credits']??$course['credits']);
            // Atomic swaps remove the old reservation before final validation.
            foreach($enrollments as$e)if((int)$e['semester_ID']===$term)unset($used[$e['CRN'].':'.$term]);
            $used[$candidateId]=$u;$total=array_sum($used);
            return ['status'=>$total>$cap?'denied':'satisfied','reasons'=>$total>$cap?['This would exceed the reviewed total-credit limit for repeatable graduate coursework.']:[],'reservedCredits'=>$total/100,'maximumCredits'=>$cap/100];
        }catch(\DomainException|\TypeError){return ['status'=>'review-required','reasons'=>['Repeatable graduate credit evidence requires review.']];}
    }
    public function prerequisite(string $courseID, string $termName, array $registered): array
    {
        return $this->registration(['course_ID'=>$courseID,'semester_Name'=>$termName],$registered,'register',true);
    }
}
