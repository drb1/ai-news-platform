<?php
namespace Tests\Feature;
use App\Editorial\HistoricalBatchLimits;
use App\Models\Website;
use Tests\TestCase;
final class HistoricalBatchLimitsTest extends TestCase{
 public function test_bulk_default_is_one_thousand_but_requires_opt_in():void{
  $site=new Website();
  $this->assertSame(['enabled'=>false,'daily_translations'=>1000,'daily_tokens'=>30000000,'batch_size'=>10],HistoricalBatchLimits::forSite($site));
 }
 public function test_archive_policy_can_be_overridden_without_changing_other_publishers():void{
  $site=new Website();$other=new Website();
  $site->forceFill(['editorial_ai_limits'=>['historical_enabled'=>true,'historical_daily_translations'=>200,'historical_daily_tokens'=>0]]);
  $this->assertSame(['enabled'=>true,'daily_translations'=>200,'daily_tokens'=>0,'batch_size'=>10],HistoricalBatchLimits::forSite($site));
  $this->assertSame(1000,HistoricalBatchLimits::forSite($other)['daily_translations']);
 }
}
