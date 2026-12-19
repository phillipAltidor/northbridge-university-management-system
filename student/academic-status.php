<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/layout.php';require_role(['Student']);
require_once __DIR__.'/../includes/graduate/Registrar.php';
header('Cache-Control: no-store, private');header('X-Robots-Tag: noindex, nofollow');
if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)){http_response_code(405);header('Allow: GET, HEAD');exit('Academic review is read-only.');}
if($_GET){http_response_code(400);exit('Academic review uses your own current recorded identity.');}
$sid=(int)$_SESSION['user_id'];$q=$pdo->prepare("SELECT 1 FROM Student s JOIN Graduate_Student g USING(student_ID) WHERE s.student_ID=? AND s.student_Type='Graduate'");$q->execute([$sid]);if(!$q->fetchColumn()){http_response_code(403);exit('Graduate Student access required.');}
$error=null;
try{$pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();$timeline=require __DIR__.'/../config/academic-timeline.php';$term=Northbridge\Graduate\Repository::term($timeline['current_semester']);if($term===null)throw new DomainException('Current term requires review.');$audit=(new Northbridge\Graduate\Registrar($pdo,$sid))->audit($term);}catch(Throwable){http_response_code(503);$error='Academic review is temporarily unavailable. Your recorded information remains available through My Records.';}finally{if($pdo->inTransaction())$pdo->rollBack();}
page_start('Graduate Academic Review','Student','student/academic-status.php');
if($error)echo '<p role="alert">'.e($error).'</p>';else{echo '<p>This read-only review separates recorded academic facts, approved calculations and restricted academic actions. It does not assign a program, alter standing or grant graduation clearance.</p>';require __DIR__.'/../includes/graduate/view.php';}
page_end();
