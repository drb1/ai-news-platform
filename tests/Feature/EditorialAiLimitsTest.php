<?php
namespace Tests\Feature;
use App\Editorial\AiLimits;
use App\Models\Website;
use Tests\TestCase;
final class EditorialAiLimitsTest extends TestCase{
 public function test_existing_defaults_and_independent_publisher_limits():void{
  config(['lnn.ai_daily_attempt_limit'=>150,'lnn.ai_daily_token_limit'=>250000]);
  $first=new Website(['translation_daily_limit'=>30]);
  $second=new Website(['translation_daily_limit'=>5]);
  $this->assertSame(['daily_attempts'=>150,'daily_tokens'=>250000,'daily_thumbnails'=>10,'translation_daily_limit'=>30],AiLimits::forSite($first));
  $first->forceFill(['editorial_ai_limits'=>['daily_attempts'=>300,'daily_tokens'=>500000,'daily_thumbnails'=>0]]);
  $this->assertSame(['daily_attempts'=>300,'daily_tokens'=>500000,'daily_thumbnails'=>0,'translation_daily_limit'=>30],AiLimits::forSite($first));
  $this->assertSame(150,AiLimits::forSite($second)['daily_attempts']);
 }
}
