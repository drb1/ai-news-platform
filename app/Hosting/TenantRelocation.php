<?php
namespace App\Hosting;

use App\Models\Website;
use App\Editorial\MediaObjects;
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\{DB,Schema,Storage,Hash};
use Illuminate\Support\Str;

/**
 * Operator-only, offline tenant snapshot. IDs and paths are preserved.
 * Never copy a shared database, global accounts, central billing, credentials or sessions.
 */
final class TenantRelocation{
 private const TENANT=['website_members','categories','articles','media_assets','advertisements','advertisement_daily_metrics','website_notices','editorial_events','article_revisions','website_designs','ai_outputs','ai_usages','reader_accounts','reader_comments','reader_comment_reactions','newsletter_subscribers','wordpress_imports','wordpress_transfers','wordpress_transfer_items','editor_recoveries'];
 private const ROOT=['organisations','plans','licences','users','websites'];
 private const ORDER=['organisations','plans','licences','users','websites','website_members','categories','articles','media_assets','advertisements','advertisement_daily_metrics','website_notices','editorial_events','article_revisions','website_designs','ai_outputs','ai_usages','reader_accounts','reader_comments','reader_comment_reactions','newsletter_subscribers','wordpress_imports','wordpress_transfers','wordpress_transfer_items','editor_recoveries'];
 // CDN jobs are local control-plane state and must be recreated by the destination.
 // Historical classification records contain UUID and embedded source identities.
 // Do not drop or silently transfer them until their remapping is implemented.
 // Pending custom-domain challenges must be cancelled, not exported to another installation.
 private const REVIEW_REQUIRED=['category_classification_groups','category_archive_runs','category_retirements','cms_entries','cms_enquiries','pending_publisher_domains','publisher_domain_aliases','publisher_domain_operations','website_editorial_roles'];
 private const MAX_LINE=32*1024*1024;
 private function migrations():array{return DB::table('migrations')->orderBy('migration')->pluck('migration')->all();}
 private function assertSchema():void{
  // Unknown site-owned tables must be explicitly added; never silently omit data.
  foreach(Schema::getTables() as $t){$name=$t['name'];if(!in_array($name,array_merge(self::ORDER,array_merge(['news_vectors','publisher_storage_profiles','publisher_backup_records','cdn_dns_jobs'],self::REVIEW_REQUIRED)),true)&&Schema::hasColumn($name,'website_id'))throw new \RuntimeException('Unreviewed tenant table: '.$name);}
 }
 private function safe(string $root,string $relative):string{
  if(!preg_match('~^[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*$~D',$relative)||preg_match('~(?:^|/)\.{1,2}(?:/|$)~',$relative))throw new \RuntimeException('Unsafe snapshot path.');
  $file=$root.'/'.$relative;$resolved=realpath($file);
  if(!$resolved||!is_file($resolved)||$resolved!==$file||!str_starts_with($resolved,$root.'/'))throw new \RuntimeException('Missing or unsafe snapshot file.');
  return $file;
 }
 private function record(string $root,string $relative):array{
  $p=$this->safe($root,$relative);return ['bytes'=>filesize($p),'sha256'=>hash_file('sha256',$p)];
 }
 private function write($stream,array $row):void{
  $line=json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";
  if(strlen($line)>self::MAX_LINE||fwrite($stream,$line)!==strlen($line))throw new \RuntimeException('Snapshot row too large or disk write failed.');
 }
 private function read(string $path):\Generator{
  $fp=fopen($path,'rb');if(!$fp)throw new \RuntimeException('Cannot open snapshot rows.');
  try{while(($line=fgets($fp,self::MAX_LINE+1))!==false){if(!str_ends_with($line,"\n"))throw new \RuntimeException('Incomplete snapshot row.');$row=json_decode($line,true,512,JSON_THROW_ON_ERROR);if(!is_array($row))throw new \RuntimeException('Invalid row.');yield $row;}if(!feof($fp))throw new \RuntimeException('Snapshot read failed.');}
  finally{fclose($fp);}
 }
 private function userRow(array $row,array $members,int $site):array{
  $id=(int)$row['id'];$member=isset($members[$id])&&$row['role']!=='platform_admin';
  // Preserve historical author IDs without exporting unrelated account identities.
  if(!$member){$row['name']='Newsroom';$row['email']='historical-'.$site.'-'.$id.'@invalid.example';}
  $row['role']='editor';$row['password']=Hash::make(Str::random(64));$row['remember_token']=null;
  $row['must_change_password']=false;$row['password_setup_pending']=true;$row['session_version']=0;$row['last_login_at']=null;
  $row['platform_totp_secret']=null;$row['platform_totp_step']=null;
  return $row;
 }
 private function rows(Website $site,string $table):iterable{
  $id=$site->id;$org=$site->organisation_id;
  if($table==='organisations')return DB::table($table)->where('id',$org)->cursor();
  if($table==='websites')return DB::table($table)->where('id',$id)->cursor();
  if($table==='licences')return DB::table($table)->where('organisation_id',$org)->cursor();
  if($table==='plans')return DB::table($table)->where('id',$site->organisation->licence->plan_id)->cursor();
  if($table==='users'){
   $q=DB::table('users')->whereIn('id',DB::table('website_members')->where('website_id',$id)->select('user_id'));
   foreach(self::TENANT as $t)if(Schema::hasColumn($t,'user_id'))$q->orWhereIn('id',DB::table($t)->where('website_id',$id)->whereNotNull('user_id')->select('user_id'));
   return $q->orderBy('id')->cursor();
  }
  $q=DB::table($table)->where('website_id',$id);
  if($table==='advertisement_daily_metrics')return $q->orderBy('advertisement_id')->orderBy('day')->cursor();
  return $q->orderBy($table==='website_members'?'user_id':'id')->cursor();
 }
 private function clean(string $table,array $row,array $members,int $id):array{
  if($table==='users')return $this->userRow($row,$members,$id);
  if($table==='websites'){$row['active']=false;$row['remote_server_id']=null;$row['integration_secrets']=null;$row['domain_verified_at']=null;$row['domain_token']=bin2hex(random_bytes(24));$row['auto_translation']=false;$p=json_decode($row['publisher_profile']??'{}',true)?:[];unset($p['media_storage_uuid'],$p['backup_storage_uuid'],$p['media_storage_mode']);$row['publisher_profile']=json_encode($p,JSON_THROW_ON_ERROR);}
  if($table==='licences')$row['ai_mode']='disabled';
  if($table==='reader_accounts')$row['remember_token']=null;
  if($table==='wordpress_transfers'){$row['token_hash']=hash('sha256',random_bytes(32));$row['expires_at']=now()->subDay()->toDateTimeString();if($row['status']!=='completed')$row['status']='revoked';}
  if($table==='wordpress_imports'){$row['payload']=null;$row['media_zip']=null;}
  return $row;
 }
 private function assertReviewedHistory(int $id):void{
  if(DB::table('websites')->where('id',$id)->where('website_type','<>','news')->exists())throw new \RuntimeException('Universal CMS relocation is not yet supported. Preserve the source installation.');
  foreach(self::REVIEW_REQUIRED as $table)if(DB::table($table)->where('website_id',$id)->exists()){
   if($table==='publisher_domain_operations'){
    if(DB::table($table)->where('website_id',$id)->whereIn('state',\App\Tenancy\PublisherDomainOperations::BUSY)->exists())throw new \RuntimeException('Resolve publisher domain operations before relocation.');
    continue; // completed local operation history is retained on the originating installation
   }
   if($table==='website_editorial_roles')throw new \RuntimeException('Preserve custom newsroom role definitions before relocating this publisher. Custom-role relocation is not yet supported.');
   if($table==='publisher_domain_aliases')throw new \RuntimeException('Reconcile publisher_domain_aliases before relocation; previous domain routing is installation-specific.');
   if($table==='pending_publisher_domains')throw new \RuntimeException('Cancel pending_publisher_domains requests before relocation; domain ownership challenges are installation-specific.');
   throw new \RuntimeException('Preserve and reconcile '.$table.' before relocation; historical category identity remapping is not supported.');
  }
 }
 private function assertSource(Website $site):void{
  if($site->active||$site->remote_server_id||$site->organisation->websites()->count()!==1)throw new \RuntimeException('Deactivate the local source; relocation requires exactly one website in this organisation.');
  $id=$site->id;$this->assertReviewedHistory($id);
  if(DB::table('wordpress_transfers')->where('website_id',$id)->whereIn('status',['created','preflight','awaiting_approval','importing'])->exists()||DB::table('wordpress_imports')->where('website_id',$id)->whereIn('status',['ready','running'])->exists()||DB::table('ai_usages')->where('website_id',$id)->whereIn('status',array_merge(['queued','started'],\App\Services\HistoricalTranslationBatch::ACTIVE))->exists())throw new \RuntimeException('Resolve active transfers and AI jobs before exporting.');
  if(DB::table('website_members')->join('users','users.id','=','website_members.user_id')->where('website_members.website_id',$id)->where('users.role','platform_admin')->exists())throw new \RuntimeException('Remove platform administrator membership before relocation.');
 }
 private function copyStream(string $root,string $relative,$in,int $expected):array{
  $free=disk_free_space($root);if($free===false||$free-$expected<(app()->environment('testing')?0:15*1024*1024*1024)){if(is_resource($in))fclose($in);throw new \RuntimeException('Snapshot would exceed the 15 GiB disk safety reserve.');}
  if(!preg_match('~^[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*$~D',$relative)||preg_match('~(?:^|/)\.{1,2}(?:/|$)~',$relative))throw new \RuntimeException('Unsafe media path.');
  $path=$root.'/'.$relative;$dir=dirname($path);if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new \RuntimeException('Snapshot directory creation failed.');
  $out=fopen($path,'xb');if(!$out)throw new \RuntimeException('Snapshot file already exists.');
  try{if(!is_resource($in)||stream_copy_to_stream($in,$out)!==$expected)throw new \RuntimeException('Snapshot media copy failed.');}
  finally{if(is_resource($in))fclose($in);fclose($out);}
  return $this->record($root,$relative);
 }
 public function export(string $domain,string $directory):array{
  $this->assertSchema();$site=Website::where('domain',$domain)->firstOrFail();$this->assertSource($site);
  $root=realpath($directory);if(!$root||!is_dir($root)||!is_writable($root)||count(scandir($root))!==2||is_link($directory)||str_starts_with($root,base_path().'/')||$root===base_path()||str_starts_with($root,Storage::disk('local')->path('')))throw new \RuntimeException('Use a new empty private directory outside the web root.');
  chmod($root,0700);umask(0077);
  $members=DB::table('website_members')->where('website_id',$site->id)->pluck('user_id')->mapWithKeys(fn($id)=>[$id=>true])->all();
  $manifest=['schema'=>1,'domain'=>$domain,'website_id'=>$site->id,'organisation_id'=>$site->organisation_id,'migrations'=>$this->migrations(),'tables'=>[],'files'=>[],'created_at'=>now()->toIso8601String()];
  foreach(self::ORDER as $table){
   $relative='rows/'.$table.'.jsonl';if(!is_dir($root.'/rows'))mkdir($root.'/rows',0700);
   $fp=fopen($root.'/'.$relative,'xb');if(!$fp)throw new \RuntimeException('Snapshot already exists.');
   $count=0;try{foreach($this->rows($site,$table) as $r){$this->write($fp,$this->clean($table,(array)$r,$members,$site->id));$count++;}}finally{fclose($fp);}
   $manifest['tables'][$table]=['count'=>$count]+$this->record($root,$relative);
  }
  $disk=Storage::disk('local');$prefix='sites/'.$site->id.'/';$local=$disk->path(rtrim($prefix,'/'));
  if(is_dir($local)){
   $real=realpath($local);if(!$real||$real!==$local||is_link($local))throw new \RuntimeException('Unsafe source media root.');
   foreach(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($real,\FilesystemIterator::SKIP_DOTS)) as $entry){
    if($entry->isLink())throw new \RuntimeException('Symlink in source media.');
    if(!$entry->isFile())continue;
    $path=$prefix.substr($entry->getPathname(),strlen($real)+1);
    // Generated watermarks are regenerated, and transient locks are not portable.
    if(str_starts_with($path,$prefix.'watermarked/')||str_ends_with($path,'.lock')||str_ends_with($path,'.tmp'))continue;
    if(MediaObjects::remote($path))throw new \RuntimeException('Remote object path found in local storage; reconcile first.');
    $manifest['files'][$path]=$this->copyStream($root,'media/'.$path,fopen($entry->getPathname(),'rb'),$entry->getSize());
   }
  }
  {
   foreach(app(PublisherStorage::class)->objectSources($site) as $source)foreach($source['disk']->getDriver()->listContents($source['prefix'],true) as $entry){
    if(!$entry->isFile())continue;$path=$entry->path();
    if(!str_starts_with($path,rtrim($source['prefix'],'/').'/'))throw new \RuntimeException('Unexpected remote object path.');
    // A shared bucket may also contain dedicated-profile namespaces. Read those
    // only through the exact registered historical profile, never the shared disk.
    if(!$source['uuid']&&preg_match('~^sites/[0-9]+/objects/b-[a-f0-9-]{36}/~',$path))continue;
    if(!PublisherStorage::ownsObject($source,$path)||$entry->fileSize()===null||isset($manifest['files'][$path]))throw new \RuntimeException('Unexpected or duplicate remote object path.');
    $manifest['files'][$path]=$this->copyStream($root,'media/'.$path,$source['disk']->readStream($path),$entry->fileSize());
   }
  }
  // Preserve consumed staging capacity without exporting unrelated article IDs.
  $budget=DB::table('staging_translation_budget')->where('id',1)->value('article_ids');
  if($budget!==null){$ids=json_decode($budget,true,512,JSON_THROW_ON_ERROR);$localIds=DB::table('articles')->where('website_id',$site->id)->whereIn('id',$ids)->pluck('id')->map(fn($v)=>(int)$v)->all();$reserved=$localIds;for($i=count($localIds);$i<count($ids);$i++)$reserved[]=-($i+1);$manifest['staging_budget']=$reserved;}
  // All current original references must be present. Missing legacy assets require reconciliation.
  foreach([['articles','image_path'],['media_assets','path']] as [$table,$field])foreach(DB::table($table)->where('website_id',$site->id)->whereNotNull($field)->pluck($field) as $path)if($path!==''&&!isset($manifest['files'][$path]))throw new \RuntimeException('A referenced original is missing: '.$path);
  $data=json_encode($manifest,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);if(file_put_contents($root.'/manifest.json',$data,LOCK_EX)!==strlen($data))throw new \RuntimeException('Manifest write failed.');
  return ['domain'=>$domain,'manifest_sha256'=>hash('sha256',$data),'rows'=>array_sum(array_column($manifest['tables'],'count')),'files'=>count($manifest['files'])];
 }
 private function mapMedia(array $row,array $mapping):array{
  // Only exact path values are changed. JSON fields can contain retained media
  // references, revision snapshots and AI outputs. Never rewrite prose.
  $walk=function($v)use(&$walk,$mapping){if(is_array($v))return array_map($walk,$v);return is_string($v)&&isset($mapping[$v])?$mapping[$v]:$v;};
  foreach($row as $key=>$value){
   if(!is_string($value))continue;
   if(in_array($key,['image_path','path'],true)&&isset($mapping[$value])){$row[$key]=$mapping[$value];continue;}
   if(!in_array($key,['retained_translation','inline_media','legacy_data','payload','pending_payload','snapshot','draft','published','publisher_profile','details'],true))continue;
   $decoded=json_decode($value,true);if(is_array($decoded)){$updated=$walk($decoded);if($updated!==$decoded)$row[$key]=json_encode($updated,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
  }
  return $row;
 }
 /**
  * Offline return into an inactive, editorially empty central placeholder.
  * Existing catalogue, licence, billing, integration secrets and other tenants remain untouched.
  */
 public function returnToCentral(string $domain,string $directory,string $sha,bool $execute,bool $reconcile=false):array{
  $preview=$this->restore($domain,$directory,$sha,false,true,true);
  $root=realpath($directory);$raw=file_get_contents($this->safe($root,'manifest.json'));
  if(!hash_equals($sha,hash('sha256',$raw)))throw new \RuntimeException('Snapshot changed.');
  $m=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
  $sourceId=(int)$m['website_id'];$targetId=(int)$preview['target_website_id'];
  $tables=array_merge(['users'],self::TENANT);
  // Bound memory and maintenance duration; large archives require rehearsal and an explicit limit review.
  if($preview['rows']>250000||$preview['files']>100000)throw new \RuntimeException('Snapshot exceeds reviewed return limits.');
  if($m['tables']['editor_recoveries']['count']!==0)throw new \RuntimeException('Save or discard all recovery drafts on the source before exporting.');
  $written=[];$committed=false;
  try{
   $result=DB::transaction(function()use($domain,$root,$sha,$m,$tables,$sourceId,$targetId,$execute,$preview,$reconcile,&$written){
    // All application writers and schedulers must also be stopped by the operator.
    if(DB::getDriverName()==='pgsql')foreach(array_merge(['organisations','licences','remote_servers','websites','staging_translation_budget'],$tables) as $table)DB::statement('LOCK TABLE "'.$table.'" IN ACCESS EXCLUSIVE MODE');
    $site=Website::lockForUpdate()->findOrFail($targetId);
    if($site->active||!$site->remote_server_id||$site->domain!==$domain||$site->organisation->websites()->count()!==1)throw new \RuntimeException('Destination changed.');
    $this->assertReviewedHistory($targetId);
    $existingMembers=DB::table('website_members')->where('website_id',$targetId)->pluck('role','user_id')->all();
    $centralDesign=DB::table('website_designs')->where('website_id',$targetId)->first();
    $centralBrand=[];$centralAssetIds=[];
    if($reconcile&&$centralDesign){
     foreach(['draft','published'] as $edition){
      $design=json_decode($centralDesign->{$edition}??'{}',true,512,JSON_THROW_ON_ERROR)??[];
      $centralBrand[$edition]=array_intersect_key($design,array_flip(['logo_id','logo_shape','logo_trim','accent','header']));
      if(!empty($design['logo_id']))$centralAssetIds[]=(int)$design['logo_id'];
      if(!empty($design['menu'])||!empty($design['sections'])||!empty($design['homepage_blocks']))throw new \RuntimeException('Central layout has editorial references; reconcile manually.');
     }
     if($m['tables']['website_designs']['count']!==1)throw new \RuntimeException('Source requires a design to reconcile central branding.');
    }
    foreach(self::TENANT as $table){
     $q=DB::table($table)->where('website_id',$targetId);
     if($table==='categories'){
      $seed=$q->get();if($seed->count()>1||($seed->count()===1&&($seed[0]->slug!=='news'||$seed[0]->name_ne!=='समाचार'||$seed[0]->name_en!=='News')))throw new \RuntimeException('Destination contains non-default categories.');
     }elseif($reconcile&&$table==='website_members'){continue;}
     elseif($reconcile&&$table==='website_designs'&&$centralDesign){if($q->count()!==1)throw new \RuntimeException('Multiple destination designs.');}
     elseif($reconcile&&$table==='media_assets'&&$centralDesign){
      if($q->whereNotIn('id',$centralAssetIds)->exists())throw new \RuntimeException('Destination contains non-branding media.');
     }elseif($q->exists())throw new \RuntimeException('Destination has existing '.$table.'; no data will be replaced.');
    }
    // The snapshot is a trusted operator transfer, but no source credential or central role is imported.
    $maps=[];$sourceSite=null;
    foreach($m['tables'] as $table=>$expected){
     if($this->record($root,'rows/'.$table.'.jsonl')!==['bytes'=>$expected['bytes'],'sha256'=>$expected['sha256']])throw new \RuntimeException('Snapshot rows changed.');
    }
    foreach($this->read($this->safe($root,'rows/websites.jsonl')) as $row){if($sourceSite!==null)throw new \RuntimeException('Multiple source websites.');$sourceSite=$row;}
    if(!$sourceSite||$sourceSite['domain']!==$domain)throw new \RuntimeException('Missing source website.');
    // Allocate new IDs for every imported record, not just colliding records.
    foreach($tables as $table){
     if(!Schema::hasColumn($table,'id'))continue;
     $next=(int)DB::table($table)->max('id');
     foreach($this->read($this->safe($root,'rows/'.$table.'.jsonl')) as $row){
      $old=(int)$row['id'];if($old<1||isset($maps[$table][$old]))throw new \RuntimeException('Invalid or duplicate source ID.');
      $maps[$table][$old]=++$next;
     }
    }
    // Reuse only explicitly confirmed existing central members with the same exact email and role.
    // Never link a foreign organisation's account or elevate a central user's role.
    $reused=[];$matched=[];$sourceRoles=[];
    if($reconcile){
     foreach($this->read($this->safe($root,'rows/website_members.jsonl')) as $row)$sourceRoles[(int)$row['user_id']]=$row['role'];
     foreach($this->read($this->safe($root,'rows/users.jsonl')) as $row){
      $old=(int)$row['id'];$email=strtolower($row['email']);
      if(str_ends_with($email,'@invalid.example'))continue;
      $matches=DB::table('users')->whereRaw('LOWER(email) = ?',[$email])->limit(2)->get();
      if($matches->isEmpty())continue;
      if($matches->count()!==1)throw new \RuntimeException('Ambiguous existing email.');
      $u=$matches->first();$uid=(int)$u->id;
      if($u->role!=='editor'||!isset($existingMembers[$uid],$sourceRoles[$old])||$existingMembers[$uid]!==$sourceRoles[$old]||isset($matched[$uid])||DB::table('website_members')->where('user_id',$uid)->where('website_id','!=',$targetId)->exists())throw new \RuntimeException('Existing identity cannot be safely reconciled.');
      $maps['users'][$old]=$uid;$reused[$uid]=true;$matched[$uid]=true;
     }
     if(count($matched)!==count($existingMembers))throw new \RuntimeException('Unmatched central member requires manual reconciliation.');
    }
    $pathMap=[];$bytes=0;$prefix='sites/'.$targetId.'/returned-'.substr($sha,0,24).'/';
    foreach($m['files'] as $path=>$expected){
     if(!str_starts_with($path,'sites/'.$sourceId.'/')||$this->record($root,'media/'.$path)!==$expected)throw new \RuntimeException('Snapshot media changed.');
     $suffix=substr($path,strlen('sites/'.$sourceId.'/'));$pathMap[$path]=$prefix.$suffix;$bytes+=(int)$expected['bytes'];
    }
    $disk=Storage::disk('local');$free=disk_free_space($disk->path(''));
    if($free===false||$free-$bytes<(app()->environment('testing')?0:15*1024*1024*1024))throw new \RuntimeException('Insufficient destination disk reserve.');
    $profile=json_decode($sourceSite['publisher_profile']??'{}',true,512,JSON_THROW_ON_ERROR)??[];
    $centralProfile=$site->publisher_profile??[];
    foreach(['media_storage_uuid','backup_storage_uuid','media_storage_mode','storage_warning_gib','storage_hard_gib','storage_managed_ledger'] as $key)unset($profile[$key]);
    foreach(['storage_warning_gib','storage_hard_gib','storage_managed_ledger','media_storage_uuid','backup_storage_uuid','media_storage_mode'] as $key)if(array_key_exists($key,$centralProfile))$profile[$key]=$centralProfile[$key];
    if(isset($profile['storage_hard_gib'])){
     $usage=app(\App\Services\StorageInventory::class)->scan($site);
     if(!$usage['local']['complete']||!in_array($usage['remote']['status'],['complete','not_configured'],true))throw new \RuntimeException('Destination quota inventory incomplete.');
     $used=$usage['local']['bytes']-($usage['local']['groups']['watermarked']['bytes']??0)-($usage['local']['groups']['imports']['bytes']??0)+$usage['remote']['bytes'];
     if($used+$bytes>$profile['storage_hard_gib']*1073741824)throw new \RuntimeException('Snapshot exceeds destination storage quota.');
    }
    $remap=new TenantReturnMapping($maps,$pathMap,$sourceId,$targetId);
    // Resolve every row and reference even in dry-run. Refuse collisions in global account identities.
    $emails=[];$parents=[];
    if($execute){
     DB::table('categories')->where('website_id',$targetId)->where('slug','news')->delete();
     if($reconcile&&$centralDesign)DB::table('website_designs')->where('website_id',$targetId)->delete();
    }
    foreach($tables as $table){
     foreach($this->read($this->safe($root,'rows/'.$table.'.jsonl')) as $row){
      $row=$remap->row($table,$row);
      if($table==='users'&&isset($reused[$row['id']]))continue;
      if($table==='website_members'&&isset($reused[$row['user_id']]))continue;
      if($table==='website_designs'&&$reconcile&&$centralDesign){
       foreach(['draft','published'] as $edition){
        $d=json_decode($row[$edition]??'{}',true,512,JSON_THROW_ON_ERROR)??[];
        $row[$edition]=json_encode(array_replace($d,$centralBrand[$edition]??[]),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
       }
      }
      if($table==='users'){
       $email=strtolower($row['email']);
       if(str_ends_with($email,'@invalid.example'))$row['email']=$email='returned-'.$targetId.'-'.$row['id'].'@invalid.example';
       if(isset($emails[$email])||DB::table('users')->whereRaw('LOWER(email) = ?',[$email])->exists())throw new \RuntimeException('Existing editor identity requires manual reconciliation.');
       $emails[$email]=true;
      }
      if($table==='reader_comments'&&$row['parent_id']!==null){$parents[$row['id']]=$row['parent_id'];$row['parent_id']=null;}
      if($execute){
       DB::table($table)->insert($row);
      }
     }
    }
    // Preserve a single central deployment-wide translation cap; never refund consumed slots.
    $budget=$m['staging_budget']??[];$old=DB::table('staging_translation_budget')->where('id',1)->value('article_ids');
    $merged=$old===null?[]:json_decode($old,true,512,JSON_THROW_ON_ERROR);
    if($old===null&&\App\Editorial\StagingTranslationBudget::restricted()){
     $existing=DB::table('ai_outputs')->where('kind','translation')->where('website_id','!=',$targetId)->distinct()->orderBy('article_id')->limit(80)->pluck('article_id')->map(fn($v)=>(int)$v)->all();
     $merged=$existing;
     if(count($merged)<80)foreach(DB::table('ai_usages')->where('kind','translation')->where('website_id','!=',$targetId)->whereNotIn('article_id',$merged)->distinct()->orderBy('article_id')->limit(80-count($merged))->pluck('article_id') as $v)$merged[]=(int)$v;
    }
    foreach($budget as $oldId){
     if(count($merged)>=80)break;
     if($oldId>0)$merged[]=$remap->id('articles',$oldId);
     else{$v=-1;while(in_array($v,$merged,true))$v--;$merged[]=$v;}
    }
    $profile=$remap->structured($profile);
    if(!$execute)return array_replace($preview,['import_supported'=>true,'blocker'=>null,'remapped_rows'=>array_sum(array_map('count',$maps)),'reused_accounts'=>count($reused),'preserved_central_branding'=>(bool)($reconcile&&$centralDesign),'media_bytes'=>$bytes,'executed'=>false]);
    foreach($parents as $child=>$parent)DB::table('reader_comments')->where('website_id',$targetId)->where('id',$child)->update(['parent_id'=>$parent]);
    foreach($tables as $table){
     if(!Schema::hasColumn($table,'id')||DB::getDriverName()!=='pgsql')continue;
     $seq=DB::selectOne("SELECT pg_get_serial_sequence(?, 'id') AS name",['public.'.$table])->name;
     if($seq)DB::selectOne('SELECT setval(CAST(? AS regclass), GREATEST(?, nextval(CAST(? AS regclass))), true)',[$seq,(int)DB::table($table)->max('id'),$seq]);
    }
    foreach($m['files'] as $path=>$expected){
     $dest=$pathMap[$path];if($disk->exists($dest))throw new \RuntimeException('Destination media namespace already exists; reconcile previous attempt.');
     $in=fopen($this->safe($root,'media/'.$path),'rb');$written[]=$dest;
     try{if(!$in||!$disk->put($dest,$in))throw new \RuntimeException('Media copy failed.');}finally{if(is_resource($in))fclose($in);}
     $in=$disk->readStream($dest);$hash=hash_init('sha256');
     try{if(!is_resource($in)||hash_update_stream($hash,$in)!==$expected['bytes']||hash_final($hash)!==$expected['sha256'])throw new \RuntimeException('Destination checksum mismatch.');}finally{if(is_resource($in))fclose($in);}
    }
    // Invalidate the optional managed-write quota baseline before reactivating the destination.
    Storage::disk('local')->delete('quota-locks/'.$targetId.'.json');
    if($old!==null||$merged)DB::table('staging_translation_budget')->updateOrInsert(['id'=>1],['article_ids'=>json_encode(array_values(array_unique($merged)),JSON_THROW_ON_ERROR)]);
    $contract=DB::table('hosting_contracts')->where('publisher_site_id',$targetId)->lockForUpdate()->first();
    if($contract)\App\Hosting\HostingAutopay::invalidateService('shared',$contract->id);
    $serverId=$site->remote_server_id;
    DB::table('remote_servers')->where('id',$serverId)->update(['enabled'=>false,'token_hash'=>hash('sha256',random_bytes(32)),'updated_at'=>now()]);
    $site->update(['name'=>$sourceSite['name'],'tagline'=>$sourceSite['tagline'],'publisher_profile'=>$profile,'social_links'=>json_decode($sourceSite['social_links']??'{}',true,512,JSON_THROW_ON_ERROR),'search_indexing'=>(bool)$sourceSite['search_indexing'],'newsletter_enabled'=>(bool)$sourceSite['newsletter_enabled'],'auto_translation'=>false,'active'=>false,'remote_server_id'=>null,'domain_verified_at'=>null,'domain_token'=>bin2hex(random_bytes(24))]);
    DB::table('hosting_return_records')->insert(['publisher_site_id'=>$targetId,'remote_server_id'=>$serverId,'manifest_sha256'=>$sha,'rows_imported'=>array_sum(array_map('count',$maps)),'files_imported'=>count($pathMap),'created_at'=>now(),'updated_at'=>now()]);
    return array_replace($preview,['import_supported'=>true,'blocker'=>null,'executed'=>true,'remapped_rows'=>array_sum(array_map('count',$maps)),'media_bytes'=>$bytes,'destination_active'=>false]);
   });
   $committed=true;return $result;
  }finally{
   if(!$committed)foreach($written as $path){try{Storage::disk('local')->delete($path);}catch(\Throwable){\Illuminate\Support\Facades\Log::warning('Return migration media cleanup failed',['publisher_site_id'=>$targetId]);}}
  }
 }
 public function restore(string $domain,string $directory,string $sha,bool $execute,bool $localizeObjects=false,bool $centralPreflight=false):array{
  $this->assertSchema();
  if(!preg_match('/^[a-f0-9]{64}$/D',$sha))throw new \RuntimeException('Exact manifest digest required.');
  $target=null;
  if($centralPreflight){
   if(config('remote.mode')||$execute)throw new \RuntimeException('Return preflight is read-only and central-only.');
   $target=Website::where('domain',$domain)->whereNotNull('remote_server_id')->where('active',false)->first();
   if(!$target||$target->organisation->websites()->count()!==1)throw new \RuntimeException('Require an inactive single-site central placeholder assigned to a remote installation.');
  }elseif(!config('remote.mode')||config('remote.domain')!==$domain)throw new \RuntimeException('A dedicated remote target and exact manifest digest are required.');
  $root=realpath($directory);if(!$root||!is_dir($root)||is_link($directory))throw new \RuntimeException('Invalid snapshot directory.');
  $raw=file_get_contents($this->safe($root,'manifest.json'));if(!hash_equals($sha,hash('sha256',$raw)))throw new \RuntimeException('Manifest digest mismatch.');
  $m=json_decode($raw,true,512,JSON_THROW_ON_ERROR);$id=(int)($m['website_id']??0);$org=(int)($m['organisation_id']??0);
  if(($m['schema']??null)!==1||($m['domain']??null)!==$domain||$id<1||$org<1||$m['migrations']!==$this->migrations()||array_keys($m['tables'])!==self::ORDER)throw new \RuntimeException('Snapshot does not match target schema or publisher.');
  $targetRows=[];$collisions=[];
  foreach(self::ORDER as $table){
   if(!$centralPreflight&&DB::table($table)->exists())throw new \RuntimeException('Target is not empty: '.$table);
   if($centralPreflight&&in_array($table,self::TENANT,true))$targetRows[$table]=DB::table($table)->where('website_id',$target->id)->count();
   $collisions[$table]=0;
   $relative='rows/'.$table.'.jsonl';$actual=$this->record($root,$relative);$expected=$m['tables'][$table];
   if($actual['sha256']!==$expected['sha256']||$actual['bytes']!==$expected['bytes'])throw new \RuntimeException('Row file checksum mismatch.');
   $count=0;$columns=Schema::getColumnListing($table);sort($columns);$batch=[];
   foreach($this->read($this->safe($root,$relative)) as $row){
    $keys=array_keys($row);sort($keys);if($keys!==$columns)throw new \RuntimeException('Snapshot column mismatch.');
    if(in_array($table,self::TENANT,true)&&(int)$row['website_id']!==$id)throw new \RuntimeException('Cross-tenant snapshot row.');
    if($table==='websites'&&((int)$row['id']!==$id||(int)$row['organisation_id']!==$org||$row['domain']!==$domain||$row['active']||$row['remote_server_id']!==null))throw new \RuntimeException('Invalid website row.');
    if($table==='organisations'&&(int)$row['id']!==$org||$table==='licences'&&(int)$row['organisation_id']!==$org)throw new \RuntimeException('Invalid organisation row.');
    if($table==='users'&&($row['role']!=='editor'||!$row['password_setup_pending']||$row['platform_totp_secret']!==null||$row['remember_token']!==null))throw new \RuntimeException('Unsafe account row.');
    if($centralPreflight&&isset($row['id'])){
     $batch[]=$row['id'];
     if(count($batch)>=500){$collisions[$table]+=DB::table($table)->whereIn('id',$batch)->count();$batch=[];}
    }
    $count++;
   }
   if($batch)$collisions[$table]+=DB::table($table)->whereIn('id',$batch)->count();
   if($count!==$expected['count'])throw new \RuntimeException('Row count mismatch.');
  }
  if(!$centralPreflight)foreach(self::REVIEW_REQUIRED as $table)if(DB::table($table)->exists())throw new \RuntimeException('Target has existing '.$table.'; preserve history before restore.');
  $mapping=[];
  foreach($m['files'] as $path=>$expected){
   if(!str_starts_with($path,'sites/'.$id.'/')||$this->record($root,'media/'.$path)!==$expected)throw new \RuntimeException('Media scope or checksum mismatch.');
   if(MediaObjects::remote($path)&&$localizeObjects)$mapping[$path]='sites/'.$id.'/restored-objects/'.substr($path,strlen('sites/'.$id.'/objects/'));
   elseif(preg_match('~^sites/[0-9]+/objects/b-[a-f0-9-]{36}/~',$path))throw new \RuntimeException('Use --localize-objects to restore dedicated-bucket originals into private local storage without source credentials.');
   elseif(MediaObjects::remote($path)&&!config('filesystems.disks.news_objects.bucket'))throw new \RuntimeException('Configure a destination object bucket or use --localize-objects.');
  }
  if(count(array_unique($mapping))!==count($mapping)||array_intersect(array_values($mapping),array_keys($m['files'])))throw new \RuntimeException('Localized media path collision.');
  $budget=$m['staging_budget']??null;if($budget!==null&&(!is_array($budget)||count($budget)>80||count(array_unique($budget))!==count($budget)||count(array_filter($budget,'is_int'))!==count($budget)))throw new \RuntimeException('Invalid staging budget.');
  $result=['domain'=>$domain,'manifest_sha256'=>$sha,'rows'=>array_sum(array_column($m['tables'],'count')),'files'=>count($m['files']),'executed'=>$execute,'localized_objects'=>count($mapping)];
  if($centralPreflight)return $result+['target_website_id'=>$target->id,'target_existing_tenant_rows'=>$targetRows,'primary_key_collisions'=>$collisions,'import_supported'=>false,'blocker'=>'Schema-specific ID, identity and media reconciliation is required; no data was written.'];
  if(!$execute)return $result;
  // Preserve IDs/path namespaces; no file overwrite. Identical partial copies may be resumed.
  foreach($m['files'] as $path=>$expected){
   $sourcePath=$path;$path=$mapping[$path]??$path;$disk=Storage::disk(MediaObjects::remote($path)?'news_objects':'local');
   if($disk->exists($path)){$in=$disk->readStream($path);$hash=hash_init('sha256');try{if(!is_resource($in)||hash_update_stream($hash,$in)!==$expected['bytes']||hash_final($hash)!==$expected['sha256'])throw new \RuntimeException('Destination media conflict.');}finally{if(is_resource($in))fclose($in);}continue;}
   $in=fopen($this->safe($root,'media/'.$sourcePath),'rb');try{if(!$in||!$disk->put($path,$in))throw new \RuntimeException('Destination media write failed.');}finally{if(is_resource($in))fclose($in);}
   $in=$disk->readStream($path);$hash=hash_init('sha256');try{if(!is_resource($in)||hash_update_stream($hash,$in)!==$expected['bytes']||hash_final($hash)!==$expected['sha256'])throw new \RuntimeException('Destination media verification failed.');}finally{if(is_resource($in))fclose($in);}
  }
  DB::transaction(function()use($root,$m,$mapping){
   foreach(self::ORDER as $table){
    if(DB::getDriverName()==='pgsql')DB::statement('LOCK TABLE "'.$table.'" IN ACCESS EXCLUSIVE MODE');
    if(DB::table($table)->exists())throw new \RuntimeException('Destination changed during preflight.');
   }
   $parents=[];
   foreach(self::ORDER as $table){
    foreach($this->read($this->safe($root,'rows/'.$table.'.jsonl')) as $row){
     if($table==='reader_comments'&&$row['parent_id']!==null){$parents[$row['id']]=$row['parent_id'];$row['parent_id']=null;}
     if($mapping)$row=$this->mapMedia($row,$mapping);
     DB::table($table)->insert($row);
    }
    if(DB::table($table)->count()!==$m['tables'][$table]['count'])throw new \RuntimeException('Destination row count mismatch.');
    if(DB::getDriverName()==='pgsql'&&Schema::hasColumn($table,'id')){
     $seq=DB::selectOne("SELECT pg_get_serial_sequence(?, 'id') AS name",['public.'.$table])->name;
     if($seq){$max=DB::table($table)->max('id');DB::selectOne('SELECT setval(CAST(? AS regclass), ?, CAST(? AS boolean))',[$seq,$max??1,$max===null?'false':'true']);}
    }
   }
   foreach($parents as $child=>$parent)DB::table('reader_comments')->where('id',$child)->update(['parent_id'=>$parent]);
   if(isset($m['staging_budget'])){if(DB::table('staging_translation_budget')->exists())throw new \RuntimeException('Target staging budget is not empty.');DB::table('staging_translation_budget')->insert(['id'=>1,'article_ids'=>json_encode($m['staging_budget'],JSON_THROW_ON_ERROR)]);}
  });
  return $result;
 }
}
