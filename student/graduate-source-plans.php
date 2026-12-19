<?php
require_once __DIR__.'/../includes/layout.php';require_role(['Student']);
$q=$pdo->prepare("SELECT s.student_Type,g.Program FROM Student s JOIN Graduate_Student g USING(student_ID) WHERE s.student_ID=?");$q->execute([(int)$_SESSION['user_id']]);$identity=$q->fetch();
if(!$identity||$identity['student_Type']!=='Graduate'||!in_array($identity['Program'],["Master's",'PhD'],true)){http_response_code(403);exit('Graduate student access required.');}
require_once __DIR__.'/../includes/graduate-source-plans-view.php';graduate_source_plans_view($pdo,'Student');
