<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/auth.php';require_role(['Admin']);require_once __DIR__.'/../includes/admin.php';require_admin($pdo);require_once __DIR__.'/../includes/section-management.php';
header('Cache-Control: no-store, private');header('Content-Type: application/json; charset=utf-8');
if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)){http_response_code(405);header('Allow: GET, HEAD');echo json_encode(['error'=>'Room and CRN preview is read-only.']);exit;}
$parse=static function($v):?int{if(!is_string($v)||!ctype_digit($v)||strlen($v)>10)return null;$i=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);return $i===false?null:$i;};
$template=$parse($_GET['template_CRN']??null);$capacity=$parse($_GET['capacity']??null);
$course=$_GET['course_ID']??null;
if($course!==null && (!is_string($course) || !preg_match('/^[A-Z0-9]{1,20}$/D',$course))){
    http_response_code(400);echo json_encode(['error'=>'Select a course from the catalog.']);exit;
}
if($template===null||$capacity===null){http_response_code(400);echo json_encode(['error'=>'Select a reviewed offering and valid Total Seats.']);exit;}
try{$values=(new SectionManagement($pdo,(int)$_SESSION['user_id']))->automaticCreationValues($template,$capacity,$course);echo json_encode($values,JSON_THROW_ON_ERROR);}
catch(DomainException $e){http_response_code(422);echo json_encode(['error'=>$e->getMessage()],JSON_THROW_ON_ERROR);}
catch(Throwable){http_response_code(503);echo json_encode(['error'=>'Automatic section details are temporarily unavailable. Reload before creating.']);}
