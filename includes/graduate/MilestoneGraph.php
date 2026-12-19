<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/Evidence.php';
require_once __DIR__.'/Identity.php';

/** Pure source-design evaluation. Never writes or grants operational academic authority. */
final class MilestoneGraph
{
    private static function hash(mixed $v):bool { return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1; }
    private static function id(mixed $v):bool { return is_string($v)&&preg_match('/^[a-z][a-z0-9-]{0,79}$/D',$v)===1; }
    private static function timestamp(mixed $v):?\DateTimeImmutable
    {
        if (!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D',$v)) return null;
        try { $d=new \DateTimeImmutable($v);$e=\DateTimeImmutable::getLastErrors();return $e&&($e['warning_count']||$e['error_count'])?null:$d; }
        catch (\Throwable) { return null; }
    }
    public static function validate(array $graph):void
    {
        if (($graph['version']??null)!==1||($graph['kind']??null)!=='graduate-source-milestone-design'
            ||!is_string($graph['programKey']??null)||trim($graph['programKey'])===''
            ||!is_string($graph['programVersion']??null)||trim($graph['programVersion'])===''
            ||!in_array($graph['degreeLevel']??null,['Masters','PhD'],true)||($graph['academicActivationAllowed']??null)!==false
            ||!is_array($graph['sourcePins']??null)||!is_array($graph['nodes']??null)||!array_is_list($graph['nodes'])
            ||!$graph['nodes']||count($graph['nodes'])>500) throw new \DomainException('Exact non-activating graduate milestone design required.');
        foreach ($graph['sourcePins'] as $id=>$pin) {
            if (!is_string($id)||trim($id)===''||!is_array($pin)||!self::hash($pin['sha256']??null)
                ||!is_array($pin['pageHashes']??null)||!$pin['pageHashes']) throw new \DomainException('Exact source and page hashes required.');
            foreach ($pin['pageHashes'] as $page=>$hash) if (!ctype_digit((string)$page)||(int)$page<1||!self::hash($hash)) throw new \DomainException('Exact positive source pages required.');
        }
        $nodes=[];
        foreach ($graph['nodes'] as $node) {
            if (!is_array($node)||array_diff(array_keys($node),['id','label','dependsOn','sourceId','sourcePages','criteriaStatus','minimumHours','minimumOccurrences','timing','committee','unresolvedCriteria'])
                ||!self::id($node['id']??null)||isset($nodes[$node['id']])
                ||!is_string($node['label']??null)||trim($node['label'])===''
                ||!is_array($node['dependsOn']??null)||!array_is_list($node['dependsOn'])
                ||count(array_unique($node['dependsOn'],SORT_REGULAR))!==count($node['dependsOn'])
                ||!in_array($node['criteriaStatus']??null,['source-verified','unresolved'],true)) throw new \DomainException('Distinct exact milestone nodes and dependencies required.');
            foreach ($node['dependsOn'] as $dependency) if (!self::id($dependency)||$dependency===$node['id']) throw new \DomainException('Invalid milestone dependency.');
            if (!is_array($node['sourcePages']??null)||!array_is_list($node['sourcePages'])
                ||count(array_unique($node['sourcePages'],SORT_REGULAR))!==count($node['sourcePages'])) throw new \DomainException('Distinct exact milestone source pages required.');
            if (($node['sourceId']??null)===null) {
                if ($node['criteriaStatus']!=='unresolved'||$node['sourcePages']) throw new \DomainException('Missing source cannot establish a milestone rule.');
            } else {
                if (!is_string($node['sourceId'])||!isset($graph['sourcePins'][$node['sourceId']])||!$node['sourcePages']) throw new \DomainException('Milestone source pin missing.');
                foreach ($node['sourcePages'] as $page) if (!is_int($page)||$page<1||!isset($graph['sourcePins'][$node['sourceId']]['pageHashes'][$page])) throw new \DomainException('Milestone references an unpinned page.');
            }
            if (array_key_exists('minimumHours',$node)&&$node['minimumHours']!==null
                &&(!is_numeric($node['minimumHours'])||!is_finite((float)$node['minimumHours'])||$node['minimumHours']<0)) throw new \DomainException('Known nonnegative finite hour minimum required.');
            if (array_key_exists('minimumOccurrences',$node)&&$node['minimumOccurrences']!==null
                &&(!is_int($node['minimumOccurrences'])||$node['minimumOccurrences']<1)) throw new \DomainException('Known positive occurrence count required.');
            if (!is_array($node['unresolvedCriteria']??[])||!array_is_list($node['unresolvedCriteria']??[])
                ||count(array_filter($node['unresolvedCriteria']??[],static fn($v)=>is_string($v)&&trim($v)!==''))!==count($node['unresolvedCriteria']??[])) throw new \DomainException('Explicit unresolved criterion list required.');
            if (isset($node['committee'])) self::validateCommittee($node['committee']);
            if (!is_array($node['timing']??[])||!array_is_list($node['timing']??[])) throw new \DomainException('Exact timing list required.');
            foreach ($node['timing']??[] as $timing) if (!is_array($timing)||!in_array($timing['dependency']??null,$node['dependsOn'],true)
                ||!in_array($timing['relation']??null,['not-before','not-after'],true)||!is_string($timing['interval']??null)
                ||!preg_match('/^P[1-9][0-9]{0,3}[YMWD]$/D',$timing['interval'])) throw new \DomainException('Supported source-bound relative timing required.');
            $nodes[$node['id']]=$node;
        }
        foreach ($nodes as $node) foreach ($node['dependsOn'] as $id) if (!isset($nodes[$id])) throw new \DomainException('Milestone dependency does not exist.');
        self::order($nodes);
    }
    private static function order(array $nodes):array
    {
        $states=[];$ordered=[];
        $visit=function(string $id)use(&$visit,&$states,&$ordered,$nodes):void {
            if (($states[$id]??0)===1) throw new \DomainException('Milestone dependency cycle.');
            if (($states[$id]??0)===2) return;
            $states[$id]=1;foreach ($nodes[$id]['dependsOn'] as $d) $visit($d);$states[$id]=2;$ordered[]=$id;
        };
        foreach (array_keys($nodes) as $id) $visit($id);
        return $ordered;
    }
    private static function validateCommittee(mixed $c):void
    {
        $fields=['unitKey','minimumMembers','maximumMembers','minimumHomeUnitMembers','minimumOutsideUnitMembers','minimumExternalInstitutionMembers','minimumOtherUnitOrExternalMembers','includeAdvisor','excludeAdvisor','requireChair','approvalThreshold'];
        if (!is_array($c)||array_diff(array_keys($c),$fields)||!is_string($c['unitKey']??null)||trim($c['unitKey'])===''||!is_int($c['minimumMembers']??null)||$c['minimumMembers']<1) throw new \DomainException('Exact source-bound committee criteria required.');
        foreach (['maximumMembers','minimumHomeUnitMembers','minimumOutsideUnitMembers','minimumExternalInstitutionMembers','minimumOtherUnitOrExternalMembers'] as $f) if (array_key_exists($f,$c)&&(!is_int($c[$f])||$c[$f]<0)) throw new \DomainException('Known committee count required.');
        if (isset($c['maximumMembers'])&&$c['maximumMembers']<$c['minimumMembers']) throw new \DomainException('Contradictory committee size.');
        foreach (['includeAdvisor','excludeAdvisor','requireChair'] as $f) if (array_key_exists($f,$c)&&!is_bool($c[$f])) throw new \DomainException('Exact committee advisor/chair criteria required.');
        if (($c['includeAdvisor']??false)&&($c['excludeAdvisor']??false)) throw new \DomainException('Advisor cannot be included and excluded.');
        if (isset($c['approvalThreshold'])&&$c['approvalThreshold']!=='majority') throw new \DomainException('Unsupported committee vote threshold.');
    }
    /** Membership and eligibility are reviewed packet facts, not inferred personnel authority. */
    private static function committee(array $criteria,mixed $e,array $context):bool
    {
        if (!is_array($e)||($e['unitKey']??null)!==$criteria['unitKey']||!is_array($e['members']??null)||!array_is_list($e['members'])) return false;
        $advisor=$context['advisorId']??null;
        if (($criteria['includeAdvisor']??false)||($criteria['excludeAdvisor']??false)) {
            if (!is_int($advisor)||$advisor<1||($e['advisorId']??null)!==$advisor) return false;
        }
        $seen=[];$home=0;$outside=0;$external=0;$other=0;$advisors=0;$chairs=0;$votes=0;
        foreach ($e['members'] as $m) {
            if (!is_array($m)||!is_int($m['personId']??null)||$m['personId']<1||$m['personId']===$context['studentId']||isset($seen[$m['personId']])
                ||($m['eligibilityApproved']??null)!==true||!self::hash($m['appointmentEvidenceHash']??null)) return false;
            foreach (['homeUnit','externalInstitution','advisor','chair'] as $f) if (!is_bool($m[$f]??null)) return false;
            if ($m['homeUnit']&&$m['externalInstitution']) return false;
            if (array_key_exists('otherUnit',$m)&&!is_bool($m['otherUnit'])) return false;
            if (isset($criteria['minimumOtherUnitOrExternalMembers'])&&!is_bool($m['otherUnit']??null)) return false;
            if ($advisor!==null&&$m['advisor']!==($m['personId']===$advisor)) return false;
            $seen[$m['personId']]=true;$home+=(int)$m['homeUnit'];$outside+=(int)!$m['homeUnit'];$external+=(int)$m['externalInstitution'];$other+=(int)(($m['otherUnit']??false)||$m['externalInstitution']);$advisors+=(int)$m['advisor'];$chairs+=(int)$m['chair'];
            if (isset($criteria['approvalThreshold'])) {
                if (!in_array($m['vote']??null,['approve','reject','abstain'],true)) return false;
                $votes+=(int)($m['vote']==='approve');
            }
        }
        $count=count($seen);
        return $count>=$criteria['minimumMembers']&&(!isset($criteria['maximumMembers'])||$count<=$criteria['maximumMembers'])
            &&$other>=($criteria['minimumOtherUnitOrExternalMembers']??0)&&$home>=($criteria['minimumHomeUnitMembers']??0)&&$outside>=($criteria['minimumOutsideUnitMembers']??0)&&$external>=($criteria['minimumExternalInstitutionMembers']??0)
            &&(!($criteria['includeAdvisor']??false)||$advisors===1)&&(!($criteria['excludeAdvisor']??false)||$advisors===0)
            &&(!($criteria['requireChair']??false)||$chairs===1)&&(!isset($criteria['approvalThreshold'])||$votes>$count/2);
    }
    /** Reviewed hashes are an external operator input, not an approval form field. */
    public static function evaluate(array $graph,array $context,array $receipts,?\DateTimeImmutable $asOf=null):array
    {
        self::validate($graph);$now=$asOf??new \DateTimeImmutable('now');$hash=Identity::hash($graph);
        foreach (['studentId','assignmentId'] as $f) if (!is_int($context[$f]??null)||$context[$f]<1) throw new \DomainException('Exact Student and assignment required.');
        if (($context['programKey']??null)!==$graph['programKey']||($context['programVersion']??null)!==$graph['programVersion']
            ||!self::hash($context['programVersionHash']??null)||($context['graphHash']??null)!==$hash
            ||!is_array($context['reviewedReceiptHashes']??null)||!array_is_list($context['reviewedReceiptHashes'])) throw new \DomainException('Exact version-bound reviewed receipt context required.');
        foreach ($context['reviewedReceiptHashes'] as $reviewedHash) if (!self::hash($reviewedHash)) throw new \DomainException('Exact operator-reviewed receipt hashes required.');
        $nodes=array_column($graph['nodes'],null,'id');$valid=[];$rejected=0;$seen=[];
        foreach ($receipts as $row) {
            if (!is_array($row)) { $rejected++;continue; }
            try { $rh=Identity::hash($row); } catch (\Throwable) { $rejected++;continue; }
            $e=$row['evidence']??null;
            if (!in_array($rh,$context['reviewedReceiptHashes'],true)||isset($seen[$rh])||!is_array($e)) { $rejected++;continue; }
            $seen[$rh]=true;
            if (!is_string($e['nodeId']??null)) { $rejected++;continue; }
            $node=$nodes[$e['nodeId']]??null;
            if (!$node||$node['criteriaStatus']!=='source-verified') { $rejected++;continue; }
            $pin=$graph['sourcePins'][$node['sourceId']];$pages=[];foreach ($node['sourcePages'] as $page) $pages[$page]=$pin['pageHashes'][$page];
            $completed=self::timestamp($e['completedAt']??null);$approved=self::timestamp($e['approvedAt']??null);
            if (!Evidence::approved($row,$e,$graph['programKey'],$now)||($e['revoked']??null)!==false
                ||($e['studentId']??null)!==$context['studentId']||($e['assignmentId']??null)!==$context['assignmentId']
                ||($e['programVersion']??null)!==$graph['programVersion']||($e['programVersionHash']??null)!==$context['programVersionHash']
                ||($e['graphHash']??null)!==$hash||($e['sourceId']??null)!==$node['sourceId']||($e['sourceHash']??null)!==$pin['sha256']
                ||Identity::hash($e['sourcePageHashes']??null)!==Identity::hash($pages)
                ||!$completed||!$approved||$completed>$approved||$approved>$now
                ||!self::hash($e['artifactHash']??null)||!is_string($e['artifactId']??null)||trim($e['artifactId'])===''
                ||!is_string($e['occurrenceId']??null)||trim($e['occurrenceId'])==='') { $rejected++;continue; }
            if (array_key_exists('minimumHours',$node)&&(!is_numeric($e['hours']??null)||!is_finite((float)$e['hours'])||$e['hours']<0)) { $rejected++;continue; }
            if (isset($node['committee'])&&!self::committee($node['committee'],$e['committee']??null,$context)) { $rejected++;continue; }
            $valid[$node['id']][]=['evidence'=>$e,'completed'=>$completed];
        }
        $checks=[];$completion=[];
        foreach (self::order($nodes) as $id) {
            $node=$nodes[$id];$reason=null;$usable=[];$artifacts=[];$occurrences=[];$hours=0.0;
            if (!empty($node['unresolvedCriteria'])||$node['criteriaStatus']!=='source-verified'||(array_key_exists('minimumHours',$node)&&$node['minimumHours']===null)
                ||(array_key_exists('minimumOccurrences',$node)&&$node['minimumOccurrences']===null)) $reason='Source-defined criteria require review.';
            foreach ($node['dependsOn'] as $dependency) if (($checks[$dependency]['status']??null)!=='completed') $reason='Required predecessor evidence is not complete.';
            foreach ($valid[$id]??[] as $r) {
                $ordered=true;
                foreach ($node['dependsOn'] as $dependency) if (!isset($completion[$dependency])||$r['completed']<$completion[$dependency]) $ordered=false;
                foreach ($node['timing']??[] as $t) if (isset($completion[$t['dependency']])) {
                    $limit=$completion[$t['dependency']]->add(new \DateInterval($t['interval']));
                    if (($t['relation']==='not-before'&&$r['completed']<$limit)||($t['relation']==='not-after'&&$r['completed']>$limit)) $ordered=false;
                }
                $e=$r['evidence'];
                if (!$ordered||isset($artifacts[$e['artifactHash']])||isset($occurrences[$e['occurrenceId']])) { $rejected++;continue; }
                if (array_key_exists('minimumHours',$node)&&!is_finite($hours+(float)$e['hours'])) { $rejected++;continue; }
                $artifacts[$e['artifactHash']]=true;$occurrences[$e['occurrenceId']]=true;$usable[]=$r;
                if (array_key_exists('minimumHours',$node)) $hours+=(float)$e['hours'];
            }
            $count=$node['minimumOccurrences']??1;
            $enough=count($usable)>=$count&&(!isset($node['minimumHours'])||$hours>=(float)$node['minimumHours']);
            $status=$reason?'review-required':($enough?'completed':($usable?'incomplete':'review-required'));
            if (!$reason&&!$usable) $reason='Reviewed completion evidence is missing or outside the exact scope.';
            if (!$reason&&!$enough) $reason='Reviewed evidence does not meet the source-defined count or hours.';
            $checks[$id]=['status'=>$status,'reason'=>$reason,'approvedOccurrences'=>count($usable),'approvedHours'=>isset($node['minimumHours'])?$hours:null];
            if ($status==='completed') { $dates=array_column($usable,'completed');usort($dates,static fn($a,$b)=>$a<=>$b);$completion[$id]=end($dates); }
        }
        $complete=!array_diff(array_column($checks,'status'),['completed']);
        return ['status'=>$complete?'evidence-complete':(in_array('review-required',array_column($checks,'status'),true)?'review-required':'incomplete'),
            'milestoneEvidenceComplete'=>$complete,'checks'=>$checks,'rejectedReceipts'=>$rejected,'graphHash'=>$hash,
            'academicAuthority'=>false,'academicActivationAllowed'=>false,'graduationReady'=>false,'formalClearance'=>'review-required',
            'permissions'=>['admission'=>false,'registration'=>false,'grading'=>false,'assignment'=>false,'graduation'=>false],'mutations'=>[]];
    }
}
