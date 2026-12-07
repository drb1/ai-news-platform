<?php
namespace Tests\Feature;
use App\Hosting\DeploymentReadiness;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class DeploymentReadinessTest extends TestCase{
 private function configureSafeStaging():void{
  $this->app->instance('env','production');
  config(['app.debug'=>false,'app.key'=>'base64:'.base64_encode(random_bytes(32)),'app.url'=>'https://platform.example.test','lnn.public_host'=>'platform.example.test','lnn.platform_host'=>'admin.example.test','lnn.publisher_base_domain'=>'sites.example.test','lnn.deployment_role'=>'staging','lnn.force_https'=>true,'lnn.trusted_proxies'=>['172.20.0.2'],'lnn.demo_ai_enabled'=>false,'lnn.platform_mfa_required'=>false,'database.default'=>'pgsql','session.driver'=>'database','session.secure'=>true,'session.encrypt'=>true,'session.http_only'=>true,'session.domain'=>null,'session.same_site'=>'lax','queue.default'=>'database','cache.default'=>'file','billing.test_enabled'=>false,'billing.allow_test_ai'=>false,'remote.mode'=>false,'remote.secret_key'=>base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())),'remote.token'=>'','remote.control_url'=>'','remote.domain'=>'','hosting.allow_provision'=>false,'hosting.stripe_test_enabled'=>false,'hosting.stripe_live_enabled'=>false,'hosting.autopay_test_enabled'=>false,'hosting.autopay_live_enabled'=>false,'commercial.registration_enabled'=>false,'commercial.notifications_enabled'=>false,'commercial.non_vat_invoices_enabled'=>false,'mail.default'=>'array','reader.captcha_enabled'=>false]);
  Http::preventStrayRequests();Http::fake();
 }
 public function test_staging_preflight_and_launch_requirements():void{
  $this->configureSafeStaging();
  $r=app(DeploymentReadiness::class);
  $this->assertTrue($r->check()['passed']);
  $this->assertNotEmpty($r->check()['warnings']);
  $this->artisan('platform:deployment-check')->assertSuccessful();
  $this->assertFalse($r->check(true)['passed']);
  config(['lnn.deployment_role'=>'production','lnn.platform_mfa_required'=>true,'mail.default'=>'smtp','mail.from.address'=>'ops@example.test','reader.captcha_enabled'=>true,'reader.captcha_site_key'=>'fixture-public','reader.captcha_secret'=>'fixture-secret']);
  $this->assertTrue($r->check(true)['passed']);
  $this->artisan('platform:deployment-check',['--launch'=>true])->assertSuccessful();
  Http::assertNothingSent();
 }
 public function test_public_host_can_be_the_publisher_base_but_admin_cannot():void{
  $this->configureSafeStaging();
  config(['lnn.platform_host'=>'admin.platform.example.test','lnn.publisher_base_domain'=>'platform.example.test']);
  $this->artisan('platform:deployment-check')->assertSuccessful();
  config(['lnn.publisher_base_domain'=>'admin.platform.example.test']);
  $this->artisan('platform:deployment-check')->assertExitCode(1);
  config(['lnn.publisher_base_domain'=>'platform.example.test','lnn.platform_host'=>'platform.example.test']);
  $this->artisan('platform:deployment-check')->assertExitCode(1);
 }
 public function test_unsafe_configuration_fails_without_leaking_values():void{
  $this->configureSafeStaging();
  config(['app.debug'=>true,'lnn.trusted_proxies'=>['0.0.0.0/0','*'],'session.domain'=>'.example.test','hosting.stripe_live_enabled'=>true,'hosting.stripe_secret'=>'sk_live_DO_NOT_PRINT','hosting.allow_provision'=>true,'remote.secret_key'=>'DO_NOT_PRINT_SIGNING','remote.mode'=>true]);
  $r=app(DeploymentReadiness::class)->check();
  $this->assertFalse($r['passed']);$this->assertGreaterThanOrEqual(7,count($r['errors']));
  $this->assertStringNotContainsString('DO_NOT_PRINT',json_encode($r));
  $this->artisan('platform:deployment-check')->assertExitCode(1);
  Http::assertNothingSent();
 }
}
