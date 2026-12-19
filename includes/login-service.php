<?php
declare(strict_types=1);
require_once __DIR__.'/account/Access.php';
/** Serializes credential checks and lockout counters; never migrates credentials. */
final class PortalLoginService
{
    public function __construct(private PDO $pdo) {}
    public function attempt(string $email, string $password, string $selectedRole = ''): array
    {
        if ($this->pdo->inTransaction()) throw new LogicException('Login requires its own transaction.');
        $this->pdo->beginTransaction();
        try {
            $q = $this->pdo->prepare('SELECT l.*,u.first_Name,u.last_Name,u.user_Type AS identity_Role FROM Login l JOIN User u ON u.user_ID=l.user_ID WHERE l.user_Email=? LIMIT 1 FOR UPDATE');
            $q->execute([$email]);
            $a = $q->fetch(PDO::FETCH_ASSOC);
            if (!$a || $a['identity_Role'] !== $a['user_Type']) return $this->deny('invalid');
            if ($selectedRole !== '' && $a['user_Type'] !== $selectedRole) return $this->deny('portal');
            $state=\Northbridge\Account\Access::state($this->pdo,(int)$a['user_ID'],true);
            $access=\Northbridge\Account\Access::decision($a,$state);
            if (!$access['allowed']) return $this->deny($access['restriction']?'restricted':'locked');
            $stored = (string)$a['user_Password'];
            $valid = password_verify($password, $stored)
                || (password_get_info($stored)['algo'] === null && hash_equals($stored, $password));
            if (!$valid) {
                $tries = min(3, max(0, (int)$a['no_Of_Tries']) + 1);
                $locked = $tries >= 3 ? 1 : 0;
                $this->pdo->prepare('UPDATE Login SET no_Of_Tries=?,lock_var=? WHERE user_ID=?')->execute([$tries,$locked,$a['user_ID']]);
                if($locked){\Northbridge\Account\Access::security($this->pdo,$a,'Failed-Attempts');$after=$a;$after['lock_var']=1;$after['no_Of_Tries']=$tries;\Northbridge\Account\Access::event($this->pdo,'login-security-lock',$a,$after,['cause'=>'three-observed-failures','accessStatusUnchanged'=>true]);}
                $this->pdo->commit();
                return ['allowed'=>false,'reason'=>$locked ? 'attempt-limit' : 'invalid'];
            }
            $this->pdo->prepare('UPDATE Login SET no_Of_Tries=0 WHERE user_ID=?')->execute([$a['user_ID']]);
            if(($state['security_Cause']??'None')!=='None'){\Northbridge\Account\Access::security($this->pdo,$a,'None');\Northbridge\Account\Access::event($this->pdo,'login-security-clear',$a,$a,['accessStatusUnchanged'=>true]);}
            $result = ['allowed'=>true,'user_ID'=>(int)$a['user_ID'],'user_Type'=>$a['user_Type'],'user_Email'=>$a['user_Email'],'first_Name'=>$a['first_Name'],'last_Name'=>$a['last_Name'],'auth_version'=>hash('sha256',$stored)];
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }
    private function deny(string $reason): array
    {
        $this->pdo->rollBack();
        return ['allowed'=>false,'reason'=>$reason];
    }
}
