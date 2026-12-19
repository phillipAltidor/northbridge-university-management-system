<?php
declare(strict_types=1);
require_once __DIR__.'/spring-staffing-operation.php';
function spring_staffing_page(PDO $pdo): void
{
    header('Cache-Control: no-store, private');
    $path='admin/cancel-section.php';$url=app_url($path).'?staffing_batch=1';$actor=(int)$_SESSION['user_id'];
    $service=new SpringStaffingOperation($pdo,$actor);$error='';$p=null;$notice=$_SESSION['staffing_notice']??'';unset($_SESSION['staffing_notice']);
    $_SESSION['staffing_csrf']??=bin2hex(random_bytes(32));
    try {
        if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD','POST'],true)){http_response_code(405);return;}
        if($_SERVER['REQUEST_METHOD']==='POST'){
            $nonce=$_POST['nonce']??null;$form=is_string($nonce)?($_SESSION['staffing_forms'][$nonce]??null):null;
            if(is_string($nonce))unset($_SESSION['staffing_forms'][$nonce]);
            if(!is_array($form)||$form['expires']<time()||$form['actor']!==$actor||array_diff(array_keys($_POST),['csrf','nonce','approval','confirm'])||!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['staffing_csrf'],$_POST['csrf'])||!is_string($_POST['approval']??null)||!hash_equals($form['approval'],$_POST['approval'])){http_response_code(403);throw new DomainException('This confirmation expired or was already used. Review a fresh form.');}
            $result=$service->execute($_POST['approval'],($_POST['confirm']??null)==='1');
            $_SESSION['staffing_notice']='Committed together: 111 sections not offered, six instructor reassignments and Nathan’s ED4200 section. All 263 Spring enrollments preserved. Spring Master Schedule was not published.';
            header('Location: '.$url,true,303);return;
        }
        $p=$service->review();
    }catch(DomainException $e){if(http_response_code()!==403)http_response_code(422);$error=$e->getMessage();}
    catch(Throwable $e){http_response_code(503);$error='The coordinated operation could not be confirmed. No partial transaction was committed. Inspect the audit receipts before retrying.';error_log('Spring staffing operation failed: '.get_class($e));}
    page_start('Approved Spring Staffing','Admin',$path);
    if($error)echo '<p role="alert">'.e($error).'</p>';
    if($notice)echo '<p role="status">'.e($notice).'</p>';
    if($p){
        echo '<section class="card"><h2>Spring 2027 · approved coordinated operation</h2><p>111 empty legacy sections: Not Offered. Six existing section reassignments. One new ED4200 section for Nathan Perez. No student enrollment changes or graduate offering activation.</p><table><thead><tr><th>Faculty</th><th>Course</th><th>CRN</th></tr></thead><tbody>';
        foreach($p['teachingDesignations'] as $d)echo '<tr><td>'.e($d['facultyName'].' · '.$d['facultyId']).'</td><td>'.e($d['physicalCourseId']).'</td><td>'.e($d['CRN']).'</td></tr>';
        echo '</tbody></table><p>ED4200 section 2 · Tuesday/Thursday 9:50–11:30 AM · January 25–May 18, 2027 · A102 · four credits · capacity ten. Project teaching designations do not certify external credentials or authorize invented field placements.</p></section>';
        if($service->completed($p))echo '<p role="status">This approved operation is already committed. Replay is prohibited.</p>';
        elseif(admin_can_write($pdo,$actor)){
            $nonce=bin2hex(random_bytes(24));$hash=SpringStaffingOperation::hash($p);$_SESSION['staffing_forms'][$nonce]=['actor'=>$actor,'approval'=>$hash,'expires'=>time()+900];while(count($_SESSION['staffing_forms'])>5)array_shift($_SESSION['staffing_forms']);
            echo '<form method="post" action="'.e($url).'"><input type="hidden" name="csrf" value="'.e($_SESSION['staffing_csrf']).'"><input type="hidden" name="nonce" value="'.e($nonce).'"><input type="hidden" name="approval" value="'.e($hash).'"><label><input type="checkbox" name="confirm" value="1" required>I confirm this exact owner-approved Spring staffing operation in this isolated target.</label><button>Execute Approved Spring Staffing</button></form>';
        }else echo '<p>Read-Only Admin access. Execution requires Write permission.</p>';
    }
    page_end();
}
