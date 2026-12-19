<?php
declare(strict_types=1);
namespace Northbridge\Academic;
require_once __DIR__.'/program-publications.php';
require_once __DIR__.'/prospective-program-binding.php';
require_once __DIR__.'/../graduate/Identity.php';
require_once __DIR__.'/../environment.php';

/** Exact historical identities; a new declaration may choose its approved effective initial edition. */
final class CourseVersions
{
 public const PROJECT_GRADE_REVISION = 'northbridge-project-prerequisite-grades';

 public function __construct(private \PDO $pdo){}
 public static function hash(array $value):string{ $sort=function($v)use(&$sort){if(!is_array($v))return$v;if(!array_is_list($v))ksort($v);return array_map($sort,$v);};return hash('sha256',json_encode($sort($value),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)); }
 /** SQL for catalog readers. The alias is an application-defined NB_AcademicCourse table alias. */
 public static function prerequisiteRuleSql(string $alias='n'):string
 {
  $kind=self::PROJECT_GRADE_REVISION;
  return "CASE WHEN JSON_TYPE($alias.definition_JSON->'$.projectPublication')='OBJECT' THEN COALESCE((
    SELECT r.payload_JSON->'$.rule' FROM NB_CourseDraft d JOIN NB_CourseDraftRevision r USING(draft_ID)
    WHERE d.published_Course_ID=$alias.course_ID AND d.state='Published' AND d.base_Course_ID IS NULL
    AND r.action='Publish' AND r.revision>d.revision AND r.payload_JSON->>'$.kind'='$kind'
    AND r.payload_JSON->>'$.courseId'=$alias.course_ID
    AND r.payload_JSON->>'$.creationHash'=$alias.definition_JSON->>'$.projectPublication.definitionSHA256'
    AND JSON_TYPE(r.payload_JSON->'$.rule')='OBJECT'
    ORDER BY r.revision DESC LIMIT 1
  ), $alias.rule_JSON) ELSE $alias.rule_JSON END";
 }
 public function byID(string $id):?array
 {
  $rule=self::prerequisiteRuleSql();
  $q=$this->pdo->prepare("SELECT c.*,n.version_Key,n.definition_JSON,$rule AS rule_JSON,n.properties_JSON FROM Course c JOIN NB_AcademicCourse n USING(course_ID) WHERE c.course_ID=?");$q->execute([$id]);$r=$q->fetch();if(!$r)return null;
  foreach(['definition','rule','properties']as$k)$r[$k]=$r[$k.'_JSON']===null?null:json_decode($r[$k.'_JSON'],true,512,JSON_THROW_ON_ERROR);
  if($r['course_Type']!=='Undergraduate'||$r['course_Name']!==$r['definition']['title']||(float)$r['course_Credits']!==(float)$r['definition']['credits'])throw new \DomainException('Course version projection requires registrar review.');return$r;
 }
 public function exact(string $code,string $edition):?array
 {
  $q=$this->pdo->prepare("SELECT course_ID FROM NB_AcademicCourse WHERE definition_JSON->>'$.courseCode'=? AND definition_JSON->>'$.catalogVersion'=?");$q->execute([$code,$edition]);$ids=$q->fetchAll(\PDO::FETCH_COLUMN);if(count($ids)!==1)return null;return$this->byID($ids[0]);
 }
 public function section(int $crn):?array
 {
  $q=$this->pdo->prepare('SELECT course_ID,semester_ID FROM Course_Section WHERE CRN=?');$q->execute([$crn]);$s=$q->fetch();return$s?['section'=>$s,'course'=>$this->byID($s['course_ID'])]:null;
 }
 public function publication(string $id):?array
 {
  $q=$this->pdo->prepare('SELECT * FROM NB_UndergraduateCoursePublication WHERE course_ID=?');$q->execute([$id]);return$q->fetch()?:null;
 }
 public function effective(string $id,int $semester):bool
 {
  $p=$this->publication($id);if(!$p)return true;
  $q=$this->pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=?');$q->execute([$semester]);$name=$q->fetchColumn();if(!$name||!preg_match('/^(Fall|Spring) (20[0-9]{2})$/D',$name,$m))return false;return (int)($m[2].($m[1]==='Fall'?'09':'02'))>=(int)$p['effective_Term'];
 }
 public function package(string $key):array
 {
  if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new \DomainException('Invalid requirement package.');$q=$this->pdo->prepare('SELECT definition_JSON FROM NB_UndergraduateRequirementPackage WHERE package_Key=?');$q->execute([$key]);$raw=$q->fetchColumn();if(!$raw)throw new \DomainException('Requirement package needs review.');$p=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
  $approval=$this->approvals();$proof=$approval['packages'][$key]??[];$permitted=($proof['approved']??false)===true||(($proof['synthetic']??false)===true&&$this->pdo->query('SELECT DATABASE()')->fetchColumn()==='northbridge_ow_rebuild_2026_78');if(($proof['synthetic']??false)===true&&$this->pdo->query('SELECT DATABASE()')->fetchColumn()!=='northbridge_ow_rebuild_2026_78')$permitted=false;if(!$permitted)$permitted=program_package_publication($this->pdo,$key)!==null;if(!$this->packageDefinitionMatches($key,$p,$approval)||!$permitted||($p['degree']??null)!=='Undergraduate')throw new \DomainException('Requirement package approval needs review.');if($key!==($approval['baselinePackage']??null)){$q=$this->pdo->prepare('SELECT definition_JSON FROM NB_UndergraduateRequirementPackage WHERE package_Key=?');$q->execute([$approval['baselinePackage']]);$base=json_decode($q->fetchColumn(),true,512,JSON_THROW_ON_ERROR);if($p['institutional']!=$base['institutional']||$p['ge']!=$base['ge'])throw new \DomainException('Institutional or General Education policy changes require separate approval.');}$ordered=null;if(isset($p['orderedProgramsJSON'])){$ordered=json_decode($p['orderedProgramsJSON'],true,512,JSON_THROW_ON_ERROR);if($ordered!=$p['programs'])throw new \DomainException('Requirement ordering evidence does not match.');$p['programs']=$ordered;}
  $source=json_decode(file_get_contents(__DIR__.'/../../database/staging/academic-alignment/rules/curricula.json'),true,512,JSON_THROW_ON_ERROR);$reviewed=[];foreach($source['programs']as$program)$reviewed[$program['program']]=$program;
  foreach($p['programs']as&$program){if(isset($reviewed[$program['program']])&&$reviewed[$program['program']]==$program)$program=$reviewed[$program['program']];elseif($ordered===null)throw new \DomainException('Modified requirement packages need explicit source ordering evidence.');}unset($program);
  return$p;
 }
 private function packageDefinitionMatches(string $key, array $definition, array $approval): bool
 {
    $actual = self::hash($definition);
    if (hash_equals($key, $actual)) return true;

    // The classroom copy redacts local source paths in the already approved baseline.
    // An exact digest ties this exception to that copy in local/demo mode.
    $approved = $approval['packages'][$key] ?? [];
    $classDigest = $approved['classroomProjectionHash'] ?? null;
    return $key === ($approval['baselinePackage'] ?? null)
        && ($approved['approved'] ?? false) === true
        && !($approved['synthetic'] ?? false)
        && in_array(\runtime_value('APP_ENV'), ['local', 'demo'], true)
        && is_string($classDigest)
        && hash_equals($classDigest, $actual);
 }
 public function approvals():array{return json_decode(file_get_contents(__DIR__.'/../../config/undergraduate-version-approvals.json'),true,512,JSON_THROW_ON_ERROR);}
 public function program(int $sid,string $name,string $kind,int $term,bool $prospective=false):array
 {
  if(!in_array($kind,['major','minor'],true))throw new \DomainException('Invalid program kind.');if($kind==='major'){$q=$this->pdo->prepare('SELECT major_ID FROM Major WHERE major_Name=?');$q->execute([$name]);foreach($q->fetchAll(\PDO::FETCH_COLUMN)as$id)\Northbridge\Graduate\Identity::exclude($this->pdo,(int)$id);}$q=$this->pdo->prepare('SELECT s.student_Type FROM Student s WHERE student_ID=?');$q->execute([$sid]);if($q->fetchColumn()!=='Undergraduate')throw new \DomainException('Undergraduate package required.');
  $column=$kind.'_ID';$table=$kind==='major'?'Major':'Minor';
  if($prospective){
   $q=$this->pdo->prepare("SELECT `$column` FROM `$table` WHERE `{$kind}_Name`=?");$q->execute([$name]);$ids=$q->fetchAll(\PDO::FETCH_COLUMN);if(count($ids)!==1)throw new \DomainException('Exact prospective program identity requires review.');
   $link=$kind==='major'?'Student_Major':'Student_Minor';$q=$this->pdo->prepare("SELECT 1 FROM `$link` WHERE student_ID=? AND `$column`=?");$q->execute([$sid,$ids[0]]);
   if(!$q->fetchColumn()){$q=$this->pdo->prepare("SELECT 1 FROM NB_UndergraduateProgramCatalogBinding WHERE student_ID=? AND `$column`=?");$q->execute([$sid,$ids[0]]);if($q->fetchColumn()){if(student_program_can_redeclare($this->pdo,$sid,$kind,(int)$ids[0],$term))return student_selection_initial_rights($this->pdo,$kind,(int)$ids[0],$term);throw new \DomainException('Historical catalog rights require an explicitly reviewed transition.');}$initial=prospective_program_rights($this->pdo,$kind,(int)$ids[0],$term);if($initial!==null)return$initial;}
  }
  $q=$this->pdo->prepare("SELECT b.* FROM NB_UndergraduateProgramCatalogBinding b JOIN `$table` p ON p.$column=b.$column WHERE b.student_ID=? AND p.{$kind}_Name=? AND b.effective_Term<=? ORDER BY b.effective_Term DESC,b.binding_ID");$q->execute([$sid,$name,$term]);$rows=$q->fetchAll();$a=$this->approvals();
  if($rows){$latest=(int)$rows[0]['effective_Term'];$same=array_filter($rows,static fn($v)=>(int)$v['effective_Term']===$latest);$ancestors=[];foreach($same as$v)if($v['predecessor_ID']!==null)$ancestors[$v['predecessor_ID']]=true;$heads=array_values(array_filter($same,static fn($v)=>!isset($ancestors[$v['binding_ID']])));if(count($heads)!==1)throw new \DomainException('Ambiguous catalog bindings require review.');$b=$heads[0];$visited=[];$cursor=$b;while($cursor['predecessor_ID']!==null){if(isset($visited[$cursor['binding_ID']]))throw new \DomainException('Catalog lineage requires review.');$visited[$cursor['binding_ID']]=true;$prior=array_values(array_filter($rows,static fn($v)=>$v['binding_ID']===$cursor['predecessor_ID']));if(count($prior)!==1||(int)$prior[0]['effective_Term']>(int)$cursor['effective_Term'])throw new \DomainException('Catalog lineage requires review.');$cursor=$prior[0];}$visited[$cursor['binding_ID']]=true;foreach($same as$v)if($v['binding_ID']!==$b['binding_ID']&&!isset($visited[$v['binding_ID']]))throw new \DomainException('Ambiguous catalog bindings require review.');$e=json_decode($b['evidence_JSON'],true);$identity=array_diff_key($b,['evidence_JSON'=>1]);$proof=$a['bindings'][self::hash($identity)]??[];$approved=($proof['approved']??false)===true||(($proof['synthetic']??false)===true&&($this->pdo->query('SELECT DATABASE()')->fetchColumn()==='northbridge_ow_rebuild_2026_78'||$this->pdo->query('SELECT DATABASE()')->fetchColumn()==='northbridge_ow_rebuild_2026_100'&&getenv('NORTHBRIDGE_PROGRAM_FIXTURE_APPROVALS')==='1'));if(!$approved&&isset($e['transitionManifestKey'],$a['transitions'][$e['transitionManifestKey']]['events']))foreach($a['transitions'][$e['transitionManifestKey']]['events']as$event){$actual=array_diff_key($b,['evidence_JSON'=>1,'approved_By'=>1]);if($actual==$event)$approved=true;}
  if(!$approved)$approved=prospective_program_binding_valid($this->pdo,$b,$e);
  if(!$approved||$b['action']!=='Bind'||($e['approved']??null)!==true)throw new \DomainException('Catalog binding requires advisor review.');$key=$b['package_Key'];}
  else {$q=$this->pdo->prepare("SELECT 1 FROM NB_UndergraduateProgramCatalogBinding b JOIN `$table` p ON p.$column=b.$column WHERE b.student_ID=? AND p.{$kind}_Name=? AND b.effective_Term>? LIMIT 1");$q->execute([$sid,$name,$term]);if($q->fetchColumn())throw new \DomainException('This approved prospective catalog takes effect in a later term. Current degree eligibility requires review.');$key=$a['baselinePackage']??null;}
  if(!is_string($key))throw new \DomainException('Baseline catalog package requires review.');$p=$this->package($key);
  if($key!==($a['baselinePackage']??null)){$published=program_package_publication($this->pdo,$key);if($published&&($published['payload']['name']!==$name||$published['payload']['kind']!==$kind||$term<(int)$published['effective_Term']))throw new \DomainException('This program catalog is not effective for this declaration and term.');}
  foreach($p['programs']as$program)if($program['program']===$name&&$program['kind']===$kind)return['key'=>$key,'package'=>$p,'program'=>$program,'explicitBinding'=>(bool)$rows,'programCourseRefs'=>$p['programAmendmentCourseRefs']??null,'metadata'=>$p['programAmendment']['metadata']??null,'department'=>$p['programAmendment']['department']??null];
  throw new \DomainException('Program is absent from the approved requirement package.');
 }
 /** Program-scoped version acceptance; display-code equality never supplies an equivalence. */
 public function scopeStudent(array $student,array $rights):array
 {
  $package=$rights['package'];$program=$rights['program'];$refs=$rights['programCourseRefs']??$package['courseRefs'];$explicit=[];
  $walk=function($node)use(&$walk,&$explicit,$refs){if(is_string($node)&&isset($refs[$node]))$explicit[$refs[$node]]=true;if(!is_array($node))return;if(isset($node['courseCode'])){$key=$node['courseCode'].(isset($node['catalogVersion'])&&$node['catalogVersion']!=='2026-2027'?'@'.$node['catalogVersion']:'');if(isset($refs[$key]))$explicit[$refs[$key]]=true;}foreach($node as$v)$walk($v);};$walk($program);
  $edition=$program['catalogEdition']??$package['edition'];foreach($student['attempts']as&$a){$key=$a['courseCode'].($edition==='2026-2027'?'':'@'.$edition);$physical=$a['courseId']??null;$a['requirementVersionAccepted']=$physical!==null&&(($refs[$key]??null)===$physical||isset($explicit[$physical]));}unset($a);return$student;
 }
 /** Called only inside the existing locked, authenticated program-request transaction. */
 public function transitionManifest(array $request):?array
 {
  if(!$this->pdo->inTransaction())throw new \DomainException('A locked program transaction is required.');
  $q=$this->pdo->prepare('SELECT * FROM NB_UndergraduateProgramCatalogBinding WHERE student_ID=? ORDER BY binding_ID FOR UPDATE');$q->execute([(int)$request['student_ID']]);$rows=$q->fetchAll();$key=self::hash(['request'=>$request,'priorBindings'=>$rows]);$a=$this->approvals();$packet=$a['transitions'][$key]??null;
  if($packet===null){$scope=$request['program_Kind'];if(!in_array($scope,['major','minor'],true))throw new \DomainException('Invalid program scope.');$affected=array_filter([(int)($request['old_'.ucfirst($scope).'_ID']??0),(int)($request['new_'.ucfirst($scope).'_ID']??0)]);foreach($rows as$row)if(in_array((int)($row[$scope.'_ID']??0),$affected,true))throw new \DomainException('A reviewed catalog-binding transition manifest is required.');return null;}
  if(($packet['synthetic']??false)===true&&$this->pdo->query('SELECT DATABASE()')->fetchColumn()!=='northbridge_ow_rebuild_2026_78')throw new \DomainException('Synthetic transitions cannot activate here.');
  if(($packet['approved']??false)!==true&&($packet['synthetic']??false)!==true)throw new \DomainException('Catalog transition is not approved.');
  if(!is_array($packet['events']??null)||!array_is_list($packet['events'])||!$packet['events']||count($packet['events'])>2)throw new \DomainException('Invalid catalog transition manifest.');return ['key'=>$key,'events'=>$packet['events']];
 }
 public function applyTransition(array $request,array $packet,int $admin):void
 {
  if(!$this->pdo->inTransaction()||!\admin_can_write($this->pdo,$admin,true))throw new \DomainException('Write authorization and a program transaction are required.');
  $a=$this->approvals();if(($a['transitions'][$packet['key']]['events']??null)!==$packet['events'])throw new \DomainException('Catalog transition approval changed.');
  $sid=(int)$request['student_ID'];$kind=$request['program_Kind'];if(!in_array($kind,['major','minor'],true))throw new \DomainException('Invalid program scope.');$column=$kind.'_ID';$table=$kind==='major'?'Major':'Minor';$needed=[];if($request['request_Action']!=='add')$needed['End']=(int)$request['old_'.ucfirst($kind).'_ID'];if($request['request_Action']!=='remove')$needed['Bind']=(int)$request['new_'.ucfirst($kind).'_ID'];
  foreach($packet['events']as$e){$fields=['binding_ID','student_ID','major_ID','minor_ID','package_Key','effective_Semester_ID','effective_Term','action','predecessor_ID','request_ID'];if(array_diff(array_keys($e),$fields)||array_diff($fields,array_keys($e)))throw new \DomainException('Unsupported catalog transition fields.');
   if(!preg_match('/^[a-f0-9]{32}$/D',$e['binding_ID'])||(int)$e['student_ID']!==$sid||(int)$e['request_ID']!==(int)$request['request_ID']||!isset($needed[$e['action']])||(int)($e[$column]??0)!==$needed[$e['action']]||$e[$kind==='major'?'minor_ID':'major_ID']!==null)throw new \DomainException('Catalog transition ownership or scope mismatch.');
   $q=$this->pdo->prepare('SELECT student_Type FROM Student WHERE student_ID=?');$q->execute([$sid]);if($q->fetchColumn()!=='Undergraduate')throw new \DomainException('Undergraduate binding required.');
   $q=$this->pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=?');$q->execute([(int)$e['effective_Semester_ID']]);$name=$q->fetchColumn();if(!$name||!preg_match('/^(Spring|Fall) (20[0-9]{2})$/D',$name,$m)||(int)$e['effective_Term']!==(int)($m[2].($m[1]==='Fall'?'09':'02')))throw new \DomainException('Catalog transition term evidence differs.');
   if($e['action']==='Bind'){$link=$kind==='major'?'Student_Major':'Student_Minor';$q=$this->pdo->prepare("SELECT 1 FROM `$link` WHERE student_ID=? AND `$column`=?");$q->execute([$sid,$e[$column]]);if(!$q->fetchColumn())throw new \DomainException('Binding does not match an approved active declaration.');}
   if($kind==='major')\Northbridge\Graduate\Identity::exclude($this->pdo,(int)$e[$column]);   $p=$this->package($e['package_Key']);$q=$this->pdo->prepare("SELECT {$kind}_Name FROM `$table` WHERE `$column`=?");$q->execute([(int)$e[$column]]);$name=$q->fetchColumn();$matches=array_filter($p['programs'],static fn($v)=>$v['kind']===$kind&&$v['program']===$name);if(count($matches)!==1)throw new \DomainException('Program missing from reviewed package.');
   if($e['predecessor_ID']!==null){$q=$this->pdo->prepare("SELECT * FROM NB_UndergraduateProgramCatalogBinding WHERE binding_ID=? AND student_ID=? AND `$column`=?");$q->execute([$e['predecessor_ID'],$sid,$e[$column]]);$prior=$q->fetch();if(!$prior||(int)$prior['effective_Term']>(int)$e['effective_Term'])throw new \DomainException('Invalid catalog binding lineage.');}
   $e['approved_By']=$admin;$e['evidence_JSON']=json_encode(['approved'=>true,'transitionManifestKey'=>$packet['key']],JSON_THROW_ON_ERROR);$cols=array_keys($e);$this->pdo->prepare('INSERT INTO NB_UndergraduateProgramCatalogBinding(`'.implode('`,`',$cols).'`) VALUES('.implode(',',array_fill(0,count($cols),'?')).')')->execute(array_values($e));unset($needed[$e['action']]);
  }
  if($needed)throw new \DomainException('Catalog transition does not cover the complete program decision.');
 }
 /** Rollback must never erase or reinterpret a referenced successor. Read-only operator gate. */
 public function rollbackAssessment():array
 {
  $sections=(int)$this->pdo->query('SELECT COUNT(*) FROM Course_Section cs JOIN NB_UndergraduateCoursePublication p ON p.course_ID=cs.course_ID')->fetchColumn();
  $history=(int)$this->pdo->query('SELECT COUNT(*) FROM Student_History h JOIN NB_UndergraduateCoursePublication p ON p.course_ID=h.course_ID')->fetchColumn();
  $bindings=(int)$this->pdo->query('SELECT COUNT(*) FROM NB_UndergraduateProgramCatalogBinding')->fetchColumn();
  return ['legacyRollbackAllowed'=>$sections===0&&$history===0&&$bindings===0,'successorSections'=>$sections,'successorHistory'=>$history,'catalogBindingEvents'=>$bindings,'policy'=>'Referenced versions require version-aware readers and forward recovery; never restore an old snapshot over legitimate records.'];
 }
 /** Compatibility manifest is read-only and carries no new catalog assignment authority. */
 public function bindingManifest():array
 {
  $q=$this->pdo->query("SELECT sm.student_ID,'major' kind,sm.major_ID program_ID,m.major_Name name,sm.date_Of_Choice declared_Date,(s.major_ID=sm.major_ID) is_Primary FROM Student_Major sm JOIN Major m USING(major_ID) JOIN Student s USING(student_ID) WHERE s.student_Type='Undergraduate' UNION ALL SELECT sm.student_ID,'minor',sm.minor_ID,m.minor_Name,sm.date_Of_Choice,0 FROM Student_Minor sm JOIN Minor m USING(minor_ID) JOIN Student s USING(student_ID) WHERE s.student_Type='Undergraduate'");$a=$this->approvals();$out=[];foreach($q as$r)$out[]=$r+['proposedExistingPackage'=>$a['baselinePackage'],'action'=>'review-only; no insert authorized','catalogRightsEvidence'=>'Accepted77 behavior snapshot; historical rights are not newly certified'];return$out;
 }
}
