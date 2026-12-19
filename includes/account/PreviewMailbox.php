<?php
declare(strict_types=1);
namespace Northbridge\Account;

require_once __DIR__.'/../graduate/FixtureScope.php';

/** Local test delivery only; original accounts and every other database fail closed. */
final class PreviewMailbox extends \PHPMailer\PHPMailer\PHPMailer
{
    public function __construct(private \PDO $db,private string $directory)
    {
        parent::__construct(true);
        $this->CharSet='UTF-8';
        $this->setFrom('no-reply@northbridge.edu','Northbridge isolated test mailbox');
    }

    public function send(): bool
    {
        $scope=\Northbridge\Graduate\FixtureScope::integration147($this->db);
        if(!$scope||($scope['mailDirectory']??null)!==$this->directory||$this->getCcAddresses()||$this->getBccAddresses())throw new \RuntimeException('Local test delivery is unavailable.');
        $to=$this->getToAddresses();
        if(count($to)!==1)throw new \RuntimeException('One disposable test recipient is required.');
        // The delivery worker intentionally cannot read academic profiles or provisioning packets.
        // Renamed recipients need an exact operator-pinned ID/email/receipt provenance entry,
        // prepared outside the application after full receipt validation. No new worker grants.
        $q=$this->db->prepare('SELECT u.user_ID,u.first_Name FROM User u JOIN Login l USING(user_ID) WHERE l.user_Email=?');
        $q->execute([$to[0][0]]);$r=$q->fetch(\PDO::FETCH_ASSOC);$pin=$r?($scope['mailRecipients'][(string)$r['user_ID']]??null):null;
        $renamed=$r&&isset($scope['students'][(string)$r['user_ID']])&&is_array($pin)
            &&($pin['email']??null)===$to[0][0]&&is_string($pin['provisioningReceiptHash']??null)
            &&preg_match('/^[a-f0-9]{64}$/D',$pin['provisioningReceiptHash'])===1;
        if(!$r||$r['first_Name']!=='Synthetic147'&&!$renamed)throw new \RuntimeException('Original account delivery is disabled in this preview.');
        $path=$this->directory.'/message-'.bin2hex(random_bytes(16)).'.json';
        $body=json_encode(['environment'=>'isolated147','delivery'=>'private-local-only','recipient'=>$to[0][0],'subject'=>$this->Subject,'body'=>$this->Body],JSON_THROW_ON_ERROR);
        $f=fopen($path,'x');if(!$f)throw new \RuntimeException('Private test delivery could not be confirmed.');
        try{chmod($path,0600);if(fwrite($f,$body)!==strlen($body))throw new \RuntimeException('Private test delivery could not be confirmed.');}finally{fclose($f);}
        return true;
    }

    public static function directory(\PDO $pdo): ?string
    {
        $scope=\Northbridge\Graduate\FixtureScope::integration147($pdo);$dir=$scope['mailDirectory']??null;
        if(!is_string($dir))return null;$real=realpath($dir);$root=realpath(__DIR__.'/../..');
        if(!$real||$real!==$dir||str_starts_with($real,$root.'/')||!is_dir($real)||!is_writable($real)||((fileperms($real)&0077)!==0))throw new \RuntimeException('Private test mailbox configuration requires review.');
        return $real;
    }
}
