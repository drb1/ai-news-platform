<?php
namespace Tests\Feature;
use App\Editorial\AutomaticAiApproval;
use App\Models\{Article,AiOutput,Website};
use PHPUnit\Framework\TestCase;
final class AutomaticAiApprovalTest extends TestCase{
 public function test_explicit_direction_and_summary_switches():void{
  $site=new Website();$a=new Article(['source_language'=>'ne']);
  $this->assertFalse(AutomaticAiApproval::enabled($site,$a,'translation'));
  $site->forceFill(['ai_automation'=>['translation_en'=>true,'translation_ne'=>false,'summary'=>true]]);
  $this->assertTrue(AutomaticAiApproval::enabled($site,$a,'translation'));
  $this->assertTrue(AutomaticAiApproval::enabled($site,$a,'summary'));
  $this->assertFalse(AutomaticAiApproval::enabled($site,$a,'categorise'));
  $a->source_language='en';
  $this->assertFalse(AutomaticAiApproval::enabled($site,$a,'translation'));
 }
 public function test_long_and_missing_summaries_not_approved():void{
  $a=new Article(['source_language'=>'ne']);
  $o=new AiOutput(['kind'=>'summary','payload'=>['points'=>['छोटो समाचार सारांश।']]]);
  $this->assertTrue(AutomaticAiApproval::validPayload($a,$o));
  $o->payload=['points'=>[str_repeat('word ',31)]];
  $this->assertFalse(AutomaticAiApproval::validPayload($a,$o));
  $o->payload=[];$this->assertFalse(AutomaticAiApproval::validPayload($a,$o));
 }
 public function test_wrong_language_translation_not_approved():void{
  $a=new Article(['source_language'=>'ne']);
  $o=new AiOutput(['kind'=>'translation','payload'=>['language'=>'ne','title'=>'Title','body_html'=>'<p>Text</p>','summary_points'=>['Brief summary.']]]);
  $this->assertFalse(AutomaticAiApproval::validPayload($a,$o));
 }
}
