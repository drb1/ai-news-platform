<?php
namespace Tests\Feature;

use App\Models\{Organisation,Website,ReaderAccount};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\{GoogleProvider,FacebookProvider,User};
use Tests\TestCase;

final class TenantReaderOAuthTest extends TestCase {
 use RefreshDatabase;
 private function website(string $slug,array $secrets=[]):Website{
  $org=Organisation::create(['name'=>$slug,'slug'=>$slug]);
  return Website::create(['organisation_id'=>$org->id,'name'=>$slug,'domain'=>$slug.'.example.test','active'=>true,'integration_secrets'=>$secrets]);
 }
 private function url(Website $s,string $path):string{return 'https://'.$s->domain.$path;}
 public function test_credentials_are_isolated_and_disabled_provider_is_not_offered():void{
  config(['services.google.client_id'=>'global-client','services.google.client_secret'=>'global-secret']);
  $a=$this->website('alpha',['google_client_id'=>'alpha-client','google_client_secret'=>'alpha-secret']);
  $b=$this->website('beta',['facebook_client_id'=>'beta-client','facebook_client_secret'=>'beta-secret','facebook_enabled'=>false]);
  $this->get($this->url($a,'/reader/login'))->assertOk()->assertSee('Continue with Google')->assertDontSee('Continue with Facebook');
  $this->get($this->url($b,'/reader/login'))->assertOk()->assertDontSee('Continue with Google')->assertDontSee('Continue with Facebook');
  $this->assertSame('global-client',config('services.google.client_id'));
 }
 public function test_provider_redirect_uses_website_callback_and_single_use_state():void{
  $site=$this->website('alpha',['google_client_id'=>'alpha-client','google_client_secret'=>'alpha-secret']);
  $response=$this->post($this->url($site,'/reader/auth/google'),['return'=>'/en/news/story']);
  $response->assertRedirect()->assertSessionHas('reader.oauth');
  parse_str(parse_url($response->headers->get('Location'),PHP_URL_QUERY),$query);
  $this->assertSame('alpha-client',$query['client_id']);
  $this->assertSame($this->url($site,'/reader/auth/google/callback'),$query['redirect_uri']);
  $this->assertNotEmpty($query['state']);
  $this->get($this->url($site,'/reader/auth/google/callback?state=wrong&code=example'))->assertRedirect()->assertSessionHasErrors('login');
  $this->get($this->url($site,'/reader/auth/google/callback?state='.urlencode($query['state']).'&code=example'))->assertRedirect()->assertSessionHasErrors('login');
  $this->assertDatabaseCount('reader_accounts',0);
 }
 public function test_both_providers_can_sign_in_and_reader_identity_is_tenant_scoped():void{
  foreach(['google'=>GoogleProvider::class,'facebook'=>FacebookProvider::class] as $provider=>$class){
   $site=$this->website($provider,[$provider.'_client_id'=>$provider.'-client',$provider.'_client_secret'=>'test-secret']);
   $driver=\Mockery::mock();
   $driver->shouldReceive('setScopes')->twice()->andReturnSelf();
   $driver->shouldReceive('redirect')->once()->andReturnUsing(function(){session()->put('state','test-state');return redirect('https://example.test/authorize');});
   $driver->shouldReceive('user')->once()->andReturn((new User)->map(['id'=>'shared-subject','name'=>'Test Reader']));
   Socialite::shouldReceive('buildProvider')->with($class,\Mockery::on(fn($config)=>$config['client_id']===$provider.'-client'))->twice()->andReturn($driver);
   $this->post($this->url($site,'/reader/auth/'.$provider),['return'=>'/en/news/story'])->assertRedirect();
   $this->get($this->url($site,'/reader/auth/'.$provider.'/callback?state=test-state&code=example'))->assertRedirect($this->url($site,'/en/news/story#comments'));
   $this->assertDatabaseHas('reader_accounts',['website_id'=>$site->id,'provider'=>$provider,'provider_subject'=>'shared-subject']);
   $this->assertAuthenticated('reader');
   $this->post($this->url($site,'/reader/logout'))->assertRedirect();
   Auth::forgetGuards();
  }
  $this->assertDatabaseCount('reader_accounts',2);
 }
}
