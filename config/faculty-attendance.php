<?php
declare(strict_types=1);
$university=require __DIR__.'/registration-windows.php';
// System Manual #47: the section's reviewed dated meetings determine its day/period.
// External university holidays and term-wide cutoffs are not Northbridge rules.
// Explicit section cancellations remain in attendance-review.php; no retrospective overrides.
return [
    'timezone'=>$university['timezone'],
    'source'=>'System Manual.docx: Faculty restrictions and use case 47',
    'reviewedOn'=>'2026-11-25',
];
