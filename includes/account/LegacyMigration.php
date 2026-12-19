<?php
declare(strict_types=1);
namespace Northbridge\Account;
require_once __DIR__.'/Access.php';
/** Explicit operator-run converter. No automatic login hook and no public endpoint. */
final class LegacyMigration
{
    public function __construct(private \PDO $pdo) {}
    public static function hash(array $v):string { $walk=function(&$a)use(&$walk){if(!is_array($a))return;if(!array_is_list($a))ksort($a);foreach($a as&$x)$walk($x);};$walk($v);return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)); }
    private function row(int $id,bool $lock):array
    {
        $q=$this->pdo->prepare('SELECT l.*,u.user_Type identity_Role,s.student_Type,g.Program FROM Login l JOIN User u USING(user_ID) JOIN Student s ON s.student_ID=l.user_ID JOIN Graduate_Student g ON g.student_ID=s.student_ID WHERE l.user_ID=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);$a=$q->fetch(\PDO::FETCH_ASSOC);
        if(!$a||$a['user_Type']!=='Student'||$a['student_Type']!=='Graduate'||!in_array($a['Program'],["Master's",'PhD'],true)||$a['user_Type']!==$a['identity_Role']||!Access::decision($a,Access::state($this->pdo,$id,$lock))['allowed']||$a['lock_var']||password_get_info((string)$a['user_Password'])['algo']!==null||strlen((string)$a['user_Password'])>72||$a['user_Password']===''||str_contains($a['user_Password'],"\0")||str_starts_with($a['user_Password'],'$'))throw new \DomainException('Account is not eligible for this exact credential conversion.');
        return $a;
    }
    public function proposal(array $ids):array
    {
        if(!$ids||count($ids)>400||count(array_unique($ids))!==count($ids))throw new \DomainException('Unique bounded account scope required.');sort($ids,SORT_NUMERIC);$rows=[];
        foreach($ids as$id){if(!is_int($id)||$id<1)throw new \DomainException('Exact numeric account IDs required.');$a=$this->row($id,false);$rows[]=['userId'=>$id,'beforeHash'=>self::hash($a)];}
        return ['version'=>1,'database'=>$this->pdo->query('SELECT DATABASE()')->fetchColumn(),'purpose'=>'preserve-existing-password-bytes','accounts'=>$rows,'preserve'=>['user_ID','user_Email','user_Type','lock_var','no_Of_Tries'],'changes'=>['user_Password'],'automaticUnlock'=>false];
    }
    public function apply(array $plan,array $registry,?callable $fault=null):array
    {
        if($this->pdo->inTransaction())throw new \LogicException('Credential conversion requires its own transaction.');
        $database=$this->pdo->query('SELECT DATABASE()')->fetchColumn();$hash=self::hash($plan);$approval=$registry['approvedRuns'][$hash]??null;
        if(!is_array($approval)||($registry['version']??null)!==1||($approval['revoked']??null)!==false||($approval['database']??null)!==$database||trim($approval['sourceReference']??'')===''||trim($approval['approvedBy']??'')===''||strtotime($approval['approvedAt']??'')===false||strtotime($approval['approvedAt'])>time()||strtotime($approval['expiresAt']??'')<=time())throw new \DomainException('An exact current operator-reviewed run approval is required.');
        if(!preg_match('/^northbridge_ow_rebuild_2026_(\d+)$/D',$database,$m)||(int)$m[1]<124||($plan['database']??null)!==$database)throw new \DomainException('Protected database or target mismatch.');
        $synthetic=($approval['scope']??null)==='synthetic124';
        if(!$synthetic&&(int)$m[1]<=124)throw new \DomainException('A fresh unprotected target is required for a future real conversion.');
        if($synthetic&&($database!=='northbridge_ow_rebuild_2026_124'||getenv('NORTHBRIDGE_ACCESS124_FIXTURES')!=='1'))throw new \DomainException('Synthetic converter is isolated124-only.');
        if(!$synthetic&&(($approval['scope']??null)!=='owner-approved-credential-preservation'||($approval['realCredentialExecutionApproved']??null)!==true))throw new \DomainException('Real credential execution is not approved.');
        if(($plan['version']??null)!==1||($plan['purpose']??null)!=='preserve-existing-password-bytes'||($plan['automaticUnlock']??null)!==false||($plan['changes']??null)!==['user_Password']||($plan['preserve']??null)!==['user_ID','user_Email','user_Type','lock_var','no_Of_Tries']||!is_array($plan['accounts']??null)||!$plan['accounts']||count($plan['accounts'])>400)throw new \DomainException('Credential plan is malformed.');
        $ids=array_column($plan['accounts'],'userId');if(count($ids)!==count(array_unique($ids))||$ids!==array_values(array_unique($ids)))throw new \DomainException('Duplicate credential scope.');$sorted=$ids;sort($sorted,SORT_NUMERIC);if($sorted!==$ids)throw new \DomainException('Account locks require canonical ID order.');
        $this->pdo->beginTransaction();try{$count=0;foreach($plan['accounts']as$pin){$id=$pin['userId'];if(!is_int($id)||$id<1)throw new \DomainException('Exact account required.');$a=$this->row($id,true);if(!hash_equals($pin['beforeHash']??'',self::hash($a)))throw new \DomainException('Credential plan is stale.');
            if($synthetic&&(!in_array($id,$approval['newFixtureUserIds']??[],true)||!preg_match('/^recovery124-[a-z0-9-]+@example\.invalid$/D',$a['user_Email'])))throw new \DomainException('Original accounts cannot be synthetic migration targets.');
            $new=password_hash($a['user_Password'],PASSWORD_DEFAULT);if(!password_verify($a['user_Password'],$new))throw new \RuntimeException('Credential conversion validation failed.');
            $q=$this->pdo->prepare('UPDATE Login SET user_Password=? WHERE user_ID=? AND BINARY user_Password=BINARY ? AND lock_var=0');$q->execute([$new,$id,$a['user_Password']]);if($q->rowCount()!==1)throw new \DomainException('Concurrent credential change.');$after=$a;$after['user_Password']=$new;Access::event($this->pdo,'legacy-credential-hash',$a,$after,['approvalHash'=>$hash,'synthetic'=>$synthetic,'identityLockCountersPreserved'=>true]);$count++;if($fault)$fault($count);
        }$this->pdo->commit();return ['converted'=>$count,'approvalHash'=>$hash,'synthetic'=>$synthetic,'academicActivation'=>false];}catch(\Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw$e;}
    }
    public static function registry(string $root):array
    {
        $file=getenv('NORTHBRIDGE_CREDENTIAL_MIGRATION_APPROVAL_FILE')?:$root.'/config/credential-migration-approvals.json';$real=realpath($file);if(!$real||!is_readable($real))throw new \DomainException('Credential approval registry unavailable.');
        if($real!==realpath($root.'/config/credential-migration-approvals.json')){if(str_starts_with($real,realpath($root).'/')||hash_file('sha256',$real)!==getenv('NORTHBRIDGE_CREDENTIAL_MIGRATION_APPROVAL_SHA256'))throw new \DomainException('Private approval registry hash mismatch.');}
        return json_decode(file_get_contents($real),true,512,JSON_THROW_ON_ERROR);
    }
}
