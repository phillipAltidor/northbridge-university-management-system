<?php
declare(strict_types=1);
require_once __DIR__.'/account/Access.php';
final class StatisticsDenied extends DomainException {}
function statistics_identity(PDO $pdo,int $id,bool $lock=false):array
{
 $q=$pdo->prepare("SELECT u.user_ID,u.user_Type,l.user_Type login_Role,l.user_Password,l.lock_var,st.stat_Member_ID,a.review_ID,a.employment_Status,a.security_Level,a.review_Status,a.reviewed_By,a.reviewed_At,a.source_Reference FROM User u JOIN Login l USING(user_ID) JOIN Stat_Dept_Member st ON st.stat_Member_ID=u.user_ID LEFT JOIN NB_StatisticsAccess a ON a.stat_Member_ID=st.stat_Member_ID AND NOT EXISTS(SELECT 1 FROM NB_StatisticsAccess child WHERE child.previous_ID=a.review_ID) WHERE u.user_ID=?".($lock?' FOR UPDATE':''));$q->execute([$id]);$rows=$q->fetchAll();if(count($rows)!==1)throw new StatisticsDenied('Statistics membership evidence requires review.');$r=$rows[0];
 if(!$r||!\Northbridge\Account\Access::permitted($pdo,$id,$lock)||$r['user_Type']!=='StatStaff'||$r['login_Role']!=='StatStaff'||(int)$r['lock_var']!==0||(int)($_SESSION['user_id']??0)!==$id||($_SESSION['user_type']??null)!=='StatStaff'||!is_string($_SESSION['auth_version']??null)||!hash_equals($_SESSION['auth_version'],hash('sha256',$r['user_Password'])))throw new StatisticsDenied('Your Statistics session is no longer valid. Sign in again.');
 if($r['employment_Status']!=='Full-Time'||$r['security_Level']!=='Read-Only'||$r['review_Status']!=='approved'||$r['reviewed_By']===null||$r['reviewed_At']===null||!is_string($r['source_Reference'])||trim($r['source_Reference'])==='')throw new StatisticsDenied('Statistics access requires a reviewed full-time, Read-Only membership.');return$r;
}
function require_statistics_identity(PDO $pdo):array
{
 try{return statistics_identity($pdo,(int)($_SESSION['user_id']??0));}catch(StatisticsDenied){
  http_response_code(403);
  header('Cache-Control: no-store, private');
  header('Content-Type: text/html; charset=UTF-8');
  require_once __DIR__.'/auth.php';
  $logout=htmlspecialchars(app_url('logout.php'),ENT_QUOTES,'UTF-8');
  $stylesheet=htmlspecialchars(app_url('assets/css/style.css'),ENT_QUOTES,'UTF-8');
  echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Statistics Access | Northbridge University</title><link rel="stylesheet" href="'.$stylesheet.'"></head><body><main style="max-width:48rem;margin:4rem auto;padding:2rem;background:#fff;border:1px solid #cbd2dc;border-radius:8px"><h1>Statistics access unavailable</h1><p>Statistics access requires a reviewed full-time, Read-Only membership. Contact an authorized administrator.</p><p><a href="'.$logout.'">Return to Sign In</a></p></main></body></html>';
  exit;
 }
}
