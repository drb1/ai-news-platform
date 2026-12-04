<?php
namespace Tests\Feature;

use App\Hosting\{RemoteAgent,RemoteLease};
use App\Models\{Organisation,Website,RemoteServer,Plan,User,Licence,WebsiteDesign};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Http,Storage};
use Tests\TestCase;

final class DistributedHostingTest extends TestCase{
 use RefreshDatabase;
 private function keys():void{
  $pair=sodium_crypto_sign_keypair();
  config(['remote.secret_key'=>base64_encode(sodium_crypto_sign_secretkey($pair)),'remote.public_key'=>base64_encode(sodium_crypto_sign_publickey($pair))]);
 }
 public function test_central_registration_assignment_and_authenticated_heartbeat():void{
  $this->seed();$this->keys();$existing=Website::firstOrFail();
  $admin=User::create(['name'=>'Operator','email'=>'remote-admin@example.test','password'=>'test-password-123456','role'=>'platform_admin']);
  $base='https://localhost/platform-admin';
  $this->get($base.'/remote-servers')->assertRedirect();
  $this->actingAs($admin,'platform')->post($base.'/remote-servers',['name'=>'Dedicated news VPS'])->assertOk()->assertSee('Copy installation token now');
  $server=RemoteServer::sole();$secret=str_repeat('a',64);$server->update(['token_hash'=>hash('sha256',$secret)]);
  $token=$server->installation_id.'.'.$secret;
  $payload=['name'=>'Remote publisher','slug'=>'remote-publisher','domain'=>'remote-publisher.example.test','plan_id'=>Plan::where('active',true)->firstOrFail()->id,'kind'=>'lifetime','remote_server_id'=>$server->id,'primary_color'=>'#123456','secondary_color'=>'#654321'];
  $this->post($base.'/organisations',$payload)->assertRedirect();
  $site=Website::where('domain',$payload['domain'])->sole();$org=$site->organisation;
  $this->assertSame($server->id,(int)$site->remote_server_id);$this->assertFalse($site->active);
  $this->get($base.'/organisations/'.$org->id)->assertOk()->assertSee('Remote installation');
  $this->post($base.'/organisations/'.$org->id.'/sites/'.$site->id.'/status',['active'=>1,'verified'=>1])->assertSessionHasErrors('active');
  $this->post($base.'/organisations',array_replace($payload,['name'=>'Duplicate','slug'=>'duplicate-remote','domain'=>'duplicate-remote.example.test']))->assertSessionHasErrors('remote_server_id');
  $this->get('https://'.$site->domain.'/')->assertNotFound();
  $this->assertSame($existing->active,$existing->fresh()->active);
  $body=['domain'=>$site->domain,'nonce'=>str_repeat('b',64),'version'=>'test-release','metrics'=>['database_healthy'=>true,'disk_total'=>1000000,'disk_free'=>500000,'queue_pending'=>0]];
  $this->postJson($base.'/remote-heartbeat',$body)->assertUnauthorized();
  $this->postJson('http://localhost/platform-admin/remote-heartbeat',$body,['Authorization'=>'Bearer '.$token])->assertForbidden();
  $this->postJson($base.'/remote-heartbeat',array_replace($body,['domain'=>'wrong.example.test']),['Authorization'=>'Bearer '.$token])->assertForbidden();
  $r=$this->postJson($base.'/remote-heartbeat',$body,['Authorization'=>'Bearer '.$token])->assertOk();
  config(['remote.token'=>$token,'remote.domain'=>$site->domain]);
  $claims=app(RemoteLease::class)->verify($r->json(),$body['nonce']);
  $this->assertTrue($claims['active']);$this->assertSame('#123456',$claims['primary_color']);
  $this->assertSame('test-release',$server->fresh()->version);$this->assertNotNull($server->fresh()->last_seen_at);
  $this->post($base.'/remote-servers/'.$server->id.'/status',['enabled'=>0])->assertRedirect();
  $r=$this->postJson($base.'/remote-heartbeat',$body,['Authorization'=>'Bearer '.$token])->assertOk();
  $this->assertFalse(app(RemoteLease::class)->verify($r->json(),$body['nonce'])['active']);
 }
 public function test_remote_agent_bootstraps_only_a_fresh_database_and_enforces_signed_offline_lease():void{
  Storage::fake('local');$this->keys();$id='c6b3c6de-f9a6-4a0b-9871-0a197af11d61';
  config(['remote.mode'=>true,'remote.control_url'=>'https://control.example.test','remote.domain'=>'publisher.example.test','remote.token'=>$id.'.'.str_repeat('a',64)]);
  $active=true;$features=['cms','ai.summary'];
  Http::fake(['https://control.example.test/platform-admin/remote-heartbeat'=>function($request)use($id,&$active,&$features){
   return Http::response(app(RemoteLease::class)->sign(['schema'=>1,'installation_id'=>$id,'domain'=>'publisher.example.test','name'=>'Publisher','slug'=>'remote-test','nonce'=>$request['nonce'],'issued_at'=>now()->timestamp,'expires_at'=>now()->addDays(7)->timestamp,'active'=>$active,'kind'=>'lifetime','ends_at'=>null,'updates_until'=>null,'features'=>$features,'editor_limit'=>3,'primary_color'=>'#123456','secondary_color'=>'#654321']));
  }]);
  app(RemoteAgent::class)->sync(true);$site=Website::sole();$lic=Licence::sole();
  $this->assertFalse($site->active);$this->assertTrue($lic->isActive());$this->assertSame(['cms','ai.summary'],$lic->plan->features);
  $design=app(CurrentSite::class)->run($site,fn()=>WebsiteDesign::sole());$this->assertSame('#123456',$design->published['accent']);
  $this->assertTrue(app(RemoteLease::class)->permits($lic,'cms'));$this->assertFalse(app(RemoteLease::class)->permits($lic,'ai.audio'));
  $original=Storage::disk('local')->get(RemoteLease::PATH);
  $bad=json_decode($original,true);$bad['payload']=base64_encode('{}');Storage::disk('local')->put(RemoteLease::PATH,json_encode($bad));
  $this->assertFalse($lic->isActive());Storage::disk('local')->put(RemoteLease::PATH,$original);$this->assertTrue($lic->isActive());
  $this->travel(8)->days();$this->assertFalse($lic->isActive());$this->travelBack();
  $active=false;app(RemoteAgent::class)->sync();$this->assertFalse($lic->fresh()->isActive());
  $active=true;$features=['cms'];app(RemoteAgent::class)->sync();$this->assertTrue($lic->fresh()->isActive());$this->assertFalse(app(RemoteLease::class)->permits($lic->fresh(),'ai.summary'));
  $this->assertDatabaseCount('websites',1);
 }
}
