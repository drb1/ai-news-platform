<?php
// Explicitly restricted to the disposable production-image smoke database.
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Article,Category,Licence,Organisation,Plan,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\DB;

if(getenv('CONCURRENT_ACCEPTANCE_DISPOSABLE')!=='true'||DB::connection()->getDriverName()!=='pgsql'||DB::connection()->getDatabaseName()!=='news_ci'||config('database.connections.pgsql.host')!=='news-db'||config('remote.mode'))throw new RuntimeException('Disposable smoke database required.');
$mode=$argv[1]??'';
if($mode==='seed'){
 if(Website::count()!==0||DB::table('articles')->count()!==0)throw new RuntimeException('Expected empty publisher database.');
 $plan=Plan::where('code','essential')->where('active',true)->sole();
 foreach(['alpha','beta'] as $key){
  $org=Organisation::create(['name'=>ucfirst($key).' concurrency news','slug'=>'concurrency-'.$key]);
  $provider=$key==='alpha'?'google':'facebook';
  $site=Website::create(['organisation_id'=>$org->id,'name'=>$org->name,'domain'=>$key.'.sites.example.test','active'=>true,'integration_secrets'=>[$provider.'_client_id'=>$key.'-ci-client',$provider.'_client_secret'=>'disposable-ci-only']]);
  Licence::create(['organisation_id'=>$org->id,'plan_id'=>$plan->id,'kind'=>'lifetime','status'=>'active','starts_at'=>now(),'ai_mode'=>'disabled']);
  $owner=User::create(['name'=>ucfirst($key).' CI author','email'=>$key.'-concurrency@example.test','password'=>\Illuminate\Support\Str::random(40)]);
  $site->members()->attach($owner->id,['role'=>'owner']);
  app(CurrentSite::class)->run($site,function()use($key,$owner){
   $category=Category::create(['slug'=>'workload','name_ne'=>'समाचार','name_en'=>'Workload']);
   $common=['category_id'=>$category->id,'user_id'=>$owner->id,'body'=>'Synthetic concurrent visitor acceptance story.','status'=>'published'];
   for($i=0;$i<64;$i++)Article::create($common+['slug'=>$key.'-archive-'.$i,'title'=>ucfirst($key).' workload archive '.$i,'source_language'=>$i%2?'en':'ne','published_at'=>now()->subDays(5)->addSeconds($i)]);
   Article::create($common+['slug'=>'shared-english','title'=>ucfirst($key).' exclusive English marker','source_language'=>'en','published_at'=>now()->subMinute()]);
   Article::create($common+['slug'=>'shared-nepali','title'=>ucfirst($key).' exclusive Nepali marker','source_language'=>'ne','published_at'=>now()->subMinute()]);
   Article::create($common+['slug'=>$key.'-only','title'=>ucfirst($key).' private tenant marker','source_language'=>'en','published_at'=>now()->subDays(2)]);
  });
 }
 if(Website::count()!==2||DB::table('articles')->count()!==134)throw new RuntimeException('Incomplete concurrent reader fixtures.');
 echo "Seeded 134 published articles across two disposable publishers.\n";
}elseif($mode==='verify'){
 foreach(['alpha','beta'] as $key){
  $site=Website::where('domain',$key.'.sites.example.test')->sole();
  foreach(['shared-english','shared-nepali'] as $slug){
   $views=DB::table('articles')->where('website_id',$site->id)->where('slug',$slug)->value('views');
   if((int)$views!==8)throw new RuntimeException($key.' '.$slug.' expected eight recorded views; got '.$views);
  }
 }
 if(DB::table('articles')->count()!==134)throw new RuntimeException('Unexpected content mutation.');
 if(DB::table('ai_usages')->count()!==0||DB::table('hosting_payment_attempts')->count()!==0||DB::table('hosting_provision_requests')->count()!==0)throw new RuntimeException('Unexpected paid-operation record.');
 echo "Verified exact per-tenant article view increments and no paid operation records.\n";
}else throw new RuntimeException('Use seed or verify.');
