<?php
declare(strict_types=1);
require_once __DIR__.'/layout.php';require_role(['Admin']);require_once __DIR__.'/admin.php';require_admin($pdo);require_once __DIR__.'/admin-users.php';
header('Cache-Control: no-store, private');header('X-Robots-Tag: noindex, nofollow');
$users=new AdminUsers($pdo,(int)$_SESSION['user_id']);$userWrite=($GLOBALS['admin_security_level']??null)==='Write';
$_SESSION['users84_csrf']??=bin2hex(random_bytes(32));
function users84_query(string $key,string $default='',int $max=100): string {$v=$_GET[$key]??$default;if(!is_string($v)||mb_strlen($v)>$max)throw new AdminUsersDenied('Enter valid filters or identifiers.');return$v;}
function users84_nonce(array $scope): string {$n=bin2hex(random_bytes(24));$_SESSION['users84_nonces'][$n]=$scope;while(count($_SESSION['users84_nonces'])>12)array_shift($_SESSION['users84_nonces']);return$n;}
function users84_take(array $scope): void {$n=$_POST['user_nonce']??null;$saved=is_string($n)?($_SESSION['users84_nonces'][$n]??null):null;if(is_string($n))unset($_SESSION['users84_nonces'][$n]);$token=$_POST['form_token']??null;if(!is_array($saved)||$saved!==$scope||!is_string($token)||!hash_equals($_SESSION['users84_csrf'],$token)){http_response_code(403);throw new AdminUsersDenied('This form expired or was already submitted. Reload before saving.');}}
function users84_tokens(string $nonce): void { ?><input type="hidden" name="form_token" value="<?=e($_SESSION['users84_csrf'])?>"><input type="hidden" name="user_nonce" value="<?=e($nonce)?>"><?php }
function users84_error(Throwable $e): string {if($e instanceof DomainException){if(http_response_code()!==403)http_response_code(str_contains($e->getMessage(),'could not be found')?404:409);return$e->getMessage();}http_response_code(503);return'The account operation could not be confirmed. Reload and check the record before retrying.';}
function users84_read_only(): void {if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)){http_response_code(405);header('Allow: GET, HEAD');exit('This account view is read-only.');}}
