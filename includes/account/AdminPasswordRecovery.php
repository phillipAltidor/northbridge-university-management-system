<?php
declare(strict_types=1);
require_once __DIR__.'/AdminUnlock.php';
require_once __DIR__.'/../password-reset.php';
require_once __DIR__.'/../mail.php';
/** Admin may request delivery only; verification and password selection remain Student actions. */
final class AdminPasswordRecovery
{
    public function __construct(private PDO $pdo,private int $actor) {}
    public static function denialMessage(): string
    {
        return in_array(runtime_value('APP_ENV','local'),['local','test','testing','demo'],true)
            ? 'Password recovery is unavailable for this account in the current review environment. No changes were made.'
            : 'This account is not eligible for an authorized password-recovery request. No changes were made.';
    }
    public function offer(int $id): ?string
    {
        (new AdminUsers($this->pdo,$this->actor))->authorize();
        $q=$this->pdo->prepare("SELECT 1 FROM Login WHERE user_ID=? AND user_Type='Student' AND lock_var=1");$q->execute([$id]);
        return $q->fetchColumn()?(new AdminAccountUnlock($this->pdo,$this->actor))->offer($id):null;
    }
    public function send(int $id,string $version,string $ip): bool
    {
        (new AdminUsers($this->pdo,$this->actor))->authorize();
        $q=$this->pdo->prepare("SELECT user_Email FROM Login WHERE user_ID=? AND user_Type='Student'");$q->execute([$id]);$email=$q->fetchColumn();
        if(!$email)throw new AdminAccountUnlockIneligible(self::denialMessage());
        if(reset_demo_recipient()!=='')throw new AdminUsersDenied('Direct delivery to the registered email is required. The test-inbox override must be reviewed before requesting this recovery.');
        AccountNotifications::validateConfiguration();
        $result=PasswordResetService::withDurableMail($this->pdo)->issue($email,$ip,'Student',function()use($id,$version):void{
            $account=(new AdminAccountUnlock($this->pdo,$this->actor))->authorizeStudentRecovery($id,$version);
            Northbridge\Account\Access::event($this->pdo,'password-reset',$account,$account,
                ['phase'=>'code-requested','requestedByAdmin'=>$this->actor,'passwordChanged'=>false,'lockChanged'=>false]);
        });
        return !$result['limited'];
    }
}
