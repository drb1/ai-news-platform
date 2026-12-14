<?php
namespace Tests\Feature;

use App\Cms\{ContentLanguage,ContentTranslation};
use App\Commercial\{LaunchCatalogue,PublisherPackageQuote};
use App\Models\{CmsEntry,GlobalAiSetting,Licence,Organisation,Plan,User,Website};
use App\Tenancy\CurrentSite;
use Database\Seeders\CommercialCatalogueV2Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;

final class MultilingualBlogPilotTest extends TestCase{
 use RefreshDatabase;
 public function test_cloud_offers_do_not_replace_existing_hosting_records():void{
  config(['remote.mode'=>false]);
  app(CommercialCatalogueV2Seeder::class)->run(true);
  $old=LaunchCatalogue::bundles()->first();
  $this->artisan('platform:seed-cloud-hosting')->assertExitCode(0);
  $this->assertSame('local',LaunchCatalogue::bundles()->first()['storage_type']);
  $this->artisan('platform:seed-cloud-hosting',['--execute'=>true])->assertExitCode(0);
  $this->assertSame('local',LaunchCatalogue::bundles()->first()['storage_type']);
  $this->artisan('platform:seed-cloud-hosting',['--execute'=>true,'--publish'=>true])->assertExitCode(0);
  $bundles=LaunchCatalogue::bundles();
  $this->assertSame(['cloud','cloud','cloud'],$bundles->pluck('storage_type')->all());
  $this->assertSame([5,20,50],$bundles->pluck('storage')->all());
  $this->assertSame([950,1950,3950],$bundles->pluck('monthly')->all());
  $this->assertSame([9500,19500,39500],$bundles->pluck('annual')->all());
  $this->assertSame('local',PublisherPackageQuote::build($old['prices']['monthly']->id,$old['hosting']->id,'monthly')['hosting']['storage_policy']['type']);
  $cloud=$bundles->first();
  $this->assertSame('cloud',PublisherPackageQuote::build($cloud['prices']['monthly']->id,$cloud['hosting']->id,'monthly')['hosting']['storage_policy']['type']);
 }
 public function test_blog_translation_is_metered_and_requires_explicit_publication():void{
  config(['remote.mode'=>false,'lnn.platform_host'=>'admin.example.test','reader.captcha_enabled'=>false]);
  app(CommercialCatalogueV2Seeder::class)->run(true,true);
  $setting=GlobalAiSetting::findOrFail(1);$settings=$setting->settings;$settings['enabled']=true;$settings['openai_key']='fixture-only-key';$setting->settings=$settings;$setting->save();
  $org=Organisation::create(['slug'=>'blog-pilot','name'=>'Blog Pilot']);
  $plan=Plan::where('code',LaunchCatalogue::PREFIX.'managed-starter')->firstOrFail();
  Licence::create(['organisation_id'=>$org->id,'plan_id'=>$plan->id,'kind'=>'subscription','status'=>'active','starts_at'=>now()->subDay(),'ends_at'=>now()->addMonth(),'ai_mode'=>'gateway']);
  DB::table('publisher_ai_policies')->insert(['organisation_id'=>$org->id,'daily_units'=>100,'monthly_units'=>3000,'prepaid_required'=>true,'created_at'=>now(),'updated_at'=>now()]);
  $site=Website::create(['organisation_id'=>$org->id,'name'=>'Blog Pilot','domain'=>'blog-pilot.example.test','website_type'=>'blog','active'=>true,'search_indexing'=>false]);
  $owner=User::create(['name'=>'Blog Owner','email'=>'blog-owner@example.test','password'=>'fixture-password']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  $this->actingAs($owner,'web')->withSession(['publisher_session_version'=>(int)$owner->session_version]);
  $url='http://'.$site->domain;
  $payload=['type'=>'post','locale'=>'en','slug'=>'first-post','revision'=>1,'action'=>'publish','title'=>'First post','summary'=>'Welcome','blocks'=>[['type'=>'cta','heading'=>'Read more','text'=>'Learn something new','label'=>'Explore','link'=>'/site/en/post']],'fields'=>['author'=>'Editor']];
  $this->post($url.'/newsroom/website/entries',$payload)->assertRedirect();
  $source=app(CurrentSite::class)->run($site,fn()=>CmsEntry::firstOrFail());
  $this->get($url.'/site/en/post/first-post')->assertOk()->assertSee('First post');
  Http::fake(['https://api.openai.com/v1/responses'=>Http::response(['status'=>'completed','output'=>[['content'=>[['type'=>'output_text','text'=>json_encode(['title'=>'Premier article','summary'=>'Bienvenue','b0_heading'=>'Lire la suite','b0_text'=>'Apprendre','b0_label'=>'Explorer'])]]]],'usage'=>['input_tokens'=>100,'output_tokens'=>100]],200)]);
  $this->post($url.'/newsroom/website/entries/'.$source->id.'/translate',['target_locale'=>'fr','revision'=>1])->assertOk()->assertSee('Premier article');
  $this->assertDatabaseCount('cms_entries',1);
  $this->assertDatabaseHas('global_ai_requests',['organisation_id'=>$org->id,'kind'=>'translation','included_operations'=>1,'status'=>'generated']);
  $this->get($url.'/site/fr/post/first-post')->assertNotFound();
  $fr=array_replace($payload,['locale'=>'fr','title'=>'Premier article','summary'=>'Bienvenue','blocks'=>[['type'=>'cta','heading'=>'Lire la suite','text'=>'Apprendre','label'=>'Explorer','link'=>'/site/en/post']]]);
  $this->post($url.'/newsroom/website/entries',$fr)->assertRedirect();
  $this->get($url.'/site/fr/post/first-post')->assertOk()->assertSee('Premier article')->assertSee('lang="fr"',false)->assertSee('English');
  $this->post($url.'/newsroom/website/entries',array_replace($payload,['locale'=>'zh-hans','title'=>'第一篇文章']))->assertRedirect();
  $this->get($url.'/site/zh-hans/post/first-post')->assertOk()->assertSee('第一篇文章');
  $this->post($url.'/newsroom/website/entries',array_replace($payload,['locale'=>'ar','title'=>'المقال الأول']))->assertRedirect();
  $this->get($url.'/site/ar/post/first-post')->assertOk()->assertSee('dir="rtl"',false);
  Http::assertSentCount(1);
 }
 public function test_blog_demo_seed_is_scoped_and_refuses_overwrites():void{
  config(['remote.mode'=>false]);
  $org=Organisation::create(['slug'=>'demo-blog','name'=>'Demo Blog']);
  $site=Website::create(['organisation_id'=>$org->id,'name'=>'Demo Blog','domain'=>'demo-blog.example.test','website_type'=>'blog','active'=>false,'search_indexing'=>false]);
  $args=['domain'=>$site->domain];
  $this->artisan('cms:seed-blog-pilot',$args)->assertExitCode(0);
  $this->assertDatabaseCount('cms_entries',0);
  $this->artisan('cms:seed-blog-pilot',$args+['--execute'=>true])->assertExitCode(0);
  $this->assertDatabaseCount('cms_entries',4);
  $this->assertSame(0,app(CurrentSite::class)->run($site,fn()=>CmsEntry::visible()->count()));
  $this->artisan('cms:seed-blog-pilot',$args+['--execute'=>true,'--publish'=>true])->assertExitCode(1);
  $this->assertDatabaseCount('cms_entries',4);
 }
 public function test_translation_preserves_layout_and_identifiers():void{
  $data=['title'=>'Hello','blocks'=>[['type'=>'image','asset_id'=>17,'label'=>'Mountain'],['type'=>'cta','link'=>'/contact','text'=>'Ask us']],'fields'=>['price'=>'£25']];
  $translated=ContentTranslation::apply($data,['title'=>'Bonjour','b0_label'=>'Montagne','b1_text'=>'Contactez-nous']);
  $this->assertSame(17,$translated['blocks'][0]['asset_id']);
  $this->assertSame('/contact',$translated['blocks'][1]['link']);
  $this->assertSame('£25',$translated['fields']['price']);
  $this->assertTrue(ContentLanguage::valid('zh-hant-tw'));
  $this->assertFalse(ContentLanguage::valid('fr/../../admin'));
  $this->expectException(\RuntimeException::class);
  ContentTranslation::apply($data,['title'=>'Bonjour']);
 }
}
