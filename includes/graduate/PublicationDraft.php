<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/CurriculumPlan.php';
require_once __DIR__.'/CoursePublication.php';

/** Schema-shaped, non-executable preparation. Never emits a reviewed registry entry. */
final class PublicationDraft
{
    public static function prepare(array $plan,array $physical,array $department,array $publishedKeys=[]): array
    {
        $compiled=CurriculumPlan::compile($plan,$physical,$publishedKeys);
        if ($plan['designId']!=='cs-ms-b'||(int)($department['dept_ID']??0)!==1) throw new \DomainException('Selected Master’s and exact hosting department required.');
        $source='nb-cs-ms-project-source-r1';$courses=[];$required=[];$elective=[];$byDesign=[];
        foreach ($compiled['courses'] as $row) {
            $key=$row['versionKeyProposal'];$byDesign[$row['designKey']]=$key;
            $p=$row['existingPhysicalIdentity']?$physical[$row['physicalIdProposal']]:[
                'course_ID'=>$row['physicalIdProposal'],'dept_ID'=>1,'course_Name'=>$row['title'],'course_Credits'=>4,
                'course_DSC'=>'PROPOSED supervised Computer Science project; scope, assessment and authority require owner approval.','course_Type'=>'Graduate'];
            $c=['physicalAction'=>$row['existingPhysicalIdentity']?'reference-existing':'create-new','physical'=>$p,
                'version'=>['course_Key'=>$key,'relational_Course_ID'=>$p['course_ID'],'course_Code'=>$p['course_ID'],'title'=>$p['course_Name'],
                    'credits'=>4,'degree_Level'=>'Masters','catalog_Version'=>'2026-2027:Northbridge-project-r1','first_Term'=>4054,'last_Term'=>null,
                    'review_Status'=>null,'source_ID'=>$source,'prerequisites_JSON'=>null,'corequisites_JSON'=>null],
                'category'=>$row['category']];
            if ($row['existingPhysicalIdentity']) {$c['approvedPhysicalHash']=$row['physicalDefinitionHash'];$c['approvedPhysicalDepartment']=$row['department'];}
            CoursePublication::definition($c,1);$courses[]=$c;
            if($row['category']==='Required')$required[]=$key;else$elective[]=$key;
        }
        $project1=$byDesign['PROPOSED-CS-MS-P1'];$project2=$byDesign['PROPOSED-CS-MS-P2'];
        $requirements=['credits'=>32,'required'=>$required,'electives'=>[['count'=>2,'courses'=>$elective]],'residentCredits'=>26,
            'residentOnlyCourseKeys'=>[$project1,$project2],'capstone'=>['courseKey'=>$project2,'evidence'=>'ms-project-ii'],
            'milestones'=>['ms-project-i','ms-project-ii'],'clearances'=>['graduation'],'firstTerm'=>4054,
            'progressionPolicyRevision'=>ProjectPolicy::VERSION,'academicActivationAllowed'=>false];
        $payload=['version'=>1,'kind'=>'graduate-program-metadata-publication','database'=>null,'academicActivationAllowed'=>false,
            'studentAssignments'=>[],'admissions'=>[],'sections'=>[],'legacyEquivalencies'=>[],
            'departmentId'=>1,'departmentRecordHash'=>Identity::hash($department),
            'parentIdentity'=>['code'=>'NB-MS-CS','degree'=>'Masters','track'=>'general','department'=>1,'name'=>'Computer Science, M.S.','sourceId'=>null],
            'source'=>['source_ID'=>$source,'authority'=>'northbridge','source_URL'=>'owner-project-approval-pending',
                'edition'=>'Northbridge project; not Old Westbury edition certification','review_Status'=>null,
                'evidence_JSON'=>['academicActivationAllowed'=>false,'sourceSnapshots'=>[],'ownerPublicationApproval'=>null]],
            'policy'=>['policy_Key'=>$compiled['policyKeyProposal'],'degree_Level'=>'Masters','review_Status'=>null,'source_ID'=>$source,'policy_JSON'=>ProjectPolicy::calculation('Masters')],
            'program'=>['program_Key'=>$compiled['programKeyProposal'],'program_Code'=>'NB-MS-CS','program_Name'=>'Computer Science, M.S.','award'=>'MS',
                'degree_Level'=>'Masters','catalog_Version'=>'2026-2027:Northbridge-project-r1','track'=>'general','review_Status'=>null,'source_ID'=>$source,
                'policy_Key'=>$compiled['policyKeyProposal'],'requirements_JSON'=>$requirements],'courses'=>$courses];
        return ['version'=>1,'kind'=>'graduate-publication-preparation-only','executable'=>false,'publicationAuthorized'=>false,
            'planHash'=>$compiled['planHash'],'payloadHash'=>Identity::hash($payload),'draftPayload'=>$payload,
            'approval'=>null,'identityPacket'=>null,'mappingPacket'=>null,'targetApproval'=>null,
            'gates'=>['Exact owner metadata publication and target approval','Reviewed project source artifact/hash and source snapshots',
                'Exact identity and immutable version/mapping approvals','Explicit authorization to preserve all eight existing physical definitions and Math department3',
                'Project descriptions, version/effective-term and unknown-graph metadata-only scope approval'],
            'activationGates'=>['Complete ten prerequisite/corequisite graphs','Person-specific admission/binding','Offerings, dated meetings and appointments',
                'Reviewed project supervision/department/proposal evidence','Graduate grading authority and windows','Registrar completion and final clearance'],
            'recordsChanged'=>0];
    }
}
