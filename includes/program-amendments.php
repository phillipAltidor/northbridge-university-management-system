<?php
declare(strict_types=1);
require_once __DIR__.'/academic/program-amendments.php';require_once __DIR__.'/academic/program-requirement-validation.php';
/** Existing-program revisions share the original authorization, source ledger and evaluator. */
final class ProgramAmendments
{
 public function __construct(private PDO$pdo,private int$actor){}
 private function tx(Closure$f):mixed
 {
  $s=new AdminUsers($this->pdo,$this->actor);$s->authorize(true);if($this->pdo->inTransaction())throw new LogicException('Independent amendment transaction required.');$key='nb-program:'.$this->pdo->query('SELECT DATABASE()')->fetchColumn();$q=$this->pdo->prepare('SELECT GET_LOCK(?,5)');$q->execute([$key]);if((int)$q->fetchColumn()!==1)throw new DomainException('Another program edit is in progress. Reload.');
  try{$this->pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');$this->pdo->beginTransaction();$s->authorize(true);$r=$f();$s->authorize(true);$this->pdo->commit();return$r;}catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();if($e instanceof PDOException&&(int)($e->errorInfo[1]??0)===1062)throw new DomainException('Another program revision won. Reload the current version.');throw$e;}finally{$this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$key]);}
 }
 public function draft(string$id):?array
 {
  (new AdminUsers($this->pdo,$this->actor))->authorize();
  $q=$this->pdo->prepare('SELECT * FROM NB_ProgramAmendment WHERE amendment_ID=? ORDER BY revision DESC LIMIT 1');$q->execute([$id]);$r=$q->fetch();return$r?($r+['draft_ID'=>$id,'state'=>$r['action']==='Published'?'Published':'Draft','payload'=>json_decode($r['payload_JSON'],true,512,JSON_THROW_ON_ERROR)]):null;
 }
 public function save(array$p,?string$id,?int$revision,?Closure$fault=null):string
 {
  return$this->tx(fn()=>$this->saveInTransaction($p,$id,$revision,$fault));
 }
 /** A single owning transaction retains preparation and publication evidence together. */
 public function saveAndPublish(array$p,?string$id=null,?int$revision=null,?Closure$fault=null):array
 {
  if(($p['baseID']??null)===null)throw new DomainException('Select an existing reviewed program to update.');
  return$this->tx(function()use($p,$id,$revision,$fault){$id=$this->saveInTransaction($p,$id,$revision,$fault);$d=$this->draft($id);return$this->publishInTransaction($id,(int)$d['revision'],$fault)+['draftID'=>$id];});
 }
 private function saveInTransaction(array$p,?string$id,?int$revision,?Closure$fault):string
 {
  $m=new ProgramManagement($this->pdo,$this->actor);$p=$m->validate($p);$old=$id===null?null:$this->draft($id);if($id!==null&&(!$old||$old['state']!=='Draft'||(int)$old['revision']!==$revision))throw new DomainException('Stale or published amendment. Reload before saving.');if($old)foreach(['kind','name','degree','baseID']as$k)if($old['payload'][$k]!==$p[$k])throw new DomainException('Physical program identity cannot change within a draft.');$id??=bin2hex(random_bytes(16));$this->append($id,$old,$p,'Draft');if($fault)$fault('draft');return$id;
 }
 private function append(string$id,?array$old,array$p,string$action,?array$publication=null):string
 {
  $event=bin2hex(random_bytes(16));$r=['event_ID'=>$event,'amendment_ID'=>$id,'revision'=>$old?(int)$old['revision']+1:1,'action'=>$action,'major_ID'=>$p['kind']==='major'?$p['baseID']:null,'minor_ID'=>$p['kind']==='minor'?$p['baseID']:null,'catalog_Edition'=>$p['catalog'],'department_ID'=>$p['department'],'predecessor_event_ID'=>$old['event_ID']??null,'actor_ID'=>$this->actor,'payload_JSON'=>json_encode($p,JSON_THROW_ON_ERROR)]+($publication??[]);$cols=array_keys($r);$this->pdo->prepare('INSERT INTO NB_ProgramAmendment(`'.implode('`,`',$cols).'`) VALUES('.implode(',',array_fill(0,count($cols),'?')).')')->execute(array_values($r));return$event;
 }
 public function publish(string$id,int$revision,?Closure$fault=null):array
 {
  return$this->tx(fn()=>$this->publishInTransaction($id,$revision,$fault));
 }
 private function publishInTransaction(string$id,int$revision,?Closure$fault):array
 {
  $d=$this->draft($id);if(!$d||$d['state']!=='Draft'||(int)$d['revision']!==$revision)throw new DomainException('Stale or published amendment. Reload.');$manager=new ProgramManagement($this->pdo,$this->actor);$p=$manager->validate($d['payload'],true);$proof=Northbridge\Academic\program_publication_approval($this->pdo,$p);if(!$proof)throw new DomainException('Reviewed version-specific source approval is required. No curriculum was activated.');
   $q=$this->pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=? FOR SHARE');$q->execute([$p['effectiveSemester']]);$term=$q->fetchColumn();if(!$term||!preg_match('/^(Fall|Spring) (20[0-9]{2})$/D',$term,$mt))throw new DomainException('Effective semester requires review.');$order=(int)($mt[2].($mt[1]==='Fall'?'09':'02'));$start=(int)substr($p['catalog'],0,4);$timeline=require __DIR__.'/../config/academic-timeline.php';preg_match('/^(Fall|Spring) (20[0-9]{2})$/D',$timeline['current_semester'],$now);$current=(int)($now[2].($now[1]==='Fall'?'09':'02'));if((int)$mt[2]!==$start+($mt[1]==='Spring'?1:0)||$order<=$current)throw new DomainException('Publication must be future-effective in the named catalog.');
   [$table,$column]=ProgramManagement::kind($p['kind']);$q=$this->pdo->prepare("SELECT * FROM `$table` WHERE `$column`=? FOR SHARE");$q->execute([$p['baseID']]);$identity=$q->fetch();if(!$identity)throw new DomainException('Program identity requires review.');$v=new Northbridge\Academic\CourseVersions($this->pdo);$baseKey=$v->approvals()['baselinePackage'];$previous=null;$legacy=null;$priorTerm=$current;
   if($p['predecessor']!==null){$q=$this->pdo->prepare("SELECT * FROM NB_ProgramAmendment WHERE event_ID=? AND `$column`=? AND action='Published'");$q->execute([$p['predecessor'],$p['baseID']]);$prior=$q->fetch();if($prior){$previous=$prior['event_ID'];$baseKey=$prior['package_Key'];$priorTerm=(int)$prior['effective_Term'];}else{$q=$this->pdo->prepare("SELECT * FROM NB_UndergraduateProgramPublication WHERE publication_ID=? AND `$column`=?");$q->execute([$p['predecessor'],$p['baseID']]);$prior=$q->fetch();if(!$prior)throw new DomainException('Published predecessor requires review.');$legacy=$prior['publication_ID'];$baseKey=$prior['package_Key'];$priorTerm=(int)$prior['effective_Term'];}}
   if($order<=$priorTerm)throw new DomainException('A revision needs a later effective term than its predecessor; same-term replacement requires a separate compatibility decision.');
   $base=$v->package($baseKey);$package=Northbridge\Academic\program_amendment_package($base,$p);$key=ProgramManagement::hash($package);$this->pdo->prepare('INSERT INTO NB_UndergraduateRequirementPackage(package_Key,catalog_Edition,definition_JSON) VALUES(?,?,?)')->execute([$key,$p['catalog'],json_encode($package,JSON_THROW_ON_ERROR)]);if($fault)$fault('package');
   $event=$this->append($id,$d,$p,'Published',['publication_predecessor_ID'=>$previous,'legacy_publication_ID'=>$legacy,'effective_Semester_ID'=>$p['effectiveSemester'],'effective_Term'=>$order,'package_Key'=>$key,'evidence_JSON'=>json_encode(['payloadSHA256'=>ProgramManagement::hash($p),'approval'=>$proof,'identity'=>$identity,'basePackage'=>$baseKey,'existingStudents'=>'retain-approved-bindings','advisors'=>'unchanged','newDeclarations'=>'review-required'],JSON_THROW_ON_ERROR)]);if($fault)$fault('publication');
   if(!Northbridge\Academic\program_publication_approval($this->pdo,$p)||!Northbridge\Academic\program_amendment_publication($this->pdo,$key))throw new DomainException('Source or revision evidence changed before commit.');return['publication'=>$event,'programID'=>$p['baseID'],'package'=>$key];
 }
}
