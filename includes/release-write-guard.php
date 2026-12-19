<?php
declare(strict_types=1);
/** Read-only recovery guard. It never restores a database or deletes a ledger. */
final class ReleaseWriteGuard
{
    /** Exact release inventory, rather than a table-count floor which can hide inaccessible ledgers. */
    public static function requiredInventory():array
    {
        $p=json_decode(file_get_contents(__DIR__.'/../config/release-schema.json'),true,512,JSON_THROW_ON_ERROR);
        if(($p['version']??null)!==1||!is_string($p['schemaReference']??null))throw new RuntimeException('Reviewed release schema inventory is required.');
        foreach(['tables','triggers']as$kind){$names=$p[$kind]??null;if(!is_array($names)||!array_is_list($names)||!$names||count(array_unique($names))!==count($names))throw new RuntimeException('Release schema inventory is invalid.');foreach($names as$n)if(!is_string($n)||!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D',$n))throw new RuntimeException('Release schema identity is invalid.');}
        return $p;
    }
    /** Public pure boundary for verification without opening a database or exposing row data. */
    public static function assertInventory(array $tables,array $triggers,int $identifierCasing):void
    {
        if(!in_array($identifierCasing,[0,1,2],true))throw new RuntimeException('Reviewed database identifier casing is required.');
        $required=self::requiredInventory();
        foreach(['tables'=>$tables,'triggers'=>$triggers]as$kind=>$actual){
            if(!array_is_list($actual))throw new RuntimeException('Exact current schema visibility is required.');
            foreach($actual as$n)if(!is_string($n))throw new RuntimeException('Exact current schema identities are required.');
            $expected=$required[$kind];if($identifierCasing!==0){$actual=array_map('strtolower',$actual);$expected=array_map('strtolower',$expected);}
            if(count(array_unique($actual))!==count($actual))throw new RuntimeException('Ambiguous current schema visibility.');
            sort($actual,SORT_STRING);sort($expected,SORT_STRING);
            if($actual!==$expected)throw new RuntimeException('The exact current schema and audit inventory is missing, inaccessible or changed; use the authorized full-read backup role.');
        }
    }
    public static function capture(PDO $pdo):array
    {
        if($pdo->inTransaction())throw new LogicException('Independent read-only recovery snapshot required.');
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
        try{
            $target=$pdo->query('SELECT DATABASE()')->fetchColumn();if(!is_string($target)||$target==='')throw new RuntimeException('Exact database target required.');
            $serverUuid=$pdo->query('SELECT @@server_uuid')->fetchColumn();if(!is_string($serverUuid)||!preg_match('/^[a-f0-9-]{36}$/Di',$serverUuid))throw new RuntimeException('Exact database server identity required.');
            $q=$pdo->prepare("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME");$q->execute([$target]);$names=$q->fetchAll(PDO::FETCH_COLUMN);$tables=[];
            $identifierCasing=(int)$pdo->query('SELECT @@lower_case_table_names')->fetchColumn();
            $visibleTriggers=$pdo->query('SHOW TRIGGERS',PDO::FETCH_ASSOC)->fetchAll();
            self::assertInventory($names,array_column($visibleTriggers,'Trigger'),$identifierCasing);
            foreach($names as$name){$definition=$pdo->query('SHOW CREATE TABLE `'.str_replace('`','``',$name).'`')->fetch(PDO::FETCH_NUM)[1];$keys=$pdo->query('SHOW KEYS FROM `'.str_replace('`','``',$name)."` WHERE Key_name='PRIMARY'")->fetchAll(PDO::FETCH_ASSOC);usort($keys,static fn($a,$b)=>(int)$a['Seq_in_index']<=>(int)$b['Seq_in_index']);$columns=array_column($keys,'Column_name');if(!$columns)throw new RuntimeException('A table lacks an exact preservation key.');$hash=hash_init('sha256');$count=0;$order=implode(',',array_map(static fn($k)=>'`'.str_replace('`','``',$k).'`',$columns));foreach($pdo->query('SELECT * FROM `'.str_replace('`','``',$name).'` ORDER BY '.$order,PDO::FETCH_ASSOC)as$row){hash_update($hash,json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION)."\n");$count++;}$tables[$name]=['schemaHash'=>hash('sha256',$definition),'rows'=>$count,'rowsHash'=>hash_final($hash)];}
            $triggers=[];foreach($pdo->query('SHOW TRIGGERS',PDO::FETCH_ASSOC)as$t){$r=$pdo->query('SHOW CREATE TRIGGER `'.str_replace('`','``',$t['Trigger']).'`')->fetch(PDO::FETCH_ASSOC);$triggers[$t['Trigger']]=hash('sha256',$r['SQL Original Statement']);}ksort($triggers);
            $q->execute([$target]);$closingNames=$q->fetchAll(PDO::FETCH_COLUMN);self::assertInventory($closingNames,array_keys($triggers),$identifierCasing);if($closingNames!==$names)throw new RuntimeException('Schema changed while capturing the recovery baseline.');
            return['version'=>2,'kind'=>'northbridge-before-write-recovery-baseline','database'=>$target,'serverUuid'=>$serverUuid,'tables'=>$tables,'triggers'=>$triggers];
        }finally{if($pdo->inTransaction())$pdo->rollBack();}
    }
    public static function compare(array $before,array $after):array
    {
        if(($before['version']??null)!==2||($after['version']??null)!==2||($before['kind']??null)!=='northbridge-before-write-recovery-baseline'||!isset($before['database'],$before['serverUuid'],$before['tables'],$before['triggers'])||$before['database']!==($after['database']??null)||$before['serverUuid']!==($after['serverUuid']??null))throw new RuntimeException('Exact independently reviewed recovery baseline/database/server required. Regenerate legacy version1 baselines under quiescence.');
        $changed=[];foreach(array_unique(array_merge(array_keys($before['tables']),array_keys($after['tables'])))as$table)if(($before['tables'][$table]??null)!==($after['tables'][$table]??null))$changed[]=$table;
        $same=!$changed&&$before['triggers']===$after['triggers'];return['status'=>$same?'BEFORE_WRITE_IDENTICAL':'REFUSE_STALE_RESTORE','changedTables'=>$changed,'triggerStateIdentical'=>$before['triggers']===$after['triggers'],'restorationExecuted'=>false,'guidance'=>$same?'Restoration still requires exact owner authorization, write quiescence and the reviewed backup.':'Preserve the current database and all evidence. Use compatible forward recovery; never restore an older backup over new activity.'];
    }
}
