<?php
namespace Tests\Feature;
use App\Models\{Website,Organisation,User,Category,Article,MediaAsset,WebsiteDesign};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class DesignTest extends TestCase {
 use RefreshDatabase;
 private function publisher():array{
  $this->seed();$site=Website::firstOrFail();$owner=User::create(['name'=>'Owner','email'=>'design-owner@example.test','password'=>'testing-password-123']);
  $editor=User::create(['name'=>'Editor','email'=>'design-editor@example.test','password'=>'testing-password-123']);
  $site->members()->attach($owner->id,['role'=>'owner']);$site->members()->attach($editor->id,['role'=>'editor']);return [$site,$owner,$editor];
 }
 private function data(int $revision=0):array{return ['revision'=>$revision,'template'=>'lead','name'=>'Unique publisher brand','tagline'=>'A distinct news voice','accent'=>'#b4232b','header'=>'#142539','menu_mode'=>'all','slots'=>['home_top'],'show_date'=>1];}
 private function url(Website $s,string $path=''):string{return 'http://'.$s->domain.$path;}
 public function test_owner_draft_preview_and_publish_are_separate():void{
  [$s,$owner,$editor]=$this->publisher();$url=$this->url($s,'/newsroom/design');
  $this->actingAs($editor)->get($url)->assertForbidden();
  $this->actingAs($owner)->get($url)->assertOk();$this->post($url.'/draft',$this->data())->assertRedirect();
  $this->get($this->url($s,'/'))->assertDontSee('Unique publisher brand');
  $this->get($url.'/preview')->assertOk()->assertSee('Unique publisher brand')->assertHeader('X-Robots-Tag','noindex, nofollow');
  $this->post($url.'/publish',['revision'=>1])->assertRedirect();$this->get($this->url($s,'/'))->assertSee('Unique publisher brand');
  $this->post($url.'/draft',$this->data(1))->assertStatus(409);
  $this->post($url.'/draft',array_replace($this->data(2),['name'=>'Unpublished change']))->assertRedirect();
  $this->post($url.'/reset',['revision'=>3])->assertRedirect();
  $this->get($url.'/preview')->assertDontSee('Unpublished change');
 }
 public function test_design_cannot_reference_foreign_tenant_media_or_categories():void{
  [$s,$owner]=$this->publisher();
  $org=Organisation::create(['name'=>'Other','slug'=>'other-design']);
  $other=Website::create(['organisation_id'=>$org->id,'name'=>'Other','domain'=>'other-design.example.test']);
  [$category,$media]=app(CurrentSite::class)->run($other,function()use($owner){return [Category::create(['slug'=>'other','name_ne'=>'Other','name_en'=>'Other']),MediaAsset::create(['user_id'=>$owner->id,'name'=>'Secret logo','path'=>'sites/other/secret.png'])];});
  $url=$this->url($s,'/newsroom/design/draft');
  $this->actingAs($owner)->post($url,$this->data()+['logo_id'=>$media->id,'menu'=>[$category->id]])->assertSessionHasErrors(['logo_id','menu.0']);
  $this->get($this->url($other,'/'))->assertOk()->assertDontSee('Unique publisher brand');
 }
 public function test_video_sections_and_search_only_show_published_articles():void{
  [$s,$owner]=$this->publisher();
  $category=app(CurrentSite::class)->run($s,function()use($owner){
   $c=Category::firstOrFail();
   foreach(['published','draft'] as $status)Article::create(['category_id'=>$c->id,'user_id'=>$owner->id,'slug'=>'clip-'.$status,'title'=>'Clip '.$status,'body'=>'Video story','youtube_id'=>'abcdefghijk','status'=>$status,'published_at'=>$status==='published'?now()->subMinute():null]);
   return $c;
  });
  $url=$this->url($s,'/newsroom/design');
  $this->actingAs($owner)->post($url.'/draft',$this->data()+['sections'=>[['category_id'=>$category->id,'layout'=>'shorts','title'=>'Our shorts']]])->assertRedirect();
  $this->post($url.'/publish',['revision'=>1])->assertRedirect();
  $this->get($this->url($s,'/'))->assertOk()->assertSee('Our shorts')->assertSee('Clip published')->assertDontSee('Clip draft');
  $this->get($this->url($s,'/search?q=Clip'))->assertSee('Clip published')->assertDontSee('Clip draft');
  $this->get($this->url($s,'/news/clip-published'))->assertSee('https://www.youtube.com/watch?v=abcdefghijk');
 }
 public function test_rejects_invalid_template_and_color():void{
  [$s,$owner]=$this->publisher();$this->actingAs($owner)->post($this->url($s,'/newsroom/design/draft'),array_replace($this->data(),['template'=>'../../bad','accent'=>'red;display:none']))->assertSessionHasErrors(['template','accent']);
 }
}