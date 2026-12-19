<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/CurriculumDesign.php';

/** Read-only preparation, never a publisher, assignment or academic authority. */
final class CurriculumPlan
{
    public static function load(string $design): array
    {
        if (!in_array($design, ['cs-ms-b','cs-phd'], true)) {
            throw new \DomainException('Select a supported curriculum design.');
        }
        return json_decode(file_get_contents(__DIR__.'/../../database/graduate/computing127-'.$design.'-plan.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public static function compile(array $packet, array $physical, array $publishedKeys=[]): array
    {
        $design=CurriculumDesign::validate($packet, $physical);
        $plan=$packet['implementationPlan']??null;
        if (!is_array($plan) || ($plan['revision']??null)!==1
            || ($plan['publicationAuthorized']??null)!==false
            || ($plan['boundDesignHash']??null)!==Identity::hash(self::design($packet))
            || ($plan['direction']??null)!==($packet['degreeLevel']==='Masters'?'owner-selected-planning-direction':'proposal-only')) {
            throw new \DomainException('Exact non-publishing design and planning scope required.');
        }
        foreach (['programKeyProposal','policyKeyProposal'] as $key) {
            if (!is_string($plan[$key]??null) || !preg_match('/^nb-cs-(ms|phd):[a-z0-9:-]{1,130}$/D', $plan[$key])
                || isset($publishedKeys[$plan[$key]])) {
                throw new \DomainException('A proposed immutable key must be valid and unallocated.');
            }
        }
        $prefix=$packet['degreeLevel']==='Masters'?'nb-cs-ms:':'nb-cs-phd:';
        if (!str_starts_with($plan['programKeyProposal'], $prefix) || !str_starts_with($plan['policyKeyProposal'], $prefix)) {
            throw new \DomainException('Master’s and doctoral version namespaces must remain distinct.');
        }
        if (($plan['firstTermProposal']??null)!==$packet['term']['proposedFirstTerm']
            || !array_key_exists('lastTermProposal',$plan) || $plan['lastTermProposal']!==null
            || !array_key_exists('sourceApproval',$plan) || $plan['sourceApproval']!==null
            || !array_key_exists('identityApproval',$plan) || $plan['identityApproval']!==null) {
            throw new \DomainException('Effective term, source and identity approval remain pending.');
        }
        $rows=[];$ids=[];$keys=[];$review=[];
        foreach ($packet['courses'] as $key=>$course) {
            $p=$plan['courses'][$key]??null;
            if (!is_array($p) || ($p['designCourseHash']??null)!==Identity::hash($course)
                || !is_string($p['physicalIdProposal']??null)
                || !preg_match('/^[A-Z][A-Z0-9-]{1,19}$/D', $p['physicalIdProposal'])
                || !is_string($p['versionKeyProposal']??null)
                || !str_starts_with($p['versionKeyProposal'], $prefix)
                || strlen($p['versionKeyProposal'])>160 || isset($publishedKeys[$p['versionKeyProposal']])
                || isset($ids[strtolower($p['physicalIdProposal'])]) || isset($keys[$p['versionKeyProposal']])) {
                throw new \DomainException('Distinct exact physical and degree-version proposals required.');
            }
            $id=$p['physicalIdProposal'];$existing=$course['physicalCourseId']!==null;
            if ($existing && $id!==$course['physicalCourseId']) {
                throw new \DomainException('Existing physical identities must not be renamed or remapped.');
            }
            if (!$existing) foreach (array_keys($physical) as $old) {
                if (strcasecmp((string)$old, $id)===0) throw new \DomainException('Proposed new physical identity already exists.');
            }
            if (($p['firstTermProposal']??null)!==$plan['firstTermProposal']
                || !array_key_exists('lastTermProposal',$p) || $p['lastTermProposal']!==null
                || !array_key_exists('prerequisites',$p) || $p['prerequisites']!==null
                || !array_key_exists('corequisites',$p) || $p['corequisites']!==null
                || !array_key_exists('graphApproval',$p) || $p['graphApproval']!==null
                || !array_key_exists('supervisorApproval',$p) || $p['supervisorApproval']!==null) {
                throw new \DomainException('Unknown graphs and supervision cannot become approved none.');
            }
            $category=in_array($key,$packet['requirements']['required'],true)?'Required':'Elective';
            $rows[]=['designKey'=>$key,'physicalIdProposal'=>$id,'versionKeyProposal'=>$p['versionKeyProposal'],
                'title'=>$course['title'],'credits'=>$course['credits'],'department'=>$existing?$course['recordedDepartment']:$packet['programIdentity']['hostDepartmentProposal'],
                'existingPhysicalIdentity'=>$existing,'physicalDefinitionHash'=>$course['physicalDefinitionHash'],
                'category'=>$category,'prerequisites'=>null,'corequisites'=>null,
                'firstTermProposal'=>$plan['firstTermProposal'],'lastTermProposal'=>null];
            $ids[strtolower($id)]=true;$keys[$p['versionKeyProposal']]=true;
            $review[]=$id.': exact prerequisite/corequisite and course-version approval required.';
        }
        if (array_diff(array_keys($plan['courses']??[]),array_keys($packet['courses']))) {
            throw new \DomainException('No unreviewed extra course may enter the program.');
        }
        return ['status'=>'review-required','designId'=>$packet['designId'],'degreeLevel'=>$packet['degreeLevel'],
            'planHash'=>Identity::hash($packet),'programKeyProposal'=>$plan['programKeyProposal'],
            'policyKeyProposal'=>$plan['policyKeyProposal'],'courses'=>$rows,'requirements'=>CurriculumDesign::abstractRequirements($packet),
            'milestones'=>$packet['milestones'],'reviewReasons'=>$review,'publicationAuthorized'=>false,
            'registrationAllowed'=>false,'graduationReady'=>false,'recordsChanged'=>0,'design'=>$design];
    }

    public static function design(array $packet): array
    {
        unset($packet['implementationPlan']);
        return $packet;
    }

    /** Exact physical facts only. This is not an approval or equivalency lookup. */
    public static function physicalSnapshot(\PDO $pdo): array
    {
        $rows=[];
        foreach ($pdo->query('SELECT * FROM Course ORDER BY course_ID')->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $rows[$row['course_ID']]=$row;
        }
        return $rows;
    }

    public static function publishedKeys(\PDO $pdo): array
    {
        $keys=[];
        foreach (['NB_GraduateProgramVersion'=>'program_Key','NB_GraduateCourseVersion'=>'course_Key','NB_GraduatePolicyVersion'=>'policy_Key'] as $table=>$column) {
            foreach ($pdo->query("SELECT `$column` FROM `$table`")->fetchAll(\PDO::FETCH_COLUMN) as $key) $keys[$key]=true;
        }
        return $keys;
    }
}
