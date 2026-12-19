<?php
declare(strict_types=1);
require_once __DIR__.'/admin-permissions.php';
require_once __DIR__.'/academic/evaluator.php';
require_once __DIR__.'/academic/course-versions.php';
require_once __DIR__.'/academic-timeline.php';
require_once __DIR__.'/legacy-course-baseline.php';

use Northbridge\Academic\CourseVersions;

/** Immutable published Course identities; drafts never enter academic loaders. */
final class CourseManagement
{
    public const PREREQUISITE_GRADES = ['A', 'A-', 'B+', 'B', 'B-', 'C+', 'C', 'C-', 'D+', 'D', 'D-'];

    public const COURSE_LEVELS = [
        'Undergraduate' => [1000, 2000, 3000, 4000, 5000],
        'Graduate' => [6000, 7000],
    ];

    public static function courseLevelsForDegree(mixed $degree): array
    {
        return match ($degree) {
            'Undergraduate' => self::COURSE_LEVELS['Undergraduate'],
            'Masters', 'PhD' => self::COURSE_LEVELS['Graduate'],
            default => [],
        };
    }

    public function __construct(private PDO $pdo,private int $adminID) {}
    public static function canonical(mixed $v): mixed
    {
        if(!is_array($v))return $v;
        if(!array_is_list($v))ksort($v,SORT_STRING);
        return array_map([self::class,'canonical'],$v);
    }
    public static function hash(array $v): string {return hash('sha256',json_encode(self::canonical($v),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));}
    public function draft(string $id,bool $lock=false): array
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new DomainException('Invalid course draft.');
        $q=$this->pdo->prepare('SELECT * FROM NB_CourseDraft WHERE draft_ID=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);$r=$q->fetch();
        if(!$r)throw new DomainException('Course draft was not found.');$r['payload']=json_decode($r['payload_JSON'],true,512,JSON_THROW_ON_ERROR);return $r;
    }
    private function transaction(Closure $work): mixed
    {
        if($this->pdo->inTransaction())throw new DomainException('A separate course transaction is required.');
        $lock='nb-course:'.$this->pdo->query('SELECT DATABASE()')->fetchColumn();
        $q=$this->pdo->prepare('SELECT GET_LOCK(?,5)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)throw new DomainException('Another course change is in progress. Try again.');
        try{$this->pdo->beginTransaction();if(!admin_can_write($this->pdo,$this->adminID,true))throw new DomainException('A Write Admin account is required.');$r=$work();$this->pdo->commit();return $r;}
        catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();if($e instanceof PDOException && ($e->errorInfo[1]??null)===1062)throw new DomainException('This course identity or revision already exists.');throw $e;}
        finally{$this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
    }
    public function fromCourse(string $id): array
    {
        $rule=CourseVersions::prerequisiteRuleSql();
        $q=$this->pdo->prepare("SELECT c.*,n.definition_JSON,$rule AS rule_JSON FROM Course c LEFT JOIN NB_AcademicCourse n USING(course_ID) WHERE c.course_ID=?");$q->execute([$id]);$r=$q->fetch();if(!$r)throw new DomainException('Select an existing course.');$d=json_decode($r['definition_JSON']??'null',true);
        if(!$d){$legacy=(new LegacyCourseBaseline($this->pdo))->state($id);if($legacy)return(new LegacyCourseBaseline($this->pdo))->fromState($legacy);throw new DomainException('This legacy or graduate course requires a reviewed version mapping before it can be revised.');}
        return ['code'=>$d['courseCode'],'catalog'=>$d['catalogVersion'],'degree'=>'Undergraduate','department'=>(int)$r['dept_ID'],'title'=>$r['course_Name'],'description'=>$r['course_DSC'],'credits'=>(int)$r['course_Credits'],'rule'=>json_decode($r['rule_JSON'],true,512,JSON_THROW_ON_ERROR),'source'=>['reference'=>'','sha256'=>''],'origin'=>'source-revision','base'=>$id];
    }
    /** Strict authoring subset; unsupported legacy rule nodes are preserved as drafts only. */
    public function validate(array $v,bool $publishing=false): array
    {
        $keys=['code','catalog','degree','department','title','description','credits','rule','source','origin','base','effectiveSemester','projectReason'];
        if(array_diff(array_keys($v),$keys)||array_diff(array_slice($keys,0,9),array_keys($v)))throw new DomainException('Provide the supported course fields only.');
        foreach(['code','catalog','degree','title','description','origin']as$k)if(isset($v[$k])&&!is_string($v[$k]))throw new DomainException('Invalid course field.');
        $v['effectiveSemester']=$v['effectiveSemester']??null;
        if($v['effectiveSemester']!==null&&(filter_var($v['effectiveSemester'],FILTER_VALIDATE_INT)===false||(int)$v['effectiveSemester']<1))throw new DomainException('Select an explicit effective semester.');if($v['effectiveSemester']!==null)$v['effectiveSemester']=(int)$v['effectiveSemester'];
        $v['origin']=$v['origin']??'northbridge-created';$v['base']=$v['base']??null;
        if($v['base']!==null&&(!is_string($v['base'])||!preg_match('/^[A-Za-z0-9_.@-]{1,20}$/D',$v['base'])))throw new DomainException('Invalid base course identity.');
        if(!preg_match('/^[A-Z]{2,5}[0-9]{3,5}$/D',$v['code'])||strlen($v['code'])>20)throw new DomainException('Use an uppercase course code, such as CS2511.');
        if(!preg_match('/^(20[0-9]{2})-(20[0-9]{2})$/D',$v['catalog'],$m)||(int)$m[2]!==1+(int)$m[1])throw new DomainException('Use an explicit consecutive catalog year.');
        $legacy=$v['base']!==null?(new LegacyCourseBaseline($this->pdo))->state($v['base']):null;
        if(!$legacy&&array_key_exists('projectReason',$v))throw new DomainException('Project baseline authority cannot revise a reviewed academic version.');
        if(!in_array($v['degree'],$legacy?['Undergraduate','Graduate']:['Undergraduate','Masters','PhD'],true))throw new DomainException('Select Undergraduate, Masters or PhD. Certificates are excluded.');
        if(!in_array($v['origin'],['northbridge-created','source-revision'],true)||($v['origin']==='source-revision')!==is_string($v['base']))throw new DomainException('Course origin and base identity do not agree.');
        if(filter_var($v['department'],FILTER_VALIDATE_INT)===false||(int)$v['department']<1)throw new DomainException('Select an existing department.');$v['department']=(int)$v['department'];
        $q=$this->pdo->prepare('SELECT dept_ID FROM Department WHERE dept_ID=?');$q->execute([$v['department']]);if(!$q->fetchColumn())throw new DomainException('Select an existing department.');
        foreach(['title'=>255,'description'=>500]as$k=>$limit){$v[$k]=trim($v[$k]);if($v[$k]===''||mb_strlen($v[$k])>$limit||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/',$v[$k]))throw new DomainException('Provide a valid '.$k.' within the schema length limit.');}
        if(filter_var($v['credits'],FILTER_VALIDATE_INT)===false||(int)$v['credits']<0||(int)$v['credits']>2147483647)throw new DomainException('Credits must be a nonnegative whole number supported by the schema; academic credit values require review.');$v['credits']=(int)$v['credits'];
        if(!is_array($v['source'])||array_diff(array_keys($v['source']),['reference','sha256'])||!is_string($v['source']['reference']??null)||!is_string($v['source']['sha256']??null)||strlen($v['source']['reference'])>1000||strlen($v['source']['sha256'])>64)throw new DomainException('Invalid source reference.');
        if(!is_array($v['rule']))throw new DomainException('Provide an explicit prerequisite rule or review-required draft.');
        $preserved=false;if($v['base']!==null){$base=$this->fromCourse($v['base']);$preserved=!$publishing&&self::hash($base['rule'])===self::hash($v['rule']);}
        if(!$preserved&&!$legacy){$seen=[];$this->rule($v['rule'],$v,$seen,false,0,$publishing);}
        if($v['base']!==null){$old=$this->fromCourse($v['base']);if($old['code']!==$v['code']||$old['degree']!==$v['degree'])throw new DomainException('Course identity and academic level cannot be silently changed.');}
        if($legacy)$v=(new LegacyCourseBaseline($this->pdo))->validate($v,$legacy);else $this->cycles($v);if($v['effectiveSemester']===null)unset($v['effectiveSemester']);
        return $v;
    }
    private function reference(string $code,string $catalog,string $degree): string
    {
        $q=$this->pdo->prepare("SELECT n.course_ID FROM NB_AcademicCourse n JOIN Course c USING(course_ID) WHERE JSON_UNQUOTE(JSON_EXTRACT(n.definition_JSON,'$.courseCode'))=? AND JSON_UNQUOTE(JSON_EXTRACT(n.definition_JSON,'$.catalogVersion'))=? AND c.course_Type=?");$q->execute([$code,$catalog,$degree==='Undergraduate'?'Undergraduate':'Graduate']);$ids=$q->fetchAll(PDO::FETCH_COLUMN);
        if(count($ids)!==1)throw new DomainException('Prerequisite must resolve to one reviewed course of the same academic level and explicit catalog version.');return $ids[0];
    }
    private function rule(array $r,array $v,array &$seen,bool $concurrent,int $depth,bool $publishing): void
    {
        if($depth>12)throw new DomainException('Prerequisite rule is too deeply nested.');$t=$r['type']??null;
        if($t==='review-required'&&!$publishing&&count($r)===1)return;
        if($t==='no-course-prerequisites'&&count($r)===2&&($r['sourceExplicitlyStatesNone']??null)===true)return;
        if(in_array($t,['and','or'],true)&&count($r)===2&&is_array($r['rules']??null)&&array_is_list($r['rules'])&&count($r['rules'])>=2&&count($r['rules'])<=20){foreach($r['rules']as$n){if(!is_array($n)||in_array($n['type']??null,['no-course-prerequisites','review-required'],true))throw new DomainException('Contradictory or unsupported prerequisite combination.');$this->rule($n,$v,$seen,$concurrent,$depth+1,$publishing);}return;}
        if(in_array($t,['corequisite-condition','completed-or-concurrent-condition'],true)&&count($r)===2&&is_array($r['rule']??null)&&!in_array($r['rule']['type']??null,['no-course-prerequisites','review-required'],true)&&!$concurrent){$this->rule($r['rule'],$v,$seen,true,$depth+1,$publishing);return;}
        if($t!=='course'||array_diff(array_keys($r),['type','courseCode','catalogVersion','minimumGrade'])||!is_string($r['courseCode']??null)||!is_string($r['catalogVersion']??null))throw new DomainException('This prerequisite rule is unsupported or lacks an explicit catalog version.');
        $code=$r['courseCode'];if($code===$v['code'])throw new DomainException('A course cannot require itself.');
        if(isset($seen[$code.'@'.$r['catalogVersion']]))throw new DomainException('Duplicate or contradictory prerequisite conditions.');$seen[$code.'@'.$r['catalogVersion']]=true;
        if(isset($r['minimumGrade'])&&!in_array($r['minimumGrade'],self::PREREQUISITE_GRADES,true))throw new DomainException('Invalid minimum passing grade.');
        $this->reference($code,$r['catalogVersion'],$v['degree']);
    }
    private function cycles(array $v): void
    {
        $key=static fn(string$code,string$catalog,string$degree)=>$degree.'|'.$code.'@'.$catalog;
        $walk=function(array$r,string$catalog,string$degree)use(&$walk,$key):array{
            $out=[];if(($r['type']??null)==='course')$out[]=$key($r['courseCode'],$r['catalogVersion']??$catalog,$degree);
            foreach($r['rules']??[]as$n)$out=array_merge($out,$walk($n,$catalog,$degree));
            if(isset($r['rule']))$out=array_merge($out,$walk($r['rule'],$catalog,$degree));return $out;
        };
        $graph=[];
        foreach($this->pdo->query('SELECT definition_JSON,rule_JSON FROM NB_AcademicCourse')as$row){$d=json_decode($row['definition_JSON'],true);$k=$key($d['courseCode'],$d['catalogVersion'],'Undergraduate');$graph[$k]=$walk(json_decode($row['rule_JSON'],true),$d['catalogVersion'],'Undergraduate');}
        foreach($this->pdo->query("SELECT payload_JSON FROM NB_CourseDraft WHERE state='Draft'")as$row){$d=json_decode($row['payload_JSON'],true);$k=$key($d['code'],$d['catalog'],$d['degree']);$graph[$k]=$walk($d['rule'],$d['catalog'],$d['degree']);}
        $root=$key($v['code'],$v['catalog'],$v['degree']);$graph[$root]=$walk($v['rule'],$v['catalog'],$v['degree']);
        $done=[];$visit=function(string$code,array$path)use(&$visit,&$done,$graph):void{if(isset($path[$code]))throw new DomainException('Circular prerequisite dependency requires review.');$path[$code]=true;if(isset($done[$code]))return;foreach($graph[$code]??[]as$n)$visit($n,$path);$done[$code]=true;};$visit($root,[]);
    }
    public function save(array $v,?string $id=null,?int $revision=null,?Closure $afterWrite=null): string
    {
        return $this->transaction(fn()=>$this->saveInTransaction($v,$id,$revision,$afterWrite));
    }
    private function saveInTransaction(array $v,?string $id,?int $revision,?Closure $afterWrite): string
    {
        $old=$id===null?null:$this->draft($id,true);if($old&&($old['state']!=='Draft'||(int)$old['revision']!==$revision))throw new DomainException('Stale or published draft. Reload the course.');$value=$this->validate($v);
            if($old&&[$old['course_Code'],$old['catalog_Version'],$old['degree_Level'],$old['base_Course_ID']]!==[$value['code'],$value['catalog'],$value['degree'],$value['base']])throw new DomainException('Create a separate version draft to change course identity or catalog.');
            if(!$old&&$value['base']===null){$q=$this->pdo->prepare('SELECT course_ID FROM Course WHERE course_ID=?');$q->execute([$value['code']]);if($q->fetchColumn())throw new DomainException('This course identity already exists. Choose Update Course.');}
            $id=$id??bin2hex(random_bytes(16));$next=$old?(int)$old['revision']+1:1;$json=json_encode($value,JSON_THROW_ON_ERROR);
            if(!$old)$this->pdo->prepare('INSERT INTO NB_CourseDraft(draft_ID,course_Code,catalog_Version,degree_Level,dept_ID,base_Course_ID,revision,payload_JSON) VALUES(?,?,?,?,?,?,?,?)')->execute([$id,$value['code'],$value['catalog'],$value['degree'],$value['department'],$value['base'],$next,$json]);
            else $this->pdo->prepare('UPDATE NB_CourseDraft SET dept_ID=?,revision=?,payload_JSON=? WHERE draft_ID=?')->execute([$value['department'],$next,$json,$id]);
            $this->pdo->prepare('INSERT INTO NB_CourseDraftRevision(draft_ID,revision,actor_ID,action,payload_JSON) VALUES(?,?,?,?,?)')->execute([$id,$next,$this->adminID,'Draft',$json]);if($afterWrite)$afterWrite();return $id;
    }
    public function reviewState(array $draft):string
    {
        if($draft['state']==='Published')return 'Published';
        try{$v=$this->validate($draft['payload'],true);$ledger=json_decode(file_get_contents(__DIR__.'/../config/course-publication-approvals.json'),true,512,JSON_THROW_ON_ERROR);$a=$ledger['approvals'][self::hash($v)]??null;
            if(!$a||($a['status']??null)!=='approved'||($a['sourceSHA256']??null)!==$v['source']['sha256'])return 'Draft — Review Required';
            if($v['base']!==null&&(!isset($v['effectiveSemester'])||($a['effectiveSemester']??null)!==$v['effectiveSemester']||($a['edition']??null)!==$v['catalog']))return 'Draft — Review Required';if($v['degree']!=='Undergraduate')return 'Draft — Review Required';if($v['base']!==null){$b=(new \Northbridge\Academic\CourseVersions($this->pdo))->byID($v['base']);$hash=\Northbridge\Academic\CourseVersions::hash(['course'=>$b['definition'],'rule'=>$b['rule'],'properties'=>$b['properties'],'relational'=>array_intersect_key($b,array_flip(['course_ID','dept_ID','course_Name','course_Credits','course_DSC','course_Type']))]);if(($a['predecessorSHA256']??null)!==$hash||$v['catalog']===$b['definition']['catalogVersion'])return 'Draft — Review Required';}
            return 'Reviewed — Publication checks pending';
        }catch(DomainException){return 'Draft — Review Required';}
    }
    public function publish(string $id,int $revision,?Closure $afterWrite=null): string
    {
        return $this->transaction(fn()=>$this->publishInTransaction($id,$revision,$afterWrite));
    }
    /** Return all ranges for the form, or one range for allocation. */
    public function courseCodePreviews(array $departments, ?int $courseLevel = 1000): array
    {
        $levels = $courseLevel === null ? array_merge(...array_values(self::COURSE_LEVELS)) : [$courseLevel];
        $prefixes = array_change_key_case(require __DIR__.'/../config/create-course-prefixes.php', CASE_UPPER);
        $used = [];
        $catalogPrefixes = [];
        $codes = $this->pdo->query("SELECT c.course_ID code, c.dept_ID, 0 reviewed FROM Course c
            UNION ALL SELECT JSON_UNQUOTE(JSON_EXTRACT(n.definition_JSON, '$.courseCode')), c.dept_ID, 1
                FROM NB_AcademicCourse n JOIN Course c USING(course_ID)
            UNION ALL SELECT course_Code, NULL, 0 FROM NB_GraduateCourseVersion
            UNION ALL SELECT course_Code, NULL, 0 FROM NB_CourseDraft");
        foreach ($codes as $row) {
            if ($row['code'] === null) continue;
            $code = strtoupper($row['code']);
            $used[$code] = true;
            if ($row['dept_ID'] !== null && preg_match('/^([A-Z]{2,5})[0-9]{3,5}$/D', $code, $parts)) {
                $department = (int)$row['dept_ID'];
                $kind = (int)$row['reviewed'];
                $prefix = $parts[1];
                $catalogPrefixes[$department][$kind][$prefix] = ($catalogPrefixes[$department][$kind][$prefix] ?? 0) + 1;
            }
        }
        $nextByPrefix = [];
        $previews = [];
        foreach ($departments as $department) {
            $id = (int)$department['dept_ID'];
            $name = strtoupper($department['dept_Name']);
            $prefix = $prefixes[$name] ?? null;
            if ($prefix === null) {
                // Renamed or added departments can continue their own catalog series.
                // Reviewed codes take precedence over legacy physical identifiers.
                $candidates = $catalogPrefixes[$id][1] ?? $catalogPrefixes[$id][0] ?? [];
                ksort($candidates, SORT_STRING);
                arsort($candidates, SORT_NUMERIC);
                $letters = substr(preg_replace('/[^A-Z]/', '', $name), 0, 2);
                $prefix = array_key_first($candidates) ?? (strlen($letters) === 2 ? $letters : 'NB');
            }
            if (!isset($nextByPrefix[$prefix])) {
                foreach ($levels as $start) {
                    $number = $start;
                    $end = $start + 999;
                    while ($number <= $end && isset($used[$prefix.$number])) $number++;
                    $nextByPrefix[$prefix][$start] = $number <= $end ? $prefix.$number : null;
                }
            }
            $previews[$id] = $courseLevel === null ? $nextByPrefix[$prefix] : $nextByPrefix[$prefix][$courseLevel];
        }
        return $previews;
    }

    private function allocateCourseCode(mixed $department, int $courseLevel): string
    {
        if (filter_var($department, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) === false) {
            throw new DomainException('Select an existing department.');
        }
        $query = $this->pdo->prepare('SELECT dept_ID,dept_Name FROM Department WHERE dept_ID=? FOR SHARE');
        $query->execute([$department]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('Select an existing department.');
        return $this->courseCodePreviews([$row], $courseLevel)[(int)$row['dept_ID']]
            ?? throw new DomainException('No course codes are available at this level for this department.');
    }

    /** One submission and one commit; intermediate authoring evidence is never committed as an unfinished draft. */
    public function createAndPublish(array $value,?Closure $afterWrite=null,bool $generateCode=false,int $courseLevel=1000,bool $projectCourse=false): string
    {
        return $this->transaction(function()use($value,$afterWrite,$generateCode,$courseLevel,$projectCourse){
            if(($value['base']??null)!==null||($value['origin']??'northbridge-created')!=='northbridge-created')throw new DomainException('Use Update Course for an existing course revision.');
            if ($generateCode) {
                if (!in_array($courseLevel, self::courseLevelsForDegree($value['degree']??null), true)) {
                    throw new DomainException('Select a course level for the chosen degree level.');
                }
                $value['code']=$this->allocateCourseCode($value['department']??null,$courseLevel);
            }
            $value=$this->validate($value,true);
            if ($projectCourse) {
                if ($value['degree'] !== 'Undergraduate') {
                    throw new DomainException('Graduate courses require reviewed program and policy mappings before publication.');
                }
                if (!$generateCode || $value['catalog'] !== '2026-2027' || isset($value['effectiveSemester'])
                    || $value['source']['reference'] !== '' || $value['source']['sha256'] !== '') {
                    throw new DomainException('Project course publication uses an assigned code and the 2026-2027 undergraduate catalog.');
                }
            }
            $id=$this->saveInTransaction($value,null,null,null);
            if($afterWrite)$afterWrite('prepared');
            if ($projectCourse) {
                $evidence = ['actorId'=>$this->adminID,'definitionSHA256'=>self::hash($value)];
                $course = $this->publishNewCourse($id,1,$value,
                    ['projectPublication'=>$evidence],['projectPublication'=>$evidence],null);
            } else {
                $course=$this->publishInTransaction($id,1,null);
            }
            if($afterWrite)$afterWrite('published');
            return $course;
        });
    }
    /** Exact predecessor fingerprint for stale-form detection; never mutates an existing identity. */
    public function courseHash(string $id): string
    {
        $legacy=(new LegacyCourseBaseline($this->pdo))->state($id);if($legacy)return (new LegacyCourseBaseline($this->pdo))->stateHash($legacy);
        $base=(new \Northbridge\Academic\CourseVersions($this->pdo))->byID($id);
        if(!$base)throw new DomainException('Select a reviewed course version before updating.');
        return \Northbridge\Academic\CourseVersions::hash(['course'=>$base['definition'],'rule'=>$base['rule'],'properties'=>$base['properties'],'relational'=>array_intersect_key($base,array_flip(['course_ID','dept_ID','course_Name','course_Credits','course_DSC','course_Type']))]);
    }
    /** Publish an approved successor in one transaction, preserving predecessor and existing draft evidence. */
    public function updateAndPublish(array $value,string $expectedBaseHash,?string $id=null,?int $revision=null,?Closure $afterWrite=null): string
    {
        return $this->transaction(function()use($value,$expectedBaseHash,$id,$revision,$afterWrite){
            if(!is_string($value['base']??null)||($value['origin']??null)!=='source-revision'||!preg_match('/^[a-f0-9]{64}$/D',$expectedBaseHash))throw new DomainException('Select an existing reviewed course to update.');
            $this->pdo->prepare('SELECT course_ID FROM Course WHERE course_ID=? FOR SHARE')->execute([$value['base']]);
            $this->pdo->prepare('SELECT course_ID FROM NB_AcademicCourse WHERE course_ID=? FOR SHARE')->execute([$value['base']]);
            $value=$this->validate($value,true);
            if(!hash_equals($expectedBaseHash,$this->courseHash($value['base'])))throw new DomainException('The selected course changed. Reload before publishing.');
            if(!isset($value['projectReason'])){
                $base=(new CourseVersions($this->pdo))->byID($value['base']);
                if($value['catalog']===$base['definition']['catalogVersion']){
                    if($id===null && ($base['definition']['origin']??null)==='northbridge-created' && isset($base['definition']['projectPublication'])){
                        return $this->publishProjectGradeUpdate($base,$value,$afterWrite);
                    }
                    throw new DomainException('This catalog course requires an approved later edition for prerequisite changes.');
                }
            }
            $saved=$this->saveInTransaction($value,$id,$revision,null);
            if($afterWrite)$afterWrite('prepared');
            $current=$this->draft($saved,true);
            return $this->publishInTransaction($saved,(int)$current['revision'],$afterWrite);
        });
    }
    private function publishProjectGradeUpdate(array $base,array $value,?Closure $afterWrite):string
    {
        $courseId=$base['course_ID'];
        $this->pdo->prepare('SELECT course_ID FROM Course WHERE course_ID=? FOR UPDATE')->execute([$courseId]);
        $current=$this->fromCourse($courseId);
        $withoutRule=array_diff_key($value,['rule'=>true,'effectiveSemester'=>true]);
        if(self::hash($withoutRule)!==self::hash(array_diff_key($current,['rule'=>true,'effectiveSemester'=>true]))
            || self::hash($this->withoutMinimumGrades($current['rule']))!==self::hash($this->withoutMinimumGrades($value['rule']))){
            throw new DomainException('This project course update can change minimum grades for existing prerequisites.');
        }
        if(self::hash($current['rule'])===self::hash($value['rule'])){
            throw new DomainException('Choose a different minimum grade before publishing.');
        }
        $timeline=require __DIR__.'/../config/academic-timeline.php';
        $term=$this->pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=? FOR SHARE');
        $term->execute([$value['effectiveSemester']??null]);
        if($term->fetchColumn()!==$timeline['next_semester'] ||
            academic_semester_order($timeline['next_semester'])<=academic_semester_order($timeline['current_semester'])){
            throw new DomainException('Choose the next semester for a project prerequisite grade change.');
        }
        $usage=$this->pdo->prepare('SELECT EXISTS(SELECT 1 FROM Course_Section WHERE course_ID=? FOR SHARE)
          OR EXISTS(SELECT 1 FROM Student_History WHERE course_ID=? FOR SHARE)
          OR EXISTS(SELECT 1 FROM Attendance WHERE course_ID=? FOR SHARE)
          OR EXISTS(SELECT 1 FROM Course_Prerequisite WHERE prerequisite_course_ID=? FOR SHARE)
          OR EXISTS(SELECT 1 FROM NB_UndergraduateCoursePublication WHERE predecessor_ID=? OR course_ID=? FOR SHARE)');
        $usage->execute(array_fill(0,6,$courseId));
        if((int)$usage->fetchColumn()===1){
            throw new DomainException('This project course is already in use. Publish prerequisite changes through an approved course version.');
        }
        $source=$base['definition']['projectPublication'];
        $query=$this->pdo->prepare("SELECT d.draft_ID,d.revision,r.actor_ID,r.payload_JSON
          FROM NB_CourseDraft d JOIN NB_CourseDraftRevision r ON r.draft_ID=d.draft_ID AND r.revision=d.revision
          WHERE d.published_Course_ID=? AND d.state='Published' AND d.base_Course_ID IS NULL AND r.action='Publish'");
        $query->execute([$courseId]);$originals=$query->fetchAll(PDO::FETCH_ASSOC);
        $original=$originals[0]??null;
        $receipt=$original ? json_decode($original['payload_JSON'],true,512,JSON_THROW_ON_ERROR) : null;
        if(count($originals)!==1 || ($receipt['projectPublication']??null)!==$source ||
            (int)$original['actor_ID']!==($source['actorId']??null) || !is_array($receipt['definition']??null) ||
            self::hash($receipt['definition'])!==($source['definitionSHA256']??null)){
            throw new DomainException('The original project course publication record requires review.');
        }
        $query=$this->pdo->prepare('SELECT MAX(revision) FROM NB_CourseDraftRevision WHERE draft_ID=?');
        $query->execute([$original['draft_ID']]);
        $next=(int)$query->fetchColumn()+1;
        $amendment=['kind'=>CourseVersions::PROJECT_GRADE_REVISION,'courseId'=>$courseId,
            'creationHash'=>$source['definitionSHA256'],'effectiveSemester'=>$value['effectiveSemester'],
            'previousRule'=>$current['rule'],'rule'=>$value['rule']];
        $this->pdo->prepare("INSERT INTO NB_CourseDraftRevision(draft_ID,revision,actor_ID,action,payload_JSON) VALUES(?,?,?,'Publish',?)")
            ->execute([$original['draft_ID'],$next,$this->adminID,json_encode($amendment,JSON_THROW_ON_ERROR)]);
        if($afterWrite)$afterWrite('project-prerequisite-grades');
        return $courseId;
    }
    private function withoutMinimumGrades(array $rule):array
    {
        unset($rule['minimumGrade']);
        if(isset($rule['rules']))$rule['rules']=array_map([$this,'withoutMinimumGrades'],$rule['rules']);
        if(isset($rule['rule']))$rule['rule']=$this->withoutMinimumGrades($rule['rule']);
        return $rule;
    }
    private function publishInTransaction(string $id,int $revision,?Closure $afterWrite): string
    {
        $d=$this->draft($id,true);if($d['state']!=='Draft'||(int)$d['revision']!==$revision)throw new DomainException('Stale or published draft. Reload the course.');$v=$this->validate($d['payload'],true);
            if(isset($v['projectReason']))return(new LegacyCourseBaseline($this->pdo))->publish($d,$v,$this->adminID,$afterWrite);
            $ledger=json_decode(file_get_contents(__DIR__.'/../config/course-publication-approvals.json'),true,512,JSON_THROW_ON_ERROR);$a=$ledger['approvals'][self::hash($v)]??null;
            if(!$a||($a['status']??null)!=='approved'||empty($a['approvalId'])||empty($a['approvedBy'])||empty($a['approvedAt'])||($a['sourceSHA256']??null)!==$v['source']['sha256']||!preg_match('/^[a-f0-9]{64}$/D',$v['source']['sha256'])||$v['source']['reference']==='')throw new DomainException('Reviewed version-specific source approval is required. The draft remains available for review.');
            if(($a['synthetic']??false)===true&&$this->pdo->query('SELECT DATABASE()')->fetchColumn()!=='northbridge_ow_rebuild_2026_78')throw new DomainException('Synthetic successor approvals cannot activate outside the isolated candidate.');
            if($v['degree']!=='Undergraduate')throw new DomainException('Graduate publication requires approved program and policy mappings. Preserve this draft for graduate review.');
            // Successors use explicit source-bound identities and effective semesters; original projections remain immutable.
            if($v['base']!==null)return $this->publishSuccessor($d,$v,$a,$revision,$afterWrite);
            if($v['catalog']!=='2026-2027')throw new DomainException('A future catalog publication requires an approved predecessor.');
            return $this->publishNewCourse($id,$revision,$v,
                ['publicationApproval'=>$a,'source'=>$v['source']],['approval'=>$a],$afterWrite);
    }
    private function publishNewCourse(string $id,int $revision,array $v,array $provenance,array $receipt,?Closure $afterWrite): string
    {
            $code=$v['code'];$definition=['key'=>$code,'courseCode'=>$code,'title'=>$v['title'],'description'=>$v['description'],'credits'=>$v['credits'],'departmentId'=>$v['department'],'catalogVersion'=>$v['catalog'],'origin'=>'northbridge-created']+$provenance;
            $this->pdo->prepare('INSERT INTO Course(course_ID,dept_ID,course_Name,course_Credits,course_DSC,course_Type) VALUES(?,?,?,?,?,?)')->execute([$code,$v['department'],$v['title'],$v['credits'],$v['description'],'Undergraduate']);
            $this->pdo->prepare('INSERT INTO NB_AcademicCourse(course_ID,version_Key,definition_JSON,rule_JSON,properties_JSON) VALUES(?,?,?,?,NULL)')->execute([$code,$code,json_encode($definition,JSON_THROW_ON_ERROR),json_encode($v['rule'],JSON_THROW_ON_ERROR)]);
            // Course_Prerequisite is a relationship projection, not an AND evaluator. Rich rules remain authoritative JSON.
            $edges=function(array$r)use(&$edges,$v,$code):void{if(($r['type']??null)==='course')$this->pdo->prepare('INSERT INTO Course_Prerequisite(course_ID,prerequisite_course_ID,min_Grade_Req) VALUES(?,?,?)')->execute([$code,$this->reference($r['courseCode'],$r['catalogVersion'],$v['degree']),$r['minimumGrade']??'']);foreach($r['rules']??[]as$n)$edges($n);if(isset($r['rule']))$edges($r['rule']);};$edges($v['rule']);
            $next=$revision+1;$this->pdo->prepare("UPDATE NB_CourseDraft SET state='Published',revision=?,published_Course_ID=? WHERE draft_ID=?")->execute([$next,$code,$id]);$this->pdo->prepare('INSERT INTO NB_CourseDraftRevision(draft_ID,revision,actor_ID,action,payload_JSON) VALUES(?,?,?,?,?)')->execute([$id,$next,$this->adminID,'Publish',json_encode(['definition'=>$v]+$receipt,JSON_THROW_ON_ERROR)]);if($afterWrite)$afterWrite();return $code;
    }
    private function publishSuccessor(array $draft,array $v,array $approval,int $revision,?Closure $afterWrite):string
    {
        $this->pdo->prepare('SELECT course_ID FROM Course WHERE course_ID=? FOR SHARE')->execute([$v['base']]);$this->pdo->prepare('SELECT course_ID FROM NB_AcademicCourse WHERE course_ID=? FOR SHARE')->execute([$v['base']]);
        $resolver=new \Northbridge\Academic\CourseVersions($this->pdo);$base=$resolver->byID($v['base']);
        if(!$base)throw new DomainException('Reviewed predecessor required.');
        if($v['catalog']===$base['definition']['catalogVersion'])throw new DomainException('Same-edition academic amendments are outside this release.');
        if((int)substr($v['catalog'],0,4)<=(int)substr($base['definition']['catalogVersion'],0,4))throw new DomainException('A later approved edition is required.');
        if($v['code']!==$base['definition']['courseCode']||$v['credits']!==(int)$base['course_Credits']||$v['department']!==(int)$base['dept_ID']||$v['degree']!=='Undergraduate')throw new DomainException('Code, credits, department and academic level must remain unchanged.');
        if(!isset($v['effectiveSemester']))throw new DomainException('Select an explicitly approved effective semester.');
        $q=$this->pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=? FOR SHARE');$q->execute([$v['effectiveSemester']]);$name=$q->fetchColumn();
        if(!$name||!preg_match('/^(Spring|Fall) (20[0-9]{2})$/D',$name))throw new DomainException('Effective semester needs review.');preg_match('/^(Spring|Fall) (20[0-9]{2})$/D',$name,$parts);$term=(int)($parts[2].($parts[1]==='Fall'?'09':'02'));
        $digest=\Northbridge\Academic\CourseVersions::hash(['course'=>$base['definition'],'rule'=>$base['rule'],'properties'=>$base['properties'],'relational'=>array_intersect_key($base,array_flip(['course_ID','dept_ID','course_Name','course_Credits','course_DSC','course_Type']))]);
        if(($approval['predecessorSHA256']??null)!==$digest||($approval['effectiveSemester']??null)!==$v['effectiveSemester']||($approval['effectiveTerm']??null)!==$term||($approval['edition']??null)!==$v['catalog'])throw new DomainException('Predecessor, effective semester or edition approval does not match.');
        if($resolver->exact($v['code'],$v['catalog']))throw new DomainException('This code and edition are already published.');
        // Publication authority does not authorize an offering or transplant attributes.
        $local='NBV'.strtoupper(substr(hash('sha256',$v['code'].'@'.$v['catalog']),0,17));$key=$v['code'].'@'.$v['catalog'];
        $definition=['key'=>$key,'courseCode'=>$v['code'],'title'=>$v['title'],'description'=>$v['description'],'credits'=>$v['credits'],'departmentId'=>$v['department'],'catalogVersion'=>$v['catalog'],'origin'=>'northbridge-version','predecessorCourseId'=>$v['base'],'publicationApproval'=>$approval,'source'=>$v['source']];
        $this->pdo->prepare('INSERT INTO Course(course_ID,dept_ID,course_Name,course_Credits,course_DSC,course_Type) VALUES(?,?,?,?,?,?)')->execute([$local,$v['department'],$v['title'],$v['credits'],$v['description'],'Undergraduate']);
        if($afterWrite)$afterWrite('course');
        $this->pdo->prepare('INSERT INTO NB_AcademicCourse(course_ID,version_Key,definition_JSON,rule_JSON,properties_JSON) VALUES(?,?,?,?,NULL)')->execute([$local,$key,json_encode($definition,JSON_THROW_ON_ERROR),json_encode($v['rule'],JSON_THROW_ON_ERROR)]);
        if($afterWrite)$afterWrite('definition');
        $edges=function(array$r)use(&$edges,$v,$local){if(($r['type']??null)==='course')$this->pdo->prepare('INSERT INTO Course_Prerequisite(course_ID,prerequisite_course_ID,min_Grade_Req) VALUES(?,?,?)')->execute([$local,$this->reference($r['courseCode'],$r['catalogVersion'],$v['degree']),$r['minimumGrade']??'']);foreach($r['rules']??[]as$n)$edges($n);if(isset($r['rule']))$edges($r['rule']);};$edges($v['rule']);
        if($afterWrite)$afterWrite('relationships');
        $this->pdo->prepare('INSERT INTO NB_UndergraduateCoursePublication(course_ID,predecessor_ID,course_Code,catalog_Edition,effective_Semester_ID,effective_Term,draft_ID,draft_Revision,approved_By,evidence_JSON) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$local,$v['base'],$v['code'],$v['catalog'],$v['effectiveSemester'],$term,$draft['draft_ID'],$revision,$this->adminID,json_encode($approval,JSON_THROW_ON_ERROR)]);
        if($afterWrite)$afterWrite('publication');
        $this->pdo->prepare("UPDATE NB_CourseDraft SET state='Published',revision=?,published_Course_ID=? WHERE draft_ID=?")->execute([$revision+1,$local,$draft['draft_ID']]);$this->pdo->prepare('INSERT INTO NB_CourseDraftRevision(draft_ID,revision,actor_ID,action,payload_JSON) VALUES(?,?,?,?,?)')->execute([$draft['draft_ID'],$revision+1,$this->adminID,'Publish',json_encode(['definition'=>$v,'approval'=>$approval],JSON_THROW_ON_ERROR)]);if($afterWrite)$afterWrite('complete');return$local;
    }

}
