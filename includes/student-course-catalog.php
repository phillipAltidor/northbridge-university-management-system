<?php
declare(strict_types=1);
require_once __DIR__.'/student-university.php';
require_once __DIR__.'/academic/course-versions.php';
require_once __DIR__.'/academic/evaluator.php';
require_once __DIR__.'/graduate/Catalog.php';
require_once __DIR__.'/graduate/MetadataRevision.php';
require_once __DIR__.'/legacy-course-baseline.php';

/** Factual Course rows are independent of optional academic metadata. This reader never decides registration eligibility. */
final class StudentCourseCatalog
{
    private ?array $rows=null;
    public function __construct(private PDO $pdo){}
    public function identity(int $sid):?array{$q=$this->pdo->prepare("SELECT s.student_ID,s.student_Type,g.Program graduate_Degree FROM Student s JOIN User u ON u.user_ID=s.student_ID LEFT JOIN Graduate_Student g ON g.student_ID=s.student_ID WHERE s.student_ID=? AND u.user_Type='Student'");$q->execute([$sid]);return$q->fetch()?:null;}
    public function departments():array{return$this->pdo->query('SELECT dept_ID,dept_Name FROM Department ORDER BY dept_Name,dept_ID')->fetchAll();}
    public static function term():int{return Northbridge\Academic\program_amendment_current_term();}
    public static function effective(?int $first,int $term):bool{if($first===null)return true;if($first<100000)$term=Northbridge\Graduate\CourseVersion::referenceTerm($term)??0;return$first<=$term;}
    public function courses():array
    {
        if($this->rows!==null)return$this->rows;
        $rows=$this->pdo->query('SELECT c.course_ID,c.course_Name,c.course_Credits,c.course_DSC,c.course_Type,c.dept_ID,d.dept_Name FROM Course c LEFT JOIN Department d ON d.dept_ID=c.dept_ID')->fetchAll();$ug=[];$grad=[];$published=[];$graduateVersionReview=[];
        $ruleSql=Northbridge\Academic\CourseVersions::prerequisiteRuleSql();
        try{foreach($this->pdo->query("SELECT n.course_ID,n.version_Key,n.definition_JSON,$ruleSql AS rule_JSON FROM NB_AcademicCourse n")as$r)$ug[$r['course_ID']]=$r;}catch(Throwable $optionalCourseMetadata){}
        try{foreach($this->pdo->query('SELECT course_ID,effective_Semester_ID,effective_Term FROM NB_UndergraduateCoursePublication')as$r)$published[$r['course_ID']]=$r;}catch(Throwable $optionalPublicationMetadata){$published=null;}
        try{foreach($this->pdo->query('SELECT c.*,s.authority,s.review_Status source_Status FROM NB_GraduateCourseVersion c JOIN NB_GraduateSource s USING(source_ID) WHERE relational_Course_ID IS NOT NULL')as$r){
            $physical=$r['relational_Course_ID'];try{Northbridge\Graduate\MetadataRevision::assertReadable($this->pdo,'course',$r);if(!Northbridge\Graduate\CourseVersion::valid($r))throw new DomainException('Course applicability requires review.');$grad[$physical][]=$r;}catch(Throwable $unreviewedVersion){$graduateVersionReview[$physical]=true;}
        }}catch(Throwable $optionalGraduateMetadata){$grad=[];}
        $graduateRefs=[];foreach($grad as$physical=>$versions)if(!isset($graduateVersionReview[$physical]))foreach($versions as$v)if(self::graduateVerified($v))$graduateRefs[$v['course_Key']]=$v;
        foreach($rows as&$r){$r+=['code'=>$r['course_ID'],'version'=>null,'versionKey'=>null,'definition'=>null,'rule'=>null,'ruleText'=>'Academic source review required.','reviewRequired'=>true,'metadataReviewed'=>false,'sourceLabel'=>'Recorded legacy course — catalog mapping requires review','effectiveTerm'=>null,'effectiveSemester'=>null,'prerequisiteReferences'=>[]];
            if($r['course_Type']==='Undergraduate'&&isset($ug[$r['course_ID']])){try{$m=$ug[$r['course_ID']];$d=json_decode($m['definition_JSON'],true,512,JSON_THROW_ON_ERROR);
                if(!is_array($d)||!is_string($d['courseCode']??null)||!preg_match('/^[A-Z]+[0-9]+[A-Z]*$/D',$d['courseCode'])||(!is_string($d['catalogVersion']??null)||!preg_match('/^20[0-9]{2}-20[0-9]{2}$/D',$d['catalogVersion']))||!is_string($m['version_Key'])||$m['version_Key']===''||($d['title']??null)!==$r['course_Name']||!is_numeric($d['credits']??null)||(float)$d['credits']!==(float)$r['course_Credits'])throw new DomainException('Course projection needs review.');
                $r['code']=$d['courseCode'];$r['version']=$d['catalogVersion'];$r['versionKey']=$m['version_Key'];$r['definition']=$d;$r['metadataReviewed']=true;$r['sourceLabel']=in_array($d['origin']??null,['northbridge-created','northbridge-version'],true)?'Northbridge-published course version':'Accepted undergraduate academic version';
                if($published===null)throw new DomainException('Effective version metadata requires review.');if(isset($published[$r['course_ID']])){$p=$published[$r['course_ID']];$r['effectiveTerm']=(int)$p['effective_Term'];$r['effectiveSemester']=(int)$p['effective_Semester_ID'];}
                $rule=json_decode($m['rule_JSON'],true,512,JSON_THROW_ON_ERROR);if(!is_array($rule))throw new DomainException('Rule requires review.');$display=self::undergraduateRule($rule);$r['rule']=$rule;$r['ruleText']=$display['text'];$r['reviewRequired']=$display['reviewRequired'];$r['prerequisiteReferences']=$display['references'];
            }catch(Throwable $invalidAcademicMetadata){$r['reviewRequired']=true;}}
            elseif($r['course_Type']==='Graduate'){
                $versions=$grad[$r['course_ID']]??[];
                if(isset($graduateVersionReview[$r['course_ID']])){$r['sourceLabel']='Graduate course-version evidence requires review';$r['ruleText']='Graduate course-version evidence requires review. Recorded physical course information is preserved; prerequisites and corequisites are not verified.';}
                elseif(count($versions)>1){$r['sourceLabel']='Multiple recorded graduate course versions — exact program/version review required';$r['ruleText']='The exact graduate program and immutable course version require advisor review before prerequisites or corequisites can be verified.';}
                $maps=isset($graduateVersionReview[$r['course_ID']])||count($versions)!==1?[]:array_values(array_filter($versions,fn($c)=>self::graduateVerified($c)&&$c['title']===$r['course_Name']&&(float)$c['credits']===(float)$r['course_Credits']));
                if(count($maps)===1){try{$g=$maps[0];$r['code']=$g['course_Code'];$r['version']=$g['catalog_Version'];$r['versionKey']=$g['course_Key'];$r['metadataReviewed']=true;$r['sourceLabel']=$g['authority']==='official'?'Reviewed official graduate course mapping':'Reviewed Northbridge graduate course mapping';$r['effectiveTerm']=(int)$g['first_Term'];$r['lastTerm']=$g['last_Term']===null?null:(int)$g['last_Term'];if(!Northbridge\Graduate\CourseVersion::valid($g))throw new DomainException('Course applicability requires review.');$pre=$g['prerequisites_JSON']===null?null:json_decode($g['prerequisites_JSON'],true,512,JSON_THROW_ON_ERROR);$co=$g['corequisites_JSON']===null?null:json_decode($g['corequisites_JSON'],true,512,JSON_THROW_ON_ERROR);$r['ruleText']='Prerequisites: '.Northbridge\Graduate\Catalog::rule($pre,$graduateRefs).' Corequisites: '.Northbridge\Graduate\Catalog::rule($co,$graduateRefs);$r['reviewRequired']=self::graduateRuleReview($pre,$graduateRefs)||self::graduateRuleReview($co,$graduateRefs);}catch(Throwable $invalidGraduateEvidence){$r['reviewRequired']=true;}}
            }
        }unset($r);
        $project=(new LegacyCourseBaseline($this->pdo))->revisions();foreach($rows as&$r)if(isset($project[$r['course_ID']])){$p=$project[$r['course_ID']];$r['code']=$p['code'];$r['version']=$p['catalog'];$r['versionKey']='legacy-project:'.$p['receipt'];$r['sourceLabel']='Northbridge project metadata revision — academic eligibility requires review';$r['effectiveTerm']=$r['course_Type']==='Graduate'?Northbridge\Graduate\CourseVersion::referenceTerm((int)$p['effectiveTerm']):(int)$p['effectiveTerm'];$r['effectiveSemester']=$p['effectiveSemester'];$r['ruleText']='Prerequisite and corequisite evidence remains unresolved. This project metadata revision does not establish course equivalence, curriculum applicability or offering eligibility.';$r['projectLegacyRevision']=true;}unset($r);usort($rows,fn($a,$b)=>[$a['code'],$a['version']??'',$a['course_ID']]<=>[$b['code'],$b['version']??'',$b['course_ID']]);return$this->rows=$rows;
    }
    private static function graduateVerified(array $v):bool{return$v['review_Status']==='verified'&&$v['source_Status']==='verified'&&in_array($v['authority'],['official','northbridge'],true)&&in_array($v['degree_Level'],['Masters','PhD'],true);}
    private static function graduateRuleReview(?array $r,array $refs,int $depth=0):bool
    {
        if($r===null||$depth>16)return true;$t=$r['type']??null;if($t==='none')return false;if($t==='permission')return!is_string($r['code']??null)||$r['code']==='';if($t==='course')return!isset($refs[$r['courseKey']??''])||!is_numeric($r['minimumPoints']??null);
        if(in_array($t,['all','any'],true)&&is_array($r['items']??null)&&$r['items']){foreach($r['items']as$n)if(!is_array($n)||self::graduateRuleReview($n,$refs,$depth+1))return true;return false;}return true;
    }
    public static function undergraduateRule(array $rule):array
    {
        $review=false;$refs=[];$walk=function(array$n,int$depth=0)use(&$walk,&$review,&$refs):void{
            if($depth>16)throw new DomainException('Rule depth requires review.');$t=$n['type']??null;if(isset($n['reason'])&&!is_string($n['reason']))throw new DomainException('Malformed review reason.');
            if(in_array($t,['and','or'],true)){if(!is_array($n['rules']??null)||!array_is_list($n['rules'])||!$n['rules'])throw new DomainException('Incomplete rule.');foreach($n['rules']as$c){if(!is_array($c))throw new DomainException('Invalid branch.');$walk($c,$depth+1);}return;}
            if(in_array($t,['corequisite-condition','completed-or-concurrent-condition'],true)){if(!is_array($n['rule']??null))throw new DomainException('Incomplete concurrent rule.');$walk($n['rule'],$depth+1);return;}
            if(in_array($t,['course','approved-transfer-course'],true)){if(!is_string($n['courseCode']??null)||!preg_match('/^[A-Z]+[0-9]+[A-Z]*$/D',$n['courseCode']))throw new DomainException('Missing reference.');foreach(['minimumGrade','minimumBaseGrade']as$k)if(isset($n[$k])&&(!is_string($n[$k])||!isset(Northbridge\Academic\Transcript::POINTS[$n[$k]])))throw new DomainException('Unknown grade.');if(isset($n['catalogVersion'])&&(!is_string($n['catalogVersion'])||!preg_match('/^20[0-9]{2}-20[0-9]{2}$/D',$n['catalogVersion'])))throw new DomainException('Malformed reference version.');$refs[]=['code'=>$n['courseCode'],'version'=>$n['catalogVersion']??null,'minimum'=>$n['minimumBaseGrade']??$n['minimumGrade']??null];return;}
            $required=match($t){'proficiency','completed-or-concurrent-proficiency'=>['key'],'standing-in-program'=>['standing','program'],'minimum-earned-credits','minimum-institutional-gpa'=>['minimum'],'earned-subject-credits'=>['minimum','subject'],'approval'=>['authority'],'scoped-evidence'=>['scope'],'subject-course-count'=>['minimumCourses','subject'],'program-field'=>['eligibleFields'],default=>[]};
            foreach($required as$k){if(!isset($n[$k])||$n[$k]==='')throw new DomainException('Missing academic condition.');if($k==='eligibleFields'){if(!is_array($n[$k])||!$n[$k]||array_filter($n[$k],fn($v)=>!is_string($v)))throw new DomainException('Malformed fields.');}elseif(in_array($k,['minimum','minimumCourses'],true)){if(!is_numeric($n[$k])||(float)$n[$k]<0)throw new DomainException('Malformed minimum.');}elseif(!is_string($n[$k]))throw new DomainException('Malformed condition.');}
            if(in_array($t,['proficiency','completed-or-concurrent-proficiency'],true)&&!in_array($n['key'],['ECI','ECII','MATH_PROFICIENCY','CompositionI','CompositionII','EMS','writing'],true))$review=true;
            if($t==='standing-in-program'&&!in_array($n['standing'],['Freshman','Sophomore','Junior','Senior'],true))$review=true;
            if($t==='no-course-prerequisites'){if(($n['sourceExplicitlyStatesNone']??null)!==true&&($n['basis']??'')!=='No prerequisite or corequisite is listed in the supplied complete catalog entry.')$review=true;return;}
            if($t==='completed-writing-proficiency'){if(isset($n['components'])&&(!is_array($n['components'])||!$n['components']||array_filter($n['components'],fn($v)=>!is_string($v))))throw new DomainException('Malformed components.');if(isset($n['minimumCourseGrade'])&&(!is_string($n['minimumCourseGrade'])||!isset(Northbridge\Academic\Transcript::POINTS[$n['minimumCourseGrade']])))throw new DomainException('Malformed minimum grade.');return;}if($t==='completed-laboratory-science')return;
            if(!$required)$review=true;
        };
        try{$walk($rule);return['text'=>student_university_prerequisite($rule),'reviewRequired'=>$review,'references'=>$refs];}catch(Throwable $invalidRule){return['text'=>'Prerequisite expression requires academic review.','reviewRequired'=>true,'references'=>[]];}
    }
    public function filter(array $rows,int $department,string $level,string $view,string $query,string $edition,int $term):array
    {
        $query=mb_strtolower(trim($query));$compact=preg_replace('/[\s-]+/u','',$query);
        return array_values(array_filter($rows,static function($r)use($department,$level,$view,$query,$compact,$edition,$term){if($r['course_Type']==='Graduate')$term=Northbridge\Graduate\CourseVersion::referenceTerm($term)??0;if($department&&(int)$r['dept_ID']!==$department)return false;if($level!=='all'&&$r['course_Type']!==$level)return false;if($view==='current'&&($r['version']!==null&&$r['version']!==$edition||!self::effective($r['effectiveTerm'],$term)||isset($r['lastTerm'])&&$term>$r['lastTerm']))return false;return$query===''||str_contains(mb_strtolower($r['code'].' '.$r['course_ID'].' '.$r['course_Name']),$query)||$compact!==''&&str_contains(mb_strtolower($r['code']),$compact);}));
    }
    public function legacy(string $id):array{return(new StudentUniversity($this->pdo))->legacyPrerequisites($id);}
}
