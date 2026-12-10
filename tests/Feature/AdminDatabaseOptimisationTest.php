<?php
namespace Tests\Feature;

use App\Editorial\AdminQueryPlan;
use App\Models\{Article,Category,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Schema};
use Tests\TestCase;

final class AdminDatabaseOptimisationTest extends TestCase{
 use RefreshDatabase;
 public function test_newsroom_indexes_exist():void{
  foreach(['articles_admin_updated_idx','articles_admin_status_idx','articles_admin_author_idx'] as $index)$this->assertTrue(Schema::hasIndex('articles',$index));
  $this->assertTrue(Schema::hasIndex('ai_usages','ai_usages_admin_latest_idx'));
  $this->assertTrue(Schema::hasIndex('editorial_events','editorial_events_admin_recent_idx'));
 }
 public function test_postgresql_plan_report_is_bounded_and_omits_search_values():void{
  if(DB::connection()->getDriverName()!=='pgsql')$this->markTestSkipped('PostgreSQL plan report requires PostgreSQL.');
  $this->seed();$site=Website::firstOrFail();
  $report=app(CurrentSite::class)->run($site,fn()=>app(AdminQueryPlan::class)->run('private-search-marker'));
  $this->assertCount(6,$report);
  foreach($report as $plan){$this->assertArrayNotHasKey('error',$plan);$this->assertArrayHasKey('nodes',$plan);$this->assertNull($plan['execution_ms']);}
  $this->assertStringNotContainsString('private-search-marker',json_encode($report));
 }
}
