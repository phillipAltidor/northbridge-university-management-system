<?php
declare(strict_types=1);

require_once __DIR__.'/account/Access.php';
require_once __DIR__.'/account-notifications.php';

function reset_credential_version(array $account): string
{
    return hash('sha256', json_encode([$account['user_Password'], $account['user_Email'], $account['user_Type']], JSON_THROW_ON_ERROR));
}

function reset_password_error(string $password, string $confirmation): string
{
    if (strlen($password) < 12 || strlen($password) > 72) return 'Use a password between 12 and 72 bytes long.';
    if ($password !== $confirmation) return 'The passwords do not match.';
    return '';
}

final class PasswordResetService
{
    private Closure $deliver;
    private Closure $notify;

    public function __construct(private PDO $pdo, callable $deliver, callable $notify, private bool $durable = false)
    {
        $this->deliver = Closure::fromCallable($deliver);
        $this->notify = Closure::fromCallable($notify);
    }

    public static function withDurableMail(PDO $pdo): self
    {
        return new self($pdo, static function():void {}, static function():void {}, true);
    }

    public function issue(string $email, string $ip, string $role = '', ?Closure $authorize = null): array
    {
        $emailHash = hash('sha256', strtolower(trim($email)));
        $ipHash = hash('sha256', $ip);
        $id = bin2hex(random_bytes(32));
        $code = sprintf('%06d', random_int(0, 999999));
        $codeHash = password_hash($code, PASSWORD_DEFAULT);
        $now = time();
        $lock = 'reset:' . $this->pdo->query('SELECT DATABASE()')->fetchColumn();
        $statement = $this->pdo->prepare('SELECT GET_LOCK(?, 5)');
        $statement->execute([$lock]);
        if ((int) $statement->fetchColumn() !== 1) throw new RuntimeException('Reset service busy.');
        $account = false;
        try {
            $this->pdo->beginTransaction();
            if ($authorize !== null) $authorize();
            // Serialize request limits across sessions, without holding a lock during SMTP.
            $statement = $this->pdo->prepare('SELECT created_At FROM Password_Reset WHERE email_Hash = ? AND created_At >= ? ORDER BY created_At DESC');
            $statement->execute([$emailHash, gmdate('Y-m-d H:i:s', $now - 3600)]);
            $recent = $statement->fetchAll(PDO::FETCH_COLUMN);
            $statement = $this->pdo->prepare('SELECT COUNT(*) FROM Password_Reset WHERE ip_Hash = ? AND created_At >= ?');
            $statement->execute([$ipHash, gmdate('Y-m-d H:i:s', $now - 3600)]);
            if (count($recent) >= 6 || ($recent && $recent[0] >= gmdate('Y-m-d H:i:s', $now - 60)) || (int) $statement->fetchColumn() >= 20) {
                $this->pdo->rollBack();
                return ['id' => null, 'limited' => true];
            }
            $statement = $this->pdo->prepare('SELECT l.* FROM Login l JOIN User u ON u.user_ID=l.user_ID AND u.user_Type=l.user_Type WHERE l.user_Email = ? LIMIT 1');
            $statement->execute([trim($email)]);
            $account = $statement->fetch();
            if ($account && $role !== '' && $account['user_Type'] !== $role) $account = false;
            $statement = $this->pdo->prepare('INSERT INTO Password_Reset (request_ID, user_ID, email_Hash, ip_Hash, credential_Hash, code_Hash, created_At, expires_At) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $statement->execute([$id, $account ? $account['user_ID'] : null, $emailHash, $ipHash, $account ? reset_credential_version($account) : null, $codeHash, gmdate('Y-m-d H:i:s', $now), gmdate('Y-m-d H:i:s', $now + 600)]);
            if ($account && $this->durable) AccountNotifications::enqueue($this->pdo,$account,$id,'reset-code',$code,$authorize!==null);
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        } finally {
            $this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
        }
        if ($account && !$this->durable) {
            try {
                ($this->deliver)($account['user_Email'], $code);
            } catch (Throwable $error) {
                $this->pdo->prepare('UPDATE Password_Reset SET consumed_At = ?, code_Hash = NULL WHERE request_ID = ?')->execute([gmdate('Y-m-d H:i:s'), $id]);
                error_log('Password reset delivery failed; reference ' . $id);
            }
        }
        return ['id' => $id, 'limited' => false];
    }

    /** Resume a received Student code without sharing the initiating Admin session. */
    public function verifyStudentEmail(string $email,string $code): ?array
    {
        if(strlen($email)>255||!filter_var($email,FILTER_VALIDATE_EMAIL)||!preg_match('/^[0-9]{6}$/D',$code))return null;
        $q=$this->pdo->prepare("SELECT r.request_ID FROM Password_Reset r JOIN Login l ON l.user_ID=r.user_ID JOIN User u ON u.user_ID=l.user_ID WHERE r.email_Hash=? AND l.user_Email=? AND l.user_Type='Student' AND u.user_Type='Student' ORDER BY r.created_At DESC,r.request_ID DESC LIMIT 1");
        $q->execute([hash('sha256',strtolower(trim($email))),trim($email)]);$id=$q->fetchColumn();
        if(!$id)return null;$grant=$this->verify($id,$code);
        return $grant===null?null:['id'=>$id,'grant'=>$grant];
    }

    public function verify(string $id, string $code): ?string
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $id)) return null;
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare('SELECT * FROM Password_Reset WHERE request_ID = ? FOR UPDATE');
            $statement->execute([$id]);
            $request = $statement->fetch();
            if (!$request || $request['consumed_At'] || $request['verified_At'] || $request['expires_At'] <= gmdate('Y-m-d H:i:s') || (int) $request['attempts'] >= 5) {
                $this->pdo->rollBack();
                return null;
            }
            $matches = password_verify($code, (string) $request['code_Hash']);
            $statement = $this->pdo->prepare('SELECT l.* FROM Login l JOIN User u ON u.user_ID=l.user_ID AND u.user_Type=l.user_Type WHERE l.user_ID = ?');
            $statement->execute([$request['user_ID']]);
            $account = $statement->fetch();
            if (!preg_match('/^[0-9]{6}$/D', $code) || !$matches || !$account || !hash_equals((string) $request['credential_Hash'], reset_credential_version($account))) {
                $attempts = (int) $request['attempts'] + 1;
                $this->pdo->prepare('UPDATE Password_Reset SET attempts = ?, consumed_At = ? WHERE request_ID = ?')->execute([$attempts, $attempts >= 5 ? gmdate('Y-m-d H:i:s') : null, $id]);
                $this->pdo->commit();
                return null;
            }
            $grant = bin2hex(random_bytes(32));
            $this->pdo->prepare('UPDATE Password_Reset SET verified_At = ?, expires_At = ?, grant_Hash = ?, code_Hash = NULL WHERE request_ID = ?')->execute([gmdate('Y-m-d H:i:s'), min($request['expires_At'], gmdate('Y-m-d H:i:s', time() + 300)), hash('sha256', $grant), $id]);
            $this->pdo->commit();
            return $grant;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    /** Resume an emailed code without exposing an Admin request ID or grant. */
    public function verifyForEmail(string $email,string $code,string $role=''): ?array
    {
        if(strlen($email)>255||!filter_var($email,FILTER_VALIDATE_EMAIL)||!preg_match('/^[0-9]{6}$/D',$code))return null;
        $q=$this->pdo->prepare("SELECT p.request_ID FROM Password_Reset p JOIN Login l ON l.user_ID=p.user_ID JOIN User u ON u.user_ID=l.user_ID AND u.user_Type=l.user_Type WHERE p.email_Hash=? AND l.user_Email=? AND (?='' OR l.user_Type=?) ORDER BY p.created_At DESC,p.request_ID DESC LIMIT 1");
        $q->execute([hash('sha256',strtolower(trim($email))),trim($email),$role,$role]);$id=$q->fetchColumn();
        if(!is_string($id))return null;$grant=$this->verify($id,$code);
        return $grant===null?null:['id'=>$id,'grant'=>$grant];
    }

    public function complete(string $id, string $grant, string $password): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $id) || !preg_match('/^[a-f0-9]{64}$/D', $grant) || reset_password_error($password, $password) !== '') return false;
        $statement = $this->pdo->prepare('SELECT user_ID FROM Password_Reset WHERE request_ID = ?');
        $statement->execute([$id]);
        $userID = $statement->fetchColumn();
        if (!$userID) return false;
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $this->pdo->beginTransaction();
        try {
            // Lock the account first so two verified requests cannot both change it.
            $statement = $this->pdo->prepare('SELECT l.* FROM Login l JOIN User u ON u.user_ID=l.user_ID AND u.user_Type=l.user_Type WHERE l.user_ID = ? FOR UPDATE');
            $statement->execute([$userID]);
            $account = $statement->fetch();
            $statement = $this->pdo->prepare('SELECT * FROM Password_Reset WHERE request_ID = ? FOR UPDATE');
            $statement->execute([$id]);
            $request = $statement->fetch();
            if (!$account || !$request || !$request['verified_At'] || $request['consumed_At'] || $request['expires_At'] <= gmdate('Y-m-d H:i:s') || !hash_equals((string) $request['grant_Hash'], hash('sha256', $grant)) || !hash_equals((string) $request['credential_Hash'], reset_credential_version($account))) {
                $this->pdo->rollBack();
                return false;
            }
            $state=\Northbridge\Account\Access::state($this->pdo,(int)$userID,true);
            $known=\Northbridge\Account\Access::knownSecurityLock($account,$state);
            // An old/unclassified lock is never converted into a security lock by recovery.
            $preserve=(int)$account['lock_var']!==0&&!$known;
            $newLock=$preserve?(int)$account['lock_var']:0;
            $newTries=$preserve?(int)$account['no_Of_Tries']:0;
            $this->pdo->prepare('UPDATE Login SET user_Password = ?, no_Of_Tries = ?, lock_var = ? WHERE user_ID = ?')->execute([$newHash,$newTries,$newLock,$userID]);
            $after=$account;$after['user_Password']=$newHash;$after['lock_var']=$newLock;$after['no_Of_Tries']=$newTries;
            if($known)\Northbridge\Account\Access::security($this->pdo,$after,'None');
            \Northbridge\Account\Access::event($this->pdo,'password-reset',$account,$after,['knownSecurityLockCleared'=>$known,'unclassifiedLockPreserved'=>$preserve,'accessStatusUnchanged'=>true,'accessStatus'=>$state['access_Status']??'Inherited']);
            $this->pdo->prepare('UPDATE Password_Reset SET consumed_At = ?, code_Hash = NULL, grant_Hash = NULL WHERE user_ID = ?')->execute([gmdate('Y-m-d H:i:s'), $userID]);
            if ($this->durable) AccountNotifications::enqueue($this->pdo,$after,$id,'password-changed');
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
        if (!$this->durable) try { ($this->notify)($account['user_Email']); } catch (Throwable $error) { error_log('Password reset confirmation email failed.'); }
        return true;
    }
}
