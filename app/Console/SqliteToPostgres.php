<?php
namespace App\Console;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

final class SqliteToPostgres{
 private const SKIP=['migrations','sessions','jobs','failed_jobs','password_reset_tokens','cache','cache_locks','job_batches','news_vectors','publisher_hostname_claims','publisher_domain_operations'];
 private function identifier(string $name):string{
  if(!preg_match('/^[a-z_][a-z0-9_]*$/D',$name))throw new RuntimeException('Unexpected table or column name.');
  return '"'.$name.'"';
 }
 public function run(string $source,bool $execute,callable $report):void{
  $path=realpath($source);if(!$path||!is_file($path)||!is_readable($path))throw new RuntimeException('Provide a readable SQLite backup.');
  $target=DB::connection();
  if($target->getDriverName()!=='pgsql')throw new RuntimeException('The target connection must be PostgreSQL.');
  if(!$target->getPdo()->query("SELECT current_schema()")->fetchColumn()||$target->getPdo()->query("SELECT current_schema()")->fetchColumn()!=='public')throw new RuntimeException('Use a dedicated PostgreSQL database with the public schema.');
  $sqlite=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
  $sqlite->exec('PRAGMA query_only=ON');$sqlite->beginTransaction();
  try{
   if($sqlite->query('PRAGMA quick_check')->fetchColumn()!=='ok')throw new RuntimeException('SQLite backup integrity check failed.');
   $sourceTables=$sqlite->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
   if(!in_array('migrations',$sourceTables,true))throw new RuntimeException('Source is not a migrated platform database.');
   $sourceMigrations=$sqlite->query('SELECT migration FROM migrations ORDER BY migration')->fetchAll(PDO::FETCH_COLUMN);
   $targetMigrations=$target->table('migrations')->orderBy('migration')->pluck('migration')->all();
   if($sourceMigrations!==$targetMigrations)throw new RuntimeException('Source and target migration sets differ. Upgrade the source first and migrate an empty PostgreSQL database without seeding.');
   if(in_array('jobs',$sourceTables,true)&&(int)$sqlite->query('SELECT count(*) FROM jobs')->fetchColumn()>0)throw new RuntimeException('Source contains pending jobs. Drain the queue before taking a fresh backup.');
   if(in_array('ai_usages',$sourceTables,true)&&(int)$sqlite->query("SELECT count(*) FROM ai_usages WHERE status IN ('queued','started')")->fetchColumn()>0)throw new RuntimeException('Source has pending AI requests. Finish or recover them before transferring.');
   if(in_array('publisher_domain_operations',$sourceTables,true)&&(int)$sqlite->query("SELECT count(*) FROM publisher_domain_operations WHERE state IN ('waiting_dns','queued','running','review')")->fetchColumn()>0)throw new RuntimeException('Resolve local publisher domain operations before transferring.');
   $tables=array_values(array_diff($sourceTables,self::SKIP));
   $targetTables=array_map(fn($r)=>$r->table_name,$target->select("SELECT table_name FROM information_schema.tables WHERE table_schema='public' AND table_type='BASE TABLE'"));
   $extra=array_diff($tables,$targetTables);$missing=array_diff($targetTables,$tables,self::SKIP);
   if($extra||$missing)throw new RuntimeException('Source and target table sets differ: '.implode(', ',array_merge($extra,$missing)));
   // Shared hostname claims are derived by destination database triggers, not copied.
   if(in_array('publisher_hostname_claims',$targetTables,true)&&$target->table('publisher_hostname_claims')->exists())throw new RuntimeException('Target hostname claims are not empty.');
   if(in_array('publisher_domain_operations',$targetTables,true)&&$target->table('publisher_domain_operations')->exists())throw new RuntimeException('Target has existing publisher domain operations.');
   $columns=[];$types=[];$counts=[];
   foreach($tables as $table){
    $columns[$table]=array_column($sqlite->query('PRAGMA table_info('.$this->identifier($table).')')->fetchAll(),'name');
    foreach($target->select("SELECT column_name,data_type FROM information_schema.columns WHERE table_schema='public' AND table_name=? ORDER BY ordinal_position",[$table]) as $column)$types[$table][$column->column_name]=$column->data_type;
    if(array_diff($columns[$table],array_keys($types[$table]))||array_diff(array_keys($types[$table]),$columns[$table]))throw new RuntimeException('Column mismatch in '.$table);
    if($target->table($table)->exists())throw new RuntimeException('Target table '.$table.' is not empty. No existing data will be overwritten.');
    $counts[$table]=(int)$sqlite->query('SELECT count(*) FROM '.$this->identifier($table))->fetchColumn();
   }
   $dependencies=array_fill_keys($tables,[]);$restoreResellerLinks=false;
   foreach($target->select("SELECT child.relname AS child,parent.relname AS parent,ca.attname AS child_column,pa.attname AS parent_column,CASE WHEN ca.attnotnull=false THEN 1 ELSE 0 END AS nullable FROM pg_constraint c JOIN pg_class child ON child.oid=c.conrelid JOIN pg_class parent ON parent.oid=c.confrelid JOIN pg_namespace n ON n.oid=child.relnamespace JOIN pg_namespace pn ON pn.oid=parent.relnamespace LEFT JOIN pg_attribute ca ON cardinality(c.conkey)=1 AND ca.attrelid=child.oid AND ca.attnum=c.conkey[1] LEFT JOIN pg_attribute pa ON cardinality(c.confkey)=1 AND pa.attrelid=parent.oid AND pa.attnum=c.confkey[1] WHERE c.contype='f' AND n.nspname='public' AND pn.nspname='public'") as $edge){
    // The only reviewed cycle: a reseller has a customer owner, and other customers
    // may have a nullable reseller assignment. Import customers first without the
    // assignment, then restore assignments after the reseller rows exist.
    if($edge->child==='customer_accounts'&&$edge->parent==='commercial_resellers'&&$edge->child_column==='commercial_reseller_id'&&$edge->parent_column==='id'&&(int)$edge->nullable===1&&isset($dependencies[$edge->child],$dependencies[$edge->parent])){
     $restoreResellerLinks=true;continue;
    }
    if($edge->child!==$edge->parent&&isset($dependencies[$edge->child])&&isset($dependencies[$edge->parent]))$dependencies[$edge->child][]=$edge->parent;
   }
   $resellerLinks=0;
   if($restoreResellerLinks){
    if((int)$sqlite->query('SELECT count(*) FROM customer_accounts a LEFT JOIN commercial_resellers r ON r.id=a.commercial_reseller_id WHERE a.commercial_reseller_id IS NOT NULL AND r.id IS NULL')->fetchColumn()>0)throw new RuntimeException('Source contains orphaned customer reseller assignments.');
    $resellerLinks=(int)$sqlite->query('SELECT count(*) FROM customer_accounts WHERE commercial_reseller_id IS NOT NULL')->fetchColumn();
   }
   $ordered=[];while($dependencies){$ready=array_keys(array_filter($dependencies,fn($parents)=>!array_diff($parents,$ordered)));if(!$ready)throw new RuntimeException('Circular foreign keys require a reviewed manual transfer.');foreach($ready as $table){$ordered[]=$table;unset($dependencies[$table]);}}
   $report('Source: '.$path.'; target PostgreSQL database: '.$target->getDatabaseName());
   foreach($ordered as $table)$report($table.': '.$counts[$table].' rows');
   if($restoreResellerLinks)$report('Reviewed second-pass reseller assignments: '.$resellerLinks.' rows');
   if(!$execute){$report('Preflight passed. No data written. Repeat with --execute to transfer.');return;}
   $target->transaction(function()use($target,$sqlite,$ordered,$columns,$types,$counts,$report,$restoreResellerLinks,$resellerLinks){
    // Exclude concurrent target writes during the transfer. Foreign keys stay enabled.
    foreach($ordered as $table){$target->statement('LOCK TABLE '.$this->identifier($table).' IN ACCESS EXCLUSIVE MODE');if($target->table($table)->exists())throw new RuntimeException('Target changed during preflight.');}
    foreach($ordered as $table){
     $sql='SELECT * FROM '.$this->identifier($table).(in_array('id',$columns[$table],true)?' ORDER BY id':'');
     $cursor=$sqlite->query($sql);$batch=[];$limit=max(1,min(200,(int)floor(20000/max(1,count($columns[$table])))));
     while($row=$cursor->fetch()){
      foreach($row as $column=>$value){if($value!==null&&$types[$table][$column]==='boolean')$row[$column]=in_array($value,[1,'1',true,'true','t'],true)?'true':'false';}
      if($restoreResellerLinks&&$table==='customer_accounts')$row['commercial_reseller_id']=null;
      $batch[]=$row;if(count($batch)>=$limit){$target->table($table)->insert($batch);$batch=[];}
     }
     if($batch)$target->table($table)->insert($batch);$cursor->closeCursor();
     if($target->table($table)->count()!==$counts[$table])throw new RuntimeException('Row count mismatch: '.$table);
     if(in_array('id',$columns[$table],true)){
      $sequence=$target->selectOne("SELECT pg_get_serial_sequence(?, 'id') AS name",['public.'.$table])->name;
      if($sequence){$max=$target->table($table)->max('id');$target->selectOne('SELECT setval(CAST(? AS regclass), ?, CAST(? AS boolean))',[$sequence,$max??1,$max===null?'false':'true']);}
     }
     $report('Verified '.$table.': '.$counts[$table].' rows');
    }
    if($restoreResellerLinks){
     // Group a bounded batch by reseller ID to avoid a query per account.
     $cursor=$sqlite->query('SELECT id,commercial_reseller_id FROM customer_accounts WHERE commercial_reseller_id IS NOT NULL ORDER BY id');
     $groups=[];$pending=0;$restored=0;
     $flush=function()use($target,&$groups,&$pending,&$restored){
      foreach($groups as $reseller=>$ids)$restored+=$target->table('customer_accounts')->whereIn('id',$ids)->whereNull('commercial_reseller_id')->update(['commercial_reseller_id'=>$reseller]);
      $groups=[];$pending=0;
     };
     while($row=$cursor->fetch()){$groups[$row['commercial_reseller_id']][]=$row['id'];if(++$pending>=500)$flush();}
     $flush();$cursor->closeCursor();
     if($restored!==$resellerLinks||$target->table('customer_accounts')->whereNotNull('commercial_reseller_id')->count()!==$resellerLinks)throw new RuntimeException('Customer reseller assignment count mismatch.');
     $report('Verified customer reseller assignments: '.$restored.' rows');
    }
    if(\Illuminate\Support\Facades\Schema::hasTable('publisher_hostname_claims')){
     $expected=$target->table('websites')->count()+$target->table('pending_publisher_domains')->count()+$target->table('publisher_domain_aliases')->count();
     if($target->table('publisher_hostname_claims')->count()!==$expected)throw new RuntimeException('Rebuilt publisher hostname claim count mismatch.');
    }
   });
   $report('Transfer committed. Original SQLite backup is unchanged. Re-login and rebuild vector indexes after cutover.');
  }finally{$sqlite->rollBack();}
 }
}