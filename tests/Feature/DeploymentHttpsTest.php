<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use App\Http\Middleware\TrustDeploymentProxy;
use Tests\TestCase;

final class DeploymentHttpsTest extends TestCase {
 use RefreshDatabase;
 public function test_configured_proxy_is_trusted_but_other_clients_are_not():void{
  config(['lnn.trusted_proxies'=>['10.0.1.15'],'lnn.force_https'=>false]);
  $middleware=app(TrustDeploymentProxy::class);
  foreach(['10.0.1.15'=>true,'10.0.1.16'=>false] as $ip=>$secure){
   $request=Request::create('http://admin.example.test/platform-admin/login','GET',[],[],[],['REMOTE_ADDR'=>$ip,'HTTP_X_FORWARDED_PROTO'=>'https','HTTP_X_FORWARDED_HOST'=>'spoof.example.test']);
   $middleware->handle($request,function(Request $request)use($secure){
    $this->assertSame($secure,$request->isSecure());
    $this->assertSame('admin.example.test',$request->getHost());
    return response('ok');
   });
  }
 }
 public function test_login_form_is_same_origin_even_when_proxy_scheme_is_missing():void{
  config(['lnn.platform_host'=>'admin.example.test','lnn.force_https'=>true,'lnn.trusted_proxies'=>[]]);
  $this->get('http://admin.example.test/platform-admin/login')->assertOk()
   ->assertSee('action="/platform-admin/login"',false)
   ->assertSee('https://admin.example.test/platform-admin/forgot-password',false)
   ->assertDontSee('action="http://',false);
  $this->get('http://admin.example.test/platform-admin/forgot-password')->assertOk()
   ->assertSee('action="/platform-admin/forgot-password"',false);
 }
 public function test_https_url_generation_does_not_replace_publisher_host():void{
  config(['lnn.platform_host'=>'admin.example.test','lnn.force_https'=>true,'lnn.trusted_proxies'=>[]]);
  $this->seed();
  $host=\App\Models\Website::firstOrFail()->domain;
  $this->get('http://'.$host.'/login')->assertOk()
   ->assertSee('action="/login"',false)
   ->assertDontSee('action="http://',false);
 }
}
