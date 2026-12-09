<?php
namespace Tests\Feature;

use App\Editorial\PublicReadAudit;
use App\Models\{Website,Category};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PublicReadAuditTest extends TestCase{
 use RefreshDatabase;
 public function test_query_inventory_is_tenant_scoped_bounded_and_has_edition_filters():void{
  $this->seed();
  $site=Website::firstOrFail();
  app(CurrentSite::class)->run($site,function()use($site){
   $category=Category::firstOrFail();
   $queries=app(PublicReadAudit::class)->queries(true,['sections'=>[['category_id'=>$category->id,'layout'=>'grid4']]]);
   $this->assertArrayHasKey('section_1_grid4',$queries);
   foreach($queries as $name=>$query){
    $base=$query instanceof \Illuminate\Database\Eloquent\Builder?$query->toBase():$query;
    $this->assertStringContainsString('website_id',$base->toSql(),$name);
    $this->assertContains($site->id,$base->getBindings(),$name);
    $this->assertNotNull($base->limit,$name);
   }
   $this->assertContains('en',$queries['home_candidates']->toBase()->getBindings());
   $this->assertSame(13,$queries['home_candidates']->toBase()->limit);
   $this->assertSame(4,$queries['section_1_grid4']->toBase()->limit);
  });
 }
 public function test_audit_refuses_invalid_edition():void{
  $this->artisan('news:public-read-audit',['--domain'=>'example.test','--edition'=>'invalid'])->assertExitCode(1);
 }
}
