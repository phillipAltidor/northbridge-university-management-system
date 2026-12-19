<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/Identity.php';
final class IdentityWriter
{
 public function __construct(private \PDO $pdo,private int $actor){}
 public function publish(string $identityPacket,string $versionPacket,?\Closure $fault=null):array
 {
  (new \AdminUsers($this->pdo,$this->actor))->authorize(true);
  if($this->pdo->inTransaction())throw new \LogicException('Independent graduate identity transaction required.');
  $lock='nb-program:'.$this->pdo->query('SELECT DATABASE()')->fetchColumn();$q=$this->pdo->prepare('SELECT GET_LOCK(?,5)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)throw new \DomainException('Another program writer is active. Reload.');
  try{$this->pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');$this->pdo->beginTransaction();$result=$this->publishInTransaction($identityPacket,$versionPacket,$fault);$this->pdo->commit();return $result;}
  catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();if($e instanceof \PDOException&&(int)($e->errorInfo[1]??0)===1062)throw new \DomainException('Graduate identity or version already exists. Reload.');throw $e;}
  finally{$this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
 }
 /** Atomic curriculum composition only, under the same accepted program-allocation lock. */
 public function publishInTransaction(string $identityPacket,string $versionPacket,?\Closure $fault=null):array
 {
  if(!$this->pdo->inTransaction())throw new \LogicException('An active publication transaction is required.');
  $q=$this->pdo->prepare('SELECT IS_USED_LOCK(?)=CONNECTION_ID()');$q->execute(['nb-program:'.$this->pdo->query('SELECT DATABASE()')->fetchColumn()]);if((int)$q->fetchColumn()!==1)throw new \LogicException('The program allocation lock is required.');
  (new \AdminUsers($this->pdo,$this->actor))->authorize(true);$reader=new Identity($this->pdo);$i=$reader->packet($identityPacket,'identity');$m=$reader->packet($versionPacket,'mapping');
   if(!in_array($i['degree']??null,['Masters','PhD'],true)||!is_string($i['name']??null)||trim($i['name'])===''||mb_strlen($i['name'])>100||preg_match('/[\x00-\x1f\x7f]/u',$i['name'])||!is_string($i['code']??null)||!preg_match('/^[A-Z0-9_-]{1,80}$/D',$i['code'])||!is_string($i['track']??null)||mb_strlen($i['track'])>80||!is_int($i['department']??null)||$m['identityKey']!==Identity::key($i))throw new \DomainException('Exact approved graduate identity is required.');
   $q=$this->pdo->prepare('SELECT * FROM NB_GraduateProgramVersion WHERE program_Key=? FOR SHARE');$q->execute([$m['programKey']??'']);$v=$q->fetch();if(!$v||Identity::hash($v)!==$m['versionHash']||$v['program_Code']!==$i['code']||$v['degree_Level']!==$i['degree']||$v['track']!==$i['track'])throw new \DomainException('Graduate version identity differs.');
   $q=$this->pdo->prepare('SELECT dept_ID FROM Department WHERE dept_ID=? FOR SHARE');$q->execute([$i['department']]);if(!$q->fetchColumn())throw new \DomainException('Graduate department requires review.');
   $q=$this->pdo->prepare('SELECT * FROM NB_GraduateProgramIdentity WHERE identity_Key=?');$q->execute([Identity::key($i)]);$old=$q->fetch();if($old)$id=(int)$old['major_ID'];else{$q=$this->pdo->prepare('SELECT 1 FROM Major WHERE major_Name=?');$q->execute([$i['name']]);if($q->fetchColumn())throw new \DomainException('An existing identity cannot be reinterpreted.');$id=(int)$this->pdo->query('SELECT COALESCE(MAX(major_ID),0)+1 FROM Major')->fetchColumn();if($id>2147483647)throw new \DomainException('No identity IDs are available.');$this->pdo->prepare('INSERT INTO Major(major_ID,major_Name,dept_ID) VALUES(?,?,?)')->execute([$id,$i['name'],$i['department']]);if($fault)$fault('parent');$this->pdo->prepare('INSERT INTO NB_GraduateProgramIdentity(major_ID,identity_Key,program_Code,degree_Level,track,dept_ID,source_ID,approved_By,evidence_JSON) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$id,Identity::key($i),$i['code'],$i['degree'],$i['track'],$i['department'],$i['sourceId'],$this->actor,json_encode(['packet'=>$identityPacket,'approval'=>$reader->packets()[$identityPacket]['approval']],JSON_THROW_ON_ERROR)]);}
   if($fault)$fault('identity');$mapping=bin2hex(random_bytes(16));$this->pdo->prepare('INSERT INTO NB_GraduateProgramIdentityVersion(program_Key,mapping_ID,major_ID,source_ID,approved_By,evidence_JSON) VALUES(?,?,?,?,?,?)')->execute([$v['program_Key'],$mapping,$id,$m['sourceId'],$this->actor,json_encode(['packet'=>$versionPacket,'approval'=>$reader->packets()[$versionPacket]['approval']],JSON_THROW_ON_ERROR)]);if($fault)$fault('mapping');$reader->mapping($v['program_Key']);(new \AdminUsers($this->pdo,$this->actor))->authorize(true);return['major_ID'=>$id,'mapping_ID'=>$mapping,'program_Key'=>$v['program_Key']];
 }
}
