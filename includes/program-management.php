<?php
declare(strict_types=1);
require_once __DIR__.'/admin-users.php';
require_once __DIR__.'/program-amendments.php';

/** Admin curriculum authoring never changes declarations or existing catalog packages. */
final class ProgramManagement
{
 public function __construct(private PDO $pdo,private int $actor){}
 public static function hash(array $v):string{return Northbridge\Academic\CourseVersions::hash($v);}
 private function auth(bool $write=false):void{(new AdminUsers($this->pdo,$this->actor))->authorize($write);}
 public static function kind(string $kind):array{return match($kind){'major'=>['Major','major_ID','major_Name'],'minor'=>['Minor','minor_ID','minor_Name'],default=>throw new DomainException('Select Major or Minor.')};}
 public static function id(mixed $value):int{return AdminUsers::id(is_int($value)?(string)$value:$value);}
 private function tx(Closure $fn):mixed
 {
  $this->auth(true);if($this->pdo->inTransaction())throw new LogicException('Independent program transaction required.');$key='nb-program:'.$this->pdo->query('SELECT DATABASE()')->fetchColumn();$q=$this->pdo->prepare('SELECT GET_LOCK(?,5)');$q->execute([$key]);if((int)$q->fetchColumn()!==1)throw new DomainException('Another program edit is in progress. Reload and try again.');
  try{$this->pdo->beginTransaction();$this->auth(true);$r=$fn();$this->auth(true);$this->pdo->commit();return$r;}catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();if($e instanceof PDOException&&(int)($e->errorInfo[1]??0)===1062)throw new DomainException('This program version already exists. Reload the directory.');throw$e;}finally{$this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$key]);}
 }
 public function directory(string $kind):array
 {
  $this->auth();[$t,$id,$name]=self::kind($kind);$rows=$this->pdo->query("SELECT p.$id id,p.$name name,p.dept_ID,d.dept_Name FROM `$t` p JOIN Department d USING(dept_ID) ".($kind==='major'?' WHERE NOT EXISTS(SELECT 1 FROM NB_GraduateProgramIdentity gi WHERE gi.major_ID=p.major_ID)':'')." ORDER BY p.$name,p.$id")->fetchAll();
  // Authoring selects reviewed programs; historical identities remain stored and readable.
  return array_values(array_filter($rows,function($row)use($kind){try{$this->seed($kind,(int)$row['id']);return true;}catch(DomainException$e){if($e->getMessage()==='The existing program needs reviewed undergraduate requirements before it can be revised.')return false;throw$e;}}));
 }
 public function drafts(string $kind):array{$this->auth();self::kind($kind);$q=$this->pdo->prepare('SELECT draft_ID,program_Name,catalog_Edition,revision,state FROM NB_ProgramDraft WHERE program_Kind=? ORDER BY program_Name,catalog_Edition,draft_ID');$q->execute([$kind]);$rows=$q->fetchAll();$column=$kind.'_ID';$q=$this->pdo->query("SELECT a.amendment_ID draft_ID,a.catalog_Edition,a.revision,a.action state,a.payload_JSON FROM NB_ProgramAmendment a WHERE a.`$column` IS NOT NULL AND NOT EXISTS(SELECT 1 FROM NB_ProgramAmendment child WHERE child.predecessor_event_ID=a.event_ID) ORDER BY a.recorded_At");foreach($q as$r){$p=json_decode($r['payload_JSON'],true,512,JSON_THROW_ON_ERROR);$rows[]=['draft_ID'=>$r['draft_ID'],'catalog_Edition'=>$r['catalog_Edition'],'revision'=>$r['revision'],'state'=>$r['state'],'program_Name'=>$p['metadata']['displayName']??$p['name']];}return$rows;}
 public function draft(string $id,bool $lock=false):array
 {
  $this->auth();if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new DomainException('Select a valid program draft.');$q=$this->pdo->prepare('SELECT * FROM NB_ProgramDraft WHERE draft_ID=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);$d=$q->fetch();$am=(new ProgramAmendments($this->pdo,$this->actor))->draft($id);if($d&&$am)throw new DomainException('Ambiguous draft identity requires review.');if($am)return$am;if(!$d)throw new DomainException('Program draft could not be found.');$d['payload']=json_decode($d['payload_JSON'],true,512,JSON_THROW_ON_ERROR);$d['legacyUpdateDraft']=($d['payload']['baseID']??null)!==null;return$d;
 }
 public function compatibility(array$p):array
 {
  $this->auth();if(($p['baseID']??null)===null)return[];[$table,$column]=self::kind($p['kind']);$link=$p['kind']==='major'?'Student_Major':'Student_Minor';$q=$this->pdo->prepare("SELECT dept_ID FROM `$table` WHERE `$column`=?");$q->execute([$p['baseID']]);$department=$q->fetchColumn();$q=$this->pdo->prepare("SELECT COUNT(*) FROM `$link` WHERE `$column`=?");$q->execute([$p['baseID']]);$declarations=(int)$q->fetchColumn();$q=$this->pdo->prepare("SELECT COUNT(*) FROM Advisor a JOIN `$link` l USING(student_ID) WHERE l.`$column`=?");$q->execute([$p['baseID']]);$advisors=(int)$q->fetchColumn();$q=$this->pdo->prepare("SELECT COUNT(*) FROM NB_UndergraduateProgramCatalogBinding WHERE `$column`=?");$q->execute([$p['baseID']]);return['physicalDepartment'=>(int)$department,'versionDepartment'=>(int)$p['department'],'declarationsPreserved'=>$declarations,'advisorLinksPreserved'=>$advisors,'bindingsPreserved'=>(int)$q->fetchColumn(),'newVersionDeclarations'=>'review-required'];
 }
 public function history(string$id):array
 {
  $this->draft($id);$q=$this->pdo->prepare('SELECT revision,action,actor_ID,recorded_At FROM NB_ProgramAmendment WHERE amendment_ID=? ORDER BY revision');$q->execute([$id]);$rows=$q->fetchAll();if($rows)return$rows;$q=$this->pdo->prepare('SELECT revision,action,actor_ID,recorded_At FROM NB_ProgramDraftRevision WHERE draft_ID=? ORDER BY revision');$q->execute([$id]);return$q->fetchAll();
 }
 public function seed(string $kind,int $id):array
 {
  if($kind==='major')Northbridge\Graduate\Identity::exclude($this->pdo,$id);
  $this->auth();[$t,$column,$name]=self::kind($kind);$q=$this->pdo->prepare("SELECT * FROM `$t` WHERE `$column`=?");$q->execute([$id]);$r=$q->fetch();if(!$r)throw new DomainException('Program could not be found.');$q=$this->pdo->prepare("SELECT * FROM NB_UndergraduateProgramPublication WHERE `$column`=? ORDER BY effective_Term DESC,publication_ID");$q->execute([$id]);$pub=$q->fetch();$am=Northbridge\Academic\program_amendment_latest($this->pdo,$kind,$id);if($am)$pub=$am;$v=new Northbridge\Academic\CourseVersions($this->pdo);$package=$v->package($pub['package_Key']??$v->approvals()['baselinePackage']);$requirements=null;foreach($package['programs']as$p)if($p['kind']===$kind&&$p['program']===$r[$name])$requirements=$p;
  if(!$requirements)throw new DomainException('The existing program needs reviewed undergraduate requirements before it can be revised.');$refs=[];$selectors=[];$walk=function($n)use(&$walk,&$refs,&$selectors,$package){if(is_string($n)&&isset($package['courseRefs'][$n]))$refs[$n]=$package['courseRefs'][$n];if(!is_array($n))return;if(isset($n['courseCode'])){$key=$n['courseCode'].(isset($n['catalogVersion'])&&$n['catalogVersion']!=='2026-2027'?'@'.$n['catalogVersion']:'');if(isset($package['courseRefs'][$key]))$refs[$key]=$package['courseRefs'][$key];}if(($n['type']??null)==='choose-by-selector')$selectors[]=$n;foreach($n['selectors']??[]as$selector)$selectors[]=$selector;foreach($n as$x)$walk($x);};$walk($requirements);foreach($selectors as$selector)foreach($package['courseRefs']as$key=>$physical){$code=explode('@',$key)[0];if(!preg_match('/^([A-Z]+)([0-9]+)$/D',$code,$m))continue;$subjects=(array)($selector['subject']??[]);$level=(int)$m[2];if(($subjects&&!in_array($m[1],$subjects,true))||in_array($code,$selector['excludeCourses']??[],true)||isset($selector['levels'])&&!in_array((int)(floor($level/1000)*1000),$selector['levels'],true)||isset($selector['minimumLevel'])&&$level<$selector['minimumLevel'])continue;$refs[$key]=$physical;}if($am)$refs=$am['payload']['courseRefs'];
  return['kind'=>$kind,'name'=>$r[$name],'degree'=>'Undergraduate','department'=>$am?(int)$am['payload']['department']:(int)$r['dept_ID'],'catalog'=>$pub['catalog_Edition']??$package['edition'],'effectiveSemester'=>null,'baseID'=>$id,'predecessor'=>$pub['publication_ID']??null,'baseHash'=>self::hash(['identity'=>$r,'publication'=>$pub?:null,'requirements'=>$requirements]),'requirements'=>$requirements,'courseRefs'=>$refs,'source'=>['reference'=>'','sha256'=>''],'metadata'=>['displayName'=>$am['payload']['metadata']['displayName']??$r[$name],'existingStudents'=>'retain-approved-bindings','advisors'=>'unchanged','newDeclarations'=>'review-required']];
 }
 /** Background metadata comes only from current, exactly approved amendment preparations. */
 private function updatePreparations(string$kind,int$id):array
 {
  $this->auth();self::kind($kind);$column=$kind.'_ID';$base=$this->seed($kind,$id);$state=[];$packets=[];
  $q=$this->pdo->prepare("SELECT a.* FROM NB_ProgramAmendment a WHERE a.`$column`=? AND NOT EXISTS(SELECT 1 FROM NB_ProgramAmendment child WHERE child.predecessor_event_ID=a.event_ID) ORDER BY a.amendment_ID,a.revision");$q->execute([$id]);
  foreach($q as$row){$proof=null;$p=null;
   try{$p=json_decode($row['payload_JSON'],true,64,JSON_THROW_ON_ERROR);if($row['action']==='Draft'&&is_array($p)&&($p['kind']??null)===$kind&&($p['baseID']??null)===$id&&($p['degree']??null)==='Undergraduate'&&($p['name']??null)===$base['name']&&($p['baseHash']??null)===$base['baseHash']&&($p['predecessor']??null)===$base['predecessor'])$proof=Northbridge\Academic\program_publication_approval($this->pdo,$p);}catch(JsonException){/* Invalid preparation never becomes authority. */}
   $state[]=['id'=>$row['amendment_ID'],'revision'=>(int)$row['revision'],'payloadSHA256'=>hash('sha256',$row['payload_JSON']),'approval'=>$proof];
   if($proof)$packets[]=['id'=>$row['amendment_ID'],'revision'=>(int)$row['revision'],'payload'=>$p];
  }
  return['state'=>['baseHash'=>$base['baseHash'],'preparations'=>$state],'packets'=>$packets];
 }
 public function majorUpdatePreparationState(int$id):string{return$this->updatePreparationState('major',$id);}
 public function updatePreparationState(string$kind,int$id):string{return self::hash($this->updatePreparations($kind,$id)['state']);}
 /** Source and timing stay server-resolved; submitted requirements must match exact approved evidence. */
 public function publishMajorUpdateFromRecordedApproval(int$id,string$displayName,int$department,string$expectedState,?Closure$fault=null):array
 {
  return$this->publishUpdateFromRecordedApproval('major',$id,$displayName,$department,$expectedState,$fault);
 }
 public function publishUpdateFromRecordedApproval(string$kind,int$id,string$displayName,int$department,string$expectedState,?Closure$fault=null,?array$requirements=null,?array$courseRefs=null):array
 {
  $this->auth(true);$context=$this->updatePreparations($kind,$id);
  if(!hash_equals(self::hash($context['state']),$expectedState))throw new DomainException('The prepared '.$kind.' update changed. Reload before publishing.');
  if(($requirements===null)!==($courseRefs===null))throw new DomainException('Provide both requirements and exact course associations.');
  $matches=array_values(array_filter($context['packets'],static fn($d)=>($d['payload']['metadata']['displayName']??null)===$displayName&&(int)$d['payload']['department']===$department&&($requirements===null||(self::hash($d['payload']['requirements'])===self::hash($requirements)&&self::hash($d['payload']['courseRefs'])===self::hash($courseRefs)))));
  if(!$matches)throw new DomainException('No approved update matches this '.$kind.' and its selected details and requirements. Its catalog, effective semester and curriculum must be prepared and approved before publication. No changes were made.');
  if(count($matches)!==1)throw new DomainException('Multiple approved updates match this '.$kind.'. The exact effective version must be resolved before publication. No changes were made.');
  $d=$matches[0];return(new ProgramAmendments($this->pdo,$this->actor))->saveAndPublish($d['payload'],$d['id'],$d['revision'],$fault);
 }
 public function validate(array $p,bool $publish=false):array
 {
  $keys=['kind','name','degree','department','catalog','effectiveSemester','baseID','predecessor','baseHash','requirements','courseRefs','source'];if(array_diff(array_keys($p),[...$keys,'metadata'])||array_diff($keys,array_keys($p)))throw new DomainException('Provide the exact supported program fields.');self::kind(is_string($p['kind'])?$p['kind']:'');
  if($p['degree']!=='Undergraduate')throw new DomainException('Graduate curriculum authoring requires verified program and policy evidence. Certificates are excluded.');if(!is_string($p['name'])||trim($p['name'])===''||mb_strlen($p['name'])>100||preg_match('/[\x00-\x1f\x7f]/u',$p['name']))throw new DomainException('Enter a valid program name of at most100 characters.');$p['name']=trim($p['name']);$p['department']=self::id($p['department']);$q=$this->pdo->prepare('SELECT dept_ID FROM Department WHERE dept_ID=?');$q->execute([$p['department']]);if(!$q->fetchColumn())throw new DomainException('Select an existing department.');
  if(!is_string($p['catalog'])||!preg_match('/^(20[0-9]{2})-(20[0-9]{2})$/D',$p['catalog'],$m)||(int)$m[2]!==1+(int)$m[1])throw new DomainException('Select an explicit consecutive academic catalog edition.');
  if($p['effectiveSemester']!==null)$p['effectiveSemester']=self::id($p['effectiveSemester']);if($publish&&$p['effectiveSemester']===null)throw new DomainException('Select an explicit effective semester.');
  if(!is_array($p['source'])||array_diff(array_keys($p['source']),['reference','sha256'])||!is_string($p['source']['reference']??null)||strlen($p['source']['reference'])>1000||!is_string($p['source']['sha256']??null)||strlen($p['source']['sha256'])>64)throw new DomainException('Provide a valid source reference and checksum.');if(!is_array($p['courseRefs'])||count($p['courseRefs'])>200)throw new DomainException('Provide bounded explicit course associations.');
  if($p['requirements']!==null&&(!is_array($p['requirements'])||($p['requirements']['program']??null)!==$p['name']||($p['requirements']['kind']??null)!==$p['kind']||($p['requirements']['catalogEdition']??null)!==$p['catalog']))throw new DomainException('Requirement identity and academic edition must match the program.');if($publish&&$p['requirements']===null)throw new DomainException('Create reviewed requirements before publishing the program.');
  if($p['predecessor']!==null&&(!is_string($p['predecessor'])||!preg_match('/^[a-f0-9]{32}$/D',$p['predecessor'])))throw new DomainException('Invalid predecessor version.');if($p['baseID']!==null)$p['baseID']=self::id($p['baseID']);
  if($p['baseID']===null){if($p['predecessor']!==null||$p['baseHash']!==null)throw new DomainException('A new program cannot claim a predecessor.');[$t,,$name]=self::kind($p['kind']);$q=$this->pdo->prepare("SELECT 1 FROM `$t` WHERE `$name`=?");$q->execute([$p['name']]);if($q->fetchColumn())throw new DomainException('This program already exists. Select Update Program.');}
  else{$base=$this->seed($p['kind'],$p['baseID']);if($p['catalog']<$base['catalog'])throw new DomainException('Catalog versions cannot move backwards.');if(!is_string($p['baseHash'])||!hash_equals($base['baseHash'],$p['baseHash'])||$base['predecessor']!==$p['predecessor'])throw new DomainException('The published program changed. Reload its current version.');if($base['name']!==$p['name'])throw new DomainException('Canonical identity renames require a separate old-to-new migration contract.');$meta=$p['metadata']??null;if(!is_array($meta)||array_diff(array_keys($meta),['displayName','existingStudents','advisors','newDeclarations'])||!is_string($meta['displayName']??null)||mb_strlen($meta['displayName'])>100||preg_match('/[\x00-\x1f\x7f]/u',$meta['displayName']))throw new DomainException('Reviewed version metadata is required.');$normalize=static fn($v)=>strtolower(preg_replace('/[^a-z0-9]/i','',$v));if($normalize($meta['displayName'])!==$normalize($p['name'])||($meta['existingStudents']??null)!=='retain-approved-bindings'||($meta['advisors']??null)!=='unchanged'||($meta['newDeclarations']??null)!=='review-required')throw new DomainException('Metadata changes must preserve canonical identity, existing catalog/advisor relationships and reviewed new declarations.');}

  if(!is_array($p['courseRefs'])||($p['courseRefs']!==[]&&array_is_list($p['courseRefs'])))throw new DomainException('Course associations must map explicit course codes to physical reviewed IDs.');
  if($p['requirements']===null){if($publish)throw new DomainException('Create reviewed program requirements before publication.');return$p;}if(!is_array($p['requirements']))throw new DomainException('Requirements must be an explicit definition.');$def=$p['requirements'];if(($def['program']??null)!==$p['name']||($def['kind']??null)!==$p['kind']||($def['catalogEdition']??null)!==$p['catalog'])throw new DomainException('Requirement identity and catalog must match the program.');
  if($publish)$this->requirements($def,$p);return$p;
 }
 private function requirements(array $d,array $p):void
 {
  if(array_diff(array_keys($d),['program','kind','catalogEdition','status','groups','countingPolicy','policies','source','notes','degreeRequirements','projectDecisions','manualEvidencePolicy','generalEducationPolicy','concentrations']))throw new DomainException('Unsupported requirement definition requires academic review.');
  if($p['baseID']!==null){(new Northbridge\Academic\ProgramRequirementValidation($this->pdo,$p,$this->seed($p['kind'],$p['baseID'])['requirements']))->validate();return;}
  $v=new Northbridge\Academic\CourseVersions($this->pdo);$used=[];$required=[];$group=function(array$g,int$depth=0)use(&$group,&$used,&$required,$p,$v){if($depth>10)throw new DomainException('Requirement structure is too deeply nested.');$type=$g['type']??null;
   if($type==='reviewed-evidence'){if(array_diff(array_keys($g),['type','key','minimumCredits'])||!is_string($g['key']??null)||$g['key']==='')throw new DomainException('Provide an explicit review requirement.');return;}
   if($type==='allocation-group'){if(array_diff(array_keys($g),['type','groups','minimumCredits','minimumCount'])||!is_array($g['groups']??null)||!$g['groups'])throw new DomainException('Invalid allocation group.');foreach($g['groups']as$n){if(!is_array($n))throw new DomainException('Invalid nested requirement group.');$group($n,$depth+1);}return;}
   if(!in_array($type,['all-courses','choose-distinct-courses','choose-credits'],true)||array_diff(array_keys($g),['type','courses','eligibleCourses','minimumCount','minimumCredits','minimumGrade','localCourseRequired']))throw new DomainException('This requirement structure needs reviewed evaluator support before publication.');$codes=$g['courses']??$g['eligibleCourses']??null;if(!is_array($codes)||!array_is_list($codes)||!$codes||count($codes)>100||count(array_unique($codes,SORT_REGULAR))!==count($codes))throw new DomainException('Provide distinct explicit course associations.');if(!isset($g['minimumCredits'])||!is_numeric($g['minimumCredits'])||(float)$g['minimumCredits']<0)throw new DomainException('Required credits need explicit valid evidence.');if($type!=='all-courses'&&(!is_int($g['minimumCount']??null)||$g['minimumCount']<1||$g['minimumCount']>count($codes)))throw new DomainException('Choose a valid required course count.');$sum=0;
   foreach($codes as$code){if(!is_string($code)||!preg_match('/^[A-Z]{2,5}[0-9]{3,5}$/D',$code)||!is_string($p['courseRefs'][$code]??null))throw new DomainException('Every required or elective course needs an explicit physical identity.');$course=$v->byID($p['courseRefs'][$code]);if(!$course||$course['definition']['courseCode']!==$code||!$v->effective($course['course_ID'],$p['effectiveSemester']))throw new DomainException('Course association is missing, wrong-level or not effective for the proposed term.');if($type==='all-courses'){if(isset($required[$code]))throw new DomainException('A required course cannot be counted in multiple mandatory groups.');$required[$code]=true;}$used[$code]=true;$sum+=(float)$course['course_Credits'];}
   if((float)$g['minimumCredits']>$sum)throw new DomainException('Requirement credits exceed associated course availability.');if(isset($g['minimumGrade'])&&!in_array($g['minimumGrade'],['A','A-','B+','B','B-','C+','C','C-','D+','D','D-'],true))throw new DomainException('Unsupported minimum passing grade.');
  };
  if(!is_array($d['groups']??null)||!array_is_list($d['groups'])||!$d['groups']||count($d['groups'])>50)throw new DomainException('Provide reviewed requirement groups.');foreach($d['groups']as$g){if(!is_array($g))throw new DomainException('Invalid requirement group.');$group($g);}
  if(array_diff(array_keys($p['courseRefs']),array_keys($used)))throw new DomainException('Remove unused course associations.');$policy=$d['policies']??null;if(!is_array($policy)||!in_array($policy['minimumGrade']??null,['A','A-','B+','B','B-','C+','C','C-','D+','D','D-'],true))throw new DomainException('An explicit reviewed program minimum grade is required.');
  // More complex existing curriculum policies may be carried forward only exactly, not silently reinterpreted.
  if($p['baseID']!==null){$base=$this->seed($p['kind'],$p['baseID']);if(($base['requirements']['policies']??null)!=$policy||($base['requirements']['degreeRequirements']??null)!=($d['degreeRequirements']??null))throw new DomainException('Degree and program policy changes require a separate approved policy migration.');}
  else{if(array_diff(array_keys($policy),['minimumGrade','majorCredits','minorCredits']))throw new DomainException('Unsupported program policy requires review.');}
  if(($d['countingPolicy']['distinctCoursesWithinProgram']??null)!==true||($d['countingPolicy']['degreeCreditsCountedOnce']??null)!==true)throw new DomainException('Distinct-course and single-credit counting protections must be explicit.');
 }
 /** Exact existing preparation/approval state for a schema-only Create Major form. */
 public function majorCreationState():string
 {
  $this->auth();return self::hash($this->majorCreationPackets()['state']);
 }
 private function majorCreationPackets():array
 {
  $q=$this->pdo->query("SELECT draft_ID,revision,payload_JSON FROM NB_ProgramDraft WHERE program_Kind='major' AND state='Draft' ORDER BY draft_ID".($this->pdo->inTransaction()?' FOR UPDATE':''));$state=[];$packets=[];
  foreach($q as$row){$proof=null;$p=null;try{$p=json_decode($row['payload_JSON'],true,64,JSON_THROW_ON_ERROR);if(is_array($p)&&($p['kind']??null)==='major'&&($p['degree']??null)==='Undergraduate'&&array_key_exists('baseID',$p)&&$p['baseID']===null)$proof=Northbridge\Academic\program_publication_approval($this->pdo,$p);}catch(JsonException){/* Unreadable preparation is never publication authority. */}
   $state[]=['id'=>$row['draft_ID'],'revision'=>(int)$row['revision'],'payloadSHA256'=>hash('sha256',$row['payload_JSON']),'approval'=>$proof];
   if($proof)$packets[]=['id'=>$row['draft_ID'],'revision'=>(int)$row['revision'],'payload'=>$p];
  }return['state'=>$state,'packets'=>$packets];
 }
 /** Uses operator-prepared, exactly approved evidence; browser fields cannot create curriculum authority. */
 public function publishMajorFromRecordedApproval(string$name,int$department,string$expectedState,?Closure$fault=null):array
 {
  $name=trim($name);if($name===''||mb_strlen($name)>100||preg_match('/[\x00-\x1f\x7f]/u',$name))throw new DomainException('Enter a valid Major Name of at most 100 characters.');
  return$this->tx(function()use($name,$department,$expectedState,$fault){$context=$this->majorCreationPackets();if(!hash_equals(self::hash($context['state']),$expectedState))throw new DomainException('The prepared major information changed. Reload before publishing.');
   $q=$this->pdo->prepare('SELECT dept_ID FROM Department WHERE dept_ID=?');$q->execute([$department]);if(!$q->fetchColumn())throw new DomainException('Select an existing department.');
   $matches=array_values(array_filter($context['packets'],static fn($d)=>trim($d['payload']['name']??'')===$name&&(int)($d['payload']['department']??0)===$department));
   if(!$matches)throw new DomainException('An approved curriculum is not yet available for this major and department. No major was created.');
   if(count($matches)!==1)throw new DomainException('More than one approved curriculum matches this major. The effective version must be resolved before publication. No major was created.');
   $d=$matches[0];return$this->publishInTransaction($d['id'],$d['revision'],$fault)+['draftID'=>$d['id']];
  });
 }
 /** Reviewed physical undergraduate identities for the combined creation controls. */
 public function creationCourses():array
 {
  $this->auth();$v=new Northbridge\Academic\CourseVersions($this->pdo);$rows=[];
  foreach($this->pdo->query("SELECT c.course_ID FROM Course c JOIN NB_AcademicCourse n USING(course_ID) WHERE c.course_Type='Undergraduate' ORDER BY c.course_ID")as$r){try{$c=$v->byID($r['course_ID']);}catch(DomainException){continue;}if(!$c)continue;$rows[]=['id'=>$c['course_ID'],'code'=>$c['definition']['courseCode'],'title'=>$c['course_Name'],'credits'=>$c['course_Credits'],'catalog'=>$c['definition']['catalogVersion'],'department'=>(int)$c['dept_ID']];}
  usort($rows,static fn($a,$b)=>[$a['code'],$a['catalog'],$a['id']]<=>[$b['code'],$b['catalog'],$b['id']]);return$rows;
 }
 /** Existing reviewed credit totals are choices, never approval for a new program. */
 public function creationCreditChoices(string$kind):array
 {
  $this->auth();self::kind($kind);$credits=[];$collect=static function($n)use(&$credits){if((is_int($n)||is_float($n)||is_string($n))&&is_numeric($n)&&is_finite((float)$n)&&(float)$n>0)$credits[(string)(0+$n)]=true;};$v=new Northbridge\Academic\CourseVersions($this->pdo);$a=$v->approvals();
  foreach($a['packages']??[]as$key=>$proof){if(($proof['approved']??false)!==true)continue;foreach($v->package($key)['programs']as$p)if(($p['kind']??null)===$kind)$collect($p['policies'][$kind.'Credits']??($kind==='minor'?($p['policies']['minimumCredits']??null):null));}
  foreach($this->creationPackets($kind)['packets']as$d)$collect($d['payload']['requirements']['policies'][$kind.'Credits']??($kind==='minor'?($d['payload']['requirements']['policies']['minimumCredits']??null):null));
  $values=array_map('strval',array_keys($credits));usort($values,static fn($a,$b)=>(float)$a<=>(float)$b);return$values;
 }
 public function creationState(string$kind):string{$this->auth();self::kind($kind);return self::hash($this->creationPackets($kind)['state']);}
 private function creationPackets(string$kind):array
 {
  self::kind($kind);$q=$this->pdo->prepare("SELECT draft_ID,revision,payload_JSON FROM NB_ProgramDraft WHERE program_Kind=? AND state='Draft' ORDER BY draft_ID".($this->pdo->inTransaction()?' FOR UPDATE':''));$q->execute([$kind]);$state=[];$packets=[];
  foreach($q as$r){$p=json_decode($r['payload_JSON'],true,512,JSON_THROW_ON_ERROR);$proof=($p['baseID']??null)===null&&($p['kind']??null)===$kind&&($p['degree']??null)==='Undergraduate'?Northbridge\Academic\program_publication_approval($this->pdo,$p):null;$state[]=['id'=>$r['draft_ID'],'revision'=>(int)$r['revision'],'payloadSHA256'=>hash('sha256',$r['payload_JSON']),'approval'=>$proof];if($proof)$packets[]=['id'=>$r['draft_ID'],'revision'=>(int)$r['revision'],'payload'=>$p];}
  return['state'=>$state,'packets'=>$packets];
 }
 /** Normal course/grade controls, never browser-authored source or approval evidence. */
 public function normalizeCreationRequirements(array$input):array
 {
  $grades=['A','A-','B+','B','B-','C+','C','C-','D+','D','D-'];
  if(array_diff(array_keys($input),['minimumGrade','credits','groups'])||!in_array($input['minimumGrade']??null,$grades,true))throw new DomainException('Select the program minimum grade.');
  $number=static function($x){if(!is_string($x)&&!is_int($x)&&!is_float($x)||!is_numeric($x)||!is_finite((float)$x)||(float)$x<0)throw new DomainException('Enter valid required credits.');return(float)$x;};
  $groups=$input['groups']??null;if(!is_array($groups)||!$groups||count($groups)>50)throw new DomainException('Add at least one requirement group.');$result=[];$versions=new Northbridge\Academic\CourseVersions($this->pdo);
  foreach($groups as$g){if(!is_array($g)||array_diff(array_keys($g),['type','courseIDs','minimumCredits','minimumCount','minimumGrade'])||!in_array($g['type']??null,['all-courses','choose-distinct-courses','choose-credits'],true)||!in_array($g['minimumGrade']??null,$grades,true))throw new DomainException('Select a supported requirement and minimum grade.');$ids=$g['courseIDs']??null;if(!is_array($ids)||!$ids||count($ids)>100)throw new DomainException('Select courses for every requirement group.');$courses=[];$sum=0;
   foreach($ids as$id){if(!is_string($id)||$id===''||strlen($id)>20||isset($courses[$id]))throw new DomainException('Select distinct physical courses within each requirement group.');$c=$versions->byID($id);if(!$c)throw new DomainException('Select a reviewed undergraduate course version.');$courses[$id]=true;$sum+=(float)$c['course_Credits'];}
   $credits=$number($g['minimumCredits']??null);if($credits>$sum)throw new DomainException('Required credits exceed the selected courses.');$count=null;if($g['type']!=='all-courses'){$v=$g['minimumCount']??null;if(!is_int($v)&&!is_string($v)||!preg_match('/^[1-9][0-9]*$/D',(string)$v)||(int)$v>count($ids))throw new DomainException('Required course count must fit the selected courses.');$count=(int)$v;}
   $ids=array_keys($courses);sort($ids,SORT_STRING);$result[]=['type'=>$g['type'],'courseIDs'=>$ids,'minimumCredits'=>$credits,'minimumCount'=>$count,'minimumGrade'=>$g['minimumGrade']];
  }usort($result,static fn($a,$b)=>strcmp(self::hash($a),self::hash($b)));return['minimumGrade'=>$input['minimumGrade'],'credits'=>$number($input['credits']??null),'groups'=>$result];
 }
 private function creationProjection(array$p):array
 {
  $groups=[];foreach($p['requirements']['groups']??[]as$g){if(!is_array($g)||array_diff(array_keys($g),['type','courses','eligibleCourses','minimumCredits','minimumCount','minimumGrade','localCourseRequired'])||($g['localCourseRequired']??false)!==false)throw new DomainException('These approved requirements need the existing detailed requirements workflow.');$ids=[];foreach($g['courses']??$g['eligibleCourses']??[]as$code){$id=$p['courseRefs'][$code]??null;if(!is_string($id))throw new DomainException('Approved course identity requires review.');$ids[]=$id;}$groups[]=['type'=>$g['type']??null,'courseIDs'=>$ids,'minimumCredits'=>$g['minimumCredits']??null,'minimumCount'=>$g['minimumCount']??null,'minimumGrade'=>$g['minimumGrade']??$p['requirements']['policies']['minimumGrade']??null];}
  return$this->normalizeCreationRequirements(['minimumGrade'=>$p['requirements']['policies']['minimumGrade']??null,'credits'=>$p['requirements']['policies'][$p['kind'].'Credits']??null,'groups'=>$groups]);
 }
 public function publishWithRequirements(string$kind,string$name,int$department,array$requirements,string$expectedState,?Closure$fault=null):array
 {
  self::kind($kind);$name=trim($name);if($name===''||mb_strlen($name)>100||preg_match('/[\x00-\x1f\x7f]/u',$name))throw new DomainException('Enter a valid program name of at most 100 characters.');
  return$this->tx(function()use($kind,$name,$department,$requirements,$expectedState,$fault){$context=$this->creationPackets($kind);if(!hash_equals(self::hash($context['state']),$expectedState))throw new DomainException('The prepared program information changed. Reload before publishing.');$selected=$this->normalizeCreationRequirements($requirements);$matches=[];
   foreach($context['packets']as$d){$p=$d['payload'];if(trim($p['name']??'')!==$name||(int)($p['department']??0)!==$department)continue;if(self::hash($this->creationProjection($p))===self::hash($selected))$matches[]=$d;}
   if(!$matches)throw new DomainException('An exact approved curriculum matching this program, department and selected requirements is not yet available. No program was created.');if(count($matches)!==1)throw new DomainException('More than one approved curriculum matches. Resolve the effective version before publication. No program was created.');$d=$matches[0];return$this->publishInTransaction($d['id'],$d['revision'],$fault)+['draftID'=>$d['id']];
  });
 }
 /** Single owning transaction and allocation lock; failures leave no saved draft or successful receipt. */
 public function createAndPublish(array$p,?Closure$fault=null):array
 {
  if(($p['baseID']??null)!==null||($p['predecessor']??null)!==null)throw new DomainException('Use the existing version update workflow for an established program.');
  return$this->tx(function()use($p,$fault){$id=$this->saveInTransaction($p,null,null,$fault);return$this->publishInTransaction($id,1,$fault)+['draftID'=>$id];});
 }
 /** Reviewed documents are selectable evidence, never authority for a new curriculum. */
 public function publicationChoices(string$kind):array
 {
  $this->auth();self::kind($kind);$v=new Northbridge\Academic\CourseVersions($this->pdo);$a=$v->approvals();$catalogs=[];$sources=[];$root=realpath(dirname(__DIR__).'/database/staging/academic-alignment');
  foreach($a['packages']??[]as$key=>$approval){if(($approval['approved']??false)!==true)continue;$package=$v->package($key);$catalogs[$package['edition']]=true;
   foreach($package['programs']as$program){if(($program['kind']??null)!==$kind)continue;$source=$program['source']??[];$reference=$source['pdf']??null;$sha=$source['sha256']??null;$artifact=is_string($reference)?realpath(dirname(__DIR__).'/'.$reference):false;
    if(!$root||!$artifact||!str_starts_with($artifact,$root.'/')||!is_file($artifact)||!is_string($sha)||!preg_match('/^[a-f0-9]{64}$/D',$sha)||!hash_equals($sha,hash_file('sha256',$artifact)))continue;
    $sources[self::hash(['reference'=>$reference,'sha256'=>$sha])]=['reference'=>$reference,'sha256'=>$sha,'label'=>$program['program'].' · '.$package['edition'],'document'=>basename($reference)];
   }
  }
  $q=$this->pdo->prepare('SELECT payload_JSON FROM NB_ProgramDraft WHERE program_Kind=?');$q->execute([$kind]);
  foreach($q as$row){$p=json_decode($row['payload_JSON'],true,512,JSON_THROW_ON_ERROR);if(!Northbridge\Academic\program_publication_approval($this->pdo,$p))continue;$catalogs[$p['catalog']]=true;$source=$p['source'];$sources[self::hash($source)]=$source+['label'=>$p['name'].' · '.$p['catalog'],'document'=>$p['name'].' — reviewed source'];}
  ksort($catalogs);uasort($sources,static fn($a,$b)=>strcmp($a['label'],$b['label']));return['catalogs'=>array_keys($catalogs),'sources'=>array_values($sources)];
 }
 public function save(array $p,?string $id=null,?int $revision=null,?Closure $fault=null):string
 {
  if($p['baseID']!==null)return(new ProgramAmendments($this->pdo,$this->actor))->save($p,$id,$revision,$fault);
  return$this->tx(fn()=>$this->saveInTransaction($p,$id,$revision,$fault));
 }
 private function saveInTransaction(array$p,?string$id,?int$revision,?Closure$fault):string
 {
  $old=$id===null?null:$this->draft($id,true);if($old&&($old['state']!=='Draft'||(int)$old['revision']!==$revision))throw new DomainException('Stale or published program draft. Reload before saving.');$p=$this->validate($p);if($old)foreach(['kind','name','degree','catalog','baseID','predecessor','baseHash']as$k)if($old['payload'][$k]!==$p[$k])throw new DomainException('Program identity/version changed. Create a separate draft.');$id??=bin2hex(random_bytes(16));$next=$old?(int)$old['revision']+1:1;$json=json_encode($p,JSON_THROW_ON_ERROR);if($old)$this->pdo->prepare('UPDATE NB_ProgramDraft SET revision=?,payload_JSON=? WHERE draft_ID=?')->execute([$next,$json,$id]);else$this->pdo->prepare('INSERT INTO NB_ProgramDraft(draft_ID,program_Kind,program_Name,catalog_Edition,revision,payload_JSON) VALUES(?,?,?,?,?,?)')->execute([$id,$p['kind'],$p['name'],$p['catalog'],$next,$json]);$this->pdo->prepare("INSERT INTO NB_ProgramDraftRevision(draft_ID,revision,actor_ID,action,payload_JSON) VALUES(?,?,?,'Draft',?)")->execute([$id,$next,$this->actor,$json]);if($fault)$fault('draft');return$id;
 }
 public function publish(string $id,int $revision,?Closure $fault=null):array
 {
  $am=(new ProgramAmendments($this->pdo,$this->actor))->draft($id);if($am)return(new ProgramAmendments($this->pdo,$this->actor))->publish($id,$revision,$fault);
  return$this->tx(fn()=>$this->publishInTransaction($id,$revision,$fault));
 }
 private function publishInTransaction(string$id,int$revision,?Closure$fault):array
 {
  $d=$this->draft($id,true);if($d['state']!=='Draft'||(int)$d['revision']!==$revision)throw new DomainException('Stale or published program draft. Reload before publishing.');$p=$this->validate($d['payload'],true);$proof=Northbridge\Academic\program_publication_approval($this->pdo,$p);if(!$proof)throw new DomainException('Reviewed version-specific source approval is required. No curriculum was activated.');
   $q=$this->pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=? FOR SHARE');$q->execute([$p['effectiveSemester']]);$term=$q->fetchColumn();if(!$term||!preg_match('/^(Fall|Spring) (20[0-9]{2})$/D',$term,$m))throw new DomainException('Effective semester requires reviewed identity.');$order=(int)($m[2].($m[1]==='Fall'?'09':'02'));$start=(int)substr($p['catalog'],0,4);if((int)$m[2]!==$start+($m[1]==='Spring'?1:0))throw new DomainException('Effective term does not belong to this academic catalog.');$timeline=require __DIR__.'/../config/academic-timeline.php';preg_match('/^(Fall|Spring) (20[0-9]{2})$/D',$timeline['current_semester'],$now);if($order<=(int)($now[2].($now[1]==='Fall'?'09':'02')))throw new DomainException('Publication cannot change a current or historical academic term.');
   [$table,$column,$name]=self::kind($p['kind']);$pid=$p['baseID'];if($pid===null){$pid=(int)$this->pdo->query("SELECT COALESCE(MAX(`$column`),0)+1 FROM `$table`")->fetchColumn();$this->pdo->prepare("INSERT INTO `$table`(`$column`,`$name`,dept_ID) VALUES(?,?,?)")->execute([$pid,$p['name'],$p['department']]);}if($fault)$fault('identity');
   $v=new Northbridge\Academic\CourseVersions($this->pdo);$package=Northbridge\Academic\program_publication_package($v->package($v->approvals()['baselinePackage']),$p);$key=self::hash($package);$this->pdo->prepare('INSERT INTO NB_UndergraduateRequirementPackage(package_Key,catalog_Edition,definition_JSON) VALUES(?,?,?)')->execute([$key,$p['catalog'],json_encode($package,JSON_THROW_ON_ERROR)]);if($fault)$fault('package');
   $pub=bin2hex(random_bytes(16));$next=$revision+1;$json=json_encode($p,JSON_THROW_ON_ERROR);$this->pdo->prepare("INSERT INTO NB_ProgramDraftRevision(draft_ID,revision,actor_ID,action,payload_JSON) VALUES(?,?,?,'Published',?)")->execute([$id,$next,$this->actor,$json]);$this->pdo->prepare('INSERT INTO NB_UndergraduateProgramPublication(publication_ID,major_ID,minor_ID,catalog_Edition,effective_Semester_ID,effective_Term,package_Key,predecessor_ID,draft_ID,draft_Revision,published_By,evidence_JSON) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$pub,$p['kind']==='major'?$pid:null,$p['kind']==='minor'?$pid:null,$p['catalog'],$p['effectiveSemester'],$order,$key,$p['predecessor'],$id,$next,$this->actor,json_encode(['payloadSHA256'=>self::hash($p),'approval'=>$proof,'programName'=>$p['name']],JSON_THROW_ON_ERROR)]);$this->pdo->prepare("UPDATE NB_ProgramDraft SET revision=?,state='Published' WHERE draft_ID=?")->execute([$next,$id]);if($fault)$fault('publication');if(!Northbridge\Academic\program_publication_approval($this->pdo,$p))throw new DomainException('Source approval changed before commit.');return['publication'=>$pub,'programID'=>$pid,'package'=>$key];
 }
}
require_once __DIR__.'/academic/program-publications.php';
