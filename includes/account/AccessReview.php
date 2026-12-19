<?php
declare(strict_types=1);
namespace Northbridge\Account;
/** Review-only advice; no account writer, password value or operational authority. */
final class AccessReview
{
    public static function plan(array $facts): array
    {
        foreach (['roleConsistent','locked','credentialFormat','lengthSafe','lockReasonReviewed'] as $k)
            if (!array_key_exists($k,$facts)) throw new \InvalidArgumentException('Exact account review facts required.');
        $out=['executable'=>false,'automaticUnlock'=>false,'originalCredentialChange'=>false,'academicActivation'=>false,'needsOwnerApproval'=>true,'route'=>'review-required'];
        if ($facts['roleConsistent'] !== true) return $out+['reason'=>'Identity and Login role must agree.'];
        if ($facts['locked'] === true) return array_replace($out,['route'=>'lock-authority-review','reason'=>'Password ownership does not establish access authority. Preserve the lock until its intended status is reviewed.']);
        if ($facts['credentialFormat'] === 'legacy-compatible-nonhash' && $facts['lengthSafe'] === true)
            return array_replace($out,['route'=>'proposed-preserving-hash-migration','reason'=>'After separate approval, hash the exact existing bytes, use row locking and compare-and-set, preserve role/lock/counters and invalidate stale sessions/reset grants.']);
        if (str_starts_with((string)$facts['credentialFormat'],'hash:')) return array_replace($out,['route'=>'existing-hash-authentication','reason'=>'Use existing authentication; reset only after reviewed identity and delivery verification.']);
        return $out+['reason'=>'Unsupported/missing/oversized credential requires reviewed password recovery, not guessed conversion.'];
    }
}
