<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/Identity.php';
require_once __DIR__.'/../department-management.php';

/** Non-executable, read-only department proposal. Never creates academic authority or records. */
final class DepartmentPlan
{
    public const NAME = 'Accounting, Taxation & Business Law';
    public const CODE = 'OW-FA-MS';

    public function __construct(private \PDO $pdo) {}

    public function inspect(): array
    {
        $rows = $this->pdo->query('SELECT * FROM Department ORDER BY dept_ID')->fetchAll(\PDO::FETCH_ASSOC);
        $matches = [];
        $aliases = ['accounting taxation and business law', 'accounting taxation business law', 'accounting tax and business law', 'atbl'];
        foreach ($rows as $row) {
            if (in_array(\department_name_key($row['dept_Name']), $aliases, true)) {
                $matches[] = ['dept_ID'=>(int)$row['dept_ID'], 'dept_Name'=>$row['dept_Name']];
            }
        }
        $next = $rows ? max(array_map(fn($r)=>(int)$r['dept_ID'], $rows)) + 1 : 1;
        if ($next < 1 || $next > 2147483647) throw new \DomainException('No valid generated department ID is available.');
        return ['departmentCount'=>count($rows), 'matches'=>$matches,
            'proposedId'=>$matches ? null : $next, 'snapshotHash'=>Identity::hash($rows),
            'idReserved'=>false, 'createAuthorized'=>false];
    }

    public function propose(array $prior, array $approval): array
    {
        if (($approval['status']??null)!=='owner-approved-design-only'
            || ($approval['department']['name']??null)!==self::NAME
            || ($approval['department']['supersedesDepartmentId']??null)!==2
            || ($approval['remainingDecisionsRetained']??null)!==true
            || ($approval['academicActivationAuthorized']??null)!==false) {
            throw new \DomainException('The exact revised owner department decision requires review.');
        }
        $state = $this->inspect();
        if ($state['matches']) throw new \DomainException('An equivalent department needs review; do not allocate a duplicate identity.');
        $p = $prior;
        $p['version'] = 2;
        $p['status'] = 'approved-design-creation-blocked';
        $p['activationAllowed'] = false;
        $p['approvalRecordHash'] = Identity::hash($approval);
        $p['previousProposalHash'] = Identity::hash($prior);
        $p['department'] = [
            'officialName'=>self::NAME, 'proposedName'=>self::NAME,
            'proposedId'=>$state['proposedId'], 'approval'=>'owner-approved-design-metadata-required',
            'snapshotHash'=>$state['snapshotHash'], 'idReserved'=>false,
            'requiredAttributes'=>array_fill_keys(['office_ID','Email','Phone_No','chair_ID','dept_Manager'], null),
            'academicLevel'=>'Shared academic department; no separate schema column',
            'parentOrganization'=>'School of Business (organizational description only; no schema relationship)',
            'createsFacultyAppointment'=>false, 'relocatesOffice'=>false,
        ];
        $p['identity'] = ['code'=>self::CODE, 'degree'=>'Masters', 'track'=>'standard',
            'department'=>$state['proposedId'], 'name'=>'Forensic Accounting, M.S.'];
        $p['identity']['proposedKey'] = Identity::key($p['identity']);
        foreach ($p['courses'] as &$course) $course['proposedDepartmentId'] = $state['proposedId'];
        unset($course);
        $p['approvedDesign'] = ['degreeTitle'=>'Forensic Accounting, M.S.', 'award'=>'MS',
            'awardName'=>'Master of Science', 'degreeLevel'=>'Masters', 'credits'=>30,
            'requiredCourses'=>9, 'electiveCount'=>1, 'electiveOptions'=>4,
            'physicalCourses'=>13, 'firstEffectiveTerm'=>4054, 'capstone'=>'BU7591',
            'authority'=>'Northbridge project owner', 'editionCertified'=>false];
        $p['program']['effectiveTerm'] = 4054;
        $p['program']['publicationStatus'] = 'blocked-mandatory-department-metadata';
        $p['pendingApprovals'] = [
            'Exact existing office_ID, Faculty chair_ID, manager name, unique email and phone',
            'Revalidate generated department ID and snapshot at actual creation; no reservation',
            'Complete applicable prerequisite/corequisite graphs and programme-specific exceptions',
            'Specific BU7591 supervisor/milestone evidence and separate final clearance authority',
            'Person-specific admission/foundations/GMAT evidence and initial version binding',
            'Reviewed real offerings/meetings/resources and registrar term-completion evidence',
        ];
        return $p;
    }

    public function validate(array $p, array $prior, array $approval): array
    {
        $expected = $this->propose($prior, $approval);
        if (Identity::hash($p) !== Identity::hash($expected)) {
            throw new \DomainException('The department proposal, course mappings or source snapshot is stale or differs.');
        }
        if ($p['identity']['proposedKey'] === Identity::key(['code'=>self::CODE,'degree'=>'Masters','track'=>'standard','department'=>2])) {
            throw new \DomainException('The superseded Business identity must not be reused.');
        }
        return ['status'=>'review-required', 'structureValidated'=>true, 'creationAllowed'=>false,
            'activationAllowed'=>false, 'departmentId'=>$p['department']['proposedId'],
            'identityKey'=>$p['identity']['proposedKey'], 'missingAttributes'=>array_keys($p['department']['requiredAttributes']),
            'degreeCredits'=>30, 'courseCount'=>13, 'firstEffectiveTerm'=>4054];
    }
}
