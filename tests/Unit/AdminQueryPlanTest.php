<?php
namespace Tests\Unit;
use App\Editorial\AdminQueryPlan;
use PHPUnit\Framework\TestCase;
final class AdminQueryPlanTest extends TestCase{
 public function test_plan_summary_omits_filter_values_and_keeps_index_and_timing():void{
  $plan=['Plan'=>['Node Type'=>'Limit','Plan Rows'=>21,'Total Cost'=>12.5,'Actual Rows'=>20,'Shared Hit Blocks'=>7,'Plans'=>[['Node Type'=>'Index Scan','Index Name'=>'articles_admin_updated_idx','Filter'=>"title ~~ '%private text%'"]]],'Execution Time'=>2.1,'Planning Time'=>0.4];
  $summary=AdminQueryPlan::summarize($plan);
  $this->assertSame(['Limit','Index Scan'],$summary['nodes']);
  $this->assertSame(['articles_admin_updated_idx'],$summary['indexes']);
  $this->assertSame(2.1,$summary['execution_ms']);
  $this->assertSame(20,$summary['actual_rows']);
  $this->assertStringNotContainsString('private text',json_encode($summary));
 }
}
