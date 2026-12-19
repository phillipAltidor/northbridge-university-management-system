<?php
declare(strict_types=1);
namespace Northbridge\Graduate;

/** Read-only readiness: existing records and synthetic policies never authorize new identities. */
final class Provisioning
{
    public function __construct(private \PDO $pdo) {}

    public function review(string $degree, ?string $programKey = null): array
    {
        if (!in_array($degree, ['Masters', 'PhD'], true)) {
            throw new \DomainException('Select Master\'s or PhD for graduate provisioning.');
        }
        if ($programKey !== null && ($programKey === '' || strlen($programKey) > 160
            || !preg_match('/^[A-Za-z0-9:_.-]+$/D', $programKey))) {
            throw new \DomainException('Select an exact graduate program version.');
        }
        $q = $this->pdo->prepare('SELECT p.program_Key,p.program_Name,p.award,p.degree_Level,
            p.catalog_Version,p.review_Status,p.policy_Key,s.authority,s.review_Status source_Status
            FROM NB_GraduateProgramVersion p JOIN NB_GraduateSource s USING(source_ID)
            WHERE p.degree_Level=? ORDER BY p.program_Name,p.catalog_Version,p.program_Key');
        $q->execute([$degree]);
        $programs = $q->fetchAll();
        $selected = null;
        foreach ($programs as $program) {
            if ($program['program_Key'] === $programKey) $selected = $program;
        }
        $blockers = [];
        if ($programKey !== null && $selected === null) {
            $blockers['program-selection'] = 'The selected version does not belong to this degree level or does not exist.';
        }
        $verified = array_filter($programs, static fn($p) => $p['review_Status'] === 'verified'
            && $p['source_Status'] === 'verified' && in_array($p['authority'], ['official', 'northbridge'], true));
        if (!$verified || ($selected !== null && !in_array($selected, $verified, true))) {
            $blockers['program-source'] = $degree === 'PhD'
                ? 'No approved Northbridge doctoral program version is available. Existing PhD accounts do not establish a curriculum.'
                : 'An edition-verified Master\'s curriculum is required. The Forensic Accounting pilot is provisional and cannot authorize account creation.';
        }
        if ($programKey === null) {
            $blockers['program-binding'] = 'An exact approved program version and initial catalog assignment must be reviewed before creation.';
        }
        $policyReady = false;
        if ($selected !== null && $selected['policy_Key'] !== null) {
            $q = $this->pdo->prepare('SELECT p.degree_Level,p.review_Status,s.authority,s.review_Status source_Status
                FROM NB_GraduatePolicyVersion p JOIN NB_GraduateSource s USING(source_ID) WHERE p.policy_Key=?');
            $q->execute([$selected['policy_Key']]);
            $policy = $q->fetch();
            $policyReady = $policy && $policy['degree_Level'] === $degree && $policy['review_Status'] === 'verified'
                && $policy['source_Status'] === 'verified' && in_array($policy['authority'], ['official', 'northbridge'], true);
        }
        if (!$policyReady) {
            $blockers['academic-policy'] = 'Verified graduate GPA, credit, progression and registration policies are not available for the selected version. Isolated synthetic tests are not academic approval.';
        }
        // Verify the exact published identity mapping independently; person-specific admission authority is still required.
        try{if($selected===null)throw new \DomainException('Exact version required');require_once __DIR__.'/Identity.php';(new Identity($this->pdo))->mapping($selected['program_Key']);$identityReady=true;}catch(\DomainException){$identityReady=false;$blockers['legacy-identity']='An approved graduate-specific identity/version mapping and department are required; an undergraduate major cannot substitute.';}
        $blockers['initial-profile'] = 'A complete operator-approved first-year admission packet must bind the graduate profile, version and academic policy evidence. No login-only or incomplete account will be created.';
        return ['degree' => $degree, 'supported' => false, 'status' => 'review-required',
            'programs' => $programs, 'selected' => $selected, 'blockers' => $blockers,
            'verifiedProgramCount' => count($verified), 'identityVerified'=>$identityReady,'policyVerified' => (bool)$policyReady];
    }
}
