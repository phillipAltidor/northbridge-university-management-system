<?php
declare(strict_types=1);

require_once __DIR__.'/../includes/layout.php';
require_role(['Admin']);
require_once __DIR__.'/../includes/admin.php';
require_admin($pdo);

header('Cache-Control: no-store, private');
$query = array_intersect_key($_GET, array_flip(['course', 'draft', 'q', 'department']));
$location = app_url('admin/manage-course.php');
if ($query) $location .= '?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
if (isset($query['course']) || isset($query['draft'])) $location .= '#course-prerequisites';

if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    header('Location: '.$location, true, 302);
    exit;
}

http_response_code(405);
header('Allow: GET, HEAD');
echo '<p>Open the course in <a href="'.e($location).'">Update Course</a> to submit prerequisite changes.</p>';
