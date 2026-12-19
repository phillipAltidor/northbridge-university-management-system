<?php
declare(strict_types=1);
namespace Northbridge\Account;
/** Access restrictions are independent of recoverable failed-login lockouts. */
final class Access
{
    public static function credential(array $a): string { return hash('sha256',json_encode([$a['user_ID'],$a['user_Email'],$a['user_Type'],$a['user_Password']],JSON_THROW_ON_ERROR)); }
    public static function state(\PDO $pdo,int $id,bool $lock=false): ?array
    {
        $q=$pdo->prepare('SELECT * FROM NB_AccountAccess WHERE user_ID=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);return $q->fetch(\PDO::FETCH_ASSOC)?:null;
    }
    public static function decision(array $a,?array $s): array
    {
        $status=$s['access_Status']??'Inherited';
        if($status!=='Inherited'){
            foreach(['access_Reason','approval_Reference','approval_Hash','reviewed_By','reviewed_At']as$k)if(!is_string($s[$k]??null)||trim($s[$k])==='')return ['allowed'=>false,'restriction'=>true,'reviewRequired'=>true];
            $at=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$s['reviewed_At'],new \DateTimeZone('UTC'));
            if(!preg_match('/^[a-f0-9]{64}$/D',$s['approval_Hash'])||!$at||$at->format('Y-m-d H:i:s')!==$s['reviewed_At']||$at->getTimestamp()>time())return ['allowed'=>false,'restriction'=>true,'reviewRequired'=>true];
        }
        if(!in_array($status,['Inherited','Allowed'],true))return ['allowed'=>false,'restriction'=>true,'reviewRequired'=>$status==='Review-Required'];
        if((int)$a['lock_var']!==0)return ['allowed'=>false,'restriction'=>!self::knownSecurityLock($a,$s),'reviewRequired'=>!self::knownSecurityLock($a,$s)];
        return ['allowed'=>true,'restriction'=>false,'reviewRequired'=>false];
    }
    public static function permitted(\PDO $pdo,int $id,bool $lock=false):bool
    {
        $q=$pdo->prepare('SELECT l.* FROM Login l JOIN User u ON u.user_ID=l.user_ID AND u.user_Type=l.user_Type WHERE l.user_ID=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);$a=$q->fetch(\PDO::FETCH_ASSOC);return $a!==false&&self::decision($a,self::state($pdo,$id,$lock))['allowed'];
    }
    public static function knownSecurityLock(array $a,?array $s): bool
    {
        return (int)$a['lock_var']===1&&(int)$a['no_Of_Tries']>=3&&($s['security_Cause']??null)==='Failed-Attempts'
            &&hash_equals((string)$s['security_CredentialHash'],self::credential($a));
    }
    public static function security(\PDO $pdo,array $a,string $cause): void
    {
        if(!$pdo->inTransaction()||!in_array($cause,['None','Failed-Attempts'],true))throw new \LogicException('Security state requires the owning transaction.');
        $hash=$cause==='Failed-Attempts'?self::credential($a):null;
        // Runtime grants exclude access_Status and all operator approval columns.
        $q=$pdo->prepare("INSERT INTO NB_AccountAccess(user_ID,security_Cause,security_CredentialHash,updated_At) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE security_Cause=?,security_CredentialHash=?,revision=revision+1,updated_At=?");$now=gmdate('Y-m-d H:i:s');$q->execute([$a['user_ID'],$cause,$hash,$now,$cause,$hash,$now]);
    }
    public static function event(\PDO $pdo,string $type,array $before,array $after,array $details=[]): void
    {
        if(!$pdo->inTransaction())throw new \LogicException('Evidence must commit atomically.');
        $pdo->prepare('INSERT INTO NB_AccountSecurityEvent(user_ID,event_Type,request_Hash,before_Hash,after_Hash,details_JSON,created_At) VALUES(?,?,?,?,?,?,?)')->execute([$before['user_ID'],$type,hash('sha256',random_bytes(32)),hash('sha256',json_encode($before,JSON_THROW_ON_ERROR)),hash('sha256',json_encode($after,JSON_THROW_ON_ERROR)),json_encode($details,JSON_THROW_ON_ERROR),gmdate('Y-m-d H:i:s')]);
    }
}
