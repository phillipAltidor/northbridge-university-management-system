<?php
declare(strict_types=1);
function program_change_id(mixed $value): int
{
    if(!is_string($value)||!ctype_digit($value)||strlen($value)>10||(int)$value<1)throw new InvalidArgumentException('Invalid selection.');return (int)$value;
}
function program_change_text(mixed $value): string
{
    if(!is_string($value)||mb_strlen($value)>1000)throw new InvalidArgumentException('Enter no more than 1000 characters.');return trim($value);
}
function program_change_nonce(string $scope): string
{
    $nonce=bin2hex(random_bytes(24));$_SESSION['program_change_nonces'][$nonce]=$scope;while(count($_SESSION['program_change_nonces'])>20)array_shift($_SESSION['program_change_nonces']);return $nonce;
}
function program_change_form_valid(string $scope,bool $consume=true): bool
{
    $token=$_POST['csrf']??null;$nonce=$_POST['nonce']??null;
    if(!is_string($token)||!hash_equals($_SESSION['program_change_csrf'],$token)||!is_string($nonce)||($_SESSION['program_change_nonces'][$nonce]??null)!==$scope)return false;
    if($consume)unset($_SESSION['program_change_nonces'][$nonce]);return true;
}
function program_change_audit(array $audit,Northbridge\Academic\DegreeAuditService $service): void
{
    ?><section class="program-panel"><h2>Proposed degree audit</h2><p>Completed courses are reevaluated against the new requirements. General education, shared requirements, eligible electives and other degree requirements can still count. All recorded courses and grades are retained.</p></section><?php
    Northbridge\Academic\worksheet_render($audit,$service);
}

function program_change_label(array $request,bool $admin=false): string
{
    return match($request['request_Action']??'replace'){
        'add'=>($request['program_Kind']==='major'?($admin?'Add additional major: ':'Additional major: '):'Add minor: ').$request['new_Name'],
        'remove'=>($request['program_Kind']==='major'?'Remove additional major: ':'Remove minor: ').$request['old_Name'],
        default=>($admin?ucfirst($request['program_Kind']).': ':'').$request['old_Name'].' → '.$request['new_Name']
    };
}
