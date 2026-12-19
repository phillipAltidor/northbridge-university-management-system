<?php
require_once __DIR__.'/../includes/layout.php';require_role(['Faculty']);require_once __DIR__.'/../includes/faculty-access.php';require_faculty_identity($pdo);faculty_readonly();require_once __DIR__.'/../includes/graduate-source-plans-view.php';graduate_source_plans_view($pdo,'Faculty');
