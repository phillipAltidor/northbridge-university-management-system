<?php
declare(strict_types=1);
require_once __DIR__.'/../admin-users.php';
require_once __DIR__.'/Access.php';
final class AdminAccountUnlockIneligible extends DomainException {}
/** Failed-login recovery only. Exact external account scope never grants academic authority. */
final class AdminAccountUnlock
{
    public function __construct(private PDO $pdo, private int $actor) {}
    public static function denialMessage(): string
    {
        return in_array(runtime_value('APP_ENV','local'),['local','test','testing','demo'],true)
            ? 'This account cannot be unlocked in the current review environment. No changes were made.'
            : 'This account is not eligible for an authorized unlock. No changes were made.';
    }
    private function scope(): array
    {
        $path=realpath(runtime_value('NORTHBRIDGE_ACCOUNT_UNLOCK_SCOPE','')?:'');
        $pin=runtime_value('NORTHBRIDGE_ACCOUNT_UNLOCK_SCOPE_SHA256','');
        $root=realpath(__DIR__.'/../..');
        if(!$path||!is_file($path)||str_starts_with($path,$root.'/')||(fileperms($path)&0077)||!preg_match('/^[a-f0-9]{64}$/D',$pin))return [];
        $raw=file_get_contents($path);if(!hash_equals($pin,hash('sha256',$raw)))return [];
        $p=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        if(($p['version']??null)!==1||($p['purpose']??null)!=='admin-failed-login-unlock'||($p['revoked']??null)!==false
            ||($p['database']??null)!==$this->pdo->query('SELECT DATABASE()')->fetchColumn()
            ||($p['serverUuid']??null)!==$this->pdo->query('SELECT @@server_uuid')->fetchColumn()
            ||!is_int($p['expiresAt']??null)||$p['expiresAt']<=time()||!is_array($p['accounts']??null))return [];
        return ['accounts'=>$p['accounts'],'hash'=>$pin];
    }
    private function snapshot(int $id,bool $lock=false): array
    {
        $q=$this->pdo->prepare('SELECT l.*,u.user_Type identity_Role FROM Login l JOIN User u USING(user_ID) WHERE l.user_ID=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);$a=$q->fetch(PDO::FETCH_ASSOC);
        if(!$a)throw new AdminUsersDenied('This account is unavailable for unlocking.');
        $s=Northbridge\Account\Access::state($this->pdo,$id,$lock);$scope=$this->scope();
        $clear=$a;$clear['lock_var']=0;$clear['no_Of_Tries']=0;
        $eligible=$a['identity_Role']===$a['user_Type']
            &&hash_equals((string)($scope['accounts'][(string)$id]??''),Northbridge\Account\Access::credential($a))
            &&Northbridge\Account\Access::knownSecurityLock($a,$s)
            &&Northbridge\Account\Access::decision($clear,$s)['allowed'];
        return ['login'=>$a,'state'=>$s,'eligible'=>$eligible,'scopeHash'=>$scope['hash']??'',
            'version'=>hash('sha256',json_encode([$a,$s,$scope['hash']??''],JSON_THROW_ON_ERROR))];
    }
    public function offer(int $id): ?string
    {
        (new AdminUsers($this->pdo,$this->actor))->authorize();
        if(!admin_can_write($this->pdo,$this->actor))return null;
        $p=$this->snapshot($id);return $p['eligible']?$p['version']:null;
    }
    /** Shared exact-account guard; the existing reset service owns this transaction. */
    public function authorizeStudentRecovery(int $id,string $version): array
    {
        if(!$this->pdo->inTransaction())throw new LogicException('Recovery authorization requires the reset transaction.');
        (new AdminUsers($this->pdo,$this->actor))->authorize(true);
        $p=$this->snapshot($id,true);
        if(!$p['eligible']||$p['login']['user_Type']!=='Student')throw new AdminAccountUnlockIneligible(AdminPasswordRecovery::denialMessage());
        if(!hash_equals($p['version'],$version))throw new AdminUsersDenied('This account changed. Reload the profile before sending a reset code.');
        return $p['login'];
    }
    public function unlock(int $id,string $version,bool $confirmed,?Closure $fault=null): void
    {
        if(!$confirmed||!preg_match('/^[a-f0-9]{64}$/D',$version))throw new AdminUsersDenied('Confirm the unlock using a fresh directory form.');
        if($this->pdo->inTransaction())throw new LogicException('Independent account transaction required.');
        $this->pdo->beginTransaction();
        try{
            (new AdminUsers($this->pdo,$this->actor))->authorize(true);
            $p=$this->snapshot($id,true);
            if(!$p['eligible'])throw new AdminAccountUnlockIneligible(self::denialMessage());
            if(!hash_equals($p['version'],$version))throw new AdminUsersDenied('This account changed. Reload the profile before confirming an unlock.');
            $this->pdo->prepare('UPDATE Login SET lock_var=0,no_Of_Tries=0 WHERE user_ID=?')->execute([$id]);
            Northbridge\Account\Access::security($this->pdo,$p['login'],'None');
            $after=$p['login'];$after['lock_var']=0;$after['no_Of_Tries']=0;
            Northbridge\Account\Access::event($this->pdo,'login-security-clear',$p['login'],$after,
                ['action'=>'admin-unlock','adminId'=>$this->actor,'scopeHash'=>$p['scopeHash'],'passwordChanged'=>false,'accessRestrictionChanged'=>false]);
            if($fault)$fault();
            $this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
