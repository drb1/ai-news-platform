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
// Separate publisher exercises simultaneous sticky banner and portrait video without
// changing the other browser tests' primary publisher advertisements.
$stickySite=\App\Models\Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Sticky Ads','domain'=>'sticky-ads.localhost','active'=>true]);
$stickySite->members()->attach($user->id,['role'=>'owner']);
app(\App\Tenancy\CurrentSite::class)->run($stickySite,function()use($stickySite,$user){
 $category=\App\Models\Category::create(['slug'=>'news','name_en'=>'News','name_ne'=>'समाचार']);
 \App\Models\Article::create(['title'=>'Sticky article test','source_language'=>'en','body'=>str_repeat('<p>This news story has enough content to verify that both advertising placements remain visible while the reader scrolls through the article.</p>',35),'body_format'=>'html','status'=>'published','published_at'=>now()->subMinute(),'slug'=>'sticky-article','category_id'=>$category->id,'user_id'=>$user->id]);
 foreach ([
  ['article_vertical','sticky-portrait.webm','GkXfo59ChoEBQveBAULygQRC84EIQoKEd2VibUKHgQJChYECGFOAZwEAAAAAAAI5EU2bdLpNu4tTq4QVSalmU6yBoU27i1OrhBZUrmtTrIHWTbuMU6uEElTDZ1OsggEjTbuMU6uEHFO7a1OsggIj7AEAAAAAAABZAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAVSalmsCrXsYMPQkBNgIxMYXZmNjEuNy4xMDNXQYxMYXZmNjEuNy4xMDNEiYhAgsAAAAAAABZUrmvIrgEAAAAAAAA/14EBc8WIv0yrTDzJgoOcgQAitZyDdW5kiIEAhoVWX1ZQOIOBASPjg4QL68IA4JCwgSi6gXiagQJVsIRVuYEBElTDZ/tzc59jwIBnyJlFo4dFTkNPREVSRIeMTGF2ZjYxLjcuMTAzc3PWY8CLY8WIv0yrTDzJgoNnyKFFo4dFTkNPREVSRIeUTGF2YzYxLjE5LjEwMSBsaWJ2cHhnyKFFo4hEVVJBVElPTkSHkzAwOjAwOjAwLjYwMDAwMDAwMAAfQ7Z1++eBAKPGgQAAgPADAJ0BKigAeAAARwiFhYiFhIgCAgJ1qgP4AgbBLNPqHDhw4cOHDhkA/v9NEv/8WFfxYV/FhX/xYV/8/M7txfzmAKOWgQDIANEBAAUQrAAYABhYL/QACJeYAKOWgQGQANEBAAUQrAAYABhYL/QACJeYABxTu2uRu4+zgQC3iveBAfGCAaPwgQM='],
  ['article_top','sticky-top.png','iVBORw0KGgoAAAANSUhEUgAAAHgAAAAKCAIAAADw7A1PAAAAMklEQVR4nGNQCGgYRXRADAPughGCRgN6NKCHFxoN6NGAHl5oNKBHA3p4odGAHg3o4YUAPd5lPbi9HAIAAAAASUVORK5CYII=']
 ] as [$placement,$filename,$data]){
  $path='sites/'.$stickySite->id.'/library/'.$filename;
  \Illuminate\Support\Facades\Storage::disk('local')->put($path,base64_decode($data));
  $asset=\App\Models\MediaAsset::create(['user_id'=>$user->id,'name'=>$filename,'path'=>$path]);
  \App\Models\Advertisement::create(['name'=>$filename,'media_asset_id'=>$asset->id,'placement'=>$placement,'destination'=>'https://example.test','active'=>true,'starts_at'=>now()->subMinute()]);
  if($placement==='article_top')for($i=2;$i<=4;$i++)\App\Models\Advertisement::create(['name'=>'Sticky top '.$i,'media_asset_id'=>$asset->id,'placement'=>$placement,'destination'=>'https://example.test','active'=>true,'starts_at'=>now()->subMinute()]);
 }
 $settings=array_replace(app(\App\Themes\Design::class)->defaults(),['slots'=>['article_top','article_bottom'],'vertical_slots'=>['article_vertical']]);
 \App\Models\WebsiteDesign::create(['draft'=>$settings,'published'=>$settings,'revision'=>1,'published_at'=>now()]);
});
// Independent left and right campaigns verify dual rails and responsive placement.
$dualSite=\App\Models\Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Dual Ads','domain'=>'dual-ads.localhost','active'=>true]);
$dualSite->members()->attach($user->id,['role'=>'owner']);
app(\App\Tenancy\CurrentSite::class)->run($dualSite,function()use($dualSite,$site,$stickySite,$user){
 $category=\App\Models\Category::create(['slug'=>'news','name_en'=>'News','name_ne'=>'समाचार']);
 \App\Models\Article::create(['title'=>'Dual sidebar story','source_language'=>'en','body'=>str_repeat('<p>A long story lets readers scroll while both portrait advertisements remain alongside the article on desktop.</p>',45),'body_format'=>'html','status'=>'published','published_at'=>now()->subMinute(),'slug'=>'dual-sidebar-story','category_id'=>$category->id,'user_id'=>$user->id]);
 $storage=\Illuminate\Support\Facades\Storage::disk('local');
 foreach([
  ['article_vertical_left','left-portrait.png','sites/'.$site->id.'/library/browser-sidebar-portrait.png'],
  ['article_vertical','right-portrait.webm','sites/'.$stickySite->id.'/library/sticky-portrait.webm']
 ] as [$placement,$filename,$source]){
  $path='sites/'.$dualSite->id.'/library/'.$filename;
  $storage->put($path,$storage->get($source));
  $asset=\App\Models\MediaAsset::create(['user_id'=>$user->id,'name'=>$filename,'path'=>$path]);
  \App\Models\Advertisement::create(['name'=>$filename,'media_asset_id'=>$asset->id,'placement'=>$placement,'destination'=>'https://example.test','active'=>true,'starts_at'=>now()->subMinute()]);
 }
 $settings=array_replace(app(\App\Themes\Design::class)->defaults(),['vertical_slots'=>['article_vertical_left','article_vertical']]);
 \App\Models\WebsiteDesign::create(['draft'=>$settings,'published'=>$settings,'revision'=>1,'published_at'=>now()]);
});
// Standalone customer for real session-activity browser checks.
\App\Models\CustomerAccount::create(['name'=>'CI Customer','email'=>'ci-customer@example.test','password'=>'CI-customer-password-123']);
// Public marketing fixture; only the disposable browser test database.
app(\Database\Seeders\CommercialCatalogueV2Seeder::class)->run(true,true);

// Separate banner-layout publishers so visual tests never alter existing design fixtures.
foreach(['featured_stack','featured_mosaic'] as $layout){
 $bannerSite=\App\Models\Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Featured banner','domain'=>str_replace('_','-',$layout).'.localhost','active'=>true]);
 app(\App\Tenancy\CurrentSite::class)->run($bannerSite,function()use($bannerSite,$user,$layout){
  $category=\App\Models\Category::create(['slug'=>'news','name_en'=>'News','name_ne'=>'समाचार']);
  foreach(['ne','en'] as $language)foreach([1,2,3] as $i){
   $path="sites/{$bannerSite->id}/articles/banner-$language-$i.webp";
   \Illuminate\Support\Facades\Storage::disk('local')->put($path,file_get_contents(public_path('images/lnn-round-logo.webp')));
   \App\Models\Article::create(['title'=>$language==='en'?"Featured news $i — a longer headline that must wrap naturally on a small mobile screen":"प्रमुख समाचार $i — स्थानीय समुदायका नयाँ कार्यक्रम र गतिविधिबारे विस्तृत जानकारी",'source_language'=>$language,'body'=>'Banner fixture','status'=>'published','published_at'=>now()->subMinutes($i),'slug'=>"banner-$language-$i",'category_id'=>$category->id,'user_id'=>$user->id,'image_path'=>$path]);
  }
  $settings=array_replace(app(\App\Themes\Design::class)->defaults(),['headline_layout'=>$layout]);
  \App\Models\WebsiteDesign::create(['draft'=>$settings,'published'=>$settings,'revision'=>1,'published_at'=>now()]);
 });
}
