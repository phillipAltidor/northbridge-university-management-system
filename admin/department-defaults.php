<?php
declare(strict_types=1);
require __DIR__.'/../includes/admin-users-page.php';
require_once __DIR__.'/../includes/department-defaults.php';
header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff');
if (!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)) {http_response_code(405);header('Allow: GET, HEAD');echo json_encode(['error'=>'Preview is read-only.']);exit;}
try {$users->authorize();echo json_encode(department_generated_details($pdo,users84_query('name','',100)),JSON_THROW_ON_ERROR);}
catch (DomainException $error) {http_response_code(409);echo json_encode(['error'=>$error->getMessage()]);}
catch (Throwable $error) {http_response_code(503);echo json_encode(['error'=>'Automatic department details are unavailable.']);}
