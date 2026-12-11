<?php
namespace Tests\Feature;
use App\Editorial\{ShortSummary,AiAutomation};
use App\Models\Website;
use PHPUnit\Framework\TestCase;
final class ShortSummaryAutomationTest extends TestCase{
 public function test_short_summaries_in_both_languages():void{
  $this->assertTrue(ShortSummary::valid(['The event took place in London.']));
  $this->assertTrue(ShortSummary::valid(['लण्डनमा कार्यक्रम सम्पन्न भएको छ।']));
  $this->assertFalse(ShortSummary::valid(['One','Two','Three']));
  $this->assertFalse(ShortSummary::valid([str_repeat('word ',31)]));
  $this->assertFalse(ShortSummary::valid([]));
 }
 public function test_explicit_switches_are_independent():void{
  $site=new Website();$site->forceFill(['ai_automation'=>['translation_en'=>true,'translation_ne'=>false,'summary'=>true,'audio'=>false]]);
  $this->assertTrue(AiAutomation::enabled($site,'translation_en'));
  $this->assertFalse(AiAutomation::enabled($site,'translation_ne'));
  $this->assertTrue(AiAutomation::enabled($site,'summary'));
  $this->assertFalse(AiAutomation::enabled($site,'audio'));
 }
}
