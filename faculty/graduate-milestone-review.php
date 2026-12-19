<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/layout.php';require_role(['Faculty']);require_once __DIR__.'/../includes/faculty-access.php';require_faculty_identity($pdo);
require __DIR__.'/../includes/graduate/milestone-review-page.php';
