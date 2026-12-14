<?php
namespace Tests\Feature;
use App\Models\{CustomDomainConnection,Licence,Organisation,Plan,User,Website};
use App\Tenancy\{CustomDomains,CustomDomainDns};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class CustomDomainAutomationTest extends TestCase{
 use RefreshDatabase;
 private function fixture():array{
  config(['remote.mode'=>false,'lnn.deployment_role'=>'production','lnn.publisher_base_domain'=>'publishers.example.test','custom-domains.enabled'=>true,'custom-domains.ipv4'=>'8.8.8.8']);
  $plan=Plan::create(['code'=>'domain-test','name'=>'Domain test','features'=>['cms'],'website_limit'=>3,'editor_limit'=>5,'active'=>true]);
  $org=Organisation::create(['slug'=>'domain-test','name'=>'Domain test']);
  Licence::create(['organisation_id'=>$org->id,'plan_id'=>$plan->id,'kind'=>'lifetime','status'=>'active','starts_at'=>now()->subDay(),'ai_mode'=>'disabled']);
  $site=Website::create(['organisation_id'=>$org->id,'name'=>'Pilot','domain'=>'pilot.publishers.example.test','active'=>true,'domain_verified_at'=>now(),'search_indexing'=>true]);
  $dns=new class extends CustomDomainDns{
   public bool $owned=false;
   public bool $apex=false;
   public bool $www=false;
   public function owns(string $host,string $token):bool{return $this->owned;}
   public function pointsHere(string $host,string $ipv4):bool{return str_starts_with($host,'www.')?$this->www:$this->apex;}
  };
  $this->instance(CustomDomainDns::class,$dns);
  return [$site,$dns];
 }
 public function test_dns_tls_gate_activation_redirect_and_removal():void{
  [$site,$dns]=$this->fixture();
  $service=app(CustomDomains::class);
  $c=$service->request($site,'pilot-news.example.test',true);
  $this->assertTrue($site->fresh()->active);
  $this->assertSame('pilot.publishers.example.test',$site->fresh()->domain);
  $this->assertSame([], $service->manifest()['domains']);
  $this->assertSame('waiting_txt',$c->fresh()->status);
  $dns->owned=true;$dns->apex=true;
  $this->assertSame([], $service->manifest()['domains']);
  $this->assertSame('waiting_dns',$c->fresh()->status);
  $dns->www=true;
  $rows=$service->manifest()['domains'];
  $this->assertCount(1,$rows);$this->assertSame('waiting_tls',$rows[0]['status']);
  $this->assertSame('pilot.publishers.example.test',$site->fresh()->domain);
  $probe='/.well-known/news-platform-domain/'.$c->token;
  $this->get('https://pilot-news.example.test'.$probe)->assertOk()->assertSee('news-platform-domain:'.$c->id.':'.$c->token);
  $this->get('https://www.pilot-news.example.test'.$probe)->assertOk();
  $this->get('https://pilot-news.example.test/')->assertStatus(503);
  $this->get('https://unregistered.example.test'.$probe)->assertNotFound();
  $dns->www=false;
  try{$service->promote($c->id,$c->token);$this->fail('Changed DNS accepted');}catch(\RuntimeException $e){$this->assertStringContainsString('not ready',$e->getMessage());}
  $dns->www=true;
  $service->promote($c->id,$c->token);
  $this->assertSame('pilot-news.example.test',$site->fresh()->domain);
  $this->assertTrue($site->fresh()->active);$this->assertFalse($site->fresh()->search_indexing);
  $this->assertNotNull($c->fresh()->tls_verified_at);
  $this->get('https://www.pilot-news.example.test/archives/12?x=1')->assertStatus(301)->assertRedirect('https://pilot-news.example.test/archives/12?x=1');
  $this->get('https://pilot.publishers.example.test/en')->assertStatus(301)->assertRedirect('https://pilot-news.example.test/en');
  $this->get('https://pilot-news.example.test/robots.txt')->assertOk()->assertSee('Disallow: /');
  $this->assertSame('active',$service->manifest()['domains'][0]['status']);
  $service->remove($site);
  $this->assertSame('pilot.publishers.example.test',$site->fresh()->domain);
  $this->assertTrue($site->fresh()->active);
  $this->assertDatabaseMissing('custom_domain_connections',['website_id'=>$site->id]);
  $this->assertSame([], $service->manifest()['domains']);
  $this->get('https://pilot-news.example.test/')->assertNotFound();
 }
 public function test_pending_host_and_alias_are_reserved_and_other_sites_unchanged():void{
  [$site,$dns]=$this->fixture();$service=app(CustomDomains::class);
  $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Other','domain'=>'other.publishers.example.test','active'=>true]);
  $c=$service->request($site,'pilot-news.example.test',true);
  try{$service->request($other,'pilot-news.example.test',false);$this->fail('Duplicate domain accepted');}catch(\RuntimeException $e){$this->assertStringContainsString('already assigned',$e->getMessage());}
  try{$other->update(['domain'=>'www.pilot-news.example.test']);$this->fail('Reserved alias accepted');}catch(ValidationException $e){$this->assertArrayHasKey('domain',$e->errors());}
  $this->assertSame('other.publishers.example.test',$other->fresh()->domain);
  $this->assertTrue($other->fresh()->active);
  $this->assertDatabaseCount('custom_domain_connections',1);
  $service->remove($site);
  $this->assertSame('pilot.publishers.example.test',$site->fresh()->domain);
 }
}
