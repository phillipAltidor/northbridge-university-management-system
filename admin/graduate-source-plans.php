<?php
require_once __DIR__.'/../includes/layout.php';require_role(['Admin']);require_once __DIR__.'/../includes/admin.php';require_admin($pdo);require_once __DIR__.'/../includes/graduate-source-plans-view.php';graduate_source_plans_view($pdo,'Admin');
