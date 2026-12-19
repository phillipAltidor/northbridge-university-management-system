<?php
declare(strict_types=1);
function section_cancellation_installed(PDO $pdo):bool
{
    static $cache; $cache??=new WeakMap();if(isset($cache[$pdo]))return$cache[$pdo];
    return$cache[$pdo]=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='NB_SectionCancellation'")->fetchColumn()===1;
}
function section_cancelled(PDO $pdo,int $crn):bool
{
    if(!section_cancellation_installed($pdo))return false;$q=$pdo->prepare('SELECT 1 FROM NB_SectionCancellation WHERE CRN=?'.($pdo->inTransaction()?' FOR SHARE':''));$q->execute([$crn]);return(bool)$q->fetchColumn();
}
function section_status_labels(PDO $pdo,array $rows):array
{
    if(!$rows||!section_cancellation_installed($pdo))return$rows;$ids=array_values(array_unique(array_filter(array_map(static fn($r)=>(int)($r['CRN']??0),$rows))));if(!$ids)return$rows;
    $q=$pdo->prepare('SELECT CRN,payload_JSON FROM NB_SectionCancellation WHERE CRN IN('.implode(',',array_fill(0,count($ids),'?')).')');$q->execute($ids);$cancelled=[];foreach($q->fetchAll(PDO::FETCH_ASSOC)as$receipt){$e=json_decode($receipt['payload_JSON'],true);$cancelled[$receipt['CRN']]=($e['kind']??'')==='reviewed-empty-legacy-section-retirement'?'Retired':'Cancelled';}
    foreach($rows as&$r){$r['section_cancelled']=isset($cancelled[$r['CRN']]);if($r['section_cancelled']){$r['section_Status']=$cancelled[$r['CRN']];$r['available_Seats']=0;if(isset($r['course_Name']))$r['course_Name'].=' ['.$r['section_Status'].']';}}unset($r);return$rows;
}

/** SQL fragment is composed only with fixed application aliases, never request text. */
function section_active_sql(PDO $pdo,string $alias=''):string
{
    if(!preg_match('/^(?:[A-Za-z][A-Za-z0-9_]*\.)?$/D',$alias))throw new InvalidArgumentException('Invalid internal section alias.');
    return section_cancellation_installed($pdo)?' AND NOT EXISTS(SELECT 1 FROM NB_SectionCancellation cancelled WHERE cancelled.CRN='.($alias===''?'Course_Section.':$alias).'CRN)':'';
}
