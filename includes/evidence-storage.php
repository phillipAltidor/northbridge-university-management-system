<?php
declare(strict_types=1);
require_once __DIR__.'/environment.php';
/** Resolve identical evidence bytes after a storage move. Never changes a packet or grants authority. */
function evidence_artifact_path(mixed $original,mixed $expectedHash):string|false
{
    if(!is_string($original)||$original===''||strlen($original)>4096||!is_string($expectedHash)||!preg_match('/^[a-f0-9]{64}$/D',$expectedHash))return false;
    $direct=realpath($original);if($direct&&is_file($direct)&&is_readable($direct)&&hash_equals($expectedHash,hash_file('sha256',$direct)))return$direct;
    $manifest=realpath(runtime_value('NORTHBRIDGE_EVIDENCE_RELOCATION_FILE',''));$pin=runtime_value('NORTHBRIDGE_EVIDENCE_RELOCATION_SHA256');$root=realpath(dirname(__DIR__));
    if(!$manifest||str_starts_with($manifest,$root.'/')||!is_readable($manifest)||(fileperms($manifest)&0007)||!is_string($pin)||!preg_match('/^[a-f0-9]{64}$/D',$pin))return false;
    $raw=file_get_contents($manifest);if(!hash_equals($pin,hash('sha256',$raw)))return false;
    try{$r=json_decode($raw,true,512,JSON_THROW_ON_ERROR);}catch(JsonException){return false;}
    if(($r['version']??null)!==1||($r['kind']??null)!=='northbridge-read-only-evidence-relocation'||($r['targetDatabase']??null)!==runtime_value('DB_NAME')||($r['academicAuthority']??null)!==false)return false;
    $entry=$r['entries'][$original]??null;if(!is_array($entry)||($entry['sha256']??null)!==$expectedHash||!is_string($entry['file']??null))return false;
    $path=realpath($entry['file']);
    if(!$path||str_starts_with($path,$root.'/')||!is_file($path)||!is_readable($path)||(fileperms($path)&0007)||!hash_equals($expectedHash,hash_file('sha256',$path)))return false;
    return$path;
}
