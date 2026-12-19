<?php
declare(strict_types=1);require_once __DIR__.'/faculty-access.php';require_once __DIR__.'/password-reset.php';
final class FacultyAccount
{
 public function __construct(private PDO $pdo,private int $id){}
 public function snapshot(bool $lock=false):array{faculty_identity($this->pdo,$this->id,$lock);$q=$this->pdo->prepare('SELECT u.user_ID,u.street,u.city,u.state,u.zip_Code,l.user_Password,l.user_Email FROM User u JOIN Login l ON l.user_ID=u.user_ID WHERE u.user_ID=?'.($lock?' FOR UPDATE':''));$q->execute([$this->id]);return$q->fetch();}
 public static function version(array $row):string{return hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));}
 public function update(string $mode,string $version,array $fields,?Closure $afterWrite=null):void
 {
  if($this->pdo->inTransaction())throw new LogicException('Account update requires its own transaction.');
  if(!in_array($mode,['password','address'],true))throw new DomainException('Select a permitted account update.');
  $allowed=$mode==='password'?['current_password','password','confirmation']:['street','city','state','zip_Code'];
  if(array_diff(array_keys($fields),$allowed)||count($fields)!==count($allowed))throw new DomainException('Only the requested account fields may be changed.');
  foreach($fields as$v)if(!is_string($v))throw new DomainException('Enter valid account information.');
  if($mode==='password'){if($error=reset_password_error($fields['password'],$fields['confirmation']))throw new DomainException($error);if(strlen($fields['current_password'])>72)throw new DomainException('Current password is incorrect.');}
  else{foreach(['street'=>100,'city'=>50,'state'=>50,'zip_Code'=>10]as$k=>$max){$fields[$k]=trim($fields[$k]);if($fields[$k]===''||mb_strlen($fields[$k])>$max||preg_match('/[\x00-\x1F\x7F]/u',$fields[$k]))throw new DomainException('Enter a valid street, city, state and ZIP/postal code.');}}
  try{$this->pdo->beginTransaction();$row=$this->snapshot(true);if(!hash_equals(self::version($row),$version))throw new DomainException('Your account changed. Reload before saving.');
   if($mode==='password'){if(!password_verify($fields['current_password'],$row['user_Password']))throw new DomainException('Current password is incorrect.');if(password_verify($fields['password'],$row['user_Password']))throw new DomainException('Choose a different password.');$hash=password_hash($fields['password'],PASSWORD_DEFAULT);$q=$this->pdo->prepare('UPDATE Login SET user_Password=? WHERE user_ID=? AND user_Password=?');$q->execute([$hash,$this->id,$row['user_Password']]);if($q->rowCount()!==1)throw new DomainException('The credential changed. Sign in again.');}
   else{$q=$this->pdo->prepare('UPDATE User SET street=?,city=?,state=?,zip_Code=? WHERE user_ID=?');$q->execute([$fields['street'],$fields['city'],$fields['state'],$fields['zip_Code'],$this->id]);}
   if($afterWrite)$afterWrite();$this->pdo->commit();
   if($mode==='password')$_SESSION['auth_version']=hash('sha256',$hash);
  }catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw$e;}
 }
}
