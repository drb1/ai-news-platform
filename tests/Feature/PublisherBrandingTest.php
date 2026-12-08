<?php
namespace Tests\Feature;
use App\Models\{Website,Organisation,User,Plan,WebsiteDesign,MediaAsset};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
final class PublisherBrandingTest extends TestCase{
 use RefreshDatabase;
 public function test_create_publisher_with_branding_and_publish_updates_without_losing_layout_drafts():void{
  $this->seed();Storage::fake('local');
  $existing=Website::firstOrFail();$original=app(CurrentSite::class)->run($existing,fn()=>WebsiteDesign::first()?->published);
  $admin=User::create(['name'=>'Brand operator','email'=>'brand-admin@example.test','password'=>'long-test-password','role'=>'platform_admin']);
  $this->actingAs($admin,'platform');
  $base='http://localhost/platform-admin/organisations';
  $this->get($base)->assertOk()->assertSee('name="logo_upload"',false)->assertSee('name="primary_color"',false)->assertSee('name="secondary_color"',false);
  $this->get($base.'/'.$existing->organisation_id)->assertOk()->assertSee('Edit website information')->assertSee('Website &amp; CMS branding',false)->assertSee('Save and publish branding');
  $payload=['name'=>'Blue News','slug'=>'blue-news','domain'=>'blue-news.example.test','plan_id'=>Plan::where('active',true)->firstOrFail()->id,'kind'=>'complimentary','primary_color'=>'#176B87','secondary_color'=>'#F4E4A2'];
  $this->post($base,array_replace($payload,['primary_color'=>'red;display:none']))->assertSessionHasErrors('primary_color');
  $this->assertDatabaseMissing('organisations',['slug'=>'blue-news']);
  $this->post($base,$payload+['logo_upload'=>UploadedFile::fake()->image('brand.png',180,80)])->assertRedirect();
  $org=Organisation::where('slug','blue-news')->sole();$site=$org->websites()->sole();
  $record=app(CurrentSite::class)->run($site,fn()=>WebsiteDesign::sole());
  $this->assertSame('#176b87',$record->published['accent']);$this->assertSame('#f4e4a2',$record->published['header']);$this->assertSame($record->draft,$record->published);
  $asset=app(CurrentSite::class)->run($site,fn()=>MediaAsset::findOrFail($record->published['logo_id']));
  $this->assertStringStartsWith('sites/'.$site->id.'/',$asset->path);Storage::disk('local')->assertExists($asset->path);
  $url=$base.'/'.$org->id.'/sites/'.$site->id;
  $this->get($url.'/branding/logo')->assertOk();
  $this->get($base.'/'.$org->id)->assertOk()->assertSee('#176b87');
  $site->update(['domain_verified_at'=>now()]);
  // The embedded authenticated logo can be the last GET or explicit referrer.
  $logoUrl=$url.'/branding/logo?v=1';$detail=$base.'/'.$org->id;
  $this->get($logoUrl)->assertOk();
  $this->from($logoUrl)->post($url.'/status',['active'=>1,'verified'=>1])->assertRedirect($detail)->assertSessionHas('notice');
  $this->assertTrue($site->fresh()->active);
  $this->from($logoUrl)->post($url.'/status',['active'=>0])->assertRedirect($detail);
  $this->assertFalse($site->fresh()->active);
  $this->from($logoUrl)->post($url.'/status',['active'=>1,'verified'=>1])->assertRedirect($detail);
  $this->assertTrue($site->fresh()->active);
  $this->from($logoUrl)->post($url.'/profile',['name'=>'Blue News','tagline'=>'News preview'])->assertRedirect($detail);
  $owner=User::create(['name'=>'Blue owner','email'=>'blue-owner@example.test','password'=>'long-test-password']);$site->members()->attach($owner->id,['role'=>'owner']);
  $host='http://'.$site->domain;
  $this->get($host.'/')->assertOk()->assertSee('--red:#176b87',false)->assertSee('--navy:#f4e4a2',false)->assertSee('src="/branding/logo"',false);
  $this->get($host.'/branding/logo')->assertOk();
  $this->actingAs($owner,'web')->get($host.'/newsroom/design')->assertOk()->assertSee('--red:#176b87',false)->assertSee('--navy:#f4e4a2',false)->assertSee('class="admin-brand-logo"',false);
  app(CurrentSite::class)->run($site,function(){$row=WebsiteDesign::sole();$row->update(['draft'=>array_replace($row->draft,['template'=>'compact']),'revision'=>2]);});
  $this->actingAs($admin,'platform');
  $this->post($url.'/branding',['branding_revision'=>1,'primary_color'=>'#008899'])->assertStatus(409);
  $this->from($logoUrl)->post($url.'/branding',['branding_revision'=>2,'primary_color'=>'#008899','secondary_color'=>'#234567','logo_upload'=>UploadedFile::fake()->image('replacement.png',100,60)])->assertRedirect($detail);
  $record=app(CurrentSite::class)->run($site,fn()=>WebsiteDesign::sole());
  $this->assertSame('#008899',$record->published['accent']);$this->assertSame('#234567',$record->published['header']);$this->assertSame('lead',$record->published['template']);$this->assertSame('compact',$record->draft['template']);$this->assertNotSame($asset->id,$record->published['logo_id']);
  Storage::disk('local')->assertExists($asset->path); // older media references must remain valid
  $this->post($url.'/branding',['branding_revision'=>3,'remove_logo'=>1])->assertRedirect();
  $this->get($host.'/branding/logo')->assertNotFound();
  $this->assertSame($original,app(CurrentSite::class)->run($existing,fn()=>WebsiteDesign::first()?->published));
  $this->post($base.'/'.$existing->organisation_id.'/sites/'.$site->id.'/branding',['branding_revision'=>4,'primary_color'=>'#ffffff'])->assertNotFound();
 }
}
