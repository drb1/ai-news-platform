<?php
namespace Tests\Feature;
use App\Models\{Article,Category,Organisation,Plan,User};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Auth,Http};
use Tests\TestCase;

final class PublisherJourneyAcceptanceTest extends TestCase{
 use RefreshDatabase;
 public function test_fresh_publisher_owner_onboarding_scheduled_publication_and_tenant_boundary():void{
  config(['lnn.public_host'=>'platform.example.test','lnn.platform_host'=>'admin.example.test','lnn.publisher_base_domain'=>'sites.example.test','lnn.platform_mfa_required'=>false,'reader.captcha_enabled'=>false,'mail.default'=>'array','remote.mode'=>false]);
  Http::preventStrayRequests();
  $this->artisan('platform:initialize')->assertSuccessful();
  $operator=User::create(['name'=>'Operator','email'=>'publisher-journey-admin@example.test','password'=>'operator-password-123456','role'=>'platform_admin']);
  $root='https://admin.example.test/platform-admin';
  $this->post($root.'/login',['email'=>$operator->email,'password'=>'operator-password-123456'])->assertRedirect($root);
  $plan=Plan::where('active',true)->orderBy('id')->get()->first(fn(Plan $plan)=>!\App\Billing\IncludedAiAllowance::managed($plan));
  $this->assertNotNull($plan,'A lifetime-compatible active plan must exist after initialization.');
  foreach(['alpha','beta'] as $slug){
   $this->post($root.'/organisations',['name'=>ucfirst($slug).' acceptance news','slug'=>$slug,'plan_id'=>$plan->id,'kind'=>'lifetime','owner_name'=>ucfirst($slug).' owner','owner_email'=>$slug.'-journey@example.test','password_setup'=>'manual','password'=>'temporary-password-123','password_confirmation'=>'temporary-password-123'])->assertRedirect()->assertSessionHasNoErrors();
   $org=Organisation::where('slug',$slug)->firstOrFail();$site=$org->websites()->firstOrFail();
   $this->post($root.'/organisations/'.$org->id.'/sites/'.$site->id.'/status',['active'=>1,'verified'=>1])->assertRedirect()->assertSessionHasNoErrors();
  }
  $alpha=Organisation::where('slug','alpha')->firstOrFail()->websites()->firstOrFail();$beta=Organisation::where('slug','beta')->firstOrFail()->websites()->firstOrFail();
  $owner=$alpha->members()->wherePivot('role','owner')->firstOrFail();
  $a='https://'.$alpha->domain;$b='https://'.$beta->domain;
  $this->post($root.'/logout')->assertRedirect();Auth::forgetGuards();Auth::shouldUse('web');
  $this->post($a.'/login',['email'=>$owner->email,'password'=>'temporary-password-123'])->assertRedirect($a.'/newsroom/change-password');
  $this->get($a.'/newsroom')->assertRedirect($a.'/newsroom/change-password');
  $this->post($a.'/newsroom/change-password',['current_password'=>'temporary-password-123','password'=>'private-password-456','password_confirmation'=>'private-password-456'])->assertRedirect($a.'/newsroom')->assertSessionHasNoErrors();
  Auth::forgetGuards();$this->get($a.'/newsroom')->assertOk();
  $cat=app(CurrentSite::class)->run($alpha,fn()=>Category::firstOrFail());
  $payload=['title'=>'Alpha scheduled acceptance story','source_language'=>'en','body_format'=>'html','body'=>'<p>Private draft becomes public only on schedule.</p>','category_id'=>$cat->id,'status'=>'scheduled','scheduled_at'=>now()->addHour()->toDateTimeString()];
  $this->post($a.'/newsroom/articles',$payload)->assertRedirect()->assertSessionHasNoErrors();
  $story=app(CurrentSite::class)->run($alpha,fn()=>Article::firstOrFail());
  $public='/en/news/'.$story->slug;
  $this->get($a.$public)->assertNotFound();
  $this->artisan('news:publish-due')->assertSuccessful();
  $this->get($a.$public)->assertNotFound();
  $this->travel(2)->hours();$this->artisan('news:publish-due')->assertSuccessful();
  $this->get($a.$public)->assertOk()->assertSee('Alpha scheduled acceptance story');
  $this->get($b.$public)->assertNotFound();
  // Stale revision protection is tested through the same HTTP edit endpoint.
  $this->put($a.'/newsroom/articles/'.$story->id,array_replace($payload,['status'=>'published','revision'=>0]))->assertStatus(409);
  $this->assertDatabaseHas('editorial_events',['article_id'=>$story->id,'action'=>'scheduled_publication']);
  $this->post($a.'/logout')->assertRedirect();Auth::forgetGuards();Auth::shouldUse('web');
  $ownerB=$beta->members()->wherePivot('role','owner')->firstOrFail();
  $this->post($b.'/login',['email'=>$ownerB->email,'password'=>'temporary-password-123'])->assertRedirect($b.'/newsroom/change-password');
  $this->post($b.'/newsroom/change-password',['current_password'=>'temporary-password-123','password'=>'private-beta-password-456','password_confirmation'=>'private-beta-password-456'])->assertRedirect($b.'/newsroom')->assertSessionHasNoErrors();
  Auth::forgetGuards();$this->get($b.'/newsroom')->assertOk()->assertDontSee('Alpha scheduled acceptance story');
  $this->get($b.'/newsroom/articles/'.$story->id.'/edit')->assertNotFound();
  $this->get($b.$public)->assertNotFound();
  Http::assertNothingSent();
 }
}
