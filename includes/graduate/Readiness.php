<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/ProgramCompletion.php';require_once __DIR__.'/Catalog.php';
/** Factual review status, never an assignment, equivalency or eligibility authority. */
final class Readiness
{
    public static function forStudent(\PDO $pdo,int $sid,array $context,array $audit):array
    {
        $q=$pdo->prepare("SELECT s.student_ID,s.student_Year,s.major_ID,m.major_Name,g.Program,g.graduate_Student_Type,d.dept_Name FROM Student s JOIN Graduate_Student g USING(student_ID) JOIN Major m USING(major_ID) JOIN Department d ON d.dept_ID=g.dept_ID WHERE s.student_ID=? AND s.student_Type='Graduate'");$q->execute([$sid]);$facts=$q->fetch(\PDO::FETCH_ASSOC);if(!$facts)return ['facts'=>null,'checks'=>[],'academicAuthority'=>false];
        $configured=($context['status']??null)==='configured';$projection=$audit['projection']??null;
        $checks=[
            'Program and catalog assignment'=>$configured?'Reviewed':'Advisor review required',
            'Course applicability'=>$configured?'Reviewed for the selected version':'Advisor review required',
            'GPA and completed-credit calculation'=>is_array($projection)&&($projection['status']??null)==='calculated'?'Reviewed calculation available':(($audit['totals']??null)!==null&&$configured?'Reviewed calculation available':'Registrar review required'),
            'Academic standing'=>is_array($projection)&&isset($projection['standing']['status'])?str_replace('-',' ',$projection['standing']['status']):'Registrar review required',
            'Final graduation clearance'=>str_replace('-',' ',$audit['formalClearance']??'review-required'),
        ];
        $graphs=isset($context['courses'])&&count($context['courses'])>0;
        foreach($context['courses']??[]as$c)foreach(['prerequisites_JSON','corequisites_JSON']as$field){
            if(!isset($c[$field])){$graphs=false;continue;}
            try{$display=Catalog::rule(json_decode($c[$field],true,512,JSON_THROW_ON_ERROR),$context['courses']);if(str_contains($display,'Advisor review required:')||str_contains($display,'Unverified course'))$graphs=false;}catch(\JsonException){$graphs=false;}
        }
        $checks['Prerequisite and corequisite authority']=$configured&&$graphs?'Reviewed version-bound rules available':'Advisor review required; missing rules do not mean no requirements';
        $checks['Admission and program transition']=$configured?'Reviewed assignment context available':'Person-specific admission or historical transition evidence required';
        $checks['Teaching and meeting evidence']='Reviewed dated section meetings and eligible Faculty assignments required separately';
        if(is_array($context['operationPermissions']??null))foreach(['registration'=>'Registration authority','progression'=>'Progression authority']as$key=>$label){$checks[$label]=$context['operationPermissions'][$key]?'Reviewed student-specific permission; remaining operation checks still apply':'Separate approval required';}
        $checks['Final grade entry']='Northbridge project policy: no date window. Assigned Faculty, current enrollment, approved course/assignment evidence and first-entry safeguards still apply. Corrections are separate.';
        $checks['Project, thesis and research evidence']='Exact program-specific requirements and qualified supervision required; milestones do not post grades';
        if(($facts['Program']??null)==='PhD')$checks['Doctoral progression']='Approved doctoral curriculum, committee, research and completion authority required separately';
        $facts['programIdentityReviewed']=$configured;
        return ['facts'=>$facts,'checks'=>$checks,'programReview'=>$configured?null:ProgramCompletion::studentReview($facts),'academicAuthority'=>false,'recordedLegacyLabelIsNotProgramApproval'=>true];
    }
}
