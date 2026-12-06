<?php
namespace Tests\Feature;
use App\Hosting\{AlertDelivery,HealthHistory};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
final class HostingObservabilityTest extends TestCase{
 use RefreshDatabase;
 public function test_samples_are_idempotent_and_delivery_defaults_off():void{
  $h=app(HealthHistory::class);$this->freezeTime();$h->capture();$h->capture();
  $this->assertDatabaseCount('hosting_health_samples',1);$this->assertDatabaseHas('hosting_health_samples',['scope'=>'central','database_healthy'=>true]);
  config(['hosting.alerts_enabled'=>false]);$this->assertSame(0,app(AlertDelivery::class)->deliver());
 }
 public function test_retention_requires_both_verified_offsite_and_restore_evidence():void{
  $name='news-20261206T120000Z-0123456789abcdef.tar.age';$sha=str_repeat('a',64);
  $this->travelTo(\Carbon\Carbon::parse('2026-12-06 13:00:00','UTC'));
  $this->artisan('hosting:record-backup',['--archive'=>$name,'--sha256'=>$sha,'--bytes'=>'1000','--offsite-verified'=>true])->assertSuccessful();
  $args=['--archive'=>$name,'--sha256'=>$sha];
  $this->artisan('hosting:backup-retention-check',$args)->assertExitCode(1);
  $this->artisan('hosting:record-restore-check',$args+['--confirm-isolated-restore'=>true])->assertSuccessful();
  $this->artisan('hosting:backup-retention-check',$args)->assertSuccessful();
 }
}
