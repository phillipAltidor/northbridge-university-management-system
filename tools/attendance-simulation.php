<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
ini_set('display_errors','0');ini_set('zend.exception_ignore_args','1');
require __DIR__.'/../config/database.php';
require __DIR__.'/../includes/attendance-simulation.php';
try{echo json_encode((new AttendanceSimulation($pdo))->run(),JSON_THROW_ON_ERROR),PHP_EOL;}
catch(Throwable){fwrite(STDERR,"Attendance simulation refused or failed. Inspect target, private authority and database health; no partial section was committed.\n");exit(1);}
