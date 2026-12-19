<?php
declare(strict_types=1);
/** Owner-adopted project metadata only. Never supplies curriculum, prerequisite or offering authority. */
final class LegacyCourseBaseline
{
    public function __construct(private PDO $pdo){}
    private function policy():array
    {
        $p=json_decode(file_get_contents(__DIR__.'/../config/legacy-course-baselines.json'),true,512,JSON_THROW_ON_ERROR);
        if(($p['version']??null)!==1||($p['approval']['scope']??null)!=='legacy-course-metadata-only'||($p['approval']['revoked']??null)!==false||($p['approval']['externalCatalogCertification']??null)!==false)throw new DomainException('The Northbridge legacy baseline approval is unavailable or revoked.');return $p;
    }
    public static function hash(array $v):string{return \Northbridge\Academic\CourseVersions::hash($v);}
    private function physical(string $id):array
    {
        $q=$this->pdo->prepare('SELECT * FROM Course WHERE course_ID=?');$q->execute([$id]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)throw new DomainException('Select an existing course.');return$r;
    }
    private function edges(string $id):array{$q=$this->pdo->prepare('SELECT prerequisite_course_ID,min_Grade_Req FROM Course_Prerequisite WHERE course_ID=? ORDER BY prerequisite_course_ID');$q->execute([$id]);return$q->fetchAll(PDO::FETCH_ASSOC);}
    public function state(string $id,int $depth=0):?array
    {
        if($depth>20)throw new DomainException('Legacy course revision lineage requires review.');
        $r=$this->physical($id);$q=$this->pdo->prepare('SELECT (SELECT COUNT(*) FROM NB_AcademicCourse WHERE course_ID=?)+(SELECT COUNT(*) FROM NB_GraduateCourseVersion WHERE relational_Course_ID=?)');$q->execute([$id,$id]);if((int)$q->fetchColumn()!==0)return null;$p=$this->policy();
        if(isset($p['baselines'][$id])){$b=$p['baselines'][$id];if(self::hash(['course'=>$r,'recordedPrerequisites'=>$this->edges($id)])!==self::hash($b))throw new DomainException('The recorded legacy baseline changed; renewed owner review is required.');return['course'=>$r,'code'=>$id,'root'=>$id,'catalog'=>null,'effectiveSemester'=>null,'effectiveTerm'=>null,'approval'=>$p['approval'],'policyHash'=>self::hash($p),'rootHash'=>self::hash($b),'receipt'=>null];}
        $q=$this->pdo->prepare("SELECT * FROM NB_CourseDraft WHERE published_Course_ID=? AND state='Published'");$q->execute([$id]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);if(!$rows)return null;if(count($rows)!==1)throw new DomainException('Ambiguous project course revision.');$draft=$rows[0];$v=json_decode($draft['payload_JSON'],true,512,JSON_THROW_ON_ERROR);
        if(($v['origin']??null)!=='source-revision'||!is_string($v['base']??null))return null;
        $q=$this->pdo->prepare("SELECT * FROM NB_CourseDraftRevision WHERE draft_ID=? AND revision=? AND action='Publish'");$q->execute([$draft['draft_ID'],$draft['revision']]);$receipt=$q->fetch(PDO::FETCH_ASSOC);$e=$receipt?json_decode($receipt['payload_JSON'],true,512,JSON_THROW_ON_ERROR):null;
        $parent=$this->state($v['base'],$depth+1);if(!$parent||($e['kind']??null)!=='northbridge-legacy-course-metadata-revision'||($e['target']??null)!==$this->pdo->query('SELECT DATABASE()')->fetchColumn()||($e['policyHash']??null)!==self::hash($p)||($e['definition']??null)!==$v||($e['predecessorHash']??null)!==$this->stateHash($parent)||(!is_array($e['publishedCourse']??null)||self::hash($e['publishedCourse'])!==self::hash($r))||($e['academicActivationAllowed']??null)!==false||$v['rule']!==['type'=>'review-required'])throw new DomainException('Project course revision evidence requires review.');
        return['course'=>$r,'code'=>$v['code'],'root'=>$parent['root'],'catalog'=>$v['catalog'],'effectiveSemester'=>$v['effectiveSemester'],'effectiveTerm'=>$e['effectiveTerm'],'approval'=>$p['approval'],'policyHash'=>self::hash($p),'rootHash'=>$parent['rootHash'],'receipt'=>$draft['draft_ID']];
    }
    public function stateHash(array $s):string{return self::hash($s);}
    public function fromState(array $s):array
    {
        $r=$s['course'];return['code'=>$s['code'],'catalog'=>$s['catalog']??'2026-2027','degree'=>$r['course_Type']==='Graduate'?'Graduate':'Undergraduate','department'=>(int)$r['dept_ID'],'title'=>$r['course_Name'],'description'=>$r['course_DSC'],'credits'=>(int)$r['course_Credits'],'rule'=>['type'=>'review-required'],'source'=>['reference'=>'Northbridge owner-adopted legacy metadata baseline; external catalog applicability unresolved','sha256'=>$s['rootHash']],'origin'=>'source-revision','base'=>$r['course_ID'],'projectReason'=>''];
    }
    public function validate(array $v,array $s):array
    {
        $r=$s['course'];$degree=$r['course_Type']==='Graduate'?'Graduate':'Undergraduate';
        if($v['code']!==$s['code']||$v['degree']!==$degree||($v['origin']??null)!=='source-revision'||($v['base']??null)!==$r['course_ID'])throw new DomainException('The recorded course identity and academic level must remain unchanged.');
        if($v['rule']!==['type'=>'review-required']||self::hash($v['source'])!==self::hash($this->fromState($s)['source']))throw new DomainException('Legacy prerequisite and source evidence cannot be certified through this metadata form.');
        $reason=$v['projectReason']??'';if(!is_string($reason)||mb_strlen(trim($reason))<8||mb_strlen($reason)>1000||preg_match('/[\x00-\x1f\x7f]/',$reason))throw new DomainException('Document the reason for this prospective course update (8–1000 characters).');$v['projectReason']=trim($reason);
        if(!isset($v['effectiveSemester']))throw new DomainException('Select a prospective effective semester.');
        $q=$this->pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=?');$q->execute([$v['effectiveSemester']]);$term=$q->fetchColumn();if(!is_string($term)||!preg_match('/^(Spring|Fall) (20[0-9]{2})$/D',$term,$m))throw new DomainException('Select an exact regular semester.');
        $ref=(int)($m[2].($m[1]==='Fall'?'09':'02'));require_once __DIR__.'/academic/prospective-program-binding.php';
        $start=(int)substr($v['catalog'],0,4);$editionOK=(int)$m[2]===($m[1]==='Spring'?$start+1:$start);
        if(!$editionOK||$ref<=Northbridge\Academic\program_amendment_current_term()||$s['effectiveTerm']!==null&&$ref<=(int)$s['effectiveTerm'])throw new DomainException('Use a later prospective term within the selected catalog edition. Existing versions stay unchanged.');
        if($v['title']===$r['course_Name']&&$v['description']===$r['course_DSC']&&(int)$v['credits']===(int)$r['course_Credits']&&(int)$v['department']===(int)$r['dept_ID'])throw new DomainException('No course information changed.');
        return$v;
    }
    /** Called only by CourseManagement under its normal Write Admin transaction and allocation lock. */
    public function publish(array $draft,array $v,int $actor,?Closure $fault):string
    {
        if(!$this->pdo->inTransaction()||!admin_can_write($this->pdo,$actor,true))throw new DomainException('An authorized course transaction is required.');$q=$this->pdo->prepare('SELECT IS_USED_LOCK(?)=CONNECTION_ID()');$q->execute(['nb-course:'.$this->pdo->query('SELECT DATABASE()')->fetchColumn()]);if((int)$q->fetchColumn()!==1)throw new LogicException('The existing course allocation lock is required.');
        $s=$this->state($v['base']);if(!$s)throw new DomainException('Owner-adopted legacy course baseline required.');$this->validate($v,$s);$this->pdo->prepare('SELECT course_ID FROM Course WHERE course_ID=? FOR SHARE')->execute([$v['base']]);
        $q=$this->pdo->prepare("SELECT 1 FROM NB_CourseDraft WHERE base_Course_ID=? AND state='Published' LIMIT 1");$q->execute([$v['base']]);if($q->fetchColumn())throw new DomainException('A successor already exists. Select that exact revision before another update.');
        $id='NBL'.strtoupper(substr(self::hash(['baseline'=>$s['root'],'predecessor'=>$v['base'],'definition'=>$v]),0,17));
        $course=['course_ID'=>$id,'dept_ID'=>(int)$v['department'],'course_Name'=>$v['title'],'course_Credits'=>(int)$v['credits'],'course_DSC'=>$v['description'],'course_Type'=>$s['course']['course_Type']];
        $this->pdo->prepare('INSERT INTO Course(course_ID,dept_ID,course_Name,course_Credits,course_DSC,course_Type) VALUES(?,?,?,?,?,?)')->execute(array_values($course));if($fault)$fault('course');
        $q=$this->pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=?');$q->execute([$v['effectiveSemester']]);preg_match('/^(Spring|Fall) (20[0-9]{2})$/D',$q->fetchColumn(),$m);$term=(int)($m[2].($m[1]==='Fall'?'09':'02'));
        $next=(int)$draft['revision']+1;$e=['kind'=>'northbridge-legacy-course-metadata-revision','target'=>$this->pdo->query('SELECT DATABASE()')->fetchColumn(),'definition'=>$v,'publishedCourse'=>$course,'predecessorHash'=>$this->stateHash($s),'policyHash'=>$s['policyHash'],'approval'=>$s['approval'],'effectiveTerm'=>$term,'academicActivationAllowed'=>false,'recordedPrerequisiteRoot'=>$s['root']];
        $this->pdo->prepare("UPDATE NB_CourseDraft SET state='Published',revision=?,published_Course_ID=? WHERE draft_ID=?")->execute([$next,$id,$draft['draft_ID']]);$this->pdo->prepare("INSERT INTO NB_CourseDraftRevision(draft_ID,revision,actor_ID,action,payload_JSON) VALUES(?,?,?,'Publish',?)")->execute([$draft['draft_ID'],$next,$actor,json_encode($e,JSON_THROW_ON_ERROR)]);if($fault)$fault('publication');return$id;
    }
    /** Catalog-only projection. Original section/history readers retain exact physical identities. */
    public function revisions():array
    {
        $rows=[];foreach($this->pdo->query("SELECT published_Course_ID FROM NB_CourseDraft WHERE state='Published' AND payload_JSON->>'$.projectReason' IS NOT NULL")as$r){try{$s=$this->state($r['published_Course_ID']);if($s)$rows[$r['published_Course_ID']]=$s;}catch(DomainException){/* Keep factual records visible; never promote invalid revision evidence. */}}return$rows;
    }
}
