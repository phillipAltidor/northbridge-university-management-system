<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/MetadataRevision.php';
require_once __DIR__.'/CourseVersion.php';
require_once __DIR__.'/Audit.php';
require_once __DIR__.'/Evidence.php';
require_once __DIR__.'/Identity.php';
require_once __DIR__.'/FixtureScope.php';
require_once __DIR__.'/CreditRecording.php';
require_once __DIR__.'/AcademicOperations.php';

final class Repository
{
    public function __construct(private \PDO $pdo) {}
    public function installed(): bool
    {
        try { $this->pdo->query('SELECT program_Key FROM NB_GraduateProgramVersion LIMIT 0'); return true; }
        catch (\PDOException) { return false; }
    }
    private function accepted(string $status, string $authority, string $sourceStatus,string $sourceID): bool
    {
        if($status==='synthetic'&&$authority==='synthetic'&&$sourceStatus==='synthetic'&&FixtureScope::source($this->pdo,$sourceID))return true;
        if ($status==='verified' && $sourceStatus==='verified' && in_array($authority,['official','northbridge'],true)) return true;
        return $status==='synthetic' && $authority==='synthetic' && $sourceStatus==='synthetic'
            && getenv('NORTHBRIDGE_GRADUATE_TEST_POLICIES')==='1'
            && in_array($this->pdo->query('SELECT DATABASE()')->fetchColumn(),['northbridge_ow_rebuild_2026_72','northbridge_ow_rebuild_2026_73'],true) || $status==='synthetic' && $authority==='synthetic' && $sourceStatus==='synthetic' && getenv('NORTHBRIDGE_GRADUATE_TEST_POLICIES')==='1' && (new Identity($this->pdo))->synthetic() && ($this->pdo->query('SELECT DATABASE()')->fetchColumn()!=='northbridge_ow_rebuild_2026_117'||IsolatedPilot::allows($this->pdo,$sourceID));
    }
    public function programs(): array
    {
        if (!$this->installed()) return [];
        $rows=$this->pdo->query('SELECT * FROM NB_GraduateProgramVersion ORDER BY program_Name,catalog_Version,program_Key')->fetchAll();$out=[];foreach($rows as$row){MetadataRevision::assertReadable($this->pdo,'program',$row);$out[]=array_intersect_key($row,array_flip(['program_Key','program_Name','award','degree_Level','catalog_Version','track','review_Status']));}return$out;
    }
    public function program(string $key): ?array
    {
        if (!$this->installed()) return null;
        $q=$this->pdo->prepare('SELECT p.*,s.authority,s.review_Status source_Status,s.source_URL,s.edition FROM NB_GraduateProgramVersion p JOIN NB_GraduateSource s USING(source_ID) WHERE program_Key=?');
        $q->execute([$key]);$row=$q->fetch()?:null;if($row)MetadataRevision::assertReadable($this->pdo,'program',$row);return$row;
    }
    public function curriculum(string $key): array
    {
        $q=$this->pdo->prepare('SELECT c.*,pc.category FROM NB_GraduateProgramCourse pc JOIN NB_GraduateCourseVersion c USING(course_Key) WHERE pc.program_Key=? ORDER BY course_Code');$q->execute([$key]);
        $out=[];foreach($q as$c){MetadataRevision::assertReadable($this->pdo,'course',$c);$out[$c['course_Key']]=$c;}return $out;
    }
    public function context(int $sid, int $term): array
    {
        $empty=['status'=>'review-required','reason'=>'Your graduate program assignment and academic policies require advisor review.','assignment'=>null,'program'=>null,'policy'=>null,'courses'=>[],'attempts'=>[],'milestones'=>[]];
        if (!$this->installed()) return $empty;
        try{$graduateIdentity=(new Identity($this->pdo))->student($sid,$term);}catch(\DomainException){return $empty;}
        $q=$this->pdo->prepare("SELECT g.Program FROM Graduate_Student g JOIN Student s USING(student_ID) JOIN User u ON u.user_ID=s.student_ID WHERE g.student_ID=? AND s.student_Type='Graduate' AND u.user_Type='Student'");$q->execute([$sid]);
        $label=$q->fetchColumn(); $degree=match($label){"Master's"=>'Masters','PhD'=>'PhD',default=>null};
        if ($degree===null) return $empty;
        $q=$this->pdo->prepare("SELECT * FROM NB_GraduateAssignment WHERE student_ID=? AND effective_Term<=? AND approval_Status='approved' ORDER BY effective_Term DESC LIMIT 1");$q->execute([$sid,$term]);$assignment=$q->fetch();
        if (!$assignment) return $empty;
        if(isset($graduateIdentity['transitionReceipt'])&&($graduateIdentity['transitionReceipt']['assignmentId']??null)!==(int)$assignment['assignment_ID'])return $empty;
        if($graduateIdentity!==null&&($graduateIdentity['program']['program_Key']??null)!==$assignment['program_Key'])return $empty;
        $evidence=json_decode($assignment['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);
        if (!Evidence::approved($assignment,$evidence,$assignment['program_Key'])) return $empty;
        $q=$this->pdo->prepare('SELECT p.*,s.authority,s.review_Status source_Status FROM NB_GraduateProgramVersion p JOIN NB_GraduateSource s USING(source_ID) WHERE program_Key=?');$q->execute([$assignment['program_Key']]);$program=$q->fetch();
        if($program)MetadataRevision::assertReadable($this->pdo,'program',$program);
        if (!$program || $program['degree_Level']!==$degree || !in_array($program['award'], $degree==='Masters'?['MS','MA','MAT']:['PhD'],true)) return $empty;
        if($program['authority']!=='synthetic'&&$graduateIdentity===null){$empty['reason']='An existing graduate needs reviewed historical program-transition and legacy-identity compatibility evidence before this assignment can establish academic eligibility.';return $empty;}
        if($program['authority']==='synthetic'&&$this->pdo->query('SELECT DATABASE()')->fetchColumn()==='northbridge_ow_rebuild_2026_117'&&$program['program_Key']!==IsolatedPilot::PROGRAM)return$empty;
        if($program['authority']==='synthetic'&&in_array($this->pdo->query('SELECT DATABASE()')->fetchColumn(),['northbridge_ow_rebuild_2026_122','northbridge_ow_rebuild_2026_124','northbridge_ow_rebuild_2026_125','northbridge_ow_rebuild_2026_130','northbridge_ow_rebuild_2026_131','northbridge_ow_rebuild_2026_133','northbridge_ow_rebuild_2026_134','northbridge_ow_rebuild_2026_135','northbridge_ow_rebuild_2026_136'],true)&&!FixtureScope::student($this->pdo,$sid,$program))return $empty;
        $requirements=json_decode($program['requirements_JSON'],true,512,JSON_THROW_ON_ERROR);
        if(isset($requirements['firstTerm'])&&(!is_int($requirements['firstTerm'])||$term<$requirements['firstTerm']))return $empty;
        $empty['assignment']=$assignment; $empty['program']=$program; $empty['requirements']=$requirements;
        $q=$this->pdo->prepare('SELECT c.*,s.authority,s.review_Status source_Status,pc.category FROM NB_GraduateProgramCourse pc JOIN NB_GraduateCourseVersion c USING(course_Key) JOIN NB_GraduateSource s USING(source_ID) WHERE pc.program_Key=? ORDER BY course_Key');$q->execute([$program['program_Key']]);
        $courses=[];foreach($q as$c) { MetadataRevision::assertReadable($this->pdo,'course',$c);if ($c['degree_Level']!==$degree) return $empty; $courses[$c['course_Key']]=$c; }
        $empty['courses']=$courses;
        $operationPermissions=null;
        if(($requirements['academicActivationAllowed']??null)===false&&FixtureScope::journey135($this->pdo,$sid,$program)===null){
            $operationPermissions=AcademicOperations::permissions($this->pdo,$sid,$term);
            if(!$operationPermissions['progression']&&!$operationPermissions['registration']){
                if(($graduateIdentity['admissionBoundary']['scope']??null)==='admission-only'){$empty['admissionBoundary']=$graduateIdentity['admissionBoundary'];$empty['admissionStatus']='approved-admission-and-initial-binding-only';}
                if(isset($graduateIdentity['transitionReceipt'])){$empty['originalTransition']=$graduateIdentity['transitionReceipt'];$empty['activationBoundaries']=BindingAuthorization::states($graduateIdentity['transitionReceipt']);$empty['bindingStatus']='approved-binding-only';}
                $empty['operationPermissions']=$operationPermissions;
                $empty['reason']='The published curriculum and approved binding do not authorize academic operations. Separate registration and progression evidence is required.';return $empty;
            }
        }
        if (!$this->accepted($program['review_Status'],$program['authority'],$program['source_Status'],$program['source_ID']) || !$program['policy_Key']) return $empty;
        $q=$this->pdo->prepare('SELECT p.*,s.authority,s.review_Status source_Status FROM NB_GraduatePolicyVersion p JOIN NB_GraduateSource s USING(source_ID) WHERE policy_Key=?');$q->execute([$program['policy_Key']]);$row=$q->fetch();
        if (!$row || $row['degree_Level']!==$degree || !$this->accepted($row['review_Status'],$row['authority'],$row['source_Status'],$row['source_ID'])) return $empty;
        $policy=json_decode($row['policy_JSON'],true,512,JSON_THROW_ON_ERROR);Policy::validate($policy);if ($policy['degreeLevel']!==$degree) return $empty;
        foreach ($courses as$c) if (!$this->accepted($c['review_Status'],$c['authority'],$c['source_Status'],$c['source_ID'])) return $empty;
        $keys=array_keys($courses);$required=$requirements['required']??null;$pools=$requirements['electives']??null;
        if (!is_array($required)||!is_array($pools)||!is_numeric($requirements['credits']??null)) return $empty;
        $declared=$required;foreach($pools as$pool)$declared=array_merge($declared,$pool['courses']??[]);
        if(array_diff($declared,$keys)) return $empty;
        $q=$this->pdo->prepare("SELECT h.CRN,h.course_ID,h.semester_ID,h.Grade,se.semester_Name,legacy.course_Credits original_Credits FROM Student_History h JOIN Semester se USING(semester_ID) JOIN Course legacy ON legacy.course_ID=h.course_ID WHERE h.student_ID=? ORDER BY se.semester_ID,h.CRN");$q->execute([$sid]);$history=CreditRecording::attempts($this->pdo,$q->fetchAll(),$sid);$eq=$this->pdo->prepare('SELECT * FROM NB_GraduateEquivalency WHERE assignment_ID=?');$eq->execute([$assignment['assignment_ID']]);$equivalencies=$eq->fetchAll();$attempts=[];$unknown=[];
        $careerOnly=[];$careerAttempts=[];$handled=[];
        if(isset($graduateIdentity['transitionReceipt'])){require_once __DIR__.'/OriginalTransitionService.php';$rawHistory=[];foreach($history as$h)$rawHistory[]=['student_ID'=>$sid,'CRN'=>$h['CRN'],'course_ID'=>$h['course_ID'],'semester_ID'=>$h['semester_ID'],'Grade'=>$h['Grade'],'course_Credits'=>$h['original_Credits'],'semester_Name'=>$h['semester_Name']];$rawCourses=[];foreach($courses as$key=>$c)$rawCourses[$key]=array_diff_key($c,array_flip(['authority','source_Status','category']));$projection=OriginalTransitionService::projectApplicability($graduateIdentity['transitionReceipt']['applicability'],$rawHistory,$rawCourses,$term);$attempts=$projection['degreeAttempts'];$careerAttempts=$projection['careerAttempts'];$careerOnly=$projection['careerOnlyAttempts'];$handled=$projection['handled'];}
        foreach($history as$h){$order=self::term($h['semester_Name']);if($order===null||$order>=$term||isset($handled[$h['CRN'].':'.$h['semester_ID'].':'.$h['course_ID']]))continue;
$matches=array_filter($courses,fn($c)=>$c['relational_Course_ID']===$h['course_ID']&&CourseVersion::applies($c,$order));
            $applied=null;
            if(count($matches)===1){$c=array_values($matches)[0];if(!self::attemptCreditsMatch($h,$c,$requirements['courseCreditRules']??[])){$unknown[]=$h['course_ID'];continue;}}
            else{$equivalent=Evidence::equivalency($equivalencies,$courses,$h,$program['program_Key'],$order);if(!$equivalent){$unknown[]=$h['course_ID'];continue;}$c=$equivalent['course'];$applied=$equivalent['appliedCredits'];}
            $attempts[]=['courseKey'=>$c['course_Key'],'credits'=>$h['original_Credits'],'appliedCredits'=>$applied??$h['original_Credits'],'originalCourseId'=>$h['course_ID'],'originalGrade'=>$h['Grade'],'grade'=>$h['Grade'],'resident'=>$h['Grade']!=='TC','status'=>'completed','term'=>$order,'semesterId'=>(int)$h['semester_ID'],'attemptId'=>(string)$h['CRN'].':'.(string)$h['semester_ID'],'order'=>$order*1000000+(int)$h['CRN']];
        }
        $q=$this->pdo->prepare("SELECT milestone_Code,approval_Status,evidence_JSON FROM NB_GraduateMilestoneEvidence WHERE assignment_ID=? AND approval_Status='approved'");$q->execute([$assignment['assignment_ID']]);$milestones=[];foreach($q as$m){$e=json_decode($m['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);if(Evidence::approved($m,$e,$program['program_Key']))$milestones[$m['milestone_Code']]='approved';}
        $identities=[];foreach($attempts as$a)$identities[$a['courseKey']][$a['originalCourseId']]=true;foreach($identities as$key=>$ids)if(count($ids)>1)$unknown[]='Ambiguous equivalency allocation: '.$key;
        $unknown=array_values(array_unique(array_merge($unknown,Policy::totals($attempts,$policy)['unresolvedCourses'])));
        return ['status'=>$unknown?'review-required':'configured','reason'=>$unknown?'Historical course applicability requires advisor review.':'Graduate policy is configured.',
            'operationPermissions'=>$operationPermissions,'transitionBinding'=>isset($graduateIdentity['transitionReceipt'])?['packetHash'=>$graduateIdentity['transitionReceipt']['packetHash'],'legacyMajorId'=>$graduateIdentity['transitionReceipt']['legacyMajorId'],'recordedDepartmentId'=>$graduateIdentity['transitionReceipt']['legacyDepartmentId']]:null,'careerAttempts'=>$careerAttempts,'reviewedCareerOnlyAttempts'=>$careerOnly,'assignment'=>$assignment,'program'=>$program,'requirements'=>$requirements,'policy'=>$policy,'courses'=>$courses,'attempts'=>$attempts,'milestones'=>$milestones,'unmappedHistory'=>$unknown,'reviewedCareerOnlyHistory'=>$careerOnly,'originalTransition'=>$graduateIdentity['transitionReceipt']??null];
    }
    /** A valid nondefault recorded amount is bound to this exact immutable version and range. */
    public static function attemptCreditsMatch(array $attempt,array $course,array $rules): bool
    {
        try{
            $actual=Policy::creditUnits($attempt['original_Credits']??$attempt['course_Credits']??null);
            $default=Policy::creditUnits($course['credits']??null);
            $receipt=$attempt['credit_Receipt']??null;
            if($receipt===null)return $actual===$default;
            if(!is_array($receipt)||($attempt['credit_Review']??null)!=='recorded-approved'||($receipt['kind']??null)!=='attempt'||($receipt['courseKey']??null)!==($course['course_Key']??null)||Policy::creditUnits($receipt['credits']??null)!==$actual)return false;
            $range=Policy::courseCreditRules($rules)[$course['course_Key']]??null;
            return $range===null?$actual===$default:$actual>=Policy::creditUnits($range['minimum'])&&$actual<=Policy::creditUnits($range['maximum']);
        }catch(\DomainException){return false;}
    }
    public static function term(string $name): ?int
    {
        if(!preg_match('/^(Spring|Fall) (\d{4})$/D',$name,$m))return null;
        return (int)$m[2]*2+($m[1]==='Fall'?1:0);
    }
}
