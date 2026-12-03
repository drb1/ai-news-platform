<?php
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('testing'))throw new RuntimeException('Test fixtures require testing environment.');
$site=\App\Models\Website::where('domain','127.0.0.1')->firstOrFail();
$user=\App\Models\User::create(['name'=>'CI Editor','email'=>'ci-editor@example.test','password'=>'CI-only-password-123']);
$site->members()->attach($user->id,['role'=>'owner']);
app(\App\Tenancy\CurrentSite::class)->run($site,function()use($site,$user){
 $path='sites/'.$site->id.'/library/browser-test.webp';\Illuminate\Support\Facades\Storage::disk('local')->put($path,file_get_contents(public_path('images/lnn-round-logo.webp')));
 $asset=\App\Models\MediaAsset::create(['user_id'=>$user->id,'name'=>'Browser test image','path'=>$path,'alt_text'=>'Browser test image']);
 $a=\App\Models\Article::create(['title'=>'Browser test article','source_language'=>'en','body'=>'<h2>Heading</h2><p>First paragraph.</p><p>Last paragraph.</p>','body_format'=>'html','status'=>'published','published_at'=>now()->subMinute(),'slug'=>'browser-test-article','category_id'=>\App\Models\Category::firstOrFail()->id,'user_id'=>$user->id,'image_path'=>$path,'inline_media'=>[['asset_id'=>$asset->id,'after'=>2,'caption_en'=>'Inline photo']]]);
});