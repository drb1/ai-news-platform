<?php
use App\Models\{User,Website,Organisation,Plan,Licence,Category};
use App\Tenancy\CurrentSite;use Illuminate\Support\Facades\{Artisan,Validator,DB};
Artisan::command('lnn:create-editor {email} {--name=News Editor} {--domain=}',function(){
 $site=Website::where('domain',$this->option('domain')?:parse_url(config('app.url'),PHP_URL_HOST))->firstOrFail();
 $email=$this->argument('email');$password=$this->secret('Password (at least 12 characters)');
 $v=Validator::make(['email'=>$email,'password'=>$password],['email'=>'required|email|max:255|unique:users,email','password'=>'required|string|min:12']);
 if($v->fails()){$this->error($v->errors()->first());return 1;}
 DB::transaction(function()use($site,$email,$password){$licence=Licence::where('organisation_id',$site->organisation_id)->lockForUpdate()->firstOrFail();if(!$licence->isActive())throw new RuntimeException('Licence is inactive.');$count=DB::table('website_members')->join('websites','websites.id','=','website_members.website_id')->where('websites.organisation_id',$site->organisation_id)->count();if($count >= $licence->plan->editor_limit)throw new RuntimeException('Editor seat limit reached.');$user=User::create(['email'=>$email,'name'=>$this->option('name'),'password'=>$password]);$site->members()->attach($user->id,['role'=>'owner']);});$this->info('Editor created.');return 0;
});
Artisan::command('platform:initialize',function(){
 if(!\App\Tenancy\PlatformDomains::validConfiguration()){$this->error('Configure distinct valid PLATFORM_PUBLIC_HOST and PLATFORM_ADMIN_HOST; PUBLISHER_BASE_DOMAIN may equal PLATFORM_PUBLIC_HOST but not PLATFORM_ADMIN_HOST.');return 1;}
 if(Website::whereIn('domain',\App\Tenancy\PlatformDomains::reservedHosts())->exists()){$this->error('A reserved platform hostname is already assigned to a publisher.');return 1;}
 app(\Database\Seeders\PlatformSeeder::class)->run();$this->info('Platform catalogue initialized. No publisher or licence created.');return 0;
});
Artisan::command('platform:seed-catalogue',function(){
 if(config('remote.mode')){$this->error('Seed the catalogue on the central platform only.');return 1;}
 if(!\Illuminate\Support\Facades\Schema::hasColumn('hosting_packages','storage_policy')||!\Illuminate\Support\Facades\Schema::hasColumn('hosting_contracts','storage_policy')){$this->error('Run the pending migrations before seeding the catalogue.');return 1;}
 app(\Database\Seeders\PlatformSeeder::class)->run();
 $this->info('Catalogue seeded. Existing rows and agreements retained. Review inactive cloud/hybrid prices before activation.');return 0;
})->purpose('Insert missing default software plans, GBP prices and hosting packages');
Artisan::command('platform:seed-commercial-v2 {--execute : Insert missing versioned drafts} {--publish : Activate publishing and shared hosting offers} {--apply-ai-rates : Approve replacement of global retail AI rates}',function(){
 if(config('remote.mode')){$this->error('Central platform only.');return 1;}
 if(($this->option('publish')||$this->option('apply-ai-rates'))&&!$this->option('execute')){$this->error('Activation and rate changes require --execute.');return 1;}
 $catalogue=\App\Commercial\LaunchCatalogue::class;
 $this->table(['Tier','Software monthly GBP pence','Hosting monthly pence','Bundle monthly pence','Bundle annual pence','NPR quote monthly','Storage GiB','Seats'],collect($catalogue::TIERS)->map(fn($p)=>[$p['name'],$p['software'],$p['hosting'],$p['bundle'],$p['bundle_annual'],$p['npr'],$p['storage'],$p['seats']])->values()->all());
 $this->line('Proposed credit rates (100 credits = GBP 1): '.json_encode($catalogue::RATES,JSON_THROW_ON_ERROR));
 $this->line('Historical translation credits/article: '.$catalogue::HISTORICAL_TRANSLATION.'; top-up credits: '.implode(', ',$catalogue::TOPUPS));
 if(!$this->option('execute')){$this->info('Preview only. No writes.');return 0;}
 try{
  app(\Database\Seeders\CommercialCatalogueV2Seeder::class)->run((bool)$this->option('publish'),(bool)$this->option('apply-ai-rates'));
 }catch(\Throwable $e){$this->error('Catalogue transaction failed: '.get_class($e));return 1;}
 $this->info('Versioned catalogue seeded. Existing licences, contracts, orders and wallet balances unchanged.');
 $this->line($this->option('publish')?'Publishing and shared hosting offers activated.':'No plan activation requested.');
 $this->line($this->option('apply-ai-rates')?'Global retail AI rates updated. Review existing customer terms.':'Global AI rates unchanged.');
 return 0;
})->purpose('Preview or seed the 2026 commercial catalogue without replacing existing agreements');
Artisan::command('platform:commercial-v3 {--execute : Apply the selected operation} {--publish : Activate new v3 catalogue} {--publisher=* : Exactly three existing publisher domains to convert} {--cleanup-old : Review or retire/delete obsolete public plans}',function(){
 if(config('remote.mode')){$this->error('Central platform only.');return 1;}
 $service=app(\App\Commercial\FoundingLicenceConversion::class);$domains=$this->option('publisher');
 $actions=(int)(bool)$this->option('publish')+(int)(bool)$domains+(int)(bool)$this->option('cleanup-old');
 if($actions>1){$this->error('Run publish, publisher conversion and cleanup separately.');return 1;}
 try{
  if($this->option('cleanup-old')){
   $this->line(json_encode($service->cleanup((bool)$this->option('execute')),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
   $this->info($this->option('execute')?'Old-plan cleanup complete. Referenced plans are retired, never deleted.':'Preview only. No writes.');
   return 0;
  }
  if($domains&&$this->option('execute')){
   $this->line(json_encode($service->convert($domains),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
   $this->info('Professional Lifetime conversion complete. Existing hosting, balances and provider modes retained.');
   return 0;
  }
  $this->table(['Tier','Software/month pence','Software/year pence','Lifetime pence','Managed/month pence','Managed/year pence','Nepal/month NPR'],collect(\App\Commercial\LaunchCatalogue::TIERS)->map(fn($t)=>[$t['name'],$t['software'],$t['annual'],$t['lifetime'],$t['bundle'],$t['bundle_annual'],$t['npr']])->values()->all());
  $this->line(json_encode($service::publishers(),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
  if(!$this->option('execute')){$this->info('Preview only. No writes.');return 0;}
  DB::transaction(function(){
   app(\Database\Seeders\CommercialCatalogueV2Seeder::class)->run((bool)$this->option('publish'),false);
   if($this->option('publish')){
    $bundles=\App\Commercial\LaunchCatalogue::bundles();
    if($bundles->count()!==3)throw new RuntimeException('Incomplete v3 bundle catalogue; no activation applied.');
    foreach($bundles as $bundle){
     $tier=\App\Commercial\LaunchCatalogue::TIERS[$bundle['tier']];
     if(!str_starts_with($bundle['plan']->code,\App\Commercial\LaunchCatalogue::PREFIX)||$bundle['monthly']!==$tier['bundle']||$bundle['annual']!==$tier['bundle_annual']||$bundle['storage']!==$tier['storage']||$bundle['plan']->included_ai_daily!=$tier['ai'])
      throw new RuntimeException('Existing catalogue values differ from approved prices or allowances; review before activation.');
    }
   }
  },3);
  $this->info($this->option('publish')?'V3 offers activated. AI rates and publisher agreements unchanged.':'V3 draft catalogue seeded. No activation.');
  return 0;
 }catch(\Illuminate\Database\QueryException $e){$this->error('Database operation failed; transaction rolled back. Review server logs.');return 1;}
 catch(\RuntimeException $e){$this->error($e->getMessage());return 1;}
 catch(\Throwable $e){$this->error('Operation stopped: '.get_class($e));return 1;}
})->purpose('Preview, seed, activate, convert founding licences and clean old commercial plans');
Artisan::command('platform:configure-captcha {domain}',function(){
 $site=Website::where('domain',strtolower((string)$this->argument('domain')))->firstOrFail();
 $key=$this->ask('Publisher reCAPTCHA site key');$secret=$this->secret('Publisher reCAPTCHA secret key');
 $v=Validator::make(['key'=>$key,'secret'=>$secret],['key'=>'required|string|max:1024','secret'=>'required|string|max:1024']);
 if($v->fails()){$this->error('Both reCAPTCHA credentials are required.');return 1;}
 DB::transaction(function()use($site,$key,$secret){$s=Website::lockForUpdate()->findOrFail($site->id);$values=$s->integration_secrets??[];$values['recaptcha_site_key']=$key;$values['recaptcha_secret_key']=$secret;$s->update(['integration_secrets'=>$values]);});
 $this->info('Encrypted publisher reCAPTCHA credentials saved.');return 0;
});
Artisan::command('platform:provision {slug} {domain} {name} {--kind=lifetime} {--days=30}',function(){
 $slug=$this->argument('slug');$domain=\App\Tenancy\PlatformDomains::domainFor((string)$this->argument('domain'),(string)$slug);$kind=$this->option('kind');$days=filter_var($this->option('days'),FILTER_VALIDATE_INT);
 if($domain===strtolower((string)config('lnn.platform_host','localhost'))||!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$slug)||!preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$domain)||!in_array($kind,['subscription','lifetime','complimentary'],true)||$days===false||$days<1||$days>3660){$this->error('Invalid provisioning inputs.');return 1;}
 DB::transaction(function()use($slug,$domain,$kind,$days){$plan=Plan::firstOrCreate(['code'=>'standard'],['name'=>'Standard','features'=>['cms','ai.editor','ai.summary','ai.translation','ai.audio'],'website_limit'=>1,'editor_limit'=>2]);$org=Organisation::create(['slug'=>$slug,'name'=>$this->argument('name')]);$site=Website::create(['organisation_id'=>$org->id,'name'=>$org->name,'domain'=>$domain,'active'=>false,'domain_verified_at'=>\App\Tenancy\PlatformDomains::managed($domain)?now():null]);Licence::create(['organisation_id'=>$org->id,'plan_id'=>$plan->id,'kind'=>$kind,'status'=>'active','starts_at'=>now(),'ends_at'=>$kind==='subscription'?now()->addDays($days):null,'updates_until'=>now()->addYear(),'ai_mode'=>'disabled']);app(CurrentSite::class)->run($site,fn()=>Category::create(['slug'=>'news','name_ne'=>'समाचार','name_en'=>'News']));});$this->info('Provisioned inactive publisher. Verify its DNS TXT record and TLS in Platform Admin before activation. AI access is disabled.');return 0;
});

Artisan::command('platform:create-admin {email} {--name=Platform Administrator}',function(){
 $email=$this->argument('email');$password=$this->secret('Password (at least 16 characters)');
 $v=Validator::make(['email'=>$email,'password'=>$password,'name'=>$this->option('name')],['email'=>'required|email|max:255|unique:users,email','password'=>'required|string|min:16|max:72','name'=>'required|string|max:255']);
 if($v->fails()){$this->error($v->errors()->first());return 1;}
 User::create(['email'=>$email,'name'=>$this->option('name'),'password'=>$password,'role'=>'platform_admin']);
 $this->info('Platform administrator created. Use a separate account from the publisher newsroom.');return 0;
});

Artisan::command('news:publish-due',function(){
 $count=0;
 foreach(Website::where('active',true)->lazyById(100) as $site){
  $count+=app(CurrentSite::class)->run($site,function(){
   if(!app(\App\Billing\Entitlements::class)->permits('cms'))return 0;
   return app(\App\Editorial\Workflow::class)->publishDue();
  });
 }
 $this->info('Published '.$count.' scheduled articles.');return 0;
});
Artisan::command('news:optimise-ad-creatives {--limit=1}',function(){
 $result=app(\App\Editorial\AdOptimisation::class)->run((int)$this->option('limit'));
 $this->info('Creative jobs processed: '.$result['processed'].'; failed: '.$result['failed']);
 return $result['failed']?1:0;
})->purpose('Prepare new or missing advertisement derivatives automatically across local publishers');
\Illuminate\Support\Facades\Schedule::command('news:optimise-ad-creatives --limit=1')->everyTwoMinutes()->withoutOverlapping(20)->runInBackground();

\Illuminate\Support\Facades\Schedule::command('news:publish-due')->everyMinute()->withoutOverlapping();

Artisan::command('news:brand-contrast {--domain= : Exact publisher hostname} {--reset : Remove explicit override}',function(){
 $domain=strtolower(trim((string)$this->option('domain')));
 if($domain===''){$this->error('Specify the exact publisher hostname.');return 1;}
 $site=DB::transaction(function()use($domain){
  $site=Website::where('domain',$domain)->whereNull('remote_server_id')->lockForUpdate()->firstOrFail();
  $profile=$site->publisher_profile??[];
  if($this->option('reset'))unset($profile['white_brand_ink']);else $profile['white_brand_ink']=true;
  $site->update(['publisher_profile'=>$profile]);return $site;
 });
 \App\Editorial\PublicFeed::invalidate($site->id);
 $template=app(CurrentSite::class)->run($site,fn()=>app(\App\Themes\Design::class)->current()['template']);
 $enabled=\App\Themes\Design::prefersWhiteBrandInk(['template'=>$template],$site->publisher_profile??[]);
 $this->info($site->domain.' template='.$template.' white_brand_ink='.($enabled?'enabled':'disabled'));return 0;
})->purpose('Enable accessible white text on filled brand controls for one publisher across templates');
Artisan::command('news:demo {--domain=} {--layout : Replace the homepage section configuration and publish the demo layout} {--archive : Archive demo articles only}',function(){
 if(!app()->environment('local')){$this->error('Demo command is restricted to APP_ENV=local.');return 1;}
 $domain=strtolower((string)($this->option('domain')?:parse_url(config('app.url'),PHP_URL_HOST)));
 if(!in_array($domain,['127.0.0.1','localhost','::1'],true)){$this->error('Use a local loopback publisher.');return 1;}
 $site=Website::where('domain',$domain)->where('active',true)->firstOrFail();
 $demo=app(\App\Editorial\DemoNews::class);
 $count=$this->option('archive')?$demo->archive($site):$demo->seed($site,$this->option('layout'));
 $this->info(($this->option('archive')?'Archived ':'Created ').$count.' demo articles. Existing articles were not overwritten.');return 0;
});

Artisan::command('news:auto-translate',function(){
 $count=0;
 foreach(Website::where('active',true)->whereNull('remote_server_id')->lazyById(50) as $site)$count+=app(CurrentSite::class)->run($site,fn()=>app(\App\Editorial\AutomaticAiApproval::class)->run()+app(\App\Editorial\AutomaticTranslation::class)->run()+app(\App\Editorial\AiAutomation::class)->run());
 $this->info('Queued '.$count.' AI automation actions.');
});
\Illuminate\Support\Facades\Schedule::command('news:auto-translate')->everyMinute()->withoutOverlapping(60)->runInBackground();

Artisan::command('news:semantic-index {--domain=} {--limit=20}',function(){
 $site=Website::where('domain',$this->option('domain')?:parse_url(config('app.url'),PHP_URL_HOST))->where('active',true)->firstOrFail();
 $count=app(CurrentSite::class)->run($site,fn()=>app(\App\Services\SemanticNews::class)->index(max(1,min(100,(int)$this->option('limit')))));
 $this->info('Indexed '.$count.' articles.');
});

Artisan::command('news:screen-comments',function(){
 $count=0;foreach(Website::where('active',true)->whereNull('remote_server_id')->lazyById(50) as $site)$count+=app(CurrentSite::class)->run($site,function(){
  if(!\App\Editorial\AiAutomation::enabled(app(CurrentSite::class)->get(),'moderation'))return 0;
  $n=0;
  foreach(\App\Models\ReaderComment::where('status','pending')->whereNull('legacy_id')->where(function($q){$q->where(fn($b)=>$b->whereNull('ai_screen')->where('screen_attempts','<',3)->where(fn($x)=>$x->whereNull('screen_attempted_at')->orWhere('screen_attempted_at','<=',now()->subMinutes(5))))->orWhereNull('review_notified_at');})->orderByRaw('CASE WHEN ai_screen IS NULL AND screen_attempts < 3 AND (screen_attempted_at IS NULL OR screen_attempted_at <= ?) THEN 0 ELSE 1 END',[now()->subMinutes(5)])->orderByRaw('CASE WHEN screen_attempted_at IS NULL THEN 0 ELSE 1 END')->oldest('screen_attempted_at')->orderBy('id')->limit(5)->get() as $c){if(app(\App\Editorial\CommentScreening::class)->screen($c))$n++;}
  return $n;
 });$this->info('Screened '.$count.' comments; clean comments published, flagged comments held for review.');
});
\Illuminate\Support\Facades\Schedule::command('news:screen-comments')->everyMinute()->withoutOverlapping(60)->runInBackground();

Artisan::command('news:vector-setup',function(){app(\App\Services\VectorIndex::class)->setup();$this->info('pgvector table and HNSW index ready.');});
Artisan::command('news:vector-sync {--domain=}',function(){abort_unless(app(\App\Services\VectorIndex::class)->enabled(),422,'Enable pgvector backend first.');$site=Website::where('domain',$this->option('domain')?:parse_url(config('app.url'),PHP_URL_HOST))->where('active',true)->firstOrFail();$n=app(CurrentSite::class)->run($site,fn()=>app(\App\Services\VectorIndex::class)->sync());$this->info('Synced '.$n.' existing vectors.');});

Artisan::command('news:recover-ai-jobs',function(){ $count=0;foreach(Website::where('active',true)->lazyById(100) as $site)$count+=app(CurrentSite::class)->run($site,fn()=>\App\Editorial\AiGeneration::expire());$this->info('Marked '.$count.' expired AI jobs as failed; no automatic paid retry.');});
\Illuminate\Support\Facades\Schedule::command('news:recover-ai-jobs')->everyMinute()->withoutOverlapping();

Artisan::command('platform:verify-domains {--limit=20}',function(){foreach(Website::whereNull('domain_verified_at')->whereNotNull('domain_token')->where('active',false)->limit(max(1,min(100,(int)$this->option('limit'))))->get() as $site)app(\App\Editorial\DomainVerification::class)->verify($site);});
\Illuminate\Support\Facades\Schedule::command('platform:verify-domains')->hourly()->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::call(fn()=>\Illuminate\Support\Facades\DB::table('editor_recoveries')->where('updated_at','<',now()->subDays(30))->delete())->daily();

Artisan::command('news:sqlite-to-postgres {--source= : Path to a migrated SQLite backup} {--execute : Write to an empty PostgreSQL database}',function(){try{app(\App\Console\SqliteToPostgres::class)->run((string)$this->option('source'),(bool)$this->option('execute'),fn($line)=>$this->line($line));return 0;}catch(\Throwable $e){$this->error('Transfer stopped: '.$e->getMessage());return 1;}})->purpose('Preflight or copy a SQLite backup into a fresh PostgreSQL schema');


Artisan::command('news:import-legacy {--domain= : Exact target publisher hostname} {--owner= : Existing target owner email} {--manifest= : Version 1 JSON export} {--media-root= : Local exported media directory} {--execute : Commit validated import} {--publish : Preserve published status on isolated staging only}',function(){
 try{
  foreach(['domain','owner','manifest','media-root'] as $key)if(!$this->option($key))throw new \RuntimeException('Missing --'.$key);
  $site=Website::where('domain',strtolower($this->option('domain')))->firstOrFail();
  $owner=User::where('email',$this->option('owner'))->whereNull('suspended_at')->firstOrFail();
  app(\App\Console\LegacyNewsImport::class)->run($site,$owner,$this->option('manifest'),$this->option('media-root'),(bool)$this->option('execute'),(bool)$this->option('publish'),fn($line)=>$this->line($line));return 0;
 }catch(\Throwable $e){$this->error('Import stopped: '.$e->getMessage());return 1;}
})->purpose('Dry-run or import an explicitly mapped legacy news export without overwriting records');

Artisan::command('platform:reset-mfa {email} {--confirm : Confirm local operator recovery}',function(){
 if(!$this->option('confirm')||!$this->input->isInteractive()){$this->error('Requires an interactive trusted server operator and --confirm.');return 1;}
 $user=User::where('role','platform_admin')->where('email',$this->argument('email'))->firstOrFail();
 if(!$this->confirm('Reset authenticator enrollment and revoke administrator sessions?',false))return 1;
 DB::transaction(function()use($user){$u=User::lockForUpdate()->findOrFail($user->id);$u->forceFill(['platform_totp_secret'=>null,'platform_totp_step'=>null,'session_version'=>$u->session_version+1,'remember_token'=>\Illuminate\Support\Str::random(60)])->save();\Illuminate\Support\Facades\Password::broker('users')->deleteToken($u);});
 \Illuminate\Support\Facades\Log::warning('Platform MFA reset by local operator',['user_id'=>$user->id]);
 $this->info('Authenticator reset. Sign out and sign in again to enroll.');return 0;
})->purpose('Recover platform MFA from a trusted server terminal');

Artisan::command('platform:release-check',function(){
 $errors=[];
 if(!in_array(config('lnn.deployment_role'),['staging','production'],true))$errors[]='Set DEPLOYMENT_ROLE explicitly.';
 if(config('database.default')!=='pgsql')$errors[]='Use a dedicated PostgreSQL database.';
 if(config('app.debug'))$errors[]='Disable APP_DEBUG.';
 if(!config('session.secure')||config('session.domain'))$errors[]='Require secure host-only session cookies.';
 if(!\App\Security\PlatformTotp::required())$errors[]='Enable administrator MFA.';
 if(User::where('role','platform_admin')->whereNull('platform_totp_secret')->exists())$errors[]='Enroll all platform administrators in MFA.';
 if(config('lnn.deployment_role')==='production'&&config('lnn.demo_ai_enabled'))$errors[]='Disable demo AI in production.';
 foreach($errors as $error)$this->error($error);
 $this->line('Also verify physical database/storage separation, offsite backups, isolated restore evidence, CI and actual integrations; these cannot be established by configuration alone.');
 return $errors?1:0;
})->purpose('Check release-critical configuration without exposing secrets');

Artisan::command('news:wordpress-bulk {--domain=} {--owner=} {--source-id=} {--prefix=wp_} {--media-root=} {--batch=20} {--max-batches=0} {--language=ne} {--execute} {--publish} {--incremental} {--source=wordpress} {--file=} {--resilient} {--preflight} {--only-id=0} {--recover-untitled} {--min-free-mb=15360} {--production-incremental : Enable insert-only production catch-up} {--confirm-domain= : Exact target hostname} {--baseline-id= : Original source high-water legacy ID} {--fallback-category= : Existing category slug for review drafts}',function(){
 try{
  foreach(['domain','owner','source-id','media-root'] as $key)if(!$this->option($key))throw new \RuntimeException('Missing --'.$key);
  $productionMode=(bool)$this->option('production-incremental');
  if(!$productionMode&&($this->option('confirm-domain')!==null||$this->option('baseline-id')!==null||$this->option('fallback-category')!==null))throw new \RuntimeException('Production options require --production-incremental.');
  if($productionMode&&(!$this->option('incremental')||!$this->option('resilient')||$this->option('source')!=='wordpress'||$this->option('preflight')||$this->option('recover-untitled')||(int)$this->option('only-id')!==0))throw new \RuntimeException('Production catch-up requires --incremental --resilient and a WordPress database source.');
  $prefix=$this->option('prefix');
  if($this->option('source')==='wordpress'){
   $dsn=getenv('WP_MIGRATION_DSN');$user=getenv('WP_MIGRATION_USER');$password=getenv('WP_MIGRATION_PASSWORD');
   if(!$dsn||!str_starts_with($dsn,'mysql:')||!$user||$password===false)throw new \RuntimeException('Configure WP_MIGRATION_DSN, WP_MIGRATION_USER and WP_MIGRATION_PASSWORD for a read-only isolated source.');
   $db=new \PDO($dsn,$user,$password,[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,\PDO::ATTR_EMULATE_PREPARES=>false]);
   $db->exec('SET SESSION TRANSACTION READ ONLY');
   if($this->option('recover-untitled')&&(!(int)$this->option('only-id')||!$this->option('resilient')||$this->option('publish')))throw new \RuntimeException('Untitled recovery requires --only-id, --resilient and draft mode.');
   $source=new \App\Import\WordPressBulkSource($db,$prefix,(bool)$this->option('recover-untitled'));
  }elseif($this->option('source')==='portable'){
   $prefix='portable';
   $source=new \App\Import\PortableCmsSource((string)$this->option('file'),$this->option('source-id'));
  }else throw new \RuntimeException('Supported source adapters: wordpress and portable.');
  $site=Website::where('domain',strtolower($this->option('domain')))->firstOrFail();
  $owner=User::where('email',$this->option('owner'))->whereNull('suspended_at')->firstOrFail();
  $production=null;
  if($productionMode){
   $baseline=(string)$this->option('baseline-id');
   if(!ctype_digit($baseline)||filter_var($baseline,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false)throw new \RuntimeException('Supply the reviewed original source high-water ID.');
   $production=\App\Import\ProductionIncremental::options($site,$owner->id,$this->option('confirm-domain'),(int)$baseline,$this->option('fallback-category'));
   $this->info('Production insert-only reconciliation: '.$site->domain.'; historical IDs <= '.$baseline.' are review-only if missing; '.($this->option('publish')?'clean new posts may publish':'all new posts become drafts').'.');
  }
  app(\App\Console\WordPressBulkImport::class)->run($site,$owner,$source,$prefix,$this->option('source-id'),$this->option('media-root'),(int)$this->option('batch'),(int)$this->option('max-batches'),$this->option('language'),(bool)$this->option('execute'),(bool)$this->option('publish'),fn($line)=>$this->line($line),(bool)$this->option('incremental'),(bool)($this->option('resilient')||$this->option('preflight')),(bool)$this->option('preflight'),(int)$this->option('only-id'),(int)$this->option('min-free-mb'),$production);
  return 0;
 }catch(\PDOException $e){$this->error('Database connection or query failed. Check access, schema and server logs.');return 1;}
 catch(\Throwable $e){$this->error($e::class===\RuntimeException::class?'Migration stopped: '.$e->getMessage():'Migration stopped; inspect server logs and rerun with the same source ID.');return 1;}
})->setAliases(['news:cms-bulk'])->purpose('Dry-run, resume or reconcile a large CMS archive with local uploads');

Artisan::command('news:objects-backup {--destination=} {--min-free-bytes=0}',function(){
 try{$reserve=(string)$this->option('min-free-bytes');if(!ctype_digit($reserve))throw new RuntimeException('Invalid disk reserve.');$count=app(\App\Console\NewsObjectBackup::class)->backup((string)$this->option('destination'),(int)$reserve);$this->info('Copied '.$count.' remote originals.');return 0;}
 catch(\Throwable $e){$this->error('Object backup failed; no complete backup may be claimed.');return 1;}
})->purpose('Copy private object originals into an empty operator backup directory');
Artisan::command('news:objects-restore {--directory=} {--execute}',function(){
 try{$count=app(\App\Console\NewsObjectBackup::class)->restore((string)$this->option('directory'),(bool)$this->option('execute'));$this->info(($this->option('execute')?'Restored ':'Would restore ').$count.' missing originals.');return 0;}
 catch(\Throwable $e){$this->error('Object restore stopped; verify the destination bucket and existing files.');return 1;}
})->purpose('Dry-run or restore private remote originals without overwriting different objects');
Artisan::command('news:assert-no-bulk',function(){
 foreach(Website::lazyById(100) as $site){
  $busy=app(CurrentSite::class)->run($site,fn()=>collect(\App\Import\BulkMigrationMonitor::all())->contains(fn($run)=>in_array($run['status'],['running','retrying'],true)));
  if($busy){$this->error('Pause the active bulk migration before backing up.');return 1;}
 }
 return 0;
})->purpose('Check that no recorded server-side bulk migration is writing');

Artisan::command('news:backup-destination',function(){
 try{$this->line(app(\App\Console\BackupDestination::class)->mode());return 0;}
 catch(\Throwable $e){$this->error('Invalid backup destination configuration.');return 1;}
})->purpose('Resolve configured encrypted backup destination');
Artisan::command('news:backup-upload {--name=} {--bytes=} {--sha256=} {--record} {--latest-only} {--generational}',function(){
 try{
  $name=(string)$this->option('name');$bytes=(string)$this->option('bytes');$sha=(string)$this->option('sha256');
  $record=(bool)$this->option('record');$generational=(bool)$this->option('generational');$latestOnly=(bool)$this->option('latest-only');$rotate=$latestOnly||$generational;
  if(!ctype_digit($bytes)||(int)$bytes<1||($latestOnly&&$generational)||($rotate&&!$record)||($record&&(config('remote.mode')||!\App\Console\BackupRotation::validName($name))))
   throw new RuntimeException('Invalid central backup upload options.');
  if($record&&$this->call('hosting:record-backup',['--archive'=>$name,'--sha256'=>$sha,'--bytes'=>$bytes])!==0)
   throw new RuntimeException('Local backup record rejected.');
  $key=app(\App\Console\BackupDestination::class)->upload($name,STDIN,(int)$bytes,$sha);
  if($record&&$this->call('hosting:record-backup',['--archive'=>$name,'--sha256'=>$sha,'--bytes'=>$bytes,'--offsite-verified'=>true])!==0)
   throw new RuntimeException('Verified backup record rejected.');
  $this->info('Verified encrypted object: '.$key);
  if($rotate){
   $result=app(\App\Console\BackupRotation::class)->pruneVerified($name,$sha,(int)$bytes,true,$generational);
   if($result['status']==='restore_required')$this->warn('Rotation deferred until a successful isolated restore is recorded in the active destination (generational mode).');
   else{$this->line('Superseded remote backups removed: '.$result['removed']);$this->line('BACKUP_ROTATION_COMPLETE');}
  }
  return 0;
 }catch(\Throwable $e){$this->error('Backup upload or retention did not complete; retain the local encrypted archive.');return 1;}
})->purpose('Upload and verify an encrypted host backup from standard input');

Artisan::command('news:backup-rotate {--name=} {--execute} {--generational}',function(){
 try{
  $name=(string)$this->option('name');$rotation=app(\App\Console\BackupRotation::class);
  $row=$rotation->recorded($name);
  // Reverify the actual current destination, not merely the historical ledger.
  app(\App\Console\BackupDestination::class)->verify($name,(int)$row->bytes,$row->sha256);
  $result=$rotation->pruneVerified($name,$row->sha256,(int)$row->bytes,(bool)$this->option('execute'),(bool)$this->option('generational'));
  $this->line(json_encode($result,JSON_THROW_ON_ERROR));
  if($result['status']==='complete')$this->line('BACKUP_ROTATION_COMPLETE');
  return $result['status']==='restore_required'?1:0;
 }catch(\Throwable){$this->error('Backup rotation refused or failed; preserve recovery copies.');return 1;}
})->purpose('Preview or prune recorded superseded backups after verifying their replacement');

Artisan::command('hosting:backup-superseded-check {--replacement=} {--archive=} {--sha256=}',function(){
 try{return app(\App\Console\BackupRotation::class)->supersededLocal((string)$this->option('replacement'),(string)$this->option('archive'),(string)$this->option('sha256'))?0:1;}
 catch(\Throwable){return 1;}
})->purpose('Check whether an exact older local encrypted archive is superseded by the verified replacement');

Artisan::command('news:recover-media {--domain=} {--owner=} {--media-root=} {--only-id=0} {--limit=0} {--min-free-mb=15360} {--execute}',function(){
 try{
  foreach(['domain','owner','media-root'] as $key)if(!$this->option($key))throw new \RuntimeException('Missing --'.$key);
  $site=Website::where('domain',strtolower($this->option('domain')))->firstOrFail();
  $owner=User::where('email',$this->option('owner'))->whereNull('suspended_at')->firstOrFail();
  if(!$site->members()->where('users.id',$owner->id)->wherePivot('role','owner')->exists())throw new \RuntimeException('Target owner required.');
  $limit=(int)$this->option('limit');$only=(int)$this->option('only-id');$minimum=(int)$this->option('min-free-mb');
  if($limit<0||$only<0||$minimum<15360)throw new \RuntimeException('Invalid recovery limits; minimum reserve is 15360 MB.');
  $execute=(bool)$this->option('execute');$root=(string)$this->option('media-root');
  if(!is_dir($root))throw new \RuntimeException('Source uploads directory unavailable.');
  $service=app(\App\Import\MigrationRecovery::class);
  app(CurrentSite::class)->run($site,function()use($service,$owner,$root,$execute,$limit,$only,$minimum){
   foreach(\App\Import\BulkMigrationMonitor::all() as $run)if(in_array($run['status'],['running','retrying'],true))throw new \RuntimeException('Stop active imports before recovery.');
   $scanned=0;$articles=0;$images=0;
   foreach($service->held() as $article){
    if($only&&(int)$article->legacy_id!==$only)continue;if($limit&&$scanned>=$limit)break;$scanned++;
    $found=$service->recover($article->id,$owner->id,$root,$execute,$minimum);
    if($found){$articles++;$images+=count($found);$this->line('Legacy '.$article->legacy_id.': '.count($found).' exact media references.');}
   }
   $this->info(($execute?'Recovered ':'Would recover ').$images.' references across '.$articles.' drafts; examined '.$scanned.'. All drafts remain held.');
  });return 0;
 }catch(\Throwable $e){$this->error($e::class===\RuntimeException::class?$e->getMessage():'Recovery stopped; inspect application logs.');return 1;}
})->purpose('Preview or restore exact missing local WordPress images without publishing');

Artisan::command('news:cleanup-missing-media {--domain=} {--owner=} {--execute} {--confirm-domain=}',function(){
 try{
  $site=Website::where('domain',strtolower((string)$this->option('domain')))->firstOrFail();
  $owner=User::where('email',$this->option('owner'))->whereNull('suspended_at')->firstOrFail();
  if(!$site->members()->where('users.id',$owner->id)->wherePivot('role','owner')->exists())throw new \RuntimeException('Target owner required.');
  if($this->option('execute')&&$this->option('confirm-domain')!==$site->domain)throw new \RuntimeException('Stop all target editing/imports and explicitly confirm the exact domain.');
  app(CurrentSite::class)->run($site,fn()=>app(\App\Import\MissingMediaCleanup::class)->run((bool)$this->option('execute'),fn($line)=>$this->line($line)));return 0;
 }catch(\Throwable $e){$this->error($e::class===\RuntimeException::class?$e->getMessage():'Cleanup stopped; inspect application logs.');return 1;}
})->purpose('Preview or remove unreferenced missing local media rows with private audit backup');

Artisan::command('platform:storage-inventory {--limit=3}',function(){
 $count=app(\App\Services\StorageInventory::class)->run((int)$this->option('limit'));$this->info('Measured '.$count.' publisher storage inventories. No media changed.');return 0;
});
\Illuminate\Support\Facades\Schedule::command('platform:storage-inventory')->everyMinute()->withoutOverlapping(10)->runInBackground();

Artisan::command('platform:remote-sync {--initialize : Initialize a fresh dedicated publisher database}',function(){
 try{app(\App\Hosting\RemoteAgent::class)->sync((bool)$this->option('initialize'));$this->info('Signed remote licence synchronized.');return 0;}
 catch(\Throwable $e){$this->error('Remote check-in failed. Confirm the configured origin, domain, token, signing key and local database. Existing lease retained.');return 1;}
});
\Illuminate\Support\Facades\Schedule::command('platform:remote-sync')->everyFiveMinutes()->when(fn()=>config('remote.mode'))->withoutOverlapping(5)->runInBackground();

Artisan::command('platform:remote-release',function(){
 try{$this->line(json_encode(app(\App\Hosting\RemoteOperations::class)->deployment(),JSON_THROW_ON_ERROR));return 0;}catch(\Throwable){$this->error('No verified release assignment.');return 1;}
});
Artisan::command('platform:remote-report {--image=} {--status=} {--backup-sha=}',function(){
 if(!config('remote.mode'))return 1;
 $d=[];$image=$this->option('image');$status=$this->option('status');$sha=$this->option('backup-sha');
 if($image){if(!\App\Hosting\RemoteOperations::validImage($image)||!in_array($status,['applied','failed','rolled_back'],true))return 1;$d+=['deployed_image'=>$image,'deployment_status'=>$status];}
 if($sha){if(!preg_match('/^[a-f0-9]{64}$/D',$sha))return 1;$d+=['backup_sha256'=>$sha,'backup_verified_at'=>now()->toIso8601String()];}
 if(!$d)return 1;app(\App\Hosting\RemoteOperations::class)->saveReport($d);return 0;
});

Artisan::command('platform:remote-update-preflight',function(){
 if(!config('remote.mode')||Website::count()!==1||Website::where('domain',config('remote.domain'))->whereNull('remote_server_id')->count()!==1){$this->error('Dedicated installation required.');return 1;}
 if(DB::table('wordpress_transfers')->whereIn('status',['preflight','importing'])->exists()||DB::table('wordpress_imports')->whereIn('status',['ready','running'])->exists()){$this->error('Pause and resolve active imports before updating.');return 1;}
 if($this->call('news:assert-no-bulk')!==0)return 1;
 $this->info('Dedicated deployment preflight passed.');return 0;
});

Artisan::command('platform:tenant-export {--domain=} {--directory=} {--confirm-inactive}',function(){
 try{if(!$this->option('confirm-inactive'))throw new RuntimeException('Explicit inactive, quiesced source confirmation required.');
  $r=app(\App\Hosting\TenantRelocation::class)->export((string)$this->option('domain'),(string)$this->option('directory'));$this->line(json_encode($r,JSON_THROW_ON_ERROR));return 0;
 }catch(\Throwable $e){$this->error('Tenant export stopped: '.$e->getMessage());return 1;}
});
Artisan::command('platform:tenant-restore {--domain=} {--directory=} {--manifest-sha=} {--execute} {--localize-objects}',function(){
 try{$r=app(\App\Hosting\TenantRelocation::class)->restore((string)$this->option('domain'),(string)$this->option('directory'),(string)$this->option('manifest-sha'),(bool)$this->option('execute'),(bool)$this->option('localize-objects'));$this->line(json_encode($r,JSON_THROW_ON_ERROR));return 0;}
 catch(\Throwable $e){$this->error('Tenant restore stopped: '.$e->getMessage());return 1;}
});

Artisan::command('platform:publisher-backup-upload {--domain=} {--name=} {--bytes=} {--sha256=} {--manifest-sha=} {--confirm-encrypted}',function(){
 try{
  if(!$this->option('confirm-encrypted'))throw new RuntimeException('Only upload an age-encrypted tenant snapshot.');
  $site=Website::where('domain',$this->option('domain'))->firstOrFail();$in=fopen('php://stdin','rb');
  try{$key=app(\App\Hosting\PublisherBackup::class)->upload($site,(string)$this->option('name'),$in,(int)$this->option('bytes'),(string)$this->option('sha256'),(string)$this->option('manifest-sha'));}finally{fclose($in);}
  $this->info('Encrypted archive upload verified: '.$key);return 0;
 }catch(\Throwable){$this->error('Tenant backup upload failed; retain the encrypted local archive.');return 1;}
});
Artisan::command('platform:publisher-backup-download {--domain=} {--record=} {--file=}',function(){
 $out=null;$file=(string)$this->option('file');
 try{
  $site=Website::where('domain',$this->option('domain'))->firstOrFail();$r=DB::table('publisher_backup_records')->where('website_id',$site->id)->where('id',(int)$this->option('record'))->first();
  if(!$r||!$file||is_link($file)||!is_dir(dirname($file))||str_starts_with((string)realpath(dirname($file)),base_path()))throw new RuntimeException('Use a new private file outside the app tree.');
  $free=disk_free_space(dirname($file));if($free===false||$free-$r->bytes<15*1024*1024*1024)throw new RuntimeException('Insufficient disk reserve.');
  umask(0077);$out=fopen($file,'xb');if(!$out)throw new RuntimeException('Cannot create download file.');
  app(\App\Hosting\PublisherBackup::class)->download($site,$r->id,$out);fclose($out);$out=null;
  if(!hash_equals($r->sha256,hash_file('sha256',$file)))throw new RuntimeException('Archive checksum mismatch.');
  $this->info('Verified encrypted archive downloaded. Manifest SHA-256: '.$r->manifest_sha256);return 0;
 }catch(\Throwable){if(is_resource($out))fclose($out);$this->error('Download failed; do not restore an incomplete file.');return 1;}
});

Artisan::command('hosting:issue-statements {--limit=100}',function(){
 $count=app(\App\Hosting\HostingBilling::class)->issueDue((int)$this->option('limit'));$this->info('Issued '.$count.' hosting statements. No payments collected.');return 0;
});
\Illuminate\Support\Facades\Schedule::command('hosting:issue-statements')->dailyAt('02:15')->timezone('UTC')->when(fn()=>!config('remote.mode'))->withoutOverlapping();
Artisan::command('hosting:provision {allocation} {--type=} {--location=} {--ssh-key=} {--execute} {--confirm-allocation=} {--reconcile}',function(){
 try{
  $id=(int)$this->argument('allocation');$execute=(bool)$this->option('execute');$reconcile=(bool)$this->option('reconcile');
  if($execute&&($reconcile||(string)$id!==(string)$this->option('confirm-allocation')))throw new RuntimeException('Explicit allocation confirmation required for a paid order.');
  $r=app(\App\Hosting\ProvisionVps::class)->run($id,(string)$this->option('type'),(string)$this->option('location'),(int)$this->option('ssh-key'),$execute,$reconcile);
  $this->line(json_encode($r,JSON_THROW_ON_ERROR));return 0;
 }catch(\Throwable $e){$this->error($e::class===RuntimeException::class?$e->getMessage():'Provisioning stopped; inspect the provider portal and retained request.');return 1;}
});

Artisan::command('platform:tenant-return-preflight {--domain=} {--directory=} {--manifest-sha=}',function(){
 try{
  $r=app(\App\Hosting\TenantRelocation::class)->restore((string)$this->option('domain'),(string)$this->option('directory'),(string)$this->option('manifest-sha'),false,true,true);
  $this->line(json_encode($r,JSON_THROW_ON_ERROR));return 0;
 }catch(\Throwable $e){$this->error('Return preflight stopped: '.$e->getMessage());return 1;}
})->purpose('Verify a remote snapshot and report central ID conflicts without importing data');

Artisan::command('platform:tenant-return {--domain=} {--directory=} {--manifest-sha=} {--execute} {--confirm-domain=} {--confirm-quiesced} {--reconcile-placeholder}',function(){
 try{
  $domain=(string)$this->option('domain');$execute=(bool)$this->option('execute');
  if($execute&&(!$this->option('confirm-quiesced')||$domain!==$this->option('confirm-domain')))throw new RuntimeException('Stop source and destination writers, take verified backups and confirm the exact domain.');
  $r=app(\App\Hosting\TenantRelocation::class)->returnToCentral($domain,(string)$this->option('directory'),(string)$this->option('manifest-sha'),$execute,(bool)$this->option('reconcile-placeholder'));
  $this->line(json_encode($r,JSON_THROW_ON_ERROR));return 0;
 }catch(\Throwable $e){$this->error('Return migration stopped: '.($e::class===RuntimeException::class?$e->getMessage():'Inspect private operator logs and reconcile before retrying.'));return 1;}
})->purpose('Dry-run or import a verified remote snapshot into an empty central publisher placeholder');

Artisan::command('hosting:issue-vps-statements {--limit=100}',function(){
 $count=app(\App\Hosting\VpsBilling::class)->issueDue((int)$this->option('limit'));$this->info('Issued '.$count.' dedicated VPS statements.');return 0;
});
\Illuminate\Support\Facades\Schedule::command('hosting:issue-vps-statements')->dailyAt('02:25')->timezone('UTC')->when(fn()=>!config('remote.mode'))->withoutOverlapping();
Artisan::command('hosting:health-scan',function(){app(\App\Hosting\HostingHealth::class)->scan();$this->info('Hosting health alerts refreshed.');return 0;});
\Illuminate\Support\Facades\Schedule::command('hosting:health-scan')->everyFiveMinutes()->when(fn()=>!config('remote.mode'))->withoutOverlapping();

Artisan::command('hosting:health-history',function(){app(\App\Hosting\HealthHistory::class)->capture();return 0;});
\Illuminate\Support\Facades\Schedule::command('hosting:health-history')->everyFifteenMinutes()->when(fn()=>!config('remote.mode'))->withoutOverlapping();
Artisan::command('hosting:deliver-alerts',function(){$this->info('Sent '.app(\App\Hosting\AlertDelivery::class)->deliver().' alert records.');return 0;});
\Illuminate\Support\Facades\Schedule::command('hosting:deliver-alerts')->everyFiveMinutes()->when(fn()=>!config('remote.mode')&&config('hosting.alerts_enabled'))->withoutOverlapping();
Artisan::command('hosting:record-backup {--archive=} {--sha256=} {--bytes=} {--offsite-verified}',function(){
 if(config('remote.mode'))return 1;
 $name=(string)$this->option('archive');$sha=(string)$this->option('sha256');$bytes=(string)$this->option('bytes');
 if(!preg_match('/^news-[0-9]{8}T[0-9]{6}Z-[a-f0-9]{16}\.tar\.age$/D',$name)||!preg_match('/^[a-f0-9]{64}$/D',$sha)||!ctype_digit($bytes)||(int)$bytes<1)return 1;
 $stamp=\Carbon\CarbonImmutable::createFromFormat('Ymd\THis\Z',substr($name,5,16),'UTC');
 if(!$stamp||$stamp->gt(now()->addMinutes(5)))return 1;
 $q=DB::table('hosting_backup_runs')->where('archive',$name);
 $old=$q->first();if($old&&(!hash_equals($old->sha256,$sha)||(int)$old->bytes!==(int)$bytes))return 1;
 if(!$old)DB::table('hosting_backup_runs')->insert(['archive'=>$name,'sha256'=>$sha,'bytes'=>(int)$bytes,'offsite_verified'=>(bool)$this->option('offsite-verified'),'captured_at'=>$stamp,'created_at'=>now(),'updated_at'=>now()]);
 elseif($this->option('offsite-verified'))$q->update(['offsite_verified'=>true,'updated_at'=>now()]);
 return 0;
})->purpose('Record an encrypted host backup after local or off-site verification');
Artisan::command('hosting:record-restore-check {--archive=} {--sha256=} {--confirm-isolated-restore}',function(){
 if(config('remote.mode')||!$this->option('confirm-isolated-restore'))return 1;
 return DB::table('hosting_backup_runs')->where('archive',(string)$this->option('archive'))->where('sha256',(string)$this->option('sha256'))->update(['restore_verified_at'=>now(),'updated_at'=>now()])===1?0:1;
})->purpose('Record a successful disposable restore rehearsal; does not restore the active installation');

Artisan::command('hosting:backup-retention-check {--archive=} {--sha256=}',function(){
 if(config('remote.mode'))return 1;
 return DB::table('hosting_backup_runs')->where('archive',(string)$this->option('archive'))->where('sha256',(string)$this->option('sha256'))->where('offsite_verified',true)->whereNotNull('restore_verified_at')->exists()?0:1;
})->purpose('Verify off-site and restore evidence before a local retention operation');

Artisan::command('hosting:collect-authorised-payments {--limit=30}',function(){
 $this->info('Submitted '.app(\App\Hosting\HostingAutopay::class)->collect((int)$this->option('limit')).' authorised payment attempts. Check settlement separately.');return 0;
});
\Illuminate\Support\Facades\Schedule::command('hosting:collect-authorised-payments')->everyFifteenMinutes()->when(fn()=>app(\App\Hosting\HostingAutopay::class)->mode()!==null)->withoutOverlapping(15)->runInBackground();

Artisan::command('commercial:subscription-lifecycle',function(){
 $this->info('Reviewed '.app(\App\Commercial\SubscriptionLifecycle::class)->tick().' subscription records.');return 0;
});
\Illuminate\Support\Facades\Schedule::command('commercial:subscription-lifecycle')->everyFifteenMinutes()->when(fn()=>app(\App\Commercial\SubscriptionLifecycle::class)->enabled())->withoutOverlapping(30)->runInBackground();
Artisan::command('commercial:deliver-notices',function(){$this->info('Delivered '.app(\App\Commercial\CustomerNotices::class)->deliver().' customer notices.');return 0;});
\Illuminate\Support\Facades\Schedule::command('commercial:deliver-notices')->everyMinute()->when(fn()=>!config('remote.mode')&&config('commercial.notifications_enabled'))->withoutOverlapping();


Artisan::command('platform:deployment-check {--launch}',function(){
 $report=app(\App\Hosting\DeploymentReadiness::class)->check((bool)$this->option('launch'));
 $this->line('Central '.$report['mode'].' configuration preflight (read-only)');
 foreach($report['errors'] as $message)$this->error($message);
 foreach($report['warnings'] as $message)$this->warn($message);
 $this->line('Manual acceptance still required: DNS/TLS, firewall, persistent volumes, database migrations, worker/scheduler, real email, provider sandbox, off-site restore and rollback.');
 $this->info($report['passed']?'Configuration checks passed; this is not launch approval.':'Configuration checks failed.');
 return $report['passed']?0:1;
})->purpose('Check central deployment configuration without revealing secrets or performing external actions');

Artisan::command('news:archive-release {--domain=} {--owner=} {--action=publish} {--limit=100} {--after=0} {--execute} {--confirm-domain=}',function(){
 try{
  $domain=(string)$this->option('domain');$execute=(bool)$this->option('execute');
  if($execute&&($domain===''||$domain!==$this->option('confirm-domain')))throw new RuntimeException('Confirm the exact publisher domain before writing.');
  if($execute&&$this->call('news:assert-no-bulk')!==0)return 1;
  $site=Website::where('domain',$domain)->firstOrFail();$owner=\App\Models\User::where('email',$this->option('owner'))->firstOrFail();
  $result=app(\App\Import\ArchiveRelease::class)->run($site,$owner,(string)$this->option('action'),(int)$this->option('limit'),(int)$this->option('after'),$execute);
  $this->line(json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));return 0;
 }catch(\Throwable $e){$this->error('Archive release stopped: '.($e::class===RuntimeException::class?$e->getMessage():$e::class));return 1;}
})->purpose('Preview or release unchanged clean archive drafts, or opt in bounded translation candidates');

Artisan::command('news:historical-translation-tick',function(){
 if(config('remote.mode')||\App\Editorial\StagingTranslationBudget::restricted())return 0;
 $service=app(\App\Services\HistoricalTranslationBatch::class);
 foreach(Website::where('active',true)->whereNull('remote_server_id')->lazyById(50) as $site){
  try{
   $limits=\App\Editorial\HistoricalBatchLimits::forSite($site);
   $pending=app(CurrentSite::class)->run($site,fn()=>\App\Models\AiUsage::where('historical_batch',true)->where('status','batch_pending')->whereNotNull('provider_batch_id')->distinct()->limit(10)->pluck('batch_group'));
   if(!$limits['enabled']&&$pending->isEmpty())continue;
   $owner=$site->members()->wherePivot('role','owner')->orderBy('users.id')->first();
   if(!$owner)continue;
   foreach($pending as $group){
    try{$service->collect($site,$owner,$group);}catch(\Throwable $e){\Illuminate\Support\Facades\Log::warning('Historical batch collection deferred',['website_id'=>$site->id,'group'=>$group,'exception'=>get_class($e)]);}
   }
   $limits=\App\Editorial\HistoricalBatchLimits::forSite($site->fresh());
   if(!$limits['enabled'])continue;
   $ready=app(CurrentSite::class)->run($site,fn()=>\App\Editorial\HistoricalBatchLimits::attemptsToday()<$limits['daily_translations']&&\App\Editorial\HistoricalBatchLimits::tokensToday()<$limits['daily_tokens']&&!\App\Models\AiUsage::whereIn('status',['batch_reserved','batch_submitting'])->exists()&&\App\Models\AiUsage::where('status','batch_pending')->distinct()->count('batch_group')<10);
   if($ready&&($limits['batch_size']===100||$pending->isEmpty())){$result=$service->submit($site,$owner,$limits['batch_size'],0,true);$this->line(json_encode(['website_id'=>$site->id,'selected'=>$result['selected'],'group'=>$result['group']],JSON_THROW_ON_ERROR));}
  }catch(\Throwable $e){\Illuminate\Support\Facades\Log::warning('Historical translation tick deferred',['website_id'=>$site->id,'exception'=>get_class($e)]);}
 }
 return 0;
})->purpose('Submit and collect opted-in historical translation batches, newest published first');
\Illuminate\Support\Facades\Schedule::command('news:historical-translation-tick')->everyFiveMinutes()->withoutOverlapping(60)->runInBackground();

Artisan::command('news:translation-batch {action=preview} {--domain=} {--owner=} {--limit=10} {--after=0} {--group=} {--provider-batch=} {--confirm-domain=}',function(){
 try{
  $domain=(string)$this->option('domain');$action=(string)$this->argument('action');
  if(!in_array($action,['preview','submit','status','collect','abandon-reserved','recovery-preview','recover-rejected'],true))throw new RuntimeException('Unknown batch action.');
  if(in_array($action,['submit','collect','abandon-reserved','recover-rejected'],true)&&($domain===''||$domain!==$this->option('confirm-domain')))throw new RuntimeException('Confirm the exact publisher domain.');
  $site=Website::where('domain',$domain)->firstOrFail();$owner=\App\Models\User::where('email',$this->option('owner'))->firstOrFail();
  $service=app(\App\Services\HistoricalTranslationBatch::class);
  $group=$this->option('group');
  $result=match($action){
   'preview','submit'=>$service->submit($site,$owner,(int)$this->option('limit'),(int)$this->option('after'),$action==='submit'),
   'status'=>$service->status($site,$owner,$group),
   'collect'=>$service->collect($site,$owner,(string)$group,$this->option('provider-batch')),
   'recovery-preview','recover-rejected'=>$service->recoverRejected($site,$owner,(string)$group,$action==='recover-rejected'),
   'abandon-reserved'=>$service->abandonReserved($site,$owner,(string)$group),
  };
  $this->line(json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));return 0;
 }catch(\Throwable $e){
  $this->error('Batch operation stopped: '.($e::class===RuntimeException::class?$e->getMessage():$e::class).'. Check local status before retrying; never resubmit an uncertain batch.');
  return 1;
 }
})->purpose('Preview, explicitly submit or reconcile historical OpenAI translation batches');


Artisan::command('news:public-read-audit {--domain=} {--edition=ne} {--analyze}',function(){
 try{
  $domain=strtolower(trim((string)$this->option('domain')));
  $edition=(string)$this->option('edition');
  if($domain===''||!in_array($edition,['ne','en'],true))throw new RuntimeException('Specify the publisher domain and edition ne or en.');
  $site=Website::where('domain',$domain)->where('active',true)->whereNull('remote_server_id')->firstOrFail();
  $result=app(\App\Editorial\PublicReadAudit::class)->run($site,$edition==='en',(bool)$this->option('analyze'));
  $this->line(json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
  return 0;
 }catch(\Throwable $e){
  $this->error('Read audit stopped: '.($e::class===RuntimeException::class?$e->getMessage():$e::class).'. No changes were requested; check the publisher, database and timeout.');
  return 1;
 }
})->purpose('Inspect tenant-scoped public feed PostgreSQL plans and existing indexes; read-only, optional bounded ANALYZE');


Artisan::command('news:feed-cache-check {--store= : Cache store to probe without changing configuration}',function(){
 $storeName=$this->option('store')?:config('lnn.public_feed_cache_store')?:config('cache.default');
 $key='public-feed:probe:'.bin2hex(random_bytes(16));$lock=null;$held=false;$cache=null;
 try{
  $cache=\Illuminate\Support\Facades\Cache::store($storeName);
  $start=hrtime(true);
  if(!$cache->put($key,'ok',15)||$cache->get($key)!=='ok')throw new \RuntimeException('Cache write/read mismatch');
  $roundTrip=round((hrtime(true)-$start)/1e6,3);
  $lock=$cache->lock($key.':lock',10);
  $held=$lock->get();
  if(!$held)throw new \RuntimeException('Cannot acquire probe lock');
  $contender=$cache->lock($key.':lock',10);
  if($contender->get()){$contender->release();throw new \RuntimeException('Probe lock did not exclude contender');}
  if(!$lock->release())throw new \RuntimeException('Cannot release probe lock');
  $held=false;
  $next=$cache->lock($key.':lock',10);
  if(!$next->get())throw new \RuntimeException('Cannot reacquire probe lock');
  if(!$next->release())throw new \RuntimeException('Cannot release reacquired probe lock');
  $cache->forget($key);
  $this->line(json_encode(['store'=>$storeName,'default_store'=>config('cache.default'),'configured_feed_store'=>config('lnn.public_feed_cache_store')?:config('cache.default'),'phpredis_loaded'=>extension_loaded('redis'),'write_read_ms'=>$roundTrip,'atomic_lock'=>'pass'],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT));
  return 0;
 }catch(\Throwable $e){
  // Connection exceptions can include credentials or network details.
  $this->error('Feed cache probe failed ('.$e::class.'). Check private Redis connectivity and configuration.');
  return 1;
 }finally{
  if($held&&$lock)try{$lock->release();}catch(\Throwable){}
  if($cache)try{$cache->forget($key);}catch(\Throwable){}
 }
})->purpose('Probe cache connectivity and lock exclusion with isolated expiring keys');


Artisan::command('news:prepare-ad-images {--domain=} {--limit=20} {--only-id=*} {--force}',function(){
 $site=Website::where('domain',strtolower((string)$this->option('domain')))->where('active',true)->firstOrFail();
 $limit=max(1,min(50,(int)$this->option('limit')));
 $ids=$this->option('only-id');
 if(count($ids)>50||array_filter($ids,fn($id)=>!ctype_digit((string)$id)||(int)$id<1)){$this->error('Use positive advertisement IDs.');return 1;}
 return app(CurrentSite::class)->run($site,function()use($limit,$ids){
  $errors=0;$processed=0;$seen=[];
  $design=app(\App\Themes\Design::class);
  if(!$ids && ($logo=$design->logo($design->current()))){
   try{$this->line('Publisher logo: '.\App\Editorial\AdImageDelivery::prepare($logo,(bool)$this->option('force'),true));}
   catch(\Throwable $e){$errors++;$this->error('Logo conversion failed; original preserved ('.get_class($e).').');}
  }
  $ads=\App\Models\Advertisement::visible()->with('media');
  if($ids)$ads->whereIn('id',array_map('intval',$ids));
  foreach($ads->lazyById(50) as $ad){
   if(!$ad->media||isset($seen[$ad->media_asset_id]))continue;
   $seen[$ad->media_asset_id]=true;
   if(!$this->option('force')&&(\App\Editorial\AdImageDelivery::manifest($ad->media)['variants']??[]))continue;
   if($processed++ >= $limit)break;
   try{$this->line('Advertisement '.$ad->id.': '.\App\Editorial\AdImageDelivery::prepare($ad->media,(bool)$this->option('force')));}
   catch(\Throwable $e){$errors++;$message=$e->getMessage();$safe=$e instanceof \RuntimeException && preg_match('/^(?:GIF |Invalid GIF|Truncated animation|All variants failed: |Unsupported advertisement|Insufficient derivative storage)/',$message)?$message:get_class($e);$this->error('Advertisement '.$ad->id.': conversion failed; original preserved ('.$safe.').');}
  }
  return $errors?1:0;
 });
})->purpose('Prepare smaller responsive animated WebP ads offline without changing originals or live campaign tracking');


Artisan::command('news:admin-query-plan {--domain=} {--search=} {--author=} {--article-id=} {--analyze}',function(){
 if(DB::connection()->getDriverName()!=='pgsql'){$this->error('This report requires PostgreSQL.');return 1;}
 $site=Website::where('domain',strtolower((string)$this->option('domain')))->where('active',true)->first();
 if(!$site){$this->error('Specify an active publisher domain.');return 1;}
 $search=(string)$this->option('search');$author=$this->option('author');$article=$this->option('article-id');
 if(mb_strlen($search)>100||array_filter([$author,$article],fn($id)=>$id!==null&&(!ctype_digit((string)$id)||(int)$id<1))){$this->error('Use a search of up to 100 characters and positive numeric IDs.');return 1;}
 if($author!==null&&!$site->members()->where('users.id',(int)$author)->exists()){$this->error('Author not found in publisher.');return 1;}
 return app(CurrentSite::class)->run($site,function()use($search,$author,$article){
  if($article!==null&&!\App\Models\Article::whereKey((int)$article)->exists()){$this->error('Article not found in publisher.');return 1;}
  $report=app(\App\Editorial\AdminQueryPlan::class)->run($search,$author===null?null:(int)$author,$article===null?null:(int)$article,(bool)$this->option('analyze'));
  $this->line(json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
  return collect($report)->contains(fn($row)=>isset($row['error']))?1:0;
 });
})->purpose('Inspect bounded tenant-scoped PostgreSQL admin SELECT plans; --analyze executes the SELECTs');

Artisan::command('news:prepare-admin-search {--install-extension}',function(){
 if(DB::connection()->getDriverName()!=='pgsql'){$this->error('PostgreSQL is required.');return 1;}
 try{
  return DB::transaction(function(){
   DB::statement('SET LOCAL lock_timeout = 3000');
   DB::statement('SET LOCAL statement_timeout = 120000');
   if($this->option('install-extension'))DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
   if(!DB::selectOne("SELECT 1 FROM pg_opclass WHERE opcname='gin_trgm_ops' AND pg_opclass_is_visible(oid) LIMIT 1")){
    $this->error('pg_trgm is not available on the search path. Ask your database administrator to enable it or run with --install-extension if authorised.');return 1;
   }
   DB::statement('CREATE INDEX IF NOT EXISTS articles_admin_title_trgm_idx ON articles USING gin (title gin_trgm_ops)');
   DB::statement('CREATE INDEX IF NOT EXISTS media_assets_admin_name_trgm_idx ON media_assets USING gin (name gin_trgm_ops)');
   $this->info('Admin headline and media name search indexes are ready.');
   return 0;
  });
 }catch(\Throwable){$this->error('Search index preparation failed. Check PostgreSQL permissions and locks; no partial index changes committed.');return 1;}
})->purpose('Optional maintenance-window creation of PostgreSQL substring search indexes');


Artisan::command('news:admin-counter-check {--domain=}',function(){
 $site=Website::where('domain',strtolower((string)$this->option('domain')))->where('active',true)->first();
 if(!$site){$this->error('Specify an active publisher domain.');return 1;}
 return app(CurrentSite::class)->run($site,function(){
  $service=app(\App\Editorial\NewsroomCounters::class);
  $start=hrtime(true);$live=$service->live();$liveMs=round((hrtime(true)-$start)/1e6,3);
  $start=hrtime(true);$first=$service->get();$firstMs=round((hrtime(true)-$start)/1e6,3);
  $start=hrtime(true);$second=$service->get();$secondMs=round((hrtime(true)-$start)/1e6,3);
  $this->line(json_encode(['live_ms'=>$liveMs,'first_read_ms'=>$firstMs,'second_read_ms'=>$secondMs,'live_counts'=>$live,'first_counts'=>$first,'second_counts'=>$second,'counts_match'=>$live===$first&&$first===$second],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
  return 0;
 });
})->purpose('Compare live and cached publisher newsroom counters without modifying articles');


Artisan::command('news:prune-public-images {--execute : Delete expired generated files}',function(){
 $this->line(json_encode(\App\Editorial\NewsImageIndex::prune((bool)$this->option('execute')),JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT));return 0;
})->purpose('Preview or prune disposable public WebP derivatives and expired image pointers');
\Illuminate\Support\Facades\Schedule::command('news:prune-public-images --execute')->dailyAt('03:50')->withoutOverlapping(120)->runInBackground();
Artisan::command('news:prune-admin-previews',function(){
 $this->info('Expired admin previews removed: '.app(\App\Editorial\AdminImagePreview::class)->prune());return 0;
})->purpose('Remove disposable admin thumbnails older than 14 days');
\Illuminate\Support\Facades\Schedule::command('news:prune-admin-previews')->dailyAt('03:40')->withoutOverlapping(30)->runInBackground();


Artisan::command('news:admin-preview-check {--domain=} {--limit=3}',function(){
 $site=Website::where('domain',strtolower((string)$this->option('domain')))->where('active',true)->first();
 if(!$site){$this->error('Specify an active publisher domain.');return 1;}
 $limit=max(1,min(5,(int)$this->option('limit')));
 return app(CurrentSite::class)->run($site,function()use($limit){
  $service=app(\App\Editorial\AdminImagePreview::class);$rows=[];
  foreach(\App\Models\Article::newsOnly()->whereNotNull('image_path')->latest('updated_at')->orderByDesc('id')->limit($limit)->get(['id','image_path']) as $article){
   try{
    $path=$article->image_path;$original=\App\Editorial\MediaObjects::disk($path)->size($path);
    $start=hrtime(true);$first=$service->response($path,160);$firstMs=round((hrtime(true)-$start)/1e6,3);
    $start=hrtime(true);$second=$service->response($path,160);$warmMs=round((hrtime(true)-$start)/1e6,3);
    if($first->headers->get('X-Admin-Preview')==='original-fallback'||$second->headers->get('X-Admin-Preview')==='original-fallback')throw new \RuntimeException('Derivative unavailable.');
    $bytes=$second->getFile()->getSize();
    $rows[]=['article_id'=>$article->id,'original_bytes'=>$original,'preview_bytes'=>$bytes,'saving_percent'=>$original>0?round(100*(1-$bytes/$original),2):null,'first_read_ms'=>$firstMs,'warm_read_ms'=>$warmMs];
   }catch(\Throwable){$rows[]=['article_id'=>$article->id,'error'=>'Preview unavailable'];}
  }
  $this->line(json_encode($rows,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
  return collect($rows)->contains(fn($row)=>isset($row['error']))?1:0;
 });
})->purpose('Measure up to five authorized publisher admin thumbnail samples; run as the web server user');

Artisan::command('news:worker-check',function(){
 $connection=DB::connection(config('queue.connections.database.connection'));
 $now=time();$queues=[];
 foreach(['news-ai','news-ai-auto'] as $queue){
  $q=$connection->table(config('queue.connections.database.table','jobs'))->where('queue',$queue);
  $oldest=(clone $q)->whereNull('reserved_at')->where('available_at','<=',$now)->min('available_at');
  $queues[$queue]=['ready'=>(clone $q)->whereNull('reserved_at')->where('available_at','<=',$now)->count(),'reserved'=>(clone $q)->whereNotNull('reserved_at')->count(),'delayed'=>(clone $q)->whereNull('reserved_at')->where('available_at','>',$now)->count(),'oldest_ready_seconds'=>$oldest===null?null:max(0,$now-(int)$oldest)];
 }
 $usage=DB::table('ai_usages')->whereIn('status',['queued','started'])->select('status',DB::raw('count(*) as total'))->groupBy('status')->pluck('total','status');
 $this->line(json_encode(['queues'=>$queues,'active_usage'=>$usage,'stale_queued'=>DB::table('ai_usages')->where('status','queued')->where('updated_at','<=',now()->subMinutes(30))->count(),'stale_started'=>DB::table('ai_usages')->where('status','started')->where('updated_at','<=',now()->subMinutes(5))->count()],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
 return 0;
})->purpose('Report local AI queue depth and stale usage counts without job payloads or credentials');


Artisan::command('news:recover-wordpress-categories {--domain=} {--province-only} {--execute}',function(){
 $site=Website::where('domain',strtolower((string)$this->option('domain')))->whereNull('remote_server_id')->where('active',true)->first();
 if(!$site){$this->error('Specify an active local publisher domain.');return 1;}
 $execute=(bool)$this->option('execute');$provinceOnly=(bool)$this->option('province-only');
 return app(CurrentSite::class)->run($site,function()use($site,$execute,$provinceOnly){
  $active=fn()=>\App\Models\WordPressTransfer::whereIn('status',['created','preflight','awaiting_approval','importing'])->exists();
  if($execute&&$active()){$this->error('Finish the active WordPress transfer before recovery.');return 1;}
  $report=['mode'=>$execute?'execute':'preview','province_only'=>$provinceOnly,'scanned'=>0,'articles_needing_categories'=>0,'articles_updated'=>0,'over_limit_assignments'=>0,'missing_assignments'=>[]];
  foreach(\App\Models\Article::whereNotNull('legacy_id')->select('id')->lazyById(100) as $candidate){
   $work=function()use($candidate,$execute,$provinceOnly,$site,$active,&$report){
    if($execute){Website::lockForUpdate()->findOrFail($site->id);if($active())throw new \RuntimeException('WordPress transfer started; recovery stopped.');}
    // Lock transfer items before the article, matching the transfer release path.
    $items=$execute?\App\Models\WordPressTransferItem::where('article_id',$candidate->id)->whereNull('released_at')->lockForUpdate()->get():collect();
    $q=\App\Models\Article::query();if($execute)$q->lockForUpdate();
    $a=$q->find($candidate->id);if(!$a||($a->legacy_data['source']??null)!=='wordpress')return;
    $report['scanned']++;
    $plan=\App\Import\WordPressCategories::plan($a->legacy_data,(int)$a->category_id,$a->additional_category_ids??[],$provinceOnly);
    $report['over_limit_assignments']+=$plan['overflow'];
    if(!$plan['missing'])return;
    $report['articles_needing_categories']++;
    foreach($plan['missing'] as $slug=>$names)$report['missing_assignments'][$slug]=($report['missing_assignments'][$slug]??0)+1;
    if(!$execute)return;
    $revision=$a->revision;
    $a->update(['additional_category_ids'=>\App\Import\WordPressCategories::apply($plan),'revision'=>$revision+1]);
    app(\App\Editorial\Workflow::class)->record($a,$a->status,null,'wordpress_category_recovery');
    foreach($items as $item)if($item->article_revision===$revision)$item->update(['article_revision'=>$a->revision]);
    $report['articles_updated']++;
   };
   if($execute)DB::transaction($work);else $work();
  }
  $this->line(json_encode($report,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
  return 0;
 });
})->purpose('Preview or append retained WordPress categories for one publisher; never modifies media or publication state');


Artisan::command('platform:central-media {--domain=} {--enable} {--disable}',function(){
 $enable=(bool)$this->option('enable');$disable=(bool)$this->option('disable');
 if($enable&&$disable){$this->error('Choose enable or disable.');return 1;}
 $host=\App\Editorial\CentralMedia::host();
 $collision=$host!==''&&Website::where('domain',$host)->exists();
 if($enable&&($host===''||$collision)){$this->error('Configure a distinct unused CENTRAL_MEDIA_HOST on the central installation first.');return 1;}
 $domain=strtolower(trim((string)$this->option('domain')));
 if(!$domain&&!$enable&&!$disable){
  $this->line(json_encode(['host'=>$host?:null,'host_collision'=>$collision,'edge_ttl'=>max(0,min(60,(int)config('lnn.news_image_cdn_ttl',0))),'publishers'=>Website::whereNull('remote_server_id')->orderBy('id')->get(['id','domain','active','publisher_profile'])->map(fn($site)=>['id'=>$site->id,'domain'=>$site->domain,'enabled'=>\App\Editorial\CentralMedia::enabled($site)])->all()],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));return 0;
 }
 $site=Website::where('domain',$domain)->whereNull('remote_server_id')->first();
 if(!$site||($enable&&!$site->active)){$this->error('Specify an eligible local publisher domain.');return 1;}
 if($enable||$disable){
  $site=DB::transaction(function()use($site,$enable){
   $fresh=Website::lockForUpdate()->findOrFail($site->id);abort_if($fresh->remote_server_id!==null||($enable&&!$fresh->active),409);
   $profile=$fresh->publisher_profile??[];$profile['central_media_enabled']=$enable;$fresh->update(['publisher_profile'=>$profile]);return $fresh;
  });
  \App\Editorial\PublicFeed::invalidate($site->id);
 }
 $this->line(json_encode(['host'=>$host?:null,'website_id'=>$site->id,'domain'=>$site->domain,'enabled'=>\App\Editorial\CentralMedia::enabled($site),'host_collision'=>$collision],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
 return 0;
})->purpose('Inspect or explicitly enable/disable central public media per local publisher');

Artisan::command('platform:cdn-purge-queue',function(){if(config('remote.mode')||!\Illuminate\Support\Facades\Schema::hasTable('cdn_purges'))return 0;$this->info('Purged '.app(\App\Hosting\CdnPurgeQueue::class)->process().' prefixes.');return 0;});
\Illuminate\Support\Facades\Schedule::command('platform:cdn-purge-queue')->everyMinute()->withoutOverlapping();

Artisan::command('platform:cdn-dns-queue',function(){if(config('remote.mode')||!\Illuminate\Support\Facades\Schema::hasTable('cdn_dns_jobs'))return 0;$this->info('DNS records provisioned or confirmed: '.app(\App\Hosting\CdnOperations::class)->processDns());return 0;});
Artisan::command('platform:cdn-health',function(){if(config('remote.mode')||!\Illuminate\Support\Facades\Schema::hasTable('cdn_settings'))return 0;$result=app(\App\Hosting\CdnOperations::class)->health();$this->info($result===null?'Not configured':($result?'Reachable':'Unreachable'));return $result===false?1:0;});
\Illuminate\Support\Facades\Schedule::command('platform:cdn-dns-queue')->everyMinute()->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('platform:cdn-health')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('platform:seed-cloud-hosting {--execute} {--publish}',function(){
 if(config('remote.mode')){$this->error('Central platform only.');return 1;}
 $this->table(['Tier','Cloud GiB','Hosting monthly pence'],collect(\App\Commercial\LaunchCatalogue::TIERS)->map(fn($t)=>[$t['name'],$t['storage'],$t['hosting']])->values()->all());
 if($this->option('publish')&&!$this->option('execute')){$this->error('--publish requires --execute.');return 1;}
 if(!$this->option('execute')){$this->info('Preview only. No writes.');return 0;}
 try{app(\App\Commercial\CloudHostingCatalogue::class)->seed((bool)$this->option('publish'));}
 catch(\Illuminate\Database\QueryException){$this->error('Database transaction failed. Review server logs.');return 1;}
 catch(\RuntimeException $e){$this->error($e->getMessage());return 1;}
 $this->info($this->option('publish')?'Cloud hosting offers activated for reviewed provisioning. Existing agreements unchanged.':'Cloud hosting drafts seeded. No activation.');
 return 0;
})->purpose('Seed and explicitly activate cloud-only managed hosting offers');

Artisan::command('cms:seed-blog-pilot {domain} {--execute} {--publish}',function(){
 if(config('remote.mode')){$this->error('Central platform only.');return 1;}
 $domain=strtolower(trim((string)$this->argument('domain')));
 $site=Website::where('domain',$domain)->where('website_type','blog')->whereNull('remote_server_id')->first();
 if(!$site||$site->search_indexing){$this->error('Choose an existing local blog pilot with search indexing disabled.');return 1;}
 if($this->option('publish')&&!$this->option('execute')){$this->error('--publish requires --execute.');return 1;}
 $samples=[
  ['page','home','The Open Notebook','An experimental blog about technology, learning and everyday ideas.','Welcome','This is demonstration content for testing the website CMS.'],
  ['page','about','About this blog','An independent test publication.','Our purpose','We are testing a structured content workflow, multilingual publishing and website design.'],
  ['post','first-post','Making time for learning','Small habits can make learning more manageable.','Start small','Set aside a short period to study a topic, make notes and revisit your progress. This sample article is for CMS testing.'],
  ['post','digital-notebook','Organising a digital notebook','A simple way to structure your ideas.','Build a system','Create a few clear categories, collect relevant notes and review them periodically. This is demonstration content.'],
 ];
 $this->table(['Type','Slug','Title'],array_map(fn($s)=>array_slice($s,0,3),$samples));
 if(!$this->option('execute')){$this->info('Preview only. No writes.');return 0;}
 try{
  DB::transaction(function()use($site,$samples){
   $fresh=Website::lockForUpdate()->findOrFail($site->id);
   if($fresh->website_type!=='blog'||$fresh->remote_server_id||$fresh->search_indexing)throw new \RuntimeException('Pilot website configuration changed.');
   app(\App\Tenancy\CurrentSite::class)->run($fresh,function()use($samples,$fresh){
    if(\App\Models\CmsEntry::exists())throw new \RuntimeException('Blog already contains entries. No existing content will be overwritten.');
    foreach($samples as [$type,$slug,$title,$summary,$heading,$body]){
     $data=\App\Cms\EntryData::validate($fresh,$type,['title'=>$title,'summary'=>$summary,'seo_description'=>$summary,'navigation'=>$type==='page'&&$slug!=='home','blocks'=>[['type'=>'text','heading'=>$heading,'text'=>$body]],'fields'=>$type==='post'?['author'=>'Demo editorial team']:[]]);
     \App\Models\CmsEntry::create(['type'=>$type,'locale'=>'en','slug'=>$slug,'draft'=>$data,'published'=>$this->option('publish')?$data:null,'revision'=>1,'published_at'=>$this->option('publish')?now():null]);
    }
   });
  },3);
 }catch(\Illuminate\Database\QueryException){$this->error('Database operation failed; no partial pilot content saved.');return 1;}
 catch(\RuntimeException $e){$this->error($e->getMessage());return 1;}
 $this->info('Blog pilot content seeded. No other website or licence modified.');return 0;
})->purpose('Seed four demonstration entries into an empty non-indexed blog pilot');

Artisan::command('news:incremental-status {--domain= : Exact existing publisher domain}',function(){
 $domain=strtolower(trim((string)$this->option('domain')));
 $site=Website::where('domain',$domain)->first();
 if(!$site||$site->remote_server_id||config('remote.mode')){$this->error('Specify a local central publisher domain.');return 1;}
 $data=app(CurrentSite::class)->run($site,function()use($site){
  $articles=\App\Models\Article::where('legacy_data->source','wordpress');
  return ['website_id'=>$site->id,'domain'=>$site->domain,'active'=>$site->active,'search_indexing'=>$site->search_indexing,'deployment_role'=>config('lnn.deployment_role'),'total_articles'=>\App\Models\Article::count(),'wordpress_articles'=>(clone $articles)->count(),'largest_surviving_wordpress_id'=>(clone $articles)->max('legacy_id'),'latest_legacy_publication'=>(clone $articles)->max('published_at'),'owners'=>$site->members()->wherePivot('role','owner')->whereNull('users.suspended_at')->pluck('users.email')->all(),'categories'=>\App\Models\Category::orderBy('slug')->get(['id','slug','name_en']),'checkpoints'=>collect(\App\Import\BulkMigrationMonitor::all())->map(fn($run)=>array_intersect_key($run,array_flip(['source_id','prefix','through','after','status','round','compare','audit','only_id','production_incremental','updated_at'])))->all(),'wordpress_connection_configured'=>getenv('WP_MIGRATION_DSN')!==false&&getenv('WP_MIGRATION_USER')!==false&&getenv('WP_MIGRATION_PASSWORD')!==false];
 });
 $this->line(json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
 $this->warn('Largest surviving ID is not proof of the original source high-water ID. Verify the original snapshot or completed checkpoint.');
 return 0;
})->purpose('Inspect one publisher for production incremental migration without writing data');

Artisan::command('platform:custom-domains-manifest',function(){
 try{
  $this->line(json_encode(app(\App\Tenancy\CustomDomains::class)->manifest(),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));return 0;
 }catch(\Throwable $e){$this->error('Custom domain reconciliation failed; keep the existing routing file.');return 1;}
})->purpose('Reconcile pending domain DNS and emit exact verified hostnames for the trusted host reconciler');
Artisan::command('platform:custom-domains-promote {id} {--token=}',function(){
 try{
  $token=(string)$this->option('token');$id=(string)$this->argument('id');
  if(!ctype_digit($id)||!preg_match('/^[a-f0-9]{48}$/D',$token))throw new \RuntimeException('Invalid connection confirmation.');
  app(\App\Tenancy\CustomDomains::class)->promote((int)$id,$token);$this->info('Custom domain activated. Review external integrations and enable indexing after acceptance.');return 0;
 }catch(\Throwable $e){$this->error('Custom domain promotion refused; existing hostname remains active.');return 1;}
})->purpose('Internal host-reconciler action: promote after a trusted local HTTPS probe');
