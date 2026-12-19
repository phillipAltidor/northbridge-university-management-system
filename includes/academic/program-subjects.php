<?php
declare(strict_types=1);
namespace Northbridge\Academic;
function program_subject(string $program): ?string
{
    static $subjects=null;$subjects??=require dirname(__DIR__,2).'/config/program-subjects.php';return $subjects[$program]??null;
}
function program_subject_conflicts(array $majors,array $minors): array
{
    $conflicts=[];foreach($majors as$major){$subject=program_subject($major);if($subject===null)continue;foreach($minors as$minor)if(program_subject($minor)===$subject)$conflicts[]=['subject'=>$subject,'major'=>$major,'minor'=>$minor];}return $conflicts;
}
