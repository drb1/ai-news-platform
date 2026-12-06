<?php
// CI-only fixtures for a populated, encrypted backup and independent restore.
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Article,MediaAsset,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\{DB,Storage};

if(getenv('RECOVERY_ACCEPTANCE_DISPOSABLE')!=='true'||DB::connection()->getDriverName()!=='pgsql'||config('remote.mode'))throw new RuntimeException('Disposable recovery fixture required.');
$mode=$argv[1]??'';
$db=DB::connection()->getDatabaseName();$host=config('database.connections.pgsql.host');
if(($mode==='seed'&&($db!=='news_ci'||$host!=='news-db'))||($mode==='verify'&&($db!=='restore_check'||$host!=='127.0.0.1'))||!in_array($mode,['seed','verify'],true))throw new RuntimeException('Unexpected recovery database.');
if(Website::count()!==2||DB::table('articles')->count()!==134)throw new RuntimeException('Expected concurrent reader fixtures.');
foreach(['alpha','beta'] as $key){
 $site=Website::where('domain',$key.'.sites.example.test')->sole();
 $path='sites/'.$site->id.'/library/recovery-'.$key.'.webp';
 $expected=file_get_contents(public_path('images/lnn-round-logo.webp'));
 if($mode==='seed'){
  $site->update(['integration_secrets'=>['google_client_id'=>'synthetic-'.$key.'-recovery']]);
  app(CurrentSite::class)->run($site,function()use($site,$key,$path,$expected){
   Storage::disk('local')->put($path,$expected);
   $article=Article::where('slug','shared-english')->sole();
   $asset=MediaAsset::create(['user_id'=>$article->user_id,'name'=>'Recovery '.$key,'path'=>$path]);
   $article->update(['image_path'=>$path,'inline_media'=>[['asset_id'=>$asset->id,'after'=>1]]]);
  });
 }else{
  if(($site->integration_secrets['google_client_id']??null)!=='synthetic-'.$key.'-recovery')throw new RuntimeException('Encrypted credentials could not be recovered.');
  app(CurrentSite::class)->run($site,function()use($path,$expected){
   $article=Article::where('slug','shared-english')->sole();
   $asset=MediaAsset::findOrFail($article->inline_media[0]['asset_id']);
   if($article->image_path!==$path||$asset->path!==$path||(int)$article->views!==8||!hash_equals(hash('sha256',$expected),hash_file('sha256','/recovery/private/'.$path)))throw new RuntimeException('Restored article/media integrity mismatch.');
   if((int)Article::where('slug','shared-nepali')->sole()->views!==8)throw new RuntimeException('Restored view count mismatch.');
  });
 }
}
if(DB::table('media_assets')->count()!==2)throw new RuntimeException('Incorrect media count.');
if(DB::table('hosting_payment_attempts')->exists()||DB::table('ai_usages')->exists())throw new RuntimeException('Unexpected paid operation.');
echo $mode==="seed"?"Populated recovery fixtures created.\n":"Recovered both publishers, 134 articles, two media originals, view counts and encrypted credentials.\n";
