<?php
declare(strict_types=1);
require __DIR__.'/../includes/admin-users-page.php';
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET','HEAD'], true)) {
    http_response_code(405); header('Allow: GET, HEAD'); echo json_encode(['error'=>'Search is read-only.']); exit;
}
try {
    $query=users84_query('q','',100);
    if (!mb_check_encoding($query,'UTF-8') || preg_match('/[\x00-\x1f\x7f]/u',$query)) throw new AdminUsersDenied('Enter a valid name or user ID.');
    if (trim($query)==='') {
        $users->authorize();
        $matches=[]; $facultyNames=[];
        $faculty=$pdo->query("SELECT f.faculty_ID,u.first_Name,u.middle_Name,u.last_Name FROM Faculty f JOIN User u ON u.user_ID=f.faculty_ID WHERE u.user_Type='Faculty' ORDER BY u.last_Name,u.first_Name,f.faculty_ID");
        foreach ($faculty as $person) {
            $name=implode(' ',array_filter([$person['first_Name'],$person['middle_Name'],$person['last_Name']],static fn($part)=>$part!==null&&$part!==''));
            if (mb_strlen($name)>100) continue; // Exact name must fit the existing manager field.
            $matches[]=['id'=>(int)$person['faculty_ID'],'name'=>$name,'role'=>'Faculty'];
            $facultyNames[$name]=true;
        }
        $names=$pdo->query("SELECT DISTINCT dept_Manager FROM Department WHERE dept_Manager IS NOT NULL AND TRIM(dept_Manager)<>'' ORDER BY dept_Manager")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($names as $name) if (!isset($facultyNames[$name])) {
            $matches[]=['id'=>null,'name'=>$name,'role'=>null,'source'=>'Recorded department manager'];
        }
        echo json_encode(['users'=>$matches,'more'=>false],JSON_THROW_ON_ERROR); exit;
    }
    $results=$users->directory($query);
    $matches=[];
    foreach ($results['rows'] as $row) {
        $name=implode(' ',array_filter([$row['first_Name'],$row['middle_Name'],$row['last_Name']],static fn($part)=>$part!==null&&$part!==''));
        if (mb_strlen($name)>100) continue; // Preserve names exactly; never truncate into a different identity.
        $matches[]=['id'=>(int)$row['user_ID'],'name'=>$name,'role'=>AdminUsers::ROLES[$row['user_Type']]??$row['user_Type']];
    }
    echo json_encode(['users'=>$matches,'more'=>$results['total']>count($results['rows'])], JSON_THROW_ON_ERROR);
} catch (DomainException $error) {
    http_response_code(400); echo json_encode(['error'=>'Enter a valid name or user ID.']);
} catch (Throwable $error) {
    http_response_code(503); echo json_encode(['error'=>'User search is unavailable.']);
}
