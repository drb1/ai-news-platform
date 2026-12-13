<?php
namespace Tests\Feature;

use App\Models\{CmsEntry,CmsEnquiry,Licence,Organisation,Plan,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class UniversalCmsTest extends TestCase{
 use RefreshDatabase;
 private function website(string $slug,string $type='business'):Website{
  $org=Organisation::create(['slug'=>$slug,'name'=>$slug]);
  $plan=Plan::firstOrCreate(['code'=>'cms-test'],['name'=>'CMS test','features'=>['cms'],'website_limit'=>1,'editor_limit'=>10,'active'=>true]);
  Licence::create(['organisation_id'=>$org->id,'plan_id'=>$plan->id,'kind'=>'lifetime','status'=>'active','starts_at'=>now()->subDay(),'ai_mode'=>'disabled']);
  return Website::create(['organisation_id'=>$org->id,'name'=>ucfirst($slug),'domain'=>$slug.'.example.test','active'=>true,'website_type'=>$type,'search_indexing'=>true]);
 }
 private function owner(Website $site):User{
  $user=User::create(['name'=>'Owner','email'=>$site->domain.'@example.test','password'=>'fixture-password']);
  $site->members()->attach($user->id,['role'=>'owner']);
  return $user;
 }
 private function payload(string $title,string $action='publish',int $revision=1):array{
  return ['type'=>'page','locale'=>'en','slug'=>'home','revision'=>$revision,'action'=>$action,'title'=>$title,'summary'=>'Public summary','blocks'=>[['type'=>'text','heading'=>'Our work','text'=>'<script>alert(1)</script>']]];
 }
 public function test_publishing_preserves_live_snapshot_and_scopes_entries_to_the_site():void{
  config(['remote.mode'=>false,'lnn.public_host'=>'marketing.example.test','lnn.platform_host'=>'admin.example.test','reader.captcha_enabled'=>false]);
  $a=$this->website('business-a');$b=$this->website('business-b');
  $owner=$this->owner($a);$this->actingAs($owner,'web')->withSession(['publisher_session_version'=>(int)$owner->session_version]);
  $url='http://'.$a->domain;
  $this->get($url.'/newsroom')->assertRedirect($url.'/newsroom/website');
  $this->post($url.'/newsroom/website/entries',$this->payload('Published homepage'))->assertRedirect();
  $entry=app(CurrentSite::class)->run($a,fn()=>CmsEntry::firstOrFail());
  $this->get($url.'/')->assertOk()->assertSee('Published homepage')->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;',false)->assertDontSee('<script>alert(1)</script>',false);
  $this->put($url.'/newsroom/website/entries/'.$entry->id,$this->payload('Private draft','draft',1))->assertRedirect();
  $this->get($url.'/')->assertOk()->assertSee('Published homepage')->assertDontSee('Private draft');
  $this->put($url.'/newsroom/website/entries/'.$entry->id,$this->payload('Stale overwrite','publish',1))->assertStatus(409);
  $this->get('http://'.$b->domain.'/site/en/page/home')->assertNotFound();
  $this->get('http://'.$b->domain.'/newsroom/website/entries/'.$entry->id)->assertForbidden();
  $this->put($url.'/newsroom/website/entries/'.$entry->id,$this->payload('New live homepage','publish',2))->assertRedirect();
  $this->get($url.'/')->assertOk()->assertSee('New live homepage')->assertDontSee('Published homepage');
  $this->get($url.'/sitemap.xml')->assertOk()->assertSee('urlset',false)->assertDontSee('news-sitemap');
 }
 public function test_industry_modules_and_contact_permission():void{
  config(['remote.mode'=>false,'reader.captcha_enabled'=>false,'lnn.platform_host'=>'admin.example.test']);
  $site=$this->website('education-a','education');$url='http://'.$site->domain;
  $this->post($url.'/site-enquiry',['name'=>'Visitor','email'=>'visitor@example.test','message'=>'Course information','locale'=>'en','consent'=>'1'])->assertNotFound();
  $owner=$this->owner($site);$this->actingAs($owner,'web')->withSession(['publisher_session_version'=>(int)$owner->session_version]);
  $this->get($url.'/newsroom/website/create/course')->assertOk()->assertSee('Entry requirements');
  $this->get($url.'/newsroom/website/create/tour')->assertNotFound();
  $this->post($url.'/newsroom/website/settings',['theme'=>'modern','contact_enabled'=>'1'])->assertRedirect();
  $this->post($url.'/site-enquiry',['name'=>'Visitor','email'=>'visitor@example.test','message'=>'Course information','locale'=>'en','consent'=>'1'])->assertRedirect();
  $this->get($url.'/newsroom/website/enquiries')->assertOk()->assertSee('Course information');
  $this->assertSame(1,app(CurrentSite::class)->run($site,fn()=>CmsEnquiry::count()));
  $this->get($url.'/')->assertOk()->assertSee('theme-modern',false);
 }
 public function test_news_publishers_keep_legacy_workspace_and_new_routes_are_disabled():void{
  config(['remote.mode'=>false,'lnn.platform_host'=>'admin.example.test']);
  $site=$this->website('news-a','news');
  $owner=$this->owner($site);$this->actingAs($owner,'web')->withSession(['publisher_session_version'=>(int)$owner->session_version]);
  $url='http://'.$site->domain;
  $this->get($url.'/newsroom/website')->assertNotFound();
  $this->get($url.'/site/en/page/home')->assertNotFound();
  $this->assertFalse(\App\Cms\WebsiteTypes::enabled($site));
 }
 public function test_unsafe_links_are_rejected():void{
  foreach(['javascript:alert(1)','//foreign.example','/\\foreign.example','https://user@foreign.example','/path with space'] as $url)$this->assertFalse(\App\Cms\EntryData::safeLink($url));
  $this->assertTrue(\App\Cms\EntryData::safeLink('/site/en/page/contact'));
  $this->assertTrue(\App\Cms\EntryData::safeLink('https://example.com/contact'));
 }
}
