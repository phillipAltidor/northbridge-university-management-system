<?php
declare(strict_types=1);
// Official Old Westbury calendar dates, reviewed 2026-11-12.
// Owner approved dates/rules on 2026-11-12; isolated write/concurrency checks passed.
return [
    'approved'=>true,
    'enabled'=>true,
    'timezone'=>'America/New_York',
    'terms'=>[
        'Fall 2026'=>[
            'starts'=>['default'=>'2026-08-24'],
            'parts'=>[
                'full'=>['start'=>'2026-08-24','end'=>'2026-12-16','close'=>'2026-08-30'],
                'A'=>['start'=>'2026-08-24','end'=>'2026-10-16','close'=>'2026-08-30'],
                'B'=>['start'=>'2026-10-19','end'=>'2026-12-16','close'=>'2026-10-23','opens'=>'2026-10-19'],
            ],
        ],
        'Spring 2027'=>[
            'starts'=>['4'=>'2026-10-20','3'=>'2026-10-22','2'=>'2026-10-27','1'=>'2026-10-29','Graduate'=>'2026-10-20'],
            'parts'=>[
                'full'=>['start'=>'2027-01-25','end'=>'2027-05-18','close'=>'2027-01-31'],
                'A'=>['start'=>'2027-01-25','end'=>'2027-03-12','close'=>'2027-01-31'],
                'B'=>['start'=>'2027-03-22','end'=>'2027-05-18','close'=>'2027-03-28'],
            ],
        ],
    ],
];
