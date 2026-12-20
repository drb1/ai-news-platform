<?php
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('testing'))throw new RuntimeException('Test fixtures require testing environment.');
$site=\App\Models\Website::where('domain','127.0.0.1')->firstOrFail();
$site->update(['social_links'=>array_replace($site->social_links??[],['facebook'=>'https://www.facebook.com/example','youtube'=>'https://www.youtube.com/@example'])]);
$user=\App\Models\User::create(['name'=>'CI Editor','email'=>'ci-editor@example.test','password'=>'CI-only-password-123']);
$site->members()->attach($user->id,['role'=>'owner']);
app(\App\Tenancy\CurrentSite::class)->run($site,function()use($site,$user){
 $path='sites/'.$site->id.'/library/browser-test.webp';\Illuminate\Support\Facades\Storage::disk('local')->put($path,file_get_contents(public_path('images/lnn-round-logo.webp')));
 $asset=\App\Models\MediaAsset::create(['user_id'=>$user->id,'name'=>'Browser test image','path'=>$path,'alt_text'=>'Browser test image']);
 $a=\App\Models\Article::create(['title'=>'Browser test article','source_language'=>'en','body'=>'<h2>Heading</h2><p>First paragraph.</p><p>Last paragraph.</p>','body_format'=>'html','status'=>'published','published_at'=>now()->subMinute(),'slug'=>'browser-test-article','category_id'=>\App\Models\Category::firstOrFail()->id,'user_id'=>$user->id,'image_path'=>$path,'inline_media'=>[['asset_id'=>$asset->id,'after'=>2,'caption_en'=>'Inline photo']]]);

 // Real portrait ad fixture: verify the actual published article rail in the browser.
 $adPath='sites/'.$site->id.'/library/browser-sidebar-portrait.png';
 \Illuminate\Support\Facades\Storage::disk('local')->put($adPath,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAB4AAABaCAIAAAAgm3GPAAAAOUlEQVR4nO3MMQEAAAgDIDW50X0tsA8C0LUVMqlYrVar1Wq1Wq1Wq9VqtVqtVqvVarVarVar1Wr1d17fATQh7O+oAAAAAElFTkSuQmCC'));
 $adAsset=\App\Models\MediaAsset::create(['user_id'=>$user->id,'name'=>'Sidebar portrait creative','path'=>$adPath]);
 \App\Models\Advertisement::create(['name'=>'Browser sidebar campaign','media_asset_id'=>$adAsset->id,'placement'=>'article_vertical','destination'=>'https://example.test','active'=>true,'starts_at'=>now()->subMinute()]);
 $settings=array_replace(app(\App\Themes\Design::class)->defaults(),['vertical_slots'=>['article_vertical']]);
 \App\Models\WebsiteDesign::create(['draft'=>$settings,'published'=>$settings,'revision'=>1,'published_at'=>now()]);

 // Real bilingual homepage fixtures for headline overflow regression.
 foreach ([
  'en'=>'London community organisations announce new education, employment, housing and wellbeing initiatives for families across the United Kingdom, with additional services and practical guidance for residents throughout the coming months',
  'ne'=>'बेलायतमा बसोबास गर्ने नेपाली समुदायका परिवारहरूका लागि शिक्षा, रोजगारी, स्वास्थ्य तथा आवाससम्बन्धी नयाँ कार्यक्रम र सेवाहरू सञ्चालन गर्ने स्थानीय संस्थाहरूको संयुक्त घोषणा'
 ] as $language=>$headline) {
  \App\Models\Article::create(['title'=>$headline,'source_language'=>$language,'body'=>'Headline layout regression fixture.','body_format'=>'plain','status'=>'published','published_at'=>now()->subSeconds(10),'slug'=>'browser-long-headline-'.$language,'category_id'=>\App\Models\Category::firstOrFail()->id,'user_id'=>$user->id,'image_path'=>$path]);
 }
 // Nepali homepage ticker needs at least two real, visible stories in its own edition.
 \App\Models\Article::create(['title'=>'समुदायको नयाँ कार्यक्रमबारे स्थानीय समाचार र आगामी कार्यक्रमको जानकारी','source_language'=>'ne','body'=>'Ticker regression fixture.','body_format'=>'plain','status'=>'published','published_at'=>now()->subMinutes(2),'slug'=>'browser-ticker-ne','category_id'=>\App\Models\Category::firstOrFail()->id,'user_id'=>$user->id,'image_path'=>$path]);
});
// Standalone customer for real session-activity browser checks.
\App\Models\CustomerAccount::create(['name'=>'CI Customer','email'=>'ci-customer@example.test','password'=>'CI-customer-password-123']);
// Public marketing fixture; only the disposable browser test database.
app(\Database\Seeders\CommercialCatalogueV2Seeder::class)->run(true,true);
